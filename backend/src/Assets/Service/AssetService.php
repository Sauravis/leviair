<?php

declare(strict_types=1);

namespace Leviair\Assets\Service;

use Leviair\Assets\Domain\Asset;
use Leviair\Assets\Domain\AssetStatus;
use Leviair\Assets\Domain\AssetType;
use Leviair\Assets\Domain\Catalog;
use Leviair\Assets\Repository\AssetRepository;
use Leviair\Assets\Repository\CatalogRepository;
use Leviair\Audit\AuditLogger;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Auth\Domain\Permission;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\Pagination;
use Leviair\Tickets\Domain\TicketActor;
use Leviair\Tickets\Repository\TicketPeopleRepository;
use Leviair\Tickets\Repository\TicketRepository;
use PDOException;

/**
 * Casos de uso del inventario: alta, consulta, edición, asignación, devolución y estados.
 *
 * Cada modificación se hace en una transacción que bloquea la fila del activo, y
 * las reglas (AssetStatus) se evalúan sobre el estado bloqueado: dos asignaciones
 * simultáneas del mismo equipo se aplican una detrás de otra y la segunda ve la
 * primera. Cada cambio deja una entrada en asset_history (línea de tiempo) y en
 * audit_logs; las entregas y devoluciones, además, en asset_assignments.
 *
 * @phpstan-import-type AssetFilters from AssetRepository
 * @phpstan-import-type AssetFields from AssetRepository
 */
