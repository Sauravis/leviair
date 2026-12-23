import { useState } from 'react';
import { NavLink, Outlet } from 'react-router';

import { useAuth, useLogout } from '@/features/auth/api';
import { NotificationBell } from '@/features/notifications/components/NotificationBell';
import { es } from '@/i18n/es';

import { visibleNavItems } from '../navigation';

/**
 * Layout de la zona autenticada: barra lateral en escritorio y menú desplegable en móvil.
 * La navegación se filtra por permisos (la API vuelve a comprobarlos en cada petición).
 */
export function AppLayout() {
  const [menuOpen, setMenuOpen] = useState(false);
  const { user, can } = useAuth();
  const logout = useLogout();

  const navigation = (
    <nav aria-label={es.nav.main} className="space-y-1">
      {visibleNavItems(can).map((item) => (
        <NavLink
          key={item.to}
          to={item.to}
          end={item.to === '/'}
          onClick={() => {
            setMenuOpen(false);
          }}
          className={({ isActive }) =>
            `block rounded-md px-3 py-2 text-sm font-medium ${
              isActive ? 'bg-blue-50 text-blue-700' : 'text-slate-700 hover:bg-slate-100'
            }`
          }
        >
          {item.label}
        </NavLink>
      ))}
    </nav>
  );

  const userBox = user && (
    <div className="space-y-3 border-t border-slate-200 pt-4">
      <div className="min-w-0">
        <p className="truncate text-sm font-medium text-slate-900">{user.name}</p>
        <p className="truncate text-xs text-slate-500">{user.role.name}</p>
      </div>
      <button
        type="button"
        disabled={logout.isPending}
        onClick={() => {
          logout.mutate();
        }}
        className="w-full rounded-md px-3 py-2 text-left text-sm font-medium text-slate-700 ring-1 ring-slate-300 ring-inset hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600 disabled:text-slate-400"
      >
        {es.nav.logout}
      </button>
    </div>
  );

  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
      <aside className="hidden border-r border-slate-200 bg-white px-4 py-6 lg:flex lg:flex-col">
        <div className="flex items-center justify-between gap-2">
          <Brand />
          <NotificationBell />
        </div>
        <div className="mt-8 flex-1">{navigation}</div>
        {userBox}
      </aside>

      <div className="flex min-h-dvh flex-col">
        <header className="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3 lg:hidden">
          <Brand />
          <div className="flex items-center gap-1">
            <NotificationBell
              onNavigate={() => {
                setMenuOpen(false);
              }}
            />
            <button
              type="button"
              aria-expanded={menuOpen}
              aria-controls="mobile-menu"
              onClick={() => {
                setMenuOpen((open) => !open);
              }}
              className="rounded-md p-2 text-slate-700 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-blue-600"
            >
              <span className="sr-only">{menuOpen ? es.nav.closeMenu : es.nav.openMenu}</span>
              <svg aria-hidden="true" viewBox="0 0 24 24" className="size-6" fill="none" stroke="currentColor" strokeWidth="2">
                {menuOpen ? <path d="M6 6l12 12M18 6L6 18" /> : <path d="M4 7h16M4 12h16M4 17h16" />}
              </svg>
            </button>
          </div>
        </header>

        {menuOpen && (
          <div id="mobile-menu" className="space-y-4 border-b border-slate-200 bg-white px-4 py-3 lg:hidden">
            {navigation}
            {userBox}
          </div>
        )}

        <main className="flex-1 px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
          {/* Mismo ancho máximo y alineación en todas las páginas: el título no salta al navegar. */}
          <div className="mx-auto w-full max-w-7xl">
            <Outlet />
          </div>
        </main>
      </div>
    </div>
  );
}

function Brand() {
  return (
    <div className="flex items-center gap-2">
      <img src="/favicon.svg" alt="" className="size-8" />
      <div>
        <p className="text-lg leading-tight font-bold tracking-tight text-slate-900">{es.app.name}</p>
        <p className="hidden text-xs text-slate-500 sm:block lg:hidden xl:block">ITSM</p>
      </div>
    </div>
  );
}
