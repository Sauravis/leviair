import { Navigate, Outlet, useLocation, useSearchParams } from 'react-router';

import { Spinner } from '@/components/ui/layout';
import { es } from '@/i18n/es';
import type { PermissionCode } from '@/lib/permissions';

import { ForbiddenPage } from '@/app/pages/ForbiddenPage';

import { getSessionEndReason, useAuth, useSession } from '../api';

function FullScreenLoading() {
  return (
    <div className="grid min-h-dvh place-items-center">
      <Spinner label={es.common.loading} />
    </div>
  );
}

/** Rutas que exigen sesión. Si no la hay, envía al login recordando a dónde se quería ir. */
export function RequireAuth() {
  const { data: user, isPending } = useSession();
  const location = useLocation();

  if (isPending) {
    return <FullScreenLoading />;
  }

  if (!user) {
    const redirect = `${location.pathname}${location.search}`;
    const reason = getSessionEndReason();
    const params = new URLSearchParams();
    if (redirect !== '/' && reason !== 'salida') params.set('redirect', redirect);
    if (reason) params.set('motivo', reason);
    const query = params.toString();
    return <Navigate to={`/login${query ? `?${query}` : ''}`} replace />;
  }

  return <Outlet />;
}

/** Solo se permiten redirecciones internas (evita redirecciones abiertas). */
function safeRedirect(value: string | null): string {
  return value?.startsWith('/') && !value.startsWith('//') && !value.startsWith('/\\') ? value : '/';
}

/** Rutas solo para visitantes sin sesión (login, recuperación). Con sesión, va a la página pedida o al inicio. */
export function GuestOnly() {
  const { data: user, isPending } = useSession();
  const [params] = useSearchParams();

  if (isPending) {
    return <FullScreenLoading />;
  }

  return user ? <Navigate to={safeRedirect(params.get('redirect'))} replace /> : <Outlet />;
}

/** Exige uno de los permisos indicados; si no, muestra «Acceso denegado». */
export function RequirePermission({ anyOf }: { anyOf: PermissionCode[] }) {
  const { can } = useAuth();
  return anyOf.some(can) ? <Outlet /> : <ForbiddenPage />;
}
