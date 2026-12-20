import '@testing-library/jest-dom/vitest';

import { cleanup } from '@testing-library/react';
import { afterAll, afterEach, beforeAll } from 'vitest';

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
});

afterAll(() => {
  server.close();
});
