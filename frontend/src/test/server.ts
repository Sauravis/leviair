import { http, HttpResponse } from 'msw';
import { setupServer } from 'msw/node';

import type { Health } from '@/features/system/api/health';

export const healthyResponse: Health = {
  status: 'ok',
  service: 'LEVIAIR',
  version: '0.1.0',
  checks: { database: 'ok' },
  time: '2026-12-20T10:00:00+00:00',
};

/** Manejadores por defecto: la API responde correctamente. */
export const handlers = [http.get('/api/v1/health', () => HttpResponse.json({ data: healthyResponse }))];

export const server = setupServer(...handlers);
