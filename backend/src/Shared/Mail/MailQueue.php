<?php

declare(strict_types=1);

namespace Leviair\Shared\Mail;

use Leviair\Queue\JobQueue;

/**
 * Encola correos para que los envíe el worker. Así la petición HTTP no espera al
 * servidor SMTP, un fallo de envío se reintenta y el tiempo de respuesta no
 * depende de si se envía un correo o no.
 */
final readonly class MailQueue
{
    public const string JOB_TYPE = 'mail.send';

    public function __construct(private JobQueue $queue) {}

    public function queue(string $to, string $subject, string $textBody): void
    {
        $this->queue->push(self::JOB_TYPE, ['to' => $to, 'subject' => $subject, 'body' => $textBody]);
    }
}
