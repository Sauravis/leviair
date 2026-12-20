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

/** Error de la API con el formato estándar { error: { code, message, details } }. */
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

  /** Errores de validación por campo (422), si los hay. */
  get fieldErrors(): Record<string, string> {
    const fields = this.details?.fields;
    if (typeof fields !== 'object' || fields === null) {
      return {};
    }
    return Object.fromEntries(
      Object.entries(fields).filter((entry): entry is [string, string] => typeof entry[1] === 'string'),
    );
  }
}

// --- Token CSRF -------------------------------------------------------------
// Lo entrega el servidor al iniciar sesión y en /auth/me. Se guarda solo en
// memoria (nunca en localStorage) y se envía en cada petición que modifica datos.
let csrfToken: string | null = null;

export function setCsrfToken(token: string | null): void {
  csrfToken = token;
}

// --- Sesión no válida ---------------------------------------------------------
type UnauthorizedListener = (error: ApiError) => void;
let unauthorizedListener: UnauthorizedListener | null = null;

/** Registra la acción a ejecutar cuando la API indica que la sesión ya no es válida. */
export function onUnauthorized(listener: UnauthorizedListener | null): void {
  unauthorizedListener = listener;
}

const SESSION_ERROR_CODES = new Set(['unauthenticated', 'session_expired']);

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

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

interface RequestOptions {
  signal?: AbortSignal | undefined;
  body?: unknown;
  form?: FormData;
}

/**
 * Petición a la API. Envía las cookies del mismo origen, el cuerpo en JSON y,
 * en métodos que modifican datos, el token CSRF.
 */
export async function apiRequest<T>(method: Method, path: string, options: RequestOptions = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };

  if (method !== 'GET') {
    if (csrfToken) {
      headers['X-CSRF-Token'] = csrfToken;
    }
    if (method !== 'DELETE' && !options.form) {
      headers['Content-Type'] = 'application/json';
    }
  }

  let response: Response;
  try {
    response = await fetch(`${API_BASE}${path}`, {
      method,
      credentials: 'same-origin',
      headers,
      body: method === 'GET' || method === 'DELETE' ? null : (options.form ?? JSON.stringify(options.body ?? {})),
      signal: options.signal ?? null,
    });
  } catch (cause) {
    if (cause instanceof DOMException && cause.name === 'AbortError') {
      throw cause;
    }
    throw new ApiError(0, 'network_error', es.errors.network);
  }

  if (response.status === 204) {
    return undefined as T;
  }

  const body = await parseJson(response);

  if (!response.ok) {
    const error = isApiErrorBody(body)
      ? new ApiError(response.status, body.error.code, body.error.message, body.error.details, body)
      : new ApiError(response.status, 'http_error', es.errors.unexpected, undefined, body);

    if (response.status === 401 && SESSION_ERROR_CODES.has(error.code)) {
      unauthorizedListener?.(error);
    }
    throw error;
  }

  return body as T;
}

export function apiGet<T>(path: string, init?: { signal?: AbortSignal }): Promise<T> {
  return apiRequest<T>('GET', path, { signal: init?.signal });
}

export function apiPost<T>(path: string, body?: unknown): Promise<T> {
  return apiRequest<T>('POST', path, { body });
}

export function apiPut<T>(path: string, body?: unknown): Promise<T> {
  return apiRequest<T>('PUT', path, { body });
}

export function apiPatch<T>(path: string, body?: unknown): Promise<T> {
  return apiRequest<T>('PATCH', path, { body });
}

export function apiDelete(path: string): Promise<void> {
  return apiRequest<undefined>('DELETE', path);
}

/**
 * Subida de archivos (multipart/form-data). El navegador fija el Content-Type con su
 * separador; se envía el token CSRF como en el resto de peticiones que modifican datos.
 */
export function apiUpload<T>(path: string, form: FormData): Promise<T> {
  return apiRequest<T>('POST', path, { form });
}

/** Construye la parte de consulta de una URL omitiendo los valores vacíos. */
export function queryString(params: Record<string, string | number | boolean | null | undefined>): string {
  const search = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== null && value !== undefined && value !== '') {
      search.set(key, String(value));
    }
  }
  const result = search.toString();
  return result ? `?${result}` : '';
}
