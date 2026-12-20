import '@testing-library/jest-dom/vitest';

import { cleanup } from '@testing-library/react';
import { afterAll, afterEach, beforeAll, vi } from 'vitest';

import { setCsrfToken } from '@/api/client';
import { clearSessionEndReason } from '@/features/auth/api';

import { server } from './server';

// El fetch de Node no admite URLs relativas: se resuelven contra el origen de jsdom,
// igual que haría el navegador con la SPA servida por Nginx.
const originalFetch = globalThis.fetch.bind(globalThis);
globalThis.fetch = (input: RequestInfo | URL, init?: RequestInit) =>
  originalFetch(typeof input === 'string' && input.startsWith('/') ? `${window.location.origin}${input}` : input, init);

beforeAll(() => {
  server.listen({ onUnhandledRequest: 'error' });
});

afterEach(() => {
  cleanup();
  server.resetHandlers();
  setCsrfToken(null);
  clearSessionEndReason();
  vi.restoreAllMocks();
});

afterAll(() => {
  server.close();
});
