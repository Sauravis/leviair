<?php

declare(strict_types=1);

namespace Leviair\Shared\Database;

use PDOException;
use Psr\Log\LoggerInterface;

/**
 * Comprueba si la base de datos responde. Usado por el endpoint de salud.
 */
final readonly class DatabaseProbe
{
    public function __construct(
        private ConnectionFactory $connections,
        private LoggerInterface $logger,
    ) {}

    public function isAvailable(): bool
    {
        try {
            $this->connections->create()->query('SELECT 1');

            return true;
        } catch (PDOException $e) {
            $this->logger->error('La base de datos no responde.', ['code' => $e->getCode()]);

            return false;
        }
    }
}
