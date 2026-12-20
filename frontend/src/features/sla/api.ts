import { useQuery } from '@tanstack/react-query';

import { apiGet, apiPatch } from '@/api/client';
import type { PriorityMatrix, PriorityTarget } from '@/features/tickets/api';

export interface SlaPolicies {
  priorities: PriorityTarget[];
  matrix: PriorityMatrix;
}

export const slaKeys = {
  policies: ['sla', 'policies'] as const,
};

export function useSlaPolicies() {
  return useQuery({
    queryKey: slaKeys.policies,
    queryFn: ({ signal }) => apiGet<{ data: SlaPolicies }>('/sla/policies', { signal }).then((response) => response.data),
  });
}

export const slaApi = {
  update: (code: string, input: { responseMinutes: number; resolutionMinutes: number }) =>
    apiPatch<{ data: SlaPolicies }>(`/sla/policies/${code}`, input).then((response) => response.data),
};
