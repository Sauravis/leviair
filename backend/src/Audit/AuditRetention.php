<?php

declare(strict_types=1);

namespace Leviair\Audit;

use DateTimeImmutable;
use Leviair\Shared\Config\AuditSettings;
use Leviair\Shared\Database\ConnectionFactory;
use Leviair\Shared\Database\DatabaseAccount;
use PDO;
use Psr\Log\LoggerInterface;

/**
 * Purga de las entradas de auditoría vencidas (AUDIT_RETENTION_DAYS, 365 por defecto).
 *
 * Es el único proceso que puede borrar: usa la cuenta de retención, que solo
 * tiene SELECT y DELETE sobre audit_logs, y el trigger de la tabla rechaza el
 * borrado desde cualquier otra cuenta. Borra por lotes para no bloquear la tabla.
 */
final readonly class AuditRetention
{
    public const int BATCH_SIZE = 1000;
    public const int MAX_BATCHES = 100;

    public function __construct(
        private ConnectionFactory $connections,
        private AuditSettings $settings,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return int entradas borradas
     */
    public function purge(DateTimeImmutable $now): int
    {
        if (!$this->connections->isConfigured(DatabaseAccount::Retention)) {
            $this->logger->warning('Retención de auditoría sin configurar (DB_RETENTION_PASSWORD): no se borran entradas vencidas.');

            return 0;
        }

        $cutoff = $now->modify(sprintf('-%d days', $this->settings->retentionDays))->format('Y-m-d H:i:s');
        $pdo = $this->connections->create(DatabaseAccount::Retention);
        // Primero una lectura sin bloqueos de los ids vencidos y después el borrado por
        // clave primaria: así solo se bloquean las filas que se borran, nunca huecos del
        // índice ni las entradas que otras transacciones están insertando.
        $select = $pdo->prepare(sprintf('SELECT id FROM audit_logs WHERE created_at < ? ORDER BY created_at, id LIMIT %d', self::BATCH_SIZE));

        $deleted = 0;
        for ($batch = 0; $batch < self::MAX_BATCHES; ++$batch) {
            $select->execute([$cutoff]);
            $ids = array_map(intval(...), $select->fetchAll(PDO::FETCH_COLUMN));
            if ($ids === []) {
                break;
            }
            $delete = $pdo->prepare(sprintf('DELETE FROM audit_logs WHERE id IN (%s)', implode(', ', array_fill(0, count($ids), '?'))));
            $delete->execute($ids);
            $deleted += $delete->rowCount();
            if (count($ids) < self::BATCH_SIZE) {
                break;
            }
        }

        if ($deleted > 0) {
            $this->logger->info('Retención de auditoría aplicada.', ['deleted' => $deleted, 'before' => $cutoff]);
        }

        return $deleted;
    }

}
