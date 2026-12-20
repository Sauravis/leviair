import { es } from '@/i18n/es';

import { SystemStatusCard } from '../components/SystemStatusCard';

export function HomePage() {
  return (
    <div className="mx-auto max-w-3xl space-y-6">
      <header>
        <h1 className="text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl">{es.home.title}</h1>
        <p className="mt-2 text-slate-600">{es.home.intro}</p>
      </header>
      <SystemStatusCard />
    </div>
  );
}
