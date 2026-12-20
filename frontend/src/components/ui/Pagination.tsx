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
    <nav aria-label="Paginación" className="flex items-center justify-between gap-4 text-sm text-slate-600">
      <span>{es.common.results(total)}</span>
      <div className="flex items-center gap-2">
        <Button
          variant="secondary"
          disabled={page <= 1}
          onClick={() => {
            onChange(page - 1);
          }}
        >
          {es.common.previous}
        </Button>
        <span aria-live="polite">{es.common.page(page, totalPages)}</span>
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
