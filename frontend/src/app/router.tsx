import { createBrowserRouter, type RouteObject } from 'react-router';

import { HomePage } from '@/features/system/pages/HomePage';

import { AppLayout } from './layouts/AppLayout';
import { NotFoundPage } from './pages/NotFoundPage';

export const routes: RouteObject[] = [
  {
    element: <AppLayout />,
    children: [
      { index: true, element: <HomePage /> },
      { path: '*', element: <NotFoundPage /> },
    ],
  },
];

export function createRouter() {
  return createBrowserRouter(routes);
}
