import { useEffect } from 'react';

import { es } from '@/i18n/es';

/** Título de la pestaña: «Página · LEVIAIR». Sin título (p. ej. mientras carga), solo el nombre. */
export function useDocumentTitle(title?: string | null) {
  useEffect(() => {
    document.title = title ? `${title} · ${es.app.name}` : es.app.name;
  }, [title]);
}
