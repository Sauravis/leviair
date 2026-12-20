<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

use SensitiveParameter;

final readonly class MailSettings
{
    public function __construct(
        #[SensitiveParameter]
        public string $dsn,
        public string $from,
    ) {}

    public static function fromEnv(): self
    {
        return new self(
            dsn: Env::string('MAILER_DSN', 'smtp://mailpit:1025'),
            from: Env::string('MAIL_FROM', 'LEVIAIR <no-reply@leviair.local>'),
        );
    }
}
