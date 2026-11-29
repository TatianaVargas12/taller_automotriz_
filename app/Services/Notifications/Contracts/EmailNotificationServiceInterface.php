<?php

declare(strict_types=1);

namespace App\Services\Notifications\Contracts;

interface EmailNotificationServiceInterface
{
    /**
     * Enviar código de restablecimiento de contraseña por correo electrónico.
     */
    public function sendPasswordResetCode(string $toEmail, string $code, string $recipientName = 'Usuario', int $expiresInMinutes = 15): bool;

    /**
     * Enviar recordatorio de nombre de usuario por correo electrónico.
     */
    public function sendUsernameRecovery(string $toEmail, string $username, string $recipientName = 'Usuario'): bool;
}
