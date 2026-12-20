import { http, HttpResponse } from 'msw';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { server } from '@/test/server';

import { ApiError, apiGet, apiPost, onUnauthorized, queryString, setCsrfToken } from './client';

describe('apiGet', () => {
  it('devuelve el cuerpo JSON en respuestas correctas', async () => {
    server.use(http.get('/api/v1/ejemplo', () => HttpResponse.json({ data: { id: 1 } })));

    await expect(apiGet('/ejemplo')).resolves.toEqual({ data: { id: 1 } });
  });

  it('envía cookies del mismo origen y pide JSON', async () => {
    let accept: string | null = null;
    server.use(
      http.get('/api/v1/ejemplo', ({ request }) => {
        accept = request.headers.get('Accept');
        expect(request.credentials).toBe('same-origin');
        return HttpResponse.json({ data: null });
      }),
    );

    await apiGet('/ejemplo');

    expect(accept).toBe('application/json');
  });

  it('convierte errores de la API en ApiError con código y mensaje', async () => {
    server.use(
      http.get('/api/v1/ejemplo', () =>
        HttpResponse.json({ error: { code: 'not_found', message: 'Recurso no encontrado.' } }, { status: 404 }),
      ),
    );

    const error = await apiGet('/ejemplo').catch((e: unknown) => e);

    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({ status: 404, code: 'not_found', message: 'Recurso no encontrado.' });
  });

  it('usa un mensaje genérico si la respuesta de error no es JSON', async () => {
    server.use(http.get('/api/v1/ejemplo', () => new HttpResponse('Bad Gateway', { status: 502 })));

    await expect(apiGet('/ejemplo')).rejects.toMatchObject({ status: 502, code: 'http_error' });
  });

  it('distingue los errores de red', async () => {
    server.use(http.get('/api/v1/ejemplo', () => HttpResponse.error()));

    await expect(apiGet('/ejemplo')).rejects.toMatchObject({ status: 0, code: 'network_error' });
  });
});

describe('apiRequest con sesión', () => {
  afterEach(() => {
    onUnauthorized(null);
  });

  it('envía el token CSRF y el cuerpo JSON en las peticiones que modifican datos', async () => {
    setCsrfToken('token-de-prueba');
    const received: { csrf?: string | null; contentType?: string | null; body?: unknown } = {};
    server.use(
      http.post('/api/v1/ejemplo', async ({ request }) => {
        received.csrf = request.headers.get('X-CSRF-Token');
        received.contentType = request.headers.get('Content-Type');
        received.body = await request.json();
        return new HttpResponse(null, { status: 204 });
      }),
    );

    await expect(apiPost('/ejemplo', { nombre: 'x' })).resolves.toBeUndefined();

    expect(received).toEqual({ csrf: 'token-de-prueba', contentType: 'application/json', body: { nombre: 'x' } });
  });

  it('no envía el token CSRF en las lecturas', async () => {
    setCsrfToken('token-de-prueba');
    let csrf: string | null = 'sin comprobar';
    server.use(
      http.get('/api/v1/ejemplo', ({ request }) => {
        csrf = request.headers.get('X-CSRF-Token');
        return HttpResponse.json({ data: null });
      }),
    );

    await apiGet('/ejemplo');

    expect(csrf).toBeNull();
  });

  it('avisa cuando la sesión ya no es válida, pero no por credenciales incorrectas', async () => {
    const listener = vi.fn();
    onUnauthorized(listener);
    server.use(
      http.get('/api/v1/caducada', () =>
        HttpResponse.json({ error: { code: 'session_expired', message: 'Sesión caducada.' } }, { status: 401 }),
      ),
      http.post('/api/v1/login', () =>
        HttpResponse.json({ error: { code: 'invalid_credentials', message: 'Credenciales incorrectas.' } }, { status: 401 }),
      ),
    );

    await expect(apiPost('/login', {})).rejects.toMatchObject({ code: 'invalid_credentials' });
    expect(listener).not.toHaveBeenCalled();

    await expect(apiGet('/caducada')).rejects.toMatchObject({ code: 'session_expired' });
    expect(listener).toHaveBeenCalledOnce();
  });

  it('expone los errores de validación por campo', async () => {
    server.use(
      http.post('/api/v1/ejemplo', () =>
        HttpResponse.json(
          { error: { code: 'validation_error', message: 'Datos no válidos.', details: { fields: { email: 'Correo repetido.' } } } },
          { status: 422 },
        ),
      ),
    );

    const error = await apiPost('/ejemplo', {}).catch((e: unknown) => e);

    expect(error).toBeInstanceOf(ApiError);
    expect((error as ApiError).fieldErrors).toEqual({ email: 'Correo repetido.' });
  });
});

describe('queryString', () => {
  it('omite los valores vacíos', () => {
    expect(queryString({ search: 'ana', role: '', page: 2, active: null })).toBe('?search=ana&page=2');
    expect(queryString({ search: '' })).toBe('');
  });
});
