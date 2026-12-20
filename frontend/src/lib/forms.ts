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

export function formatDateTime(iso: string | null): string | null {
  if (!iso) return null;
  return new Intl.DateTimeFormat('es-ES', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(iso));
}
