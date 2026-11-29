<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordResetCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $code,
        public readonly string $recipientName = 'Usuario',
        public readonly int $expiresInMinutes = 15
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'AutoTaller Pro - Tu código de recuperación de contraseña'
        );
    }

    public function content(): Content
    {
        $html = <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Recuperación de Contraseña - AutoTaller Pro</title>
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
                <h2 style="color: #be401f; margin-top: 0; font-size: 20px;">Recuperación de Contraseña</h2>
                <p style="font-size: 15px; line-height: 1.6; color: #42463d;">
                    Hola <strong>{$this->recipientName}</strong>,
                </p>
                <p style="font-size: 15px; line-height: 1.6; color: #42463d;">
                    Hemos recibido una solicitud para restablecer la contraseña de tu cuenta en AutoTaller Pro. Utiliza el siguiente código de verificación de un solo uso:
                </p>
                <div style="text-align: center; margin: 30px 0;">
                    <span style="display: inline-block; font-family: monospace; font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #242720; background-color: #f3f1ea; border: 2px dashed #be401f; padding: 14px 28px; border-radius: 6px;">
                        {$this->code}
                    </span>
                </div>
                <p style="font-size: 13px; color: #71736a; text-align: center; margin-bottom: 24px;">
                    ⏱️ Este código caduca en <strong>{$this->expiresInMinutes} minutos</strong> y solo puede ser utilizado una vez.
                </p>
                <hr style="border: none; border-top: 1px solid #e2e1d7; margin: 24px 0;">
                <p style="font-size: 12px; color: #8e9086; line-height: 1.5; margin-bottom: 0;">
                    Si no realizaste esta solicitud, puedes ignorar este mensaje de forma segura. Tu contraseña actual no cambiará hasta que verifiques este código y definas una nueva.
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
