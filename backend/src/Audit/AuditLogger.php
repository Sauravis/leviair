<?php

declare(strict_types=1);

namespace Leviair\Audit;

use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Http\ClientContext;
use LogicException;
use PDO;

/**
 * Registro de auditoría: solo escritura. La consulta está en AuditService.
 *
 * - Cada entrada indica quién la origina (ActorType): un usuario, el sistema o
 *   una petición anónima.
 * - La acción y su tipo de entidad deben estar en AuditCatalog.
 * - Nunca se deben pasar contraseñas, hashes ni tokens en los valores. El visor
 *   además oculta al leer las claves con nombres sensibles.
 * - La base de datos impide modificar o borrar entradas (triggers del
 *   aprovisionamiento); solo la retención borra las vencidas.
 */
final readonly class AuditLogger
{
    public function __construct(
        private PDO $pdo,
        private Clock $clock,
    ) {}

    /**
     * Acción de un usuario identificado.
     *
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public function record(
        int $actorId,
        string $action,
        ?string $entityType,
        ?int $entityId,
        ClientContext $client,
        ?array $oldValues = null,
        ?array $newValues = null,
    ): void {
        $this->insert(ActorType::User, $actorId, $action, $entityType, $entityId, $client, $oldValues, $newValues);
    }

    /**
     * Acción automática del sistema (worker, consola, reglas). Si la provoca un
     * usuario, se indica en los valores (por ejemplo, triggeredBy).
     *
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public function system(
        string $action,
        ?string $entityType,
        ?int $entityId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?ClientContext $client = null,
    ): void {
        $this->insert(ActorType::System, null, $action, $entityType, $entityId, $client ?? ClientContext::system(), $oldValues, $newValues);
    }

    /**
     * Petición sin identidad comprobada. La entidad puede ser la cuenta afectada.
     *
     * @param array<string, mixed>|null $newValues
     */
    public function anonymous(string $action, ?string $entityType, ?int $entityId, ClientContext $client, ?array $newValues = null): void
    {
        $this->insert(ActorType::Anonymous, null, $action, $entityType, $entityId, $client, null, $newValues);
    }

    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    private function insert(
        ActorType $actorType,
        ?int $actorId,
        string $action,
        ?string $entityType,
        ?int $entityId,
        ClientContext $client,
        ?array $oldValues,
        ?array $newValues,
    ): void {
        $expected = AuditCatalog::entityTypeOf($action) ?? throw new LogicException(sprintf('Acción de auditoría desconocida: %s', $action));
        if ($entityType !== $expected) {
            throw new LogicException(sprintf('La acción %s se registra sobre «%s», no sobre «%s».', $action, $expected, (string) $entityType));
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO audit_logs (user_id, actor_type, action, entity_type, entity_id, old_values, new_values, ip, user_agent, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        );

        $statement->execute([
            $actorId,
            $actorType->value,
            $action,
            $entityType,
            $entityId,
            $oldValues !== null ? json_encode($oldValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            $newValues !== null ? json_encode($newValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            $client->ip,
            $client->userAgent,
            $this->clock->now()->format('Y-m-d H:i:s'),
        ]);
    }
}
