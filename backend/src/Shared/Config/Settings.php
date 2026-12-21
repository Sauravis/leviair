<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

/**
 * Configuración completa de la aplicación, construida una vez al arrancar.
 */
final readonly class Settings
{
    public const string APP_NAME = 'LEVIAIR';
    public const string APP_VERSION = '0.6.0';

    public function __construct(
        public AppEnvironment $environment,
        public bool $debug,
        public string $logLevel,
        public string $appUrl,
        public DatabaseSettings $database,
        public SessionSettings $session,
        public MailSettings $mail,
        public AuditSettings $audit,
        public string $uploadsPath,
    ) {}

    public static function fromEnv(): self
    {
        $environment = AppEnvironment::fromEnv();

        $debug = Env::bool('APP_DEBUG', false);
        if ($debug && $environment->isProduction()) {
            throw InvalidConfiguration::invalid('APP_DEBUG', 'no puede estar activo en producción');
        }

        $appUrl = rtrim(Env::string('APP_URL', 'http://localhost:8080'), '/');
        if (filter_var($appUrl, FILTER_VALIDATE_URL) === false) {
            throw InvalidConfiguration::invalid('APP_URL', 'debe ser una URL absoluta');
        }
        if ($environment->isProduction() && !str_starts_with($appUrl, 'https://')) {
            throw InvalidConfiguration::invalid('APP_URL', 'en producción debe usar https://');
        }

        return new self(
            environment: $environment,
            debug: $debug,
            logLevel: Env::string('LOG_LEVEL', $environment->isProduction() ? 'warning' : 'debug'),
            appUrl: $appUrl,
            database: DatabaseSettings::fromEnv($environment),
            session: SessionSettings::fromEnv($environment),
            mail: MailSettings::fromEnv(),
            audit: AuditSettings::fromEnv(),
            // Adjuntos fuera de la raíz web (public/).
            uploadsPath: rtrim(Env::string('UPLOADS_PATH', dirname(__DIR__, 3) . '/storage/uploads'), '/'),
        );
    }
}
