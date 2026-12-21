<?php

declare(strict_types=1);

namespace Leviair\Sla\Controller;

use Leviair\Auth\Middleware\CurrentUser;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\JsonResponder;
use Leviair\Sla\Domain\PriorityMatrix;
use Leviair\Sla\Service\SlaPolicyService;
use Leviair\Tickets\Repository\PriorityRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Matriz de prioridad y objetivos de SLA por prioridad.
 *
 * Los cambios de objetivos se aplican a los tickets nuevos y a los que cambien de
 * prioridad; los vencimientos ya calculados no se tocan.
 */
final readonly class SlaController
{
    public function __construct(
        private PriorityRepository $priorities,
        private SlaPolicyService $policies,
    ) {}

    /** GET /sla/policies */
    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return JsonResponder::send($response, ['data' => [
            'priorities' => $this->priorities->targets(),
            'matrix' => PriorityMatrix::table(),
        ]]);
    }

    /**
     * PATCH /sla/policies/{code}
     *
     * @param array{code: string} $args
     */
    public function update(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->policies->update(CurrentUser::from($request), $args['code'], Input::fromRequest($request), ClientContext::fromRequest($request));

        return $this->index($request, $response);
    }
}
