<?php

declare(strict_types=1);

namespace Leviair\Shared\Mail;

use Symfony\Component\Mailer\Mailer as SymfonyMailerService;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Envío síncrono por SMTP (Mailpit en desarrollo). Las colas llegarán con Redis/worker.
 */
final readonly class SymfonyMailer implements Mailer
{
    public function __construct(
        private string $dsn,
        private string $from,
    ) {}

    public function send(string $to, string $subject, string $textBody): void
    {
        $mailer = new SymfonyMailerService(Transport::fromDsn($this->dsn));

        $mailer->send(
            (new Email())
                ->from(Address::create($this->from))
                ->to($to)
                ->subject($subject)
                ->text($textBody),
        );
    }
}
