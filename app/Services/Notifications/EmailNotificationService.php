<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Exceptions\NotificationDeliveryException;
use App\Mail\PasswordResetCodeMail;
use App\Mail\UsernameRecoveryMail;
use App\Services\Notifications\Contracts\EmailNotificationServiceInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EmailNotificationService implements EmailNotificationServiceInterface
{
    /**
     * Enviar código de restablecimiento de contraseña por correo electrónico.
     *
     * @throws NotificationDeliveryException
     */
    public function sendPasswordResetCode(
        string $toEmail,
        string $code,
        string $recipientName = 'Usuario',
        int $expiresInMinutes = 15
    ): bool {
        try {
            Mail::to($toEmail)->send(
                new PasswordResetCodeMail(
                    code: $code,
                    recipientName: $recipientName,
                    expiresInMinutes: $expiresInMinutes
                )
            );

            Log::info("Correo con código de restablecimiento enviado exitosamente a: {$toEmail}");

            return true;
        } catch (Throwable $e) {
            Log::error("Fallo en el envío de correo de restablecimiento a {$toEmail}: ".$e->getMessage(), [
                'exception' => $e,
            ]);

            throw new NotificationDeliveryException(
                'No fue posible entregar el correo electrónico de verificación. Por favor verifica la configuración del servidor de correo o intenta más tarde.',
                500,
                $e
            );
        }
    }

    /**
     * Enviar recordatorio de nombre de usuario por correo electrónico.
     *
     * @throws NotificationDeliveryException
     */
    public function sendUsernameRecovery(
        string $toEmail,
        string $username,
        string $recipientName = 'Usuario'
    ): bool {
        try {
            Mail::to($toEmail)->send(
                new UsernameRecoveryMail(
                    username: $username,
                    recipientName: $recipientName
                )
            );

            Log::info("Correo de recordatorio de usuario enviado exitosamente a: {$toEmail}");

            return true;
        } catch (Throwable $e) {
            Log::error("Fallo en el envío de correo de recordatorio a {$toEmail}: ".$e->getMessage(), [
                'exception' => $e,
            ]);

            throw new NotificationDeliveryException(
                'No fue posible entregar el correo con tu nombre de usuario. Por favor verifica la configuración de correo o intenta más tarde.',
                500,
                $e
            );
        }
    }
}
