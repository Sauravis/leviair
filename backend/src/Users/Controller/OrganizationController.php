<?php

declare(strict_types=1);

namespace Leviair\Users\Controller;

use Leviair\Auth\Middleware\CurrentUser;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\JsonResponder;
use Leviair\Users\Repository\DepartmentRepository;
use Leviair\Users\Repository\RoleRepository;
use Leviair\Users\Repository\SupportGroupRepository;
use Leviair\Users\Service\OrganizationService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Roles (solo lectura), departamentos y grupos de soporte.
 */
final readonly class OrganizationController
{
    public function __construct(
        private OrganizationService $organization,
        private RoleRepository $roles,
        private DepartmentRepository $departments,
        private SupportGroupRepository $groups,
    ) {}

    /** GET /roles */
    public function roles(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->roles->allWithPermissions()]);
    }

    /** GET /departments */
    public function departments(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->departments->all()]);
    }

    /** POST /departments */
    public function createDepartment(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $department = $this->organization->createDepartment(CurrentUser::from($request), Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $department], 201);
    }

    /**
     * PATCH /departments/{id}
     *
     * @param array{id: string} $args
     */
    public function updateDepartment(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $department = $this->organization->updateDepartment(CurrentUser::from($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $department]);
    }

    /**
     * DELETE /departments/{id}
     *
     * @param array{id: string} $args
     */
    public function deleteDepartment(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->organization->deleteDepartment(CurrentUser::from($request), (int) $args['id'], ClientContext::fromRequest($request));

        return $response->withStatus(204);
    }

    /** GET /support-groups */
    public function groups(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->groups->all()]);
    }

    /** POST /support-groups */
    public function createGroup(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $group = $this->organization->createGroup(CurrentUser::from($request), Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $group], 201);
    }

    /**
     * PATCH /support-groups/{id}
     *
     * @param array{id: string} $args
     */
    public function updateGroup(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $group = $this->organization->updateGroup(CurrentUser::from($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $group]);
    }

    /**
     * DELETE /support-groups/{id}
     *
     * @param array{id: string} $args
     */
    public function deleteGroup(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->organization->deleteGroup(CurrentUser::from($request), (int) $args['id'], ClientContext::fromRequest($request));

        return $response->withStatus(204);
    }
}
