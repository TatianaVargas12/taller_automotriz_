<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Exceptions\NotificationDeliveryException;
use App\Services\Notifications\Contracts\SmsNotificationServiceInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SmsNotificationService implements SmsNotificationServiceInterface
{
    protected string $driver;

    protected ?string $twilioSid;

    protected ?string $twilioToken;

    protected ?string $twilioFrom;

    public function __construct()
    {
        $this->driver = (string) config('services.sms.driver', env('SMS_DRIVER', 'log'));
        $this->twilioSid = config('services.twilio.sid', env('TWILIO_SID'));
        $this->twilioToken = config('services.twilio.token', env('TWILIO_AUTH_TOKEN'));
        $this->twilioFrom = config('services.twilio.from', env('TWILIO_FROM_NUMBER'));
    }

    /**
     * Enviar código de restablecimiento por SMS.
     */
    public function sendPasswordResetCode(string $toPhone, string $code, int $expiresInMinutes = 15): bool
    {
        $message = "AutoTaller Pro: Tu código de verificación es {$code}. Caduca en {$expiresInMinutes} minutos. No compartas este código con nadie.";

        return $this->sendSms($toPhone, $message);
    }

    /**
     * Enviar recordatorio de nombre de usuario por SMS.
     */
    public function sendUsernameRecovery(string $toPhone, string $username): bool
    {
        $message = "AutoTaller Pro: Tu nombre de usuario registrado es: {$username}. Inicia sesión en la plataforma.";

        return $this->sendSms($toPhone, $message);
    }

    /**
     * Envío del mensaje SMS según el driver configurado (log o twilio).
     *
     * @throws NotificationDeliveryException
     */
    public function sendSms(string $toPhone, string $message): bool
    {
        $cleanPhone = $this->normalizePhoneNumber($toPhone);

        if (empty($cleanPhone)) {
            throw new NotificationDeliveryException(
                'El número de teléfono móvil ingresado no es válido para el envío de SMS.',
                422
            );
        }

        if ($this->driver === 'twilio') {
            return $this->sendViaTwilio($cleanPhone, $message);
        }

        // Driver por defecto en entorno local o pruebas: LOG
        return $this->sendViaLog($cleanPhone, $message);
    }

    /**
     * Envío a través de la API oficial de Twilio REST.
     */
    protected function sendViaTwilio(string $toPhone, string $message): bool
    {
        if (empty($this->twilioSid) || empty($this->twilioToken) || empty($this->twilioFrom)) {
            Log::error('Twilio SMS error: Faltan credenciales TWILIO_SID, TWILIO_AUTH_TOKEN o TWILIO_FROM_NUMBER.');

            throw new NotificationDeliveryException(
                'El proveedor de mensajería SMS no se encuentra configurado correctamente en el servidor.',
                500
            );
        }

        try {
            $url = "https://api.twilio.com/2010-04-01/Accounts/{$this->twilioSid}/Messages.json";

            $response = Http::timeout(10)
                ->withBasicAuth($this->twilioSid, $this->twilioToken)
                ->asForm()
                ->post($url, [
                    'From' => $this->twilioFrom,
                    'To' => $toPhone,
                    'Body' => $message,
                ]);

            if ($response->failed()) {
                $errorBody = $response->body();
                Log::error("Fallo al entregar SMS vía Twilio a {$toPhone}: {$errorBody}");

                throw new NotificationDeliveryException(
                    'No fue posible entregar el mensaje SMS de verificación a tu número móvil. Por favor verifica el número o intenta más tarde.',
                    500
                );
            }

            Log::info("SMS enviado exitosamente vía Twilio a: {$toPhone}");

            return true;
        } catch (NotificationDeliveryException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Excepción en llamada a Twilio SMS: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            throw new NotificationDeliveryException(
                'Error al conectar con la pasarela de mensajería SMS. Por favor intenta más tarde.',
                500,
                $e
            );
        }
    }

    /**
     * Registro en log para entorno local y de desarrollo.
     */
    protected function sendViaLog(string $toPhone, string $message): bool
    {
        Log::info("SMS Notification [DRIVER=log] Destino: {$toPhone} | Mensaje: \"{$message}\"");

        return true;
    }

    /**
     * Normalizar formato telefónico básico (eliminar espacios y caracteres superfluos).
     */
    protected function normalizePhoneNumber(string $phone): string
    {
        $clean = preg_replace('/[^\d+]/', '', trim($phone)) ?? '';

        return $clean;
    }
}
