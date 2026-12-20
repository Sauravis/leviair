<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

/**
 * Configuración completa de la aplicación, construida una vez al arrancar.
 */
final readonly class Settings
{
    public const string APP_NAME = 'LEVIAIR';
    public const string APP_VERSION = '0.1.0';

    public function __construct(
        public AppEnvironment $environment,
        public bool $debug,
        public string $logLevel,
        public DatabaseSettings $database,
        public SessionSettings $session,
    ) {}

    public static function fromEnv(): self
    {
        $environment = AppEnvironment::fromEnv();

        $debug = Env::bool('APP_DEBUG', false);
        if ($debug && $environment->isProduction()) {
            throw InvalidConfiguration::invalid('APP_DEBUG', 'no puede estar activo en producción');
        }

        return new self(
            environment: $environment,
            debug: $debug,
            logLevel: Env::string('LOG_LEVEL', $environment->isProduction() ? 'warning' : 'debug'),
            database: DatabaseSettings::fromEnv($environment),
            session: SessionSettings::fromEnv($environment),
        );
    }
}
