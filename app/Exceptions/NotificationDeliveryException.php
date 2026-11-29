<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class NotificationDeliveryException extends RuntimeException
{
    public function __construct(
        string $message = 'Error al enviar la notificación al destinatario.',
        int $code = 500,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
