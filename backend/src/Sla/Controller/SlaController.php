<?php

declare(strict_types=1);

namespace Leviair\Sla\Controller;

use Leviair\Audit\AuditLogger;
use Leviair\Auth\Middleware\CurrentUser;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Shared\Http\JsonResponder;
use Leviair\Sla\Domain\PriorityMatrix;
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
    /** Hasta un año, en minutos. */
    private const int MAX_MINUTES = 525600;

    public function __construct(
        private PriorityRepository $priorities,
        private AuditLogger $audit,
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
        $current = null;
        foreach ($this->priorities->targets() as $priority) {
            if ($priority['code'] === $args['code']) {
                $current = $priority;
            }
        }
        if ($current === null) {
            throw ApiException::notFound('Prioridad no encontrada.');
        }

        $input = Input::fromRequest($request);
        $responseMinutes = $input->int('responseMinutes');
        $resolutionMinutes = $input->int('resolutionMinutes');
        foreach (['responseMinutes' => $responseMinutes, 'resolutionMinutes' => $resolutionMinutes] as $field => $value) {
            if ($value !== null && ($value < 1 || $value > self::MAX_MINUTES)) {
                $input->addError($field, 'Indica un tiempo entre 1 minuto y 1 año.');
            }
        }
        if ($responseMinutes !== null && $resolutionMinutes !== null && $responseMinutes > $resolutionMinutes) {
            $input->addError('responseMinutes', 'La respuesta no puede tardar más que la resolución.');
        }
        $input->validate();
        assert($responseMinutes !== null && $resolutionMinutes !== null);

        $this->priorities->updateTargets($current['code'], $responseMinutes, $resolutionMinutes);
        $this->audit->record(
            CurrentUser::from($request)->id,
            'sla.updated',
            'priority',
            null,
            ClientContext::fromRequest($request),
            ['code' => $current['code'], 'responseMinutes' => $current['responseMinutes'], 'resolutionMinutes' => $current['resolutionMinutes']],
            ['code' => $current['code'], 'responseMinutes' => $responseMinutes, 'resolutionMinutes' => $resolutionMinutes],
        );

        return $this->index($request, $response);
    }
}
