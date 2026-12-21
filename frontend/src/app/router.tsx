import { createBrowserRouter, type RouteObject } from 'react-router';

import { AssetCatalogPage } from '@/features/assets/pages/AssetCatalogPage';
import { AssetCreatePage } from '@/features/assets/pages/AssetCreatePage';
import { AssetDetailPage } from '@/features/assets/pages/AssetDetailPage';
import { AssetsListPage } from '@/features/assets/pages/AssetsListPage';
import { MyAssetsPage } from '@/features/assets/pages/MyAssetsPage';
import { AuditEntryPage } from '@/features/audit/pages/AuditEntryPage';
import { AuditLogPage } from '@/features/audit/pages/AuditLogPage';
import { GuestOnly, RequireAuth, RequirePermission } from '@/features/auth/components/guards';
import { SessionWatcher } from '@/features/auth/components/SessionWatcher';
import { AccountPage } from '@/features/auth/pages/AccountPage';
import { ForgotPasswordPage } from '@/features/auth/pages/ForgotPasswordPage';
import { LoginPage } from '@/features/auth/pages/LoginPage';
import { ResetPasswordPage } from '@/features/auth/pages/ResetPasswordPage';
import { NotificationsPage } from '@/features/notifications/pages/NotificationsPage';
import { SlaPoliciesPage } from '@/features/sla/pages/SlaPoliciesPage';
import { HomePage } from '@/features/system/pages/HomePage';
import { CategoriesPage } from '@/features/tickets/pages/CategoriesPage';
import { TicketCreatePage } from '@/features/tickets/pages/TicketCreatePage';
import { TicketDetailPage } from '@/features/tickets/pages/TicketDetailPage';
import { TicketsListPage } from '@/features/tickets/pages/TicketsListPage';
import { DepartmentsPage } from '@/features/users/pages/DepartmentsPage';
import { GroupsPage } from '@/features/users/pages/GroupsPage';
import { UserCreatePage } from '@/features/users/pages/UserCreatePage';
import { UserDetailPage } from '@/features/users/pages/UserDetailPage';
import { UsersListPage } from '@/features/users/pages/UsersListPage';
import { Permission } from '@/lib/permissions';

import { AppLayout } from './layouts/AppLayout';
import { NotFoundPage } from './pages/NotFoundPage';

export const routes: RouteObject[] = [
  {
    element: <SessionWatcher />,
    children: [
      {
        element: <GuestOnly />,
        children: [
          { path: 'login', element: <LoginPage /> },
          { path: 'recuperar-contrasena', element: <ForgotPasswordPage /> },
          { path: 'restablecer-contrasena', element: <ResetPasswordPage /> },
        ],
      },
      {
        element: <RequireAuth />,
        children: [
          {
            element: <AppLayout />,
            children: [
              { index: true, element: <HomePage /> },
              { path: 'cuenta', element: <AccountPage /> },
              { path: 'notificaciones', element: <NotificationsPage /> },
              { path: 'mis-equipos', element: <MyAssetsPage /> },
              {
                path: 'activos',
                element: <RequirePermission anyOf={[Permission.AssetsView]} />,
                children: [
                  { index: true, element: <AssetsListPage /> },
                  { path: ':id', element: <AssetDetailPage /> },
                  {
                    element: <RequirePermission anyOf={[Permission.AssetsManage]} />,
                    children: [{ path: 'nuevo', element: <AssetCreatePage /> }],
                  },
                ],
              },
              {
                element: <RequirePermission anyOf={[Permission.AssetCatalogsManage]} />,
                children: [
                  { path: 'categorias-activos', element: <AssetCatalogPage key="categories" kind="categories" /> },
                  { path: 'ubicaciones', element: <AssetCatalogPage key="locations" kind="locations" /> },
                ],
              },
              {
                path: 'tickets',
                element: <RequirePermission anyOf={[Permission.TicketsCreate]} />,
                children: [
                  { index: true, element: <TicketsListPage /> },
                  { path: 'nuevo', element: <TicketCreatePage /> },
                  { path: ':id', element: <TicketDetailPage /> },
                ],
              },
              {
                path: 'usuarios',
                element: <RequirePermission anyOf={[Permission.UsersView]} />,
                children: [
                  { index: true, element: <UsersListPage /> },
                  { path: ':id', element: <UserDetailPage /> },
                  {
                    element: <RequirePermission anyOf={[Permission.UsersManage]} />,
                    children: [{ path: 'nuevo', element: <UserCreatePage /> }],
                  },
                ],
              },
              {
                element: <RequirePermission anyOf={[Permission.DepartmentsManage]} />,
                children: [{ path: 'departamentos', element: <DepartmentsPage /> }],
              },
              {
                element: <RequirePermission anyOf={[Permission.GroupsManage]} />,
                children: [{ path: 'grupos', element: <GroupsPage /> }],
              },
              {
                element: <RequirePermission anyOf={[Permission.CategoriesManage]} />,
                children: [{ path: 'categorias', element: <CategoriesPage /> }],
              },
              {
                element: <RequirePermission anyOf={[Permission.SlaManage, Permission.TicketsViewAll, Permission.TicketsHandle]} />,
                children: [{ path: 'sla', element: <SlaPoliciesPage /> }],
              },
              {
                path: 'auditoria',
                element: <RequirePermission anyOf={[Permission.AuditView]} />,
                children: [
                  { index: true, element: <AuditLogPage /> },
                  { path: ':id', element: <AuditEntryPage /> },
                ],
              },
              { path: '*', element: <NotFoundPage /> },
            ],
          },
        ],
      },
    ],
  },
];

export function createRouter() {
  return createBrowserRouter(routes);
}
