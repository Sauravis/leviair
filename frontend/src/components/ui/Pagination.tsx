import { es } from '@/i18n/es';

import { Button } from './Button';

interface PaginationProps {
  page: number;
  totalPages: number;
  total: number;
  onChange: (page: number) => void;
}

export function Pagination({ page, totalPages, total, onChange }: PaginationProps) {
  return (
    <nav aria-label="Paginación" className="flex flex-col gap-3 text-sm text-slate-600 sm:flex-row sm:items-center sm:justify-between">
      <span className="whitespace-nowrap">{es.common.results(total)}</span>
      {/* En móvil, los botones ocupan la fila entera con la página en el centro. */}
      <div className="flex items-center justify-between gap-2 sm:justify-end">
        <Button
          variant="secondary"
          disabled={page <= 1}
          onClick={() => {
            onChange(page - 1);
          }}
        >
          {es.common.previous}
        </Button>
        <span aria-live="polite" className="whitespace-nowrap">
          {es.common.page(page, totalPages)}
        </span>
        <Button
          variant="secondary"
          disabled={page >= totalPages}
          onClick={() => {
            onChange(page + 1);
          }}
        >
          {es.common.next}
        </Button>
      </div>
    </nav>
  );
}
