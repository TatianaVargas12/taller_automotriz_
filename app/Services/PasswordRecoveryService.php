<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\NotificationDeliveryException;
use App\Models\Client;
use App\Models\User;
use App\Services\Notifications\Contracts\EmailNotificationServiceInterface;
use App\Services\Notifications\Contracts\SmsNotificationServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class PasswordRecoveryService
{
    public function __construct(
        protected AuditService $auditService,
        protected EmailNotificationServiceInterface $emailService,
        protected SmsNotificationServiceInterface $smsService
    ) {}

    /**
     * Recuperación de Nombre de Usuario por Correo o Teléfono.
     * Retorna mensaje neutro para evitar enumeración de usuarios.
     * Incluye control de tiempo de espera (cooldown) y entrega efectiva por canal.
     */
    public function recoverUsername(string $channel, string $identifier, string $ip = '127.0.0.1'): array
    {
        $cooldownKey = 'recover_username_cooldown:'.md5($identifier.'|'.$ip);
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            return [
                'success' => false,
                'message' => "Debes esperar {$seconds} segundos antes de solicitar otro recordatorio de usuario.",
                'rate_limited' => true,
                'cooldown' => $seconds,
            ];
        }

        $rateLimitKey = 'recover_username:'.md5($identifier.'|'.$ip);
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);

            return [
                'success' => false,
                'message' => "Demasiadas solicitudes de recuperación. Inténtalo de nuevo en {$seconds} segundos.",
                'rate_limited' => true,
                'cooldown' => $seconds,
            ];
        }

        RateLimiter::hit($cooldownKey, 60); // 60 segundos de espera entre reenvíos
        RateLimiter::hit($rateLimitKey, 900); // 15 minutos de ventana global

        // Búsqueda de usuario sin filtrar respuesta pública
        $user = $this->findUserByIdentifier($channel, $identifier);

        if ($user) {
            $this->auditService->log(
                entityType: 'User',
                entityId: $user->id,
                action: 'username_recovery_dispatched',
                previousValues: null,
                newValues: [
                    'channel' => $channel,
                    'identifier' => $identifier,
                ],
                userId: $user->id
            );

            try {
                if ($channel === 'email') {
                    $targetEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? $identifier : $user->email;
                    $this->emailService->sendUsernameRecovery($targetEmail, $user->name, $user->name);
                } else {
                    $this->smsService->sendUsernameRecovery($identifier, $user->name);
                }
            } catch (NotificationDeliveryException $e) {
                return [
                    'success' => false,
                    'message' => $e->getMessage(),
                    'delivery_failed' => true,
                ];
            } catch (Throwable $e) {
                Log::error("Error inesperado al enviar recordatorio de usuario: {$e->getMessage()}", ['exception' => $e]);

                return [
                    'success' => false,
                    'message' => 'No fue posible completar el envío de la notificación en este momento. Intenta de nuevo más tarde.',
                    'delivery_failed' => true,
                ];
            }
        }

        return [
            'success' => true,
            'message' => 'Si los datos corresponden a una cuenta registrada, te hemos enviado tu nombre de usuario al canal indicado.',
            'cooldown_seconds' => 60,
        ];
    }

    /**
     * Solicitud de Restablecimiento de Contraseña (Emisión y Envío Real de Código SMS o Enlace).
     * Los códigos y tokens se almacenan EXCLUSIVAMENTE como hash SHA-256 (nunca texto plano).
     * El código es enviado de forma efectiva al correo o teléfono del usuario.
     */
    public function requestPasswordReset(string $channel, string $identifier, string $ip = '127.0.0.1'): array
    {
        $cooldownKey = 'pwd_reset_cooldown:'.md5($identifier.'|'.$ip);
        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            return [
                'success' => false,
                'message' => "Debes esperar {$seconds} segundos antes de solicitar un nuevo código de seguridad.",
                'rate_limited' => true,
                'cooldown' => $seconds,
            ];
        }

        $rateLimitKey = 'pwd_reset_req:'.md5($identifier.'|'.$ip);
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);

            return [
                'success' => false,
                'message' => "Has alcanzado el límite de intentos permitidos. Espera {$seconds} segundos para volver a intentarlo.",
                'rate_limited' => true,
                'cooldown' => $seconds,
            ];
        }

        RateLimiter::hit($cooldownKey, 60); // 60 segundos de cooldown entre reenvíos
        RateLimiter::hit($rateLimitKey, 900); // 15 minutos de ventana de seguridad

        // Buscar usuario por email, nombre o teléfono
        $user = $this->findUserByIdentifier($channel, $identifier);

        if ($user) {
            // Invalidar solicitudes previas del mismo identificador (un solo código activo)
            DB::table('password_reset_tokens')->where('identifier', $identifier)->delete();

            // Código numérico seguro de 6 dígitos
            $plainCode = (string) random_int(100000, 999999);
            $hashedToken = hash('sha256', $plainCode);

            DB::table('password_reset_tokens')->insert([
                'identifier' => $identifier,
                'token' => $hashedToken,
                'channel' => $channel,
                'type' => 'password',
                'attempts' => 0,
                'expires_at' => now()->addMinutes(15),
                'created_at' => now(),
            ]);

            $this->auditService->log(
                entityType: 'User',
                entityId: $user->id,
                action: 'password_reset_code_dispatched',
                previousValues: null,
                newValues: [
                    'channel' => $channel,
                    'identifier' => $identifier,
                    'expires_at' => now()->addMinutes(15)->toIso8601String(),
                ],
                userId: $user->id
            );

            // Envío efectivo por el canal solicitado
            try {
                if ($channel === 'email') {
                    $targetEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? $identifier : $user->email;
                    $this->emailService->sendPasswordResetCode(
                        toEmail: $targetEmail,
                        code: $plainCode,
                        recipientName: $user->name,
                        expiresInMinutes: 15
                    );
                } else {
                    $this->smsService->sendPasswordResetCode(
                        toPhone: $identifier,
                        code: $plainCode,
                        expiresInMinutes: 15
                    );
                }
            } catch (NotificationDeliveryException $e) {
                // Eliminar token si falló el envío para no dejar códigos huérfanos
                DB::table('password_reset_tokens')->where('identifier', $identifier)->delete();

                return [
                    'success' => false,
                    'message' => $e->getMessage(),
                    'delivery_failed' => true,
                ];
            } catch (Throwable $e) {
                DB::table('password_reset_tokens')->where('identifier', $identifier)->delete();
                Log::error("Error inesperado en despacho de código: {$e->getMessage()}", ['exception' => $e]);

                return [
                    'success' => false,
                    'message' => 'No fue posible entregar el código de verificación por el canal seleccionado. Por favor intenta más tarde.',
                    'delivery_failed' => true,
                ];
            }
        }

        // Respuesta estrictamente neutral para mitigar enumeración de usuarios
        return [
            'success' => true,
            'message' => 'Si los datos corresponden a una cuenta registrada, hemos enviado las instrucciones de restablecimiento al canal indicado.',
            'cooldown_seconds' => 60,
        ];
    }

    /**
     * Verificación del Código SMS de 6 dígitos o Token de Restablecimiento.
     * Si supera 5 intentos fallidos, el código se invalida inmediatamente.
     */
    public function verifyCode(string $identifier, string $code): array
    {
        $cleanCode = trim($code);

        $record = DB::table('password_reset_tokens')
            ->where('identifier', $identifier)
            ->where('type', 'password')
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->first();

        if (! $record) {
            return [
                'valid' => false,
                'message' => 'El código de seguridad ha expirado o no existe una solicitud activa.',
            ];
        }

        if ($record->attempts >= 5) {
            DB::table('password_reset_tokens')->where('id', $record->id)->delete();

            return [
                'valid' => false,
                'message' => 'Se ha excedido el límite de intentos fallidos. Solicita un nuevo código por motivos de seguridad.',
            ];
        }

        $hashedInput = hash('sha256', $cleanCode);
        if (! hash_equals($record->token, $hashedInput)) {
            DB::table('password_reset_tokens')->where('id', $record->id)->increment('attempts');
            $remaining = 4 - (int) $record->attempts;

            if ($remaining <= 0) {
                DB::table('password_reset_tokens')->where('id', $record->id)->delete();

                return [
                    'valid' => false,
                    'message' => 'Has alcanzado el límite de intentos permitidos. Por motivos de seguridad solicita un nuevo código.',
                ];
            }

            return [
                'valid' => false,
                'message' => "El código ingresado es incorrecto. Intentos restantes: {$remaining}.",
            ];
        }

        // Generar token temporal de autorización de reseteo de un solo uso (válido por 10 minutos)
        $sessionAuthToken = bin2hex(random_bytes(24));
        DB::table('password_reset_tokens')->where('id', $record->id)->update([
            'token' => hash('sha256', $sessionAuthToken),
            'type' => 'authorized_reset',
            'expires_at' => now()->addMinutes(10),
        ]);

        return [
            'valid' => true,
            'reset_token' => $sessionAuthToken,
            'message' => 'Código verificado con éxito. Ya puedes definir tu nueva contraseña.',
        ];
    }

    /**
     * Define la nueva contraseña, la guarda hasheada con bcrypt e invalida el token.
     */
    public function resetPassword(string $identifier, string $resetToken, string $newPassword): array
    {
        $hashedToken = hash('sha256', $resetToken);

        $record = DB::table('password_reset_tokens')
            ->where('identifier', $identifier)
            ->where('token', $hashedToken)
            ->where('type', 'authorized_reset')
            ->where('expires_at', '>', now())
            ->first();

        if (! $record) {
            return [
                'success' => false,
                'message' => 'La sesión de restablecimiento es inválida o ha caducado. Vuelve a iniciar el proceso.',
            ];
        }

        $user = $this->findUserByIdentifier($record->channel, $identifier);

        if (! $user) {
            DB::table('password_reset_tokens')->where('id', $record->id)->delete();

            return [
                'success' => false,
                'message' => 'No se encontró el usuario vinculado a este restablecimiento.',
            ];
        }

        // Hasheo seguro de la nueva contraseña con bcrypt
        $user->password = Hash::make($newPassword);
        $user->save();

        // Invalidar de inmediato el token de restablecimiento tras su uso único
        DB::table('password_reset_tokens')->where('id', $record->id)->delete();

        $this->auditService->log(
            entityType: 'User',
            entityId: $user->id,
            action: 'password_reset_completed',
            previousValues: null,
            newValues: [
                'identifier' => $identifier,
                'channel' => $record->channel,
            ],
            userId: $user->id
        );

        return [
            'success' => true,
            'message' => 'Tu contraseña ha sido restablecida exitosamente. Ya puedes iniciar sesión con tu nueva clave.',
        ];
    }

    /**
     * Búsqueda polimórfica de usuario por email, nombre o teléfono móvil.
     */
    protected function findUserByIdentifier(string $channel, string $identifier): ?User
    {
        $cleanInput = trim($identifier);

        // Búsqueda directa por email o nombre de usuario
        $user = User::where('email', $cleanInput)
            ->orWhere('name', $cleanInput)
            ->first();

        if ($user) {
            return $user;
        }

        // Búsqueda por teléfono si aplica
        if ($channel === 'phone' || preg_match('/^\+?[0-9\s\-()]{7,20}$/', $cleanInput)) {
            $digitsOnly = preg_replace('/\D/', '', $cleanInput);

            // 1. Mecánico asociado a usuario
            $mechanicUser = User::whereHas('mechanic', function ($q) use ($cleanInput, $digitsOnly) {
                $q->where('phone', $cleanInput)
                    ->orWhereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$digitsOnly}%"]);
            })->first();

            if ($mechanicUser) {
                return $mechanicUser;
            }

            // 2. Cliente registrado con email de usuario
            $client = Client::where('phone', $cleanInput)
                ->orWhereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$digitsOnly}%"])
                ->first();

            if ($client && ! empty($client->email)) {
                return User::where('email', $client->email)->first();
            }
        }

        return null;
    }
}
