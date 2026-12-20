import { useState } from 'react';
import { NavLink, Outlet } from 'react-router';

import { es } from '@/i18n/es';

/**
 * Layout base responsive: barra lateral en escritorio y menú desplegable en móvil.
 * Los elementos de navegación por rol se añaden en la fase 1.
 */
export function AppLayout() {
  const [menuOpen, setMenuOpen] = useState(false);

  const navItems = [{ to: '/', label: es.nav.home }];

  const navigation = (
    <nav aria-label="Principal" className="space-y-1">
      {navItems.map((item) => (
        <NavLink
          key={item.to}
          to={item.to}
          end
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

  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
      <aside className="hidden border-r border-slate-200 bg-white px-4 py-6 lg:block">
        <Brand />
        <div className="mt-8">{navigation}</div>
      </aside>

      <div className="flex min-h-dvh flex-col">
        <header className="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3 lg:hidden">
          <Brand />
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
        </header>

        {menuOpen && (
          <div id="mobile-menu" className="border-b border-slate-200 bg-white px-4 py-3 lg:hidden">
            {navigation}
          </div>
        )}

        <main className="flex-1 px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
          <Outlet />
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
