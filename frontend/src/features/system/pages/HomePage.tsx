import { Link } from 'react-router';

import { visibleNavItems } from '@/app/navigation';
import { useAuth } from '@/features/auth/api';
import { es } from '@/i18n/es';

import { SystemStatusCard } from '../components/SystemStatusCard';

export function HomePage() {
  const { user, can } = useAuth();
  const shortcuts = visibleNavItems(can).filter((item) => item.to !== '/');

  return (
    <div className="mx-auto max-w-3xl space-y-6">
      <header>
        <h1 className="text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl">
          {es.home.greeting(user?.name ?? '')}
        </h1>
        {user && <p className="mt-2 text-slate-600">{es.home.roleLine(user.role.name)}</p>}
        <p className="mt-1 text-slate-600">{es.home.intro}</p>
      </header>

      <section aria-labelledby="shortcuts-title">
        <h2 id="shortcuts-title" className="text-base font-semibold text-slate-900">
          {es.home.shortcuts}
        </h2>
        <ul className="mt-3 grid gap-3 sm:grid-cols-2">
          {shortcuts.map((item) => (
            <li key={item.to}>
              <Link
                to={item.to}
                className="block rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-medium text-slate-800 shadow-sm hover:border-blue-300 hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-blue-600"
              >
                {item.label}
              </Link>
            </li>
          ))}
        </ul>
      </section>

      <SystemStatusCard />
    </div>
  );
}
