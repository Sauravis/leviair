<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

use SensitiveParameter;

final readonly class DatabaseCredentials
{
    public function __construct(
        public string $username,
        #[SensitiveParameter]
        public string $password,
    ) {}
}
