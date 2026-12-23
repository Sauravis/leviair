import { StatusMessage } from '@/components/ui/layout';
import { es } from '@/i18n/es';

export function NotFoundPage() {
  return <StatusMessage code="404" title={es.notFound.title} description={es.notFound.description} action={{ to: '/', label: es.notFound.backHome }} />;
}
