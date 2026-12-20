<?php

declare(strict_types=1);

namespace Leviair\Users\Controller;

use Leviair\Auth\Domain\Role;
use Leviair\Auth\Middleware\CurrentUser;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\JsonResponder;
use Leviair\Shared\Http\Pagination;
use Leviair\Users\Service\UserService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class UserController
{
    public function __construct(private UserService $users) {}

    /** GET /users?search=&role=&active=&departmentId=&page=&perPage= */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $query = $request->getQueryParams();
        $pagination = Pagination::fromRequest($request);

        $search = is_string($query['search'] ?? null) ? trim($query['search']) : '';
        $role = is_string($query['role'] ?? null) && in_array($query['role'], Role::codes(), true) ? $query['role'] : null;
        $active = match ($query['active'] ?? null) {
            'true', '1' => true,
            'false', '0' => false,
            default => null,
        };
        $departmentId = filter_var($query['departmentId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        $result = $this->users->search([
            'search' => $search !== '' ? mb_substr($search, 0, 100) : null,
            'role' => $role,
            'active' => $active,
            'departmentId' => $departmentId === false ? null : $departmentId,
        ], $pagination);

        return JsonResponder::send($response, ['data' => $result['items'], 'meta' => $pagination->meta($result['total'])]);
    }

    /**
     * GET /users/{id}
     *
     * @param array{id: string} $args
     */
    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->users->get((int) $args['id'])]);
    }

    /** POST /users */
    public function store(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $user = $this->users->create(CurrentUser::from($request), Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $user], 201);
    }

    /**
     * PATCH /users/{id}
     *
     * @param array{id: string} $args
     */
    public function update(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $user = $this->users->update(CurrentUser::from($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $user]);
    }

    /**
     * PUT /users/{id}/password
     *
     * @param array{id: string} $args
     */
    public function setPassword(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->users->setPassword(CurrentUser::from($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return $response->withStatus(204);
    }

    /**
     * POST /users/{id}/sessions/revoke
     *
     * @param array{id: string} $args
     */
    public function revokeSessions(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->users->revokeSessions(CurrentUser::from($request), (int) $args['id'], ClientContext::fromRequest($request));

        return $response->withStatus(204);
    }
}
