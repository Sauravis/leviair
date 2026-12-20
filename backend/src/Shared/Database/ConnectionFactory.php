<?php

declare(strict_types=1);

namespace Leviair\Shared\Database;

use Leviair\Shared\Config\DatabaseSettings;
use PDO;

/**
 * Crea conexiones PDO con opciones seguras por defecto.
 */
final readonly class ConnectionFactory
{
    public function __construct(private DatabaseSettings $settings) {}

    public function create(): PDO
    {
        $pdo = new PDO($this->settings->dsn(), $this->settings->username, $this->settings->password, [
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
}
