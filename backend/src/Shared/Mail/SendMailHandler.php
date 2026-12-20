<?php

declare(strict_types=1);

namespace Leviair\Shared\Mail;

use InvalidArgumentException;
use Leviair\Queue\JobHandler;

/**
 * Envía un correo encolado con MailQueue.
 */
final readonly class SendMailHandler implements JobHandler
{
    public function __construct(private Mailer $mailer) {}

    public function type(): string
    {
        return MailQueue::JOB_TYPE;
    }

    public function handle(array $payload): void
    {
        $to = $payload['to'] ?? null;
        $subject = $payload['subject'] ?? null;
        $body = $payload['body'] ?? null;
        if (!is_string($to) || !is_string($subject) || !is_string($body)) {
            throw new InvalidArgumentException('Trabajo de correo incompleto.');
        }

        $this->mailer->send($to, $subject, $body);
    }
}
