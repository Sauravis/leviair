import { useId, useState, type ReactNode } from 'react';

import { es } from '@/i18n/es';

interface FilterPanelProps {
  /** Clases de la rejilla en pantallas medianas y grandes (p. ej. «sm:grid-cols-2 lg:grid-cols-4»). */
  gridClassName: string;
  /** Campo que se ve siempre, también en móvil (normalmente la búsqueda). */
  primary?: ReactNode;
  /** Filtros aplicados distintos de los por defecto, para el contador del botón. */
  activeCount: number;
  children: ReactNode;
}

/**
 * Filtros de un listado. En escritorio se ven todos en la misma rejilla; en móvil
 * solo el campo principal y un botón «Filtros» que despliega el resto, para que la
 * lista quede a la vista sin recorrer todos los campos.
 */
export function FilterPanel({ gridClassName, primary, activeCount, children }: FilterPanelProps) {
  const [open, setOpen] = useState(false);
  const panelId = useId();

  return (
    <div className={`grid gap-4 ${gridClassName}`}>
      {primary && <div className="col-span-full md:col-span-1">{primary}</div>}
      <div className="col-span-full md:hidden">
        <button
          type="button"
          aria-expanded={open}
          aria-controls={panelId}
          onClick={() => {
            setOpen((value) => !value);
          }}
          className="inline-flex items-center gap-2 rounded-md bg-white px-3 py-2 text-sm font-medium text-slate-700 ring-1 ring-slate-300 ring-inset hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
        >
          <svg aria-hidden="true" viewBox="0 0 20 20" className="size-4" fill="none" stroke="currentColor" strokeWidth="1.8">
            <path d="M3 5h14M6 10h8M8.5 15h3" strokeLinecap="round" />
          </svg>
          {es.common.filters}
          {activeCount > 0 && (
            <>
              <span aria-hidden="true" className="rounded-full bg-blue-700 px-1.5 text-xs text-white tabular-nums">
                {activeCount}
              </span>
              <span className="sr-only">{es.common.activeFilters(activeCount)}</span>
            </>
          )}
          <svg aria-hidden="true" viewBox="0 0 20 20" className={`size-4 transition-transform ${open ? 'rotate-180' : ''}`} fill="currentColor">
            <path d="M5.3 7.3a1 1 0 0 1 1.4 0L10 10.6l3.3-3.3a1 1 0 1 1 1.4 1.4l-4 4a1 1 0 0 1-1.4 0l-4-4a1 1 0 0 1 0-1.4Z" />
          </svg>
        </button>
      </div>
      {/* En md o más, «contents» integra los filtros en la rejilla común; en móvil se pliegan. */}
      <div id={panelId} className={`col-span-full gap-4 sm:grid-cols-2 md:contents ${open ? 'grid' : 'hidden'}`}>
        {children}
      </div>
    </div>
  );
}
