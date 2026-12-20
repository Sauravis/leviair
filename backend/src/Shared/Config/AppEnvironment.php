<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

enum AppEnvironment: string
{
    case Development = 'development';
    case Testing = 'testing';
    case Production = 'production';

    public static function fromEnv(): self
    {
        $value = Env::string('APP_ENV', self::Production->value);

        return self::tryFrom($value)
            ?? throw InvalidConfiguration::invalid('APP_ENV', 'valores permitidos: development, testing, production');
    }

    public function isProduction(): bool
    {
        return $this === self::Production;
    }
}
