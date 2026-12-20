<?php

declare(strict_types=1);

namespace Leviair\Shared\Database;

use Leviair\Shared\Config\DatabaseSettings;
use LogicException;
use PDO;

/**
 * Crea conexiones PDO con opciones seguras por defecto.
 *
 * La aplicación usa siempre la cuenta Application. La propietaria solo la piden
 * las tareas de consola que vacían tablas, y la de retención, la purga de la auditoría.
 */
final readonly class ConnectionFactory
{
    public function __construct(private DatabaseSettings $settings) {}

    public function create(DatabaseAccount $account = DatabaseAccount::Application): PDO
    {
        $credentials = $this->settings->credentials($account)
            ?? throw new LogicException(sprintf('La cuenta de base de datos %s no está configurada.', $account->name));

        $pdo = new PDO($this->settings->dsn(), $credentials->username, $credentials->password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Consultas preparadas reales en el servidor (protección frente a inyección SQL).
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 3,
        ]);

        $pdo->exec("SET time_zone = '+00:00'");

        return $pdo;
    }

    public function isConfigured(DatabaseAccount $account): bool
    {
        return $this->settings->credentials($account) !== null;
    }
}
