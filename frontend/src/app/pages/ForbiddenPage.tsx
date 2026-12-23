import { StatusMessage } from '@/components/ui/layout';
import { es } from '@/i18n/es';

export function ForbiddenPage() {
  return (
    <StatusMessage code="403" tone="error" title={es.forbidden.title} description={es.forbidden.description} action={{ to: '/', label: es.forbidden.backHome }} />
  );
}
