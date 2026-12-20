<?php

declare(strict_types=1);

namespace Leviair\Assets\Controller;

use Leviair\Assets\Domain\Catalog;
use Leviair\Assets\Repository\CatalogRepository;
use Leviair\Assets\Service\CatalogService;
use Leviair\Auth\Middleware\CurrentUser;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Administración de las categorías de activos (/asset-categories) y de las
 * ubicaciones (/locations). La ruta fija el catálogo con el argumento «catalog».
 */
final readonly class CatalogController
{
    public function __construct(
        private CatalogService $service,
        private CatalogRepository $catalogs,
    ) {}

    /**
     * GET /asset-categories, GET /locations
     *
     * @param array{catalog: string} $args
     */
    public function index(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->catalogs->all(Catalog::from($args['catalog']))]);
    }

    /**
     * POST /asset-categories, POST /locations
     *
     * @param array{catalog: string} $args
     */
    public function store(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $item = $this->service->create(Catalog::from($args['catalog']), CurrentUser::from($request), Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $item], 201);
    }

    /**
     * PATCH /asset-categories/{id}, PATCH /locations/{id}
     *
     * @param array{catalog: string, id: string} $args
     */
    public function update(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $item = $this->service->update(Catalog::from($args['catalog']), CurrentUser::from($request), (int) $args['id'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return JsonResponder::send($response, ['data' => $item]);
    }

    /**
     * DELETE /asset-categories/{id}, DELETE /locations/{id}
     *
     * @param array{catalog: string, id: string} $args
     */
    public function delete(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->service->delete(Catalog::from($args['catalog']), CurrentUser::from($request), (int) $args['id'], ClientContext::fromRequest($request));

        return $response->withStatus(204);
    }
}
