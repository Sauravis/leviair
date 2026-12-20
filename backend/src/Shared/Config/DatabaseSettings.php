<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

use Leviair\Shared\Database\DatabaseAccount;

final readonly class DatabaseSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public string $database,
        public DatabaseCredentials $application,
        public DatabaseCredentials $owner,
        /** Sin configurar, el worker no purga la auditoría (y lo avisa en el log). */
        public ?DatabaseCredentials $retention,
    ) {}

    public static function fromEnv(AppEnvironment $environment): self
    {
        // En pruebas se usa siempre la base de datos dedicada, nunca la de desarrollo.
        $database = $environment === AppEnvironment::Testing
            ? Env::string('DB_TEST_DATABASE', 'leviair_test')
            : Env::string('DB_DATABASE');

        $retentionPassword = Env::get('DB_RETENTION_PASSWORD');

        return new self(
            host: Env::string('DB_HOST', 'mysql'),
            port: Env::int('DB_PORT', 3306),
            database: $database,
            application: new DatabaseCredentials(Env::string('DB_APP_USERNAME', 'leviair_app'), Env::string('DB_APP_PASSWORD')),
            owner: new DatabaseCredentials(Env::string('DB_USERNAME'), Env::string('DB_PASSWORD')),
            retention: $retentionPassword !== null && $retentionPassword !== ''
                ? new DatabaseCredentials(Env::string('DB_RETENTION_USERNAME', 'leviair_retention'), $retentionPassword)
                : null,
        );
    }

    public function credentials(DatabaseAccount $account): ?DatabaseCredentials
    {
        return match ($account) {
            DatabaseAccount::Application => $this->application,
            DatabaseAccount::Owner => $this->owner,
            DatabaseAccount::Retention => $this->retention,
        };
    }

    public function dsn(): string
    {
        return sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $this->host, $this->port, $this->database);
    }
}
