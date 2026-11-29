<?php

declare(strict_types=1);

namespace App\Services\Notifications\Contracts;

interface SmsNotificationServiceInterface
{
    /**
     * Enviar código de verificación o restablecimiento por SMS.
     */
    public function sendPasswordResetCode(string $toPhone, string $code, int $expiresInMinutes = 15): bool;

    /**
     * Enviar recordatorio de nombre de usuario por SMS.
     */
    public function sendUsernameRecovery(string $toPhone, string $username): bool;

    /**
     * Envío genérico de mensaje SMS.
     */
    public function sendSms(string $toPhone, string $message): bool;
}
