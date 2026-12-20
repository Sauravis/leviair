<?php

declare(strict_types=1);

namespace Leviair\Shared\Mail;

/**
 * Guarda los mensajes en memoria en lugar de enviarlos. Se usa en las pruebas.
 */
final class InMemoryMailer implements Mailer
{
    /** @var list<array{to: string, subject: string, body: string}> */
    public array $sent = [];

    public function send(string $to, string $subject, string $textBody): void
    {
        $this->sent[] = ['to' => $to, 'subject' => $subject, 'body' => $textBody];
    }
}
