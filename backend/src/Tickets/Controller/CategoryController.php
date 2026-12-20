<?php

declare(strict_types=1);

namespace Leviair\Tickets\Controller;

use Leviair\Auth\Middleware\CurrentUser;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\JsonResponder;
use Leviair\Tickets\Repository\CategoryRepository;
use Leviair\Tickets\Service\CategoryService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Administración de las categorías de tickets.
 */
final readonly class CategoryController
{
    public function __construct(
        private CategoryService $service,
        private CategoryRepository $categories,
    ) {}

    /** GET /ticket-categories */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->categories->all()]);
    }

    /** POST /ticket-categories */
    public function store(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $category = $this->service->create(CurrentUser::from($request), Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $category], 201);
    }

    /**
     * PATCH /ticket-categories/{id}
     *
     * @param array{id: string} $args
     */
    public function update(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $category = $this->service->update(CurrentUser::from($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $category]);
    }

    /**
     * DELETE /ticket-categories/{id}
     *
     * @param array{id: string} $args
     */
    public function delete(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->service->delete(CurrentUser::from($request), (int) $args['id'], ClientContext::fromRequest($request));

        return $response->withStatus(204);
    }
}
