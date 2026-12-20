import { QueryClient } from '@tanstack/react-query';

import { ApiError } from '@/api/client';

/** Solo se reintentan los fallos de red o del servidor; un 4xx no cambia por repetirlo. */
function shouldRetry(failureCount: number, error: Error): boolean {
  if (error instanceof ApiError && error.status < 500) return false;
  return failureCount < 1;
}

export function createQueryClient() {
  return new QueryClient({
    defaultOptions: {
      queries: {
        staleTime: 30_000,
        retry: shouldRetry,
        refetchOnWindowFocus: false,
      },
    },
  });
}
