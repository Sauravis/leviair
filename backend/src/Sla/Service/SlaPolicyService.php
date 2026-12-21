<?php

declare(strict_types=1);

namespace Leviair\Sla\Service;

use Leviair\Audit\AuditLogger;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Tickets\Repository\PriorityRepository;

/**
 * Objetivos de SLA por prioridad. El cambio y su auditoría van en la misma
 * transacción: no puede quedar un objetivo cambiado sin rastro.
 */
final readonly class SlaPolicyService
{
    /** Hasta un año, en minutos. */
    public const int MAX_MINUTES = 525600;

    public function __construct(
        private PriorityRepository $priorities,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
    ) {}

    public function update(AuthenticatedUser $actor, string $code, Input $input, ClientContext $client): void
    {
        $this->transactions->run(function () use ($actor, $code, $input, $client): void {
            $current = $this->priorities->lockTargets($code) ?? throw ApiException::notFound('Prioridad no encontrada.');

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
                $actor->id,
                'sla_policy.updated',
                'sla_policy',
                $current['id'],
                $client,
                ['code' => $current['code'], 'responseMinutes' => $current['responseMinutes'], 'resolutionMinutes' => $current['resolutionMinutes']],
                ['code' => $current['code'], 'responseMinutes' => $responseMinutes, 'resolutionMinutes' => $resolutionMinutes],
            );
        });
    }
}
