import { useQuery } from '@tanstack/react-query';

import { ApiError, apiGet } from '@/api/client';

export type CheckStatus = 'ok' | 'error';

export interface Health {
  status: 'ok' | 'degraded';
  service: string;
  version: string;
  checks: { database: CheckStatus };
  time: string;
}

interface HealthResponse {
  data: Health;
}

function isHealthResponse(value: unknown): value is HealthResponse {
  return typeof value === 'object' && value !== null && 'data' in value;
}

/**
 * Consulta GET /api/v1/health. Un 503 con cuerpo válido no es un fallo de red:
 * la API responde, pero alguna dependencia está caída ("degraded").
 */
export async function fetchHealth(signal?: AbortSignal): Promise<Health> {
  try {
    const response = await apiGet<HealthResponse>('/health', signal ? { signal } : undefined);
    return response.data;
  } catch (error) {
    if (error instanceof ApiError && error.status === 503 && isHealthResponse(error.body)) {
      return error.body.data;
    }
    throw error;
  }
}

export function useHealth() {
  return useQuery({
    queryKey: ['system', 'health'],
    queryFn: ({ signal }) => fetchHealth(signal),
    refetchInterval: 30_000,
  });
}
