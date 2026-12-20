import { Link } from 'react-router';

import { es } from '@/i18n/es';

export function ForbiddenPage() {
  return (
    <div className="mx-auto max-w-md py-16 text-center">
      <p className="text-sm font-semibold text-red-700">403</p>
      <h1 className="mt-2 text-2xl font-semibold text-slate-900">{es.forbidden.title}</h1>
      <p className="mt-2 text-slate-600">{es.forbidden.description}</p>
      <Link
        to="/"
        className="mt-6 inline-block rounded-md bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
      >
        {es.forbidden.backHome}
      </Link>
    </div>
  );
}
