import type { FieldValues, Path, UseFormSetError } from 'react-hook-form';
import { z } from 'zod';

import { ApiError } from '@/api/client';
import { es } from '@/i18n/es';

/** Esquema común de contraseña nueva (debe coincidir con PasswordPolicy del backend). */
export const newPasswordSchema = z
  .string()
  .min(12, es.validation.passwordMin)
  .max(128, es.validation.passwordMax);

export const emailSchema = z.string().trim().min(1, es.validation.required).pipe(z.email(es.validation.email));

/**
 * Lleva los errores de validación del servidor (422) a los campos del formulario.
 * Devuelve el mensaje general si el error no es de campos.
 */
export function applyServerErrors<T extends FieldValues>(
  error: unknown,
  setError: UseFormSetError<T>,
  fields: readonly Path<T>[],
): string | null {
  if (!(error instanceof ApiError)) {
    return es.errors.unexpected;
  }

  const fieldErrors = error.fieldErrors;
  let assigned = false;
  for (const field of fields) {
    const message = fieldErrors[field];
    if (message) {
      setError(field, { type: 'server', message });
      assigned = true;
    }
  }

  return assigned ? null : error.message;
}

/** Duración legible: «15 min», «4 h», «1 h 30 min», «3 días». */
export function formatMinutes(minutes: number): string {
  if (minutes < 60) return `${minutes} min`;
  if (minutes % 1440 === 0) return minutes === 1440 ? '1 día' : `${minutes / 1440} días`;
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  return rest === 0 ? `${hours} h` : `${hours} h ${rest} min`;
}

export function formatDateTime(iso: string | null): string | null {
  if (!iso) return null;
  return new Intl.DateTimeFormat('es-ES', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(iso));
}
