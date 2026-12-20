<?php

declare(strict_types=1);

namespace Leviair\Audit;

use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Http\ClientContext;
use PDO;

/**
 * Registro de auditoría (fase 1: básico, solo escritura). El visor llega en la fase 5.
 * Nunca se deben pasar contraseñas, hashes ni tokens en los valores.
 */
final readonly class AuditLogger
{
    public function __construct(
        private PDO $pdo,
        private Clock $clock,
    ) {}

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public function record(
        ?int $actorId,
        string $action,
        ?string $entityType,
        ?int $entityId,
        ClientContext $client,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip, user_agent, created_at)
             VALUES (:user_id, :action, :entity_type, :entity_id, :old_values, :new_values, :ip, :user_agent, :created_at)',
        );

        $statement->execute([
            'user_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues !== null ? json_encode($oldValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            'new_values' => $newValues !== null ? json_encode($newValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            'ip' => $client->ip,
            'user_agent' => $client->userAgent,
            'created_at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ]);
    }
}
