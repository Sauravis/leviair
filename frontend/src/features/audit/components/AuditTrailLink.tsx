import { Link } from 'react-router';

import { useAuth } from '@/features/auth/api';
import { es } from '@/i18n/es';
import { Permission } from '@/lib/permissions';

/** Enlace al registro de auditoría filtrado por una entidad. Solo para quien puede consultarlo. */
export function AuditTrailLink({ entityType, id }: { entityType: 'user' | 'ticket' | 'asset'; id: number }) {
  const { can } = useAuth();
  if (!can(Permission.AuditView)) return null;

  return (
    <Link to={`/auditoria?entidad=${entityType}&id=${id}`} className="text-sm font-medium text-blue-700 hover:underline">
      {es.audit.viewTrail}
    </Link>
  );
}
