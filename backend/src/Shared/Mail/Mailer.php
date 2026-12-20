<?php

declare(strict_types=1);

namespace Leviair\Shared\Mail;

interface Mailer
{
    public function send(string $to, string $subject, string $textBody): void;
}
