<?php

declare(strict_types=1);

namespace Leviair\Users\Service;

use Leviair\Audit\AuditLogger;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Auth\Domain\PasswordPolicy;
use Leviair\Auth\Domain\Role;
use Leviair\Auth\Service\PasswordHasher;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\Pagination;
use Leviair\Users\Repository\DepartmentRepository;
use Leviair\Users\Repository\RoleRepository;
use Leviair\Users\Repository\SupportGroupRepository;
use Leviair\Users\Repository\UserRepository;

/**
 * Gestión de usuarios por parte de administradores.
 *
 * Reglas:
 * - El correo es único.
 * - Solo el personal de soporte (no el rol Usuario) puede pertenecer a grupos.
 * - Un administrador no puede desactivarse, cambiarse el rol, fijarse la contraseña
 *   ni revocar sus sesiones desde aquí (para eso está «Mi cuenta»).
 * - Siempre debe quedar al menos un administrador activo.
 * - Cambiar el rol, desactivar, fijar la contraseña o revocar sesiones incrementa
 *   session_version: las sesiones abiertas del usuario dejan de valer al instante.
 */
final readonly class UserService
{
    public function __construct(
        private UserRepository $users,
        private RoleRepository $roles,
        private DepartmentRepository $departments,
        private SupportGroupRepository $groups,
        private PasswordHasher $hasher,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    /**
     * @param array{search?: string|null, role?: string|null, active?: bool|null, departmentId?: int|null} $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(array $filters, Pagination $pagination): array
    {
        return $this->users->search($filters, $pagination);
    }

    /**
     * @return array<string, mixed>
     */
    public function get(int $id): array
    {
        return $this->users->findView($id) ?? throw ApiException::notFound('Usuario no encontrado.');
    }

    /**
     * @return array<string, mixed> el usuario creado
     */
    public function create(?AuthenticatedUser $actor, Input $input, ClientContext $client): array
    {
        $name = $input->string('name', 120);
        $email = $input->email('email');
        $roleCode = $input->oneOf('role', Role::codes());
        $password = $input->rawString('password');
        $departmentId = $input->int('departmentId', required: false);
        $phone = $input->string('phone', 30, required: false);
        $isActive = $input->bool('isActive', required: false) ?? true;
        $groupIds = $input->intList('groupIds', required: false) ?? [];

        if ($password !== null && ($violation = PasswordPolicy::violation($password, $email)) !== null) {
            $input->addError('password', $violation);
        }
        if ($email !== null && $this->users->emailExists($email)) {
            $input->addError('email', 'Ya existe un usuario con este correo.');
        }
        $role = $roleCode !== null ? Role::from($roleCode) : null;
        $this->validateRelations($input, $departmentId, $groupIds, $role);
        $input->validate();
        assert($name !== null && $email !== null && $role !== null && $password !== null);

        $userId = $this->transactions->run(function () use ($actor, $client, $name, $email, $role, $password, $departmentId, $phone, $isActive, $groupIds): int {
            $id = $this->users->insert([
                'name' => $name,
                'email' => $email,
                'password_hash' => $this->hasher->hash($password),
                'role_id' => $this->roles->idOf($role),
                'department_id' => $departmentId,
                'phone' => $phone,
                'is_active' => $isActive,
                'now' => $this->now(),
            ]);
            $this->users->replaceGroups($id, $groupIds);

            $values = [
                'name' => $name,
                'email' => $email,
                'role' => $role->value,
                'departmentId' => $departmentId,
                'isActive' => $isActive,
                'groupIds' => $groupIds,
            ];
            // Sin actor: alta desde la consola (primer administrador).
            if ($actor === null) {
                $this->audit->system('user.created', 'user', $id, null, $values, $client);
            } else {
                $this->audit->record($actor->id, 'user.created', 'user', $id, $client, null, $values);
            }

            return $id;
        });

        return $this->get($userId);
    }

    /**
     * Actualización parcial: solo se modifican los campos presentes.
     *
     * @return array<string, mixed> el usuario actualizado
     */
    public function update(AuthenticatedUser $actor, int $id, Input $input, ClientContext $client): array
    {
        $current = $this->get($id);
        /** @var array{code: string} $currentRole */
        $currentRole = $current['role'];
        $isSelf = $actor->id === $id;

        $name = $input->string('name', 120, required: false);
        $email = $input->email('email', required: false);
        $roleCode = $input->oneOf('role', Role::codes(), required: false);
        $departmentId = $input->int('departmentId', required: false);
        $phone = $input->string('phone', 30, required: false);
        $isActive = $input->bool('isActive', required: false);
        $groupIds = $input->intList('groupIds', required: false);

        if ($email !== null && $this->users->emailExists($email, $id)) {
            $input->addError('email', 'Ya existe un usuario con este correo.');
        }

        $newRole = $roleCode !== null ? Role::from($roleCode) : Role::from($currentRole['code']);
        $roleChanged = $newRole->value !== $currentRole['code'];
        $deactivating = $isActive === false && $current['isActive'] === true;

        if ($isSelf && $roleChanged) {
            $input->addError('role', 'No puedes cambiar tu propio rol.');
        }
        if ($isSelf && $deactivating) {
            $input->addError('isActive', 'No puedes desactivar tu propia cuenta.');
        }

        // Si pasa a rol Usuario, deja los grupos salvo que se indiquen (y entonces se validan).
        if ($groupIds === null && !$newRole->canJoinSupportGroups() && $current['groups'] !== []) {
            $groupIds = [];
        }

        $this->validateRelations($input, $departmentId, $groupIds ?? [], $newRole);
        $input->validate();

        $removingAdmin = $currentRole['code'] === Role::Admin->value && $current['isActive'] === true && ($roleChanged || $deactivating);
        $emailChanged = $email !== null && $email !== $current['email'];

        $fields = array_filter([
            'name' => $name,
            'email' => $email,
            'phone' => $input->has('phone') ? ($phone ?? '') : null,
            'role_id' => $roleChanged ? $this->roles->idOf($newRole) : null,
            'department_id' => $departmentId,
            'is_active' => $isActive,
        ], static fn(mixed $value): bool => $value !== null);

        // Valores que se pueden vaciar explícitamente con null.
        if ($input->has('departmentId') && $departmentId === null && !$input->hasErrors()) {
            $fields['department_id'] = null;
        }
        if (($fields['phone'] ?? null) === '') {
            $fields['phone'] = null;
        }

        $this->transactions->run(function () use ($actor, $client, $id, $fields, $groupIds, $roleChanged, $deactivating, $removingAdmin, $emailChanged, $current): void {
            // Dentro de la transacción y con bloqueo: sin carreras entre dos administradores.
            if ($removingAdmin && $this->users->lockActiveWithRole(Role::Admin) <= 1) {
                throw ApiException::conflict('last_admin', 'Debe quedar al menos un administrador activo.');
            }

            if ($fields !== []) {
                $this->users->update($id, $fields + ['updated_at' => $this->now()]);
            }
            if ($groupIds !== null) {
                $this->users->replaceGroups($id, $groupIds);
            }
            if ($roleChanged || $deactivating) {
                $this->users->bumpSessionVersion($id);
            }
            // Un enlace de recuperación enviado al correo anterior, o antes de
            // desactivar la cuenta, no debe seguir sirviendo.
            if ($emailChanged || $deactivating) {
                $this->users->invalidatePasswordResets($id, $this->now());
            }

            $after = $this->get($id);
            $this->audit->record($actor->id, 'user.updated', 'user', $id, $client, self::auditView($current), self::auditView($after));
        });

        return $this->get($id);
    }

    public function setPassword(AuthenticatedUser $actor, int $id, Input $input, ClientContext $client): void
    {
        $user = $this->get($id);

        if ($actor->id === $id) {
            throw ApiException::conflict('self_action_not_allowed', 'Para cambiar tu propia contraseña usa «Mi cuenta».');
        }

        $password = $input->rawString('password');
        if ($password !== null && ($violation = PasswordPolicy::violation($password, (string) $user['email'])) !== null) {
            $input->addError('password', $violation);
        }
        $input->validate();
        assert($password !== null);

        $this->transactions->run(function () use ($actor, $id, $password, $client): void {
            $this->users->updatePassword($id, $this->hasher->hash($password), $this->now());
            $this->audit->record($actor->id, 'user.password_set', 'user', $id, $client);
        });
    }

    public function revokeSessions(AuthenticatedUser $actor, int $id, ClientContext $client): void
    {
        $this->get($id);

        if ($actor->id === $id) {
            throw ApiException::conflict('self_action_not_allowed', 'Para cerrar tus propias sesiones usa «Cerrar sesión».');
        }

        $this->transactions->run(function () use ($actor, $id, $client): void {
            $this->users->bumpSessionVersion($id);
            $this->audit->record($actor->id, 'user.sessions_revoked', 'user', $id, $client);
        });
    }

    /**
     * @param list<int> $groupIds
     */
    private function validateRelations(Input $input, ?int $departmentId, array $groupIds, ?Role $role): void
    {
        if ($departmentId !== null && !$this->departments->exists($departmentId)) {
            $input->addError('departmentId', 'El departamento no existe.');
        }

        if ($groupIds === []) {
            return;
        }

        if ($role !== null && !$role->canJoinSupportGroups()) {
            $input->addError('groupIds', 'Los usuarios con rol Usuario no pueden pertenecer a grupos de soporte.');
        } elseif (!$this->groups->allExist($groupIds)) {
            $input->addError('groupIds', 'Alguno de los grupos no existe.');
        }
    }

    /**
     * @param array<string, mixed> $view
     *
     * @return array<string, mixed>
     */
    private static function auditView(array $view): array
    {
        /** @var array{code: string} $role */
        $role = $view['role'];
        /** @var array{id: int}|null $department */
        $department = $view['department'];
        /** @var list<array{id: int}> $groups */
        $groups = $view['groups'];

        return [
            'name' => $view['name'],
            'email' => $view['email'],
            'phone' => $view['phone'],
            'role' => $role['code'],
            'departmentId' => $department['id'] ?? null,
            'isActive' => $view['isActive'],
            'groupIds' => array_column($groups, 'id'),
        ];
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