final readonly class AssetService
{
    public const int CODE_MAX = 40;
    public const int TEXT_MAX = 2000;
    public const int NOTE_MAX = 500;
    public const float COST_MAX = 99999999.99;

    private const string CODE_PATTERN = '/^[A-Z0-9][A-Z0-9._\/-]*$/';

    /** Datos de compra que solo ve quien gestiona el inventario (ficha y línea de tiempo). */
    private const array PURCHASE_FIELDS = ['cost', 'supplier'];

    /** Campos editables: nombre en la API => columna. */
    private const array FIELDS = [
        'code' => 'code',
        'serialNumber' => 'serial_number',
        'type' => 'type',
        'categoryId' => 'category_id',
        'manufacturer' => 'manufacturer',
        'model' => 'model',
        'description' => 'description',
        'locationId' => 'location_id',
        'purchaseDate' => 'purchase_date',
        'supplier' => 'supplier',
        'cost' => 'cost',
        'warrantyEnd' => 'warranty_end',
        'notes' => 'notes',
    ];

    public function __construct(
        private AssetRepository $assets,
        private CatalogRepository $catalogs,
        private TicketRepository $tickets,
        private TicketPeopleRepository $people,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    /**
     * @param AssetFilters $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(array $filters, Pagination $pagination): array
    {
        return $this->assets->search($filters, $pagination);
    }

    /**
     * Ficha completa: datos, asignaciones, línea de tiempo, tickets que el actor
     * puede ver y acciones que tiene permitidas.
     *
     * @return array<string, mixed>
     */
    public function get(AuthenticatedUser $actor, int $id): array
    {
        $asset = $this->assets->find($id) ?? throw self::notFound();
        $detail = $this->assets->detail($id) ?? throw self::notFound();
        $manage = $actor->can(Permission::ASSETS_MANAGE);
        $history = $this->assets->history($id);
        if (!$manage) {
            // El coste y el proveedor son datos de gestión: ni en la ficha ni en el historial.
            foreach (self::PURCHASE_FIELDS as $field) {
                unset($detail[$field]);
            }
            $history = array_map(
                static fn(array $entry): array => in_array($entry['field'], self::PURCHASE_FIELDS, true) ? ['oldValue' => null, 'newValue' => null] + $entry : $entry,
                $history,
            );
        }

        return $detail + [
            'assignments' => $this->assets->assignments($id),
            'history' => $history,
            'tickets' => $this->tickets->forAsset(new TicketActor($actor, $this->people->groupIdsOf($actor->id)), $id),
            'allowed' => [
                'edit' => $manage && !$asset->isRetired(),
                'assign' => $manage && $asset->status->isAssignable(),
                'return' => $manage && $asset->assigneeId !== null,
                'statuses' => array_values(array_map(
                    static fn(AssetStatus $status): string => $status->value,
                    array_filter($asset->status->targets($asset->assigneeId !== null), static fn(AssetStatus $target): bool => self::mayRequest($actor, $target)),
                )),
            ],
        ];
    }

    /**
     * Equipos asignados al propio usuario (cualquier sesión), sin datos internos.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(AuthenticatedUser $actor): array
    {
        return $this->assets->assignedTo($actor->id);
    }

    /**
     * Datos para los formularios y filtros del inventario.
     *
     * @return array<string, mixed>
     */
    public function catalog(): array
    {
        $reference = static fn(array $item): array => ['id' => $item['id'], 'name' => $item['name']];

        return [
            'types' => AssetType::codes(),
            'statuses' => AssetStatus::codes(),
            'categories' => array_map($reference, $this->catalogs->all(Catalog::Categories, activeOnly: true)),
            'locations' => array_map($reference, $this->catalogs->all(Catalog::Locations, activeOnly: true)),
        ];
    }

    /**
     * Personas a las que se puede entregar un equipo: usuarios activos de cualquier rol.
     *
     * @return list<array{id: int, name: string, email: string}>
     */
    public function assignableUsers(string $search): array
    {
        return $this->people->requesters($search);
    }

    /**
     * @return array<string, mixed> la ficha del activo creado
     */
    public function create(AuthenticatedUser $actor, Input $input, ClientContext $client): array
    {
        $fields = $this->fields($input, null);
        assert(self::isComplete($fields));

        $id = $this->guardDuplicates($input, fn(): int => $this->transactions->run(function () use ($actor, $client, $fields): int {
            $at = $this->now();
            $id = $this->assets->insert($fields, $actor->id, $at);
            $this->assets->addHistory($id, $actor->id, 'created', null, AssetStatus::Available->value, $at);
            $this->audit->record($actor->id, 'asset.created', 'asset', $id, $client, null, self::auditFields($fields));

            return $id;
        }));

        return $this->get($actor, $id);
    }

    /**
     * Edición parcial de los datos del activo. El estado y el responsable cambian solo
     * con sus acciones (asignar, devolver, cambiar de estado), que dejan su rastro.
     *
     * @return array<string, mixed> la ficha actualizada
     */
    public function update(AuthenticatedUser $actor, int $id, Input $input, ClientContext $client): array
    {
        $this->guardDuplicates($input, fn() => $this->transactions->run(function () use ($actor, $id, $input, $client): void {
            $asset = $this->assets->lock($id) ?? throw self::notFound();
            self::assertNotRetired($asset);

            foreach (['status' => 'Usa las acciones de reparación y retirada para cambiar el estado.', 'assigneeId' => 'Usa las acciones de asignar y devolver.'] as $field => $message) {
                if ($input->has($field)) {
                    $input->addError($field, $message);
                }
            }
            $fields = $this->fields($input, $asset);

            $current = self::currentFields($asset);
            $changes = [];
            foreach ($fields as $column => $value) {
                if ($value !== $current[$column]) {
                    $changes[$column] = [$current[$column], $value];
                }
            }
            if ($changes === []) {
                return;
            }

            $at = $this->now();
            $this->assets->update($id, array_map(static fn(array $change): ?string => self::scalar($change[1]), $changes) + ['updated_at' => $at]);

            foreach ($changes as $column => [$old, $new]) {
                [$field, $oldValue, $newValue] = $this->historyEntry($column, $old, $new);
                $this->assets->addHistory($id, $actor->id, $field, $oldValue, $newValue, $at);
            }
            $this->audit->record(
                $actor->id,
                'asset.updated',
                'asset',
                $id,
                $client,
                self::auditFields(array_map(static fn(array $change): mixed => $change[0], $changes)),
                self::auditFields(array_map(static fn(array $change): mixed => $change[1], $changes)),
            );
        }));

        return $this->get($actor, $id);
    }

    /**
     * Entrega el activo a una persona. Si ya tenía responsable, es un cambio de
     * responsable: la asignación anterior se cierra y se abre otra, a la vez.
     *
     * @return array<string, mixed> la ficha actualizada
     */
    public function assign(AuthenticatedUser $actor, int $id, Input $input, ClientContext $client): array
    {
        $this->transactions->run(function () use ($actor, $id, $input, $client): void {
            $asset = $this->assets->lock($id) ?? throw self::notFound();
            self::assertNotRetired($asset);

            $userId = $input->int('userId');
            $notes = $input->string('notes', self::NOTE_MAX, required: false);
            $locationId = $this->location($input, $asset);
            if ($userId !== null && !$this->people->isActiveUser($userId)) {
                $input->addError('userId', 'La persona no existe o está desactivada.');
            }
            $input->validate();
            assert($userId !== null);

            if (!$asset->status->isAssignable()) {
                throw ApiException::conflict('asset_not_assignable', 'El activo está en reparación: no se puede entregar hasta que esté reparado.');
            }
            if ($asset->assigneeId === $userId) {
                throw ApiException::conflict('already_assigned', 'El activo ya está asignado a esta persona.');
            }

            $at = $this->now();
            if ($asset->assigneeId !== null) {
                $this->assets->closeAssignment($id, $actor->id, 'Cambio de responsable.', $at);
            }
            $this->assets->openAssignment($id, $userId, $actor->id, $notes, $at);
            $this->assets->update($id, ['status' => AssetStatus::Assigned->value, 'assignee_id' => $userId, 'location_id' => $locationId, 'updated_at' => $at]);

            $this->assets->addHistory($id, $actor->id, 'assignee', $this->people->userName($asset->assigneeId), $this->people->userName($userId), $at);
            $this->recordSideChanges($asset, AssetStatus::Assigned, $locationId, $actor->id, $at);
            $this->audit->record($actor->id, $asset->assigneeId === null ? 'asset.assigned' : 'asset.reassigned', 'asset', $id, $client, [
                'assigneeId' => $asset->assigneeId,
                'status' => $asset->status->value,
                'locationId' => $asset->locationId,
            ], ['assigneeId' => $userId, 'status' => AssetStatus::Assigned->value, 'locationId' => $locationId]);
        });

        return $this->get($actor, $id);
    }

    /**
     * Registra la devolución del activo por su responsable.
     *
     * @return array<string, mixed> la ficha actualizada
     */
    public function returnAsset(AuthenticatedUser $actor, int $id, Input $input, ClientContext $client): array
    {
        $this->transactions->run(function () use ($actor, $id, $input, $client): void {
            $asset = $this->assets->lock($id) ?? throw self::notFound();

            $notes = $input->string('notes', self::NOTE_MAX, required: false);
            $locationId = $this->location($input, $asset);
            $input->validate();

            if ($asset->assigneeId === null) {
                throw ApiException::conflict('asset_not_assigned', 'El activo no está asignado a nadie.');
            }

            $status = $asset->status->afterReturn();
            $at = $this->now();
            $this->assets->closeAssignment($id, $actor->id, $notes, $at);
            $this->assets->update($id, ['status' => $status->value, 'assignee_id' => null, 'location_id' => $locationId, 'updated_at' => $at]);

            $this->assets->addHistory($id, $actor->id, 'assignee', $this->people->userName($asset->assigneeId), null, $at);
            $this->recordSideChanges($asset, $status, $locationId, $actor->id, $at);
            $this->audit->record($actor->id, 'asset.returned', 'asset', $id, $client, [
                'assigneeId' => $asset->assigneeId,
                'status' => $asset->status->value,
                'locationId' => $asset->locationId,
            ], ['assigneeId' => null, 'status' => $status->value, 'locationId' => $locationId]);
        });

        return $this->get($actor, $id);
    }

    /**
     * Cambio de estado explícito: enviar a reparación, darlo por reparado o retirarlo.
     *
     * @return array<string, mixed> la ficha actualizada
     */
    public function changeStatus(AuthenticatedUser $actor, int $id, Input $input, ClientContext $client): array
    {
        $this->transactions->run(function () use ($actor, $id, $input, $client): void {
            $asset = $this->assets->lock($id) ?? throw self::notFound();

            $code = $input->oneOf('status', [AssetStatus::InRepair->value, AssetStatus::Available->value, AssetStatus::Retired->value]);
            $input->validate();
            assert($code !== null);

            $requested = AssetStatus::from($code);
            if (!self::mayRequest($actor, $requested)) {
                throw ApiException::forbidden($requested === AssetStatus::Retired
                    ? 'Solo quien gestiona el inventario puede retirar activos.'
                    : 'No tienes permiso para registrar reparaciones.');
            }
            self::assertNotRetired($asset);

            $target = $asset->status->after($requested, $asset->assigneeId !== null)
                ?? throw ApiException::conflict('invalid_transition', self::transitionError($asset, $requested));

            $at = $this->now();
            $this->assets->update($id, [
                'status' => $target->value,
                'retired_at' => $target === AssetStatus::Retired ? $at : null,
                'updated_at' => $at,
            ]);
            $this->assets->addHistory($id, $actor->id, 'status', $asset->status->value, $target->value, $at);
            $this->audit->record($actor->id, 'asset.status_changed', 'asset', $id, $client, ['status' => $asset->status->value], ['status' => $target->value]);
        });

        return $this->get($actor, $id);
    }

    /** Reparar exige assets.repair (o gestionar el inventario); retirar, gestionar el inventario. */
    private static function mayRequest(AuthenticatedUser $actor, AssetStatus $target): bool
    {
        return $actor->can(Permission::ASSETS_MANAGE) || ($target !== AssetStatus::Retired && $actor->can(Permission::ASSETS_REPAIR));
    }

    /**
     * Valida los campos presentes (todos en el alta) y devuelve los valores finales
     * por columna. En la edición, los ausentes conservan su valor.
     *
     * @return array<string, string|int|null>
     */
    private function fields(Input $input, ?Asset $current): array
    {
        $creating = $current === null;
        $present = static fn(string $field): bool => $creating || $input->has($field);
        $values = [];

        if ($present('code')) {
            $code = $input->string('code', self::CODE_MAX);
            $code = $code !== null ? mb_strtoupper($code) : null;
            if ($code !== null && preg_match(self::CODE_PATTERN, $code) !== 1) {
                $input->addError('code', 'Usa letras, números, guiones, puntos o barras, sin espacios.');
            } elseif ($code !== null && $this->assets->codeExists($code, $current?->id)) {
                $input->addError('code', 'Ya existe un activo con este código de inventario.');
            }
            $values['code'] = $code;
        }
        if ($present('serialNumber')) {
            $serial = $input->string('serialNumber', 100, required: false);
            if ($serial !== null && $this->assets->serialExists($serial, $current?->id)) {
                $input->addError('serialNumber', 'Ya existe un activo con este número de serie.');
            }
            $values['serial_number'] = $serial;
        }
        if ($present('type')) {
            $values['type'] = $input->oneOf('type', AssetType::codes());
        }
        if ($present('categoryId')) {
            $categoryId = $input->int('categoryId');
            if ($categoryId !== null && $categoryId !== $current?->categoryId && ($this->catalogs->find(Catalog::Categories, $categoryId)['isActive'] ?? false) !== true) {
                $input->addError('categoryId', 'Elige una categoría válida.');
            }
            $values['category_id'] = $categoryId;
        }
        if ($present('manufacturer')) {
            $values['manufacturer'] = $input->string('manufacturer', 100);
        }
        if ($present('model')) {
            $values['model'] = $input->string('model', 120);
        }
        if ($present('description')) {
            $values['description'] = $input->string('description', self::TEXT_MAX, required: false);
        }
        if ($present('locationId')) {
            $values['location_id'] = $this->location($input, $current);
        }
        if ($present('purchaseDate')) {
            $values['purchase_date'] = $input->date('purchaseDate', required: false);
        }
        if ($present('supplier')) {
            $values['supplier'] = $input->string('supplier', 120, required: false);
        }
        if ($present('cost')) {
            $values['cost'] = $input->amount('cost', self::COST_MAX, required: false);
        }
        if ($present('warrantyEnd')) {
            $values['warranty_end'] = $input->date('warrantyEnd', required: false);
        }
        if ($present('notes')) {
            $values['notes'] = $input->string('notes', self::TEXT_MAX, required: false);
        }

        // Fechas coherentes, también combinando las nuevas con las que ya tenía.
        $purchase = array_key_exists('purchase_date', $values) ? $values['purchase_date'] : $current?->purchaseDate;
        $warranty = array_key_exists('warranty_end', $values) ? $values['warranty_end'] : $current?->warrantyEnd;
        if (is_string($purchase) && $purchase > $this->clock->now()->format('Y-m-d') && array_key_exists('purchase_date', $values)) {
            $input->addError('purchaseDate', 'La fecha de adquisición no puede ser futura.');
        }
        if (is_string($purchase) && is_string($warranty) && $warranty < $purchase) {
            $input->addError('warrantyEnd', 'El fin de la garantía no puede ser anterior a la adquisición.');
        }

        // Obligatorios presentes pero vacíos en una edición.
        foreach (['code' => 'code', 'type' => 'type', 'categoryId' => 'category_id', 'manufacturer' => 'manufacturer', 'model' => 'model'] as $field => $column) {
            if (array_key_exists($column, $values) && $values[$column] === null) {
                $input->addError($field, 'Este campo es obligatorio.');
            }
        }

        $input->validate();

        return $values;
    }

    /**
     * Ubicación indicada (debe existir y estar activa, salvo que no cambie) o la actual si no se indica.
     */
    private function location(Input $input, ?Asset $current): ?int
    {
        if (!$input->has('locationId')) {
            return $current?->locationId;
        }

        $locationId = $input->int('locationId', required: false);
        if ($locationId !== null && $locationId !== $current?->locationId && ($this->catalogs->find(Catalog::Locations, $locationId)['isActive'] ?? false) !== true) {
            $input->addError('locationId', 'Elige una ubicación válida.');
        }

        return $locationId;
    }

    /**
     * Estado y ubicación que cambian junto con una entrega o devolución.
     */
    private function recordSideChanges(Asset $asset, AssetStatus $status, ?int $locationId, int $actorId, string $at): void
    {
        if ($status !== $asset->status) {
            $this->assets->addHistory($asset->id, $actorId, 'status', $asset->status->value, $status->value, $at);
        }
        if ($locationId !== $asset->locationId) {
            $this->assets->addHistory($asset->id, $actorId, 'location', $this->locationName($asset->locationId), $this->locationName($locationId), $at);
        }
    }

    /**
     * Entrada de la línea de tiempo para un campo cambiado: nombres legibles para
     * las referencias y sin el texto largo (descripción y observaciones).
     *
     * @return array{string, string|null, string|null}
     */
    private function historyEntry(string $column, mixed $old, mixed $new): array
    {
        $field = (string) array_search($column, self::FIELDS, true);

        return match ($column) {
            'category_id' => ['category', $this->categoryName($old), $this->categoryName($new)],
            'location_id' => ['location', $this->locationName($old), $this->locationName($new)],
            'description', 'notes' => [$field, null, null],
            default => [$field, self::scalar($old), self::scalar($new)],
        };
    }

    /**
     * Valores actuales por columna, en el mismo formato que devuelve fields().
     *
     * @return array<string, string|int|null>
     */
    private static function currentFields(Asset $asset): array
    {
        return [
            'code' => $asset->code,
            'serial_number' => $asset->serialNumber,
            'type' => $asset->type->value,
            'category_id' => $asset->categoryId,
            'manufacturer' => $asset->manufacturer,
            'model' => $asset->model,
            'description' => $asset->description,
            'location_id' => $asset->locationId,
            'purchase_date' => $asset->purchaseDate,
            'supplier' => $asset->supplier,
            'cost' => $asset->cost,
            'warranty_end' => $asset->warrantyEnd,
            'notes' => $asset->notes,
        ];
    }

    /**
     * @param array<string, string|int|null> $fields
     *
     * @phpstan-assert-if-true AssetFields $fields
     */
    private static function isComplete(array $fields): bool
    {
        return array_diff(array_values(self::FIELDS), array_keys($fields)) === [];
    }

    /**
     * Valores para la auditoría, con los nombres de la API y sin textos largos.
     *
     * @param array<string, mixed> $fields columna => valor
     *
     * @return array<string, mixed>
     */
    private static function auditFields(array $fields): array
    {
        $audit = [];
        foreach ($fields as $column => $value) {
            $field = (string) array_search($column, self::FIELDS, true);
            $audit[$field] = in_array($column, ['description', 'notes'], true) ? ($value === null ? null : '(texto)') : $value;
        }

        return $audit;
    }

    /**
     * El índice único es la garantía final ante dos altas simultáneas con el mismo
     * código o número de serie: el error de la base de datos se devuelve como 422.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private function guardDuplicates(Input $input, callable $operation): mixed
    {
        try {
            return $operation();
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            $field = str_contains($e->getMessage(), 'serial_number') ? 'serialNumber' : 'code';
            $input->addError($field, $field === 'code' ? 'Ya existe un activo con este código de inventario.' : 'Ya existe un activo con este número de serie.');
            $input->validate();

            throw $e;
        }
    }

    private static function assertNotRetired(Asset $asset): void
    {
        if ($asset->isRetired()) {
            throw ApiException::conflict('asset_retired', 'El activo está retirado y ya no admite cambios.');
        }
    }

    private static function transitionError(Asset $asset, AssetStatus $requested): string
    {
        return match (true) {
            $requested === AssetStatus::Retired && $asset->assigneeId !== null => 'Registra antes la devolución del activo.',
            $requested === AssetStatus::InRepair && $asset->status === AssetStatus::InRepair => 'El activo ya está en reparación.',
            $requested === AssetStatus::Available => 'Solo se puede dar por reparado un activo en reparación.',
            default => 'Este cambio de estado no está permitido.',
        };
    }

    private function categoryName(mixed $id): ?string
    {
        return is_int($id) ? $this->catalogs->find(Catalog::Categories, $id)['name'] ?? null : null;
    }

    private function locationName(mixed $id): ?string
    {
        return is_int($id) ? $this->catalogs->find(Catalog::Locations, $id)['name'] ?? null : null;
    }

    private static function scalar(mixed $value): ?string
    {
        return $value === null ? null : (is_scalar($value) ? (string) $value : null);
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }

    private static function notFound(): ApiException
    {
        return ApiException::notFound('Activo no encontrado.');
    }
}
