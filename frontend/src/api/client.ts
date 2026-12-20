import { es } from '@/i18n/es';

/** Prefijo común de la API. Mismo origen que la SPA (Nginx enruta /api a PHP). */
export const API_BASE = '/api/v1';

export interface ApiErrorBody {
  error: {
    code: string;
    message: string;
    details?: Record<string, unknown>;
  };
}

/** Error de la API con el formato estándar { error: { code, message } }. */
export class ApiError extends Error {
  readonly status: number;
  readonly code: string;
  readonly details: Record<string, unknown> | undefined;
  /** Cuerpo JSON recibido, si lo había (p. ej. el 503 de /health incluye datos). */
  readonly body: unknown;

  constructor(status: number, code: string, message: string, details?: Record<string, unknown>, body?: unknown) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.details = details;
    this.body = body;
  }
}

function isApiErrorBody(value: unknown): value is ApiErrorBody {
  if (typeof value !== 'object' || value === null || !('error' in value)) {
    return false;
  }
  const error = value.error;
  return typeof error === 'object' && error !== null && 'code' in error && 'message' in error;
}

async function parseJson(response: Response): Promise<unknown> {
  const contentType = response.headers.get('Content-Type') ?? '';
  if (!contentType.includes('application/json')) {
    return null;
  }
  try {
    return await response.json();
  } catch {
    return null;
  }
}

/**
 * Petición GET a la API. Envía las cookies del mismo origen (sesión, a partir de la fase 1).
 */
export async function apiGet<T>(path: string, init?: { signal?: AbortSignal }): Promise<T> {
  let response: Response;
  try {
    response = await fetch(`${API_BASE}${path}`, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      signal: init?.signal ?? null,
    });
  } catch (cause) {
    if (cause instanceof DOMException && cause.name === 'AbortError') {
      throw cause;
    }
    throw new ApiError(0, 'network_error', es.errors.network);
  }

  const body = await parseJson(response);

  if (!response.ok) {
    if (isApiErrorBody(body)) {
      throw new ApiError(response.status, body.error.code, body.error.message, body.error.details, body);
    }
    throw new ApiError(response.status, 'http_error', es.errors.unexpected, undefined, body);
  }

  return body as T;
}
