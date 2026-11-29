<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UsernameRecoveryMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $username,
        public readonly string $recipientName = 'Usuario'
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'AutoTaller Pro - Recordatorio de tu nombre de usuario'
        );
    }

    public function content(): Content
    {
        $html = <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Recuperación de Usuario - AutoTaller Pro</title>
</head>
<body style="font-family: Arial, sans-serif; background-color: #f3f1ea; color: #242720; margin: 0; padding: 40px 20px;">
    <table align="center" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 580px; background-color: #ffffff; border: 1px solid #d4d3c9; border-radius: 4px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.05);">
        <tr>
            <td style="background-color: #242720; padding: 24px 32px; text-align: left;">
                <span style="display: inline-block; background-color: #be401f; color: #ffffff; font-weight: bold; font-size: 20px; padding: 6px 12px; margin-right: 10px;">AP</span>
                <span style="color: #ffffff; font-size: 22px; font-weight: bold; letter-spacing: 1px; vertical-align: middle;">AUTOTALLER PRO</span>
            </td>
        </tr>
        <tr>
            <td style="padding: 36px 32px;">
                <h2 style="color: #be401f; margin-top: 0; font-size: 20px;">Recordatorio de Usuario</h2>
                <p style="font-size: 15px; line-height: 1.6; color: #42463d;">
                    Hola <strong>{$this->recipientName}</strong>,
                </p>
                <p style="font-size: 15px; line-height: 1.6; color: #42463d;">
                    Has solicitado recordar el nombre de usuario asociado a esta cuenta en AutoTaller Pro. Tu identificador registrado es:
                </p>
                <div style="text-align: center; margin: 28px 0;">
                    <span style="display: inline-block; font-size: 20px; font-weight: bold; color: #242720; background-color: #f3f1ea; border: 1px solid #d4d3c9; padding: 12px 24px; border-radius: 4px;">
                        {$this->username}
                    </span>
                </div>
                <p style="font-size: 14px; color: #42463d; line-height: 1.5;">
                    Ya puedes utilizar este usuario junto a tu contraseña habitual para iniciar sesión en la plataforma.
                </p>
                <hr style="border: none; border-top: 1px solid #e2e1d7; margin: 24px 0;">
                <p style="font-size: 12px; color: #8e9086; line-height: 1.5; margin-bottom: 0;">
                    Si no realizaste esta solicitud, por favor comunícate de inmediato con el administrador de tu taller.
                </p>
            </td>
        </tr>
        <tr>
            <td style="background-color: #fbfaf6; padding: 16px 32px; text-align: center; border-top: 1px solid #d4d3c9; font-size: 12px; color: #71736a;">
                &copy; AutoTaller Pro - Sistema de Gestión Automotriz. Todos los derechos reservados.
            </td>
        </tr>
    </table>
</body>
</html>
HTML;

        return new Content(
            htmlString: $html
        );
    }
}
