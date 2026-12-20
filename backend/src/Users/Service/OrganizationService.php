<?php

declare(strict_types=1);

namespace Leviair\Users\Service;

use Leviair\Audit\AuditLogger;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Users\Repository\DepartmentRepository;
use Leviair\Users\Repository\SupportGroupRepository;

/**
 * Catálogos de la organización: departamentos y grupos de soporte.
 * No se pueden borrar mientras tengan usuarios asignados.
 */
final readonly class OrganizationService
{
    public function __construct(
        private DepartmentRepository $departments,
        private SupportGroupRepository $groups,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    /**
     * @return array{id: int, name: string, userCount: int}
     */
    public function createDepartment(AuthenticatedUser $actor, Input $input, ClientContext $client): array
    {
        $name = $this->departmentName($input, null);

        $id = $this->transactions->run(function () use ($actor, $client, $name): int {
            $id = $this->departments->insert($name, $this->now());
            $this->audit->record($actor->id, 'department.created', 'department', $id, $client, null, ['name' => $name]);

            return $id;
        });

        return $this->department($id);
    }

    /**
     * @return array{id: int, name: string, userCount: int}
     */
    public function updateDepartment(AuthenticatedUser $actor, int $id, Input $input, ClientContext $client): array
    {
        $current = $this->department($id);
        $name = $this->departmentName($input, $id);

        $this->transactions->run(function () use ($actor, $client, $id, $name, $current): void {
            $this->departments->rename($id, $name, $this->now());
            $this->audit->record($actor->id, 'department.updated', 'department', $id, $client, ['name' => $current['name']], ['name' => $name]);
        });

        return $this->department($id);
    }

    public function deleteDepartment(AuthenticatedUser $actor, int $id, ClientContext $client): void
    {
        $current = $this->department($id);
        if ($current['userCount'] > 0) {
            throw ApiException::conflict('department_in_use', 'No se puede eliminar un departamento con usuarios asignados.');
        }

        $this->transactions->run(function () use ($actor, $client, $id, $current): void {
            $this->departments->delete($id);
            $this->audit->record($actor->id, 'department.deleted', 'department', $id, $client, ['name' => $current['name']]);
        });
    }

    /**
     * @return array{id: int, name: string, description: string|null, memberCount: int}
     */
    public function createGroup(AuthenticatedUser $actor, Input $input, ClientContext $client): array
    {
        [$name, $description] = $this->groupFields($input, null);

        $id = $this->transactions->run(function () use ($actor, $client, $name, $description): int {
            $id = $this->groups->insert($name, $description, $this->now());
            $this->audit->record($actor->id, 'group.created', 'support_group', $id, $client, null, ['name' => $name, 'description' => $description]);

            return $id;
        });

        return $this->group($id);
    }

    /**
     * @return array{id: int, name: string, description: string|null, memberCount: int}
     */
    public function updateGroup(AuthenticatedUser $actor, int $id, Input $input, ClientContext $client): array
    {
        $current = $this->group($id);
        [$name, $description] = $this->groupFields($input, $id);

        $this->transactions->run(function () use ($actor, $client, $id, $name, $description, $current): void {
            $this->groups->update($id, $name, $description, $this->now());
            $this->audit->record(
                $actor->id,
                'group.updated',
                'support_group',
                $id,
                $client,
                ['name' => $current['name'], 'description' => $current['description']],
                ['name' => $name, 'description' => $description],
            );
        });

        return $this->group($id);
    }

    public function deleteGroup(AuthenticatedUser $actor, int $id, ClientContext $client): void
    {
        $current = $this->group($id);
        if ($current['memberCount'] > 0) {
            throw ApiException::conflict('group_in_use', 'No se puede eliminar un grupo con miembros. Quita antes a sus técnicos.');
        }
        if ($this->groups->hasTickets($id)) {
            throw ApiException::conflict('group_in_use', 'No se puede eliminar un grupo con tickets. Reasígnalos antes a otro grupo.');
        }

        $this->transactions->run(function () use ($actor, $client, $id, $current): void {
            $this->groups->delete($id);
            $this->audit->record($actor->id, 'group.deleted', 'support_group', $id, $client, ['name' => $current['name']]);
        });
    }

    /**
     * @return array{id: int, name: string, userCount: int}
     */
    private function department(int $id): array
    {
        return $this->departments->find($id) ?? throw ApiException::notFound('Departamento no encontrado.');
    }

    /**
     * @return array{id: int, name: string, description: string|null, memberCount: int}
     */
    private function group(int $id): array
    {
        return $this->groups->find($id) ?? throw ApiException::notFound('Grupo no encontrado.');
    }

    private function departmentName(Input $input, ?int $exceptId): string
    {
        $name = $input->string('name', 120);
        if ($name !== null && $this->departments->nameExists($name, $exceptId)) {
            $input->addError('name', 'Ya existe un departamento con este nombre.');
        }
        $input->validate();
        assert($name !== null);

        return $name;
    }

    /**
     * @return array{string, string|null}
     */
    private function groupFields(Input $input, ?int $exceptId): array
    {
        $name = $input->string('name', 120);
        $description = $input->string('description', 255, required: false);
        if ($name !== null && $this->groups->nameExists($name, $exceptId)) {
            $input->addError('name', 'Ya existe un grupo con este nombre.');
        }
        $input->validate();
        assert($name !== null);

        return [$name, $description];
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
