import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { ApiError } from '@/api/client';
import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/fields';
import { Alert, Card, PageHeader, Spinner } from '@/components/ui/layout';
import { useAuth } from '@/features/auth/api';
import { LEVELS, ticketsKeys, type PriorityMatrix, type PriorityTarget } from '@/features/tickets/api';
import { PriorityBadge } from '@/features/tickets/components/badges';
import { es } from '@/i18n/es';
import { formatMinutes } from '@/lib/forms';
import { Permission } from '@/lib/permissions';

import { slaApi, slaKeys, useSlaPolicies } from '../api';

type Message = { tone: 'success' | 'error'; text: string } | null;

export function SlaPoliciesPage() {
  const { can } = useAuth();
  const canManage = can(Permission.SlaManage);
  const { data, isPending, isError } = useSlaPolicies();
  const [message, setMessage] = useState<Message>(null);

  return (
    <div className="mx-auto max-w-4xl space-y-6">
      <PageHeader title={es.sla.title} subtitle={es.sla.subtitle} />
      {message && <Alert tone={message.tone}>{message.text}</Alert>}
      {isPending && <Spinner label={es.common.loading} />}
      {isError && <Alert tone="error">{es.common.loadError}</Alert>}
      {data && (
        <>
          <MatrixCard matrix={data.matrix} priorities={data.priorities} />
          <Card title={es.sla.targetsTitle} description={canManage ? es.sla.targetsHelp : es.sla.readOnly}>
            <ul className="divide-y divide-slate-100">
              {data.priorities.map((priority) => (
                <TargetRow key={priority.code} priority={priority} canManage={canManage} onMessage={setMessage} />
              ))}
            </ul>
          </Card>
        </>
      )}
    </div>
  );
}

function MatrixCard({ matrix, priorities }: { matrix: PriorityMatrix; priorities: PriorityTarget[] }) {
  const byCode = new Map(priorities.map((priority) => [priority.code, priority]));

  return (
    <Card title={es.sla.matrixTitle} description={es.sla.matrixHelp}>
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <caption className="sr-only">{es.sla.matrixTitle}</caption>
          <thead>
            <tr>
              <td className="p-2" />
              <th scope="colgroup" colSpan={3} className="p-2 text-center text-xs font-semibold tracking-wide text-slate-600 uppercase">
                {es.tickets.urgency}
              </th>
            </tr>
            <tr>
              <th scope="col" className="p-2 text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
                {es.tickets.impact}
              </th>
              {LEVELS.map((urgency) => (
                <th key={urgency} scope="col" className="p-2 text-center font-medium text-slate-700">
                  {es.tickets.urgencyLevels[urgency]}
                </th>
              ))}
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {LEVELS.map((impact) => (
              <tr key={impact}>
                <th scope="row" className="p-2 text-left font-medium text-slate-700">
                  {es.tickets.levels[impact]}
                </th>
                {LEVELS.map((urgency) => {
                  const code = matrix[impact][urgency];
                  const priority = byCode.get(code);
                  return (
                    <td key={urgency} className="p-2 text-center">
                      {priority ? <PriorityBadge priority={priority} /> : code}
                    </td>
                  );
                })}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Card>
  );
}

interface TargetRowProps {
  priority: PriorityTarget;
  canManage: boolean;
  onMessage: (message: Message) => void;
}

function TargetRow({ priority, canManage, onMessage }: TargetRowProps) {
  const queryClient = useQueryClient();
  const [response, setResponse] = useState(String(priority.responseMinutes));
  const [resolution, setResolution] = useState(String(priority.resolutionMinutes));
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const changed = response !== String(priority.responseMinutes) || resolution !== String(priority.resolutionMinutes);

  const save = async (event: React.SyntheticEvent) => {
    event.preventDefault();
    setBusy(true);
    setErrors({});
    onMessage(null);
    try {
      await slaApi.update(priority.code, { responseMinutes: Number(response), resolutionMinutes: Number(resolution) });
      onMessage({ tone: 'success', text: es.sla.saved(priority.name) });
      await Promise.all([queryClient.invalidateQueries({ queryKey: slaKeys.policies }), queryClient.invalidateQueries({ queryKey: ticketsKeys.catalog })]);
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.fieldErrors).length > 0) {
        setErrors(e.fieldErrors);
      } else {
        onMessage({ tone: 'error', text: e instanceof ApiError ? e.message : es.errors.unexpected });
      }
    } finally {
      setBusy(false);
    }
  };

  const summary = (
    <p className="text-sm text-slate-600">{es.tickets.sla.targets(formatMinutes(priority.responseMinutes), formatMinutes(priority.resolutionMinutes))}</p>
  );

  if (!canManage) {
    return (
      <li className="flex flex-col gap-1 py-3 sm:flex-row sm:items-center sm:justify-between">
        <PriorityBadge priority={priority} />
        {summary}
      </li>
    );
  }

  return (
    <li className="py-4">
      <form onSubmit={(event) => void save(event)} className="space-y-3" aria-label={`${es.sla.priority} ${priority.name}`}>
        <div className="flex flex-wrap items-center justify-between gap-2">
          <PriorityBadge priority={priority} />
          {summary}
        </div>
        <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
          <div className="grid flex-1 gap-3 sm:grid-cols-2">
            <TextField
              label={es.sla.response}
              type="number"
              inputMode="numeric"
              min={1}
              max={525600}
              required
              value={response}
              error={errors.responseMinutes}
              onChange={(event) => {
                setResponse(event.target.value);
              }}
            />
            <TextField
              label={es.sla.resolution}
              type="number"
              inputMode="numeric"
              min={1}
              max={525600}
              required
              value={resolution}
              error={errors.resolutionMinutes}
              onChange={(event) => {
                setResolution(event.target.value);
              }}
            />
          </div>
          <Button type="submit" disabled={busy || !changed}>
            {busy ? es.common.saving : es.common.save}
          </Button>
        </div>
      </form>
    </li>
  );
}
