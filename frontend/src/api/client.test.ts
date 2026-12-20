import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';

import { server } from '@/test/server';

import { ApiError, apiGet } from './client';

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
