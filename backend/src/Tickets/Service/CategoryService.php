<?php

declare(strict_types=1);

namespace Leviair\Tickets\Service;

use Leviair\Audit\AuditLogger;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Tickets\Repository\CategoryRepository;
use Leviair\Tickets\Repository\TicketPeopleRepository;

/**
 * Categorías de tickets (administración). Una categoría con tickets no se borra:
 * se desactiva, y deja de ofrecerse al abrir tickets nuevos.
 *
 * @phpstan-import-type CategoryView from CategoryRepository
 */
final readonly class CategoryService
{
    public function __construct(
        private CategoryRepository $categories,
        private TicketPeopleRepository $people,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    /**
     * @return CategoryView
     */
    public function create(AuthenticatedUser $actor, Input $input, ClientContext $client): array
    {
        $fields = $this->fields($input, null, null);

        $id = $this->transactions->run(function () use ($actor, $client, $fields): int {
            $id = $this->categories->insert($fields['name'], $fields['description'], $fields['defaultGroupId'], $fields['isActive'], $this->now());
            $this->audit->record($actor->id, 'ticket_category.created', 'ticket_category', $id, $client, null, $fields);

            return $id;
        });

        return $this->category($id);
    }

    /**
     * @return CategoryView
     */
    public function update(AuthenticatedUser $actor, int $id, Input $input, ClientContext $client): array
    {
        $current = $this->category($id);
        $fields = $this->fields($input, $id, $current);

        $this->transactions->run(function () use ($actor, $client, $id, $fields, $current): void {
            $this->categories->update($id, $fields['name'], $fields['description'], $fields['defaultGroupId'], $fields['isActive'], $this->now());
            $this->audit->record($actor->id, 'ticket_category.updated', 'ticket_category', $id, $client, self::auditView($current), $fields);
        });

        return $this->category($id);
    }

    public function delete(AuthenticatedUser $actor, int $id, ClientContext $client): void
    {
        $current = $this->category($id);
        if ($current['ticketCount'] > 0) {
            throw ApiException::conflict('category_in_use', 'La categoría tiene tickets y no se puede eliminar. Desactívala para que no se use en tickets nuevos.');
        }

        $this->transactions->run(function () use ($actor, $client, $id, $current): void {
            $this->categories->delete($id);
            $this->audit->record($actor->id, 'ticket_category.deleted', 'ticket_category', $id, $client, self::auditView($current));
        });
    }

    /**
     * Campos completos (alta) o parciales sobre la categoría actual (edición).
     *
     * @param CategoryView|null $current
     *
     * @return array{name: string, description: string|null, defaultGroupId: int|null, isActive: bool}
     */
    private function fields(Input $input, ?int $id, ?array $current): array
    {
        $name = $current === null || $input->has('name') ? $input->string('name', 120) : $current['name'];
        $description = $input->has('description') ? $input->string('description', 255, required: false) : ($current['description'] ?? null);
        $defaultGroupId = $input->has('defaultGroupId') ? $input->int('defaultGroupId', required: false) : ($current['defaultGroup']['id'] ?? null);
        $isActive = $input->bool('isActive', required: false) ?? $current['isActive'] ?? true;

        if ($name !== null && $this->categories->nameExists($name, $id)) {
            $input->addError('name', 'Ya existe una categoría con este nombre.');
        }
        if ($defaultGroupId !== null && !$this->people->groupExists($defaultGroupId)) {
            $input->addError('defaultGroupId', 'El grupo no existe.');
        }
        $input->validate();
        assert($name !== null);

        return ['name' => $name, 'description' => $description, 'defaultGroupId' => $defaultGroupId, 'isActive' => $isActive];
    }

    /**
     * @return CategoryView
     */
    private function category(int $id): array
    {
        return $this->categories->find($id) ?? throw ApiException::notFound('Categoría no encontrada.');
    }

    /**
     * @param CategoryView $category
     *
     * @return array{name: string, description: string|null, defaultGroupId: int|null, isActive: bool}
     */
    private static function auditView(array $category): array
    {
        return [
            'name' => $category['name'],
            'description' => $category['description'],
            'defaultGroupId' => $category['defaultGroup']['id'] ?? null,
            'isActive' => $category['isActive'],
        ];
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
