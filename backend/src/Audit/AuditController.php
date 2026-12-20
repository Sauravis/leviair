<?php

declare(strict_types=1);

namespace Leviair\Audit;

use Leviair\Shared\Http\JsonResponder;
use Leviair\Shared\Http\Pagination;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Visor del registro de auditoría (solo lectura, permiso audit.view).
 */
final readonly class AuditController
{
    public function __construct(private AuditService $audit) {}

    /** GET /audit?module=&action=&entityType=&entityId=&actorId=&actorType=&ip=&from=&to=&page=&perPage= */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $pagination = Pagination::fromRequest($request);
        $result = $this->audit->search($request->getQueryParams(), $pagination);

        return JsonResponder::send($response, ['data' => $result['items'], 'meta' => $pagination->meta($result['total'])]);
    }

    /** GET /audit/catalog */
    public function catalog(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->audit->catalog()]);
    }

    /**
     * GET /audit/{id}
     *
     * @param array{id: string} $args
     */
    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => $this->audit->get((int) $args['id'])]);
    }
}
