<?php

declare(strict_types=1);

use Leviair\Assets\Controller\AssetController;
use Leviair\Assets\Controller\CatalogController;
use Leviair\Audit\AuditController;
use Leviair\Auth\Controller\AuthController;
use Leviair\Auth\Domain\Permission;
use Leviair\Auth\Middleware\AuthenticateMiddleware;
use Leviair\Auth\Middleware\CsrfMiddleware;
use Leviair\Auth\Middleware\RequirePermission;
use Leviair\Notifications\NotificationController;
use Leviair\Shared\Health\HealthController;
use Leviair\Sla\Controller\SlaController;
use Leviair\Tickets\Controller\CategoryController;
use Leviair\Tickets\Controller\TicketController;
use Leviair\Users\Controller\OrganizationController;
use Leviair\Users\Controller\UserController;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/*
 * Rutas de la API. Todas cuelgan de /api/v1.
 *
 * Nota: los closures de $app->group() no pueden ser "static" (Slim los vincula al contenedor).
 */
return static function (App $app): void {
    $app->group('/api/v1', function (RouteCollectorProxy $api): void {
        // --- Públicas ---------------------------------------------------------
        $api->get('/health', HealthController::class);
        $api->post('/auth/login', [AuthController::class, 'login']);
        $api->post('/auth/password/forgot', [AuthController::class, 'forgotPassword']);
        $api->post('/auth/password/reset', [AuthController::class, 'resetPassword']);

        // --- Autenticadas (sesión válida + CSRF en métodos que modifican) ------
        $api->group('', function (RouteCollectorProxy $auth): void {
            $auth->get('/auth/me', [AuthController::class, 'me']);
            $auth->post('/auth/logout', [AuthController::class, 'logout']);
            $auth->put('/auth/password', [AuthController::class, 'changePassword']);

            $auth->get('/roles', [OrganizationController::class, 'roles'])
                ->add(new RequirePermission(Permission::USERS_VIEW));

            // Usuarios
            $auth->get('/users', [UserController::class, 'index'])
                ->add(new RequirePermission(Permission::USERS_VIEW));
            $auth->get('/users/{id:[0-9]+}', [UserController::class, 'show'])
                ->add(new RequirePermission(Permission::USERS_VIEW));
            $auth->post('/users', [UserController::class, 'store'])
                ->add(new RequirePermission(Permission::USERS_MANAGE));
            $auth->patch('/users/{id:[0-9]+}', [UserController::class, 'update'])
                ->add(new RequirePermission(Permission::USERS_MANAGE));
            $auth->put('/users/{id:[0-9]+}/password', [UserController::class, 'setPassword'])
                ->add(new RequirePermission(Permission::USERS_MANAGE));
            $auth->post('/users/{id:[0-9]+}/sessions/revoke', [UserController::class, 'revokeSessions'])
                ->add(new RequirePermission(Permission::USERS_MANAGE));

            // Departamentos (lectura para quien gestiona usuarios o departamentos)
            $auth->get('/departments', [OrganizationController::class, 'departments'])
                ->add(new RequirePermission(Permission::USERS_VIEW, Permission::DEPARTMENTS_MANAGE));
            $auth->post('/departments', [OrganizationController::class, 'createDepartment'])
                ->add(new RequirePermission(Permission::DEPARTMENTS_MANAGE));
            $auth->patch('/departments/{id:[0-9]+}', [OrganizationController::class, 'updateDepartment'])
                ->add(new RequirePermission(Permission::DEPARTMENTS_MANAGE));
            $auth->delete('/departments/{id:[0-9]+}', [OrganizationController::class, 'deleteDepartment'])
                ->add(new RequirePermission(Permission::DEPARTMENTS_MANAGE));

            // Grupos de soporte
            $auth->get('/support-groups', [OrganizationController::class, 'groups'])
                ->add(new RequirePermission(Permission::USERS_VIEW, Permission::GROUPS_MANAGE));
            $auth->post('/support-groups', [OrganizationController::class, 'createGroup'])
                ->add(new RequirePermission(Permission::GROUPS_MANAGE));
            $auth->patch('/support-groups/{id:[0-9]+}', [OrganizationController::class, 'updateGroup'])
                ->add(new RequirePermission(Permission::GROUPS_MANAGE));
            $auth->delete('/support-groups/{id:[0-9]+}', [OrganizationController::class, 'deleteGroup'])
                ->add(new RequirePermission(Permission::GROUPS_MANAGE));

            // Tickets. La ruta exige el permiso general; el servicio comprueba además
            // el acceso a cada ticket concreto (solicitante, grupo, responsable o supervisión).
            $tickets = new RequirePermission(Permission::TICKETS_CREATE);
            $handlers = new RequirePermission(Permission::TICKETS_HANDLE, Permission::TICKETS_VIEW_ALL);
            $auth->get('/tickets', [TicketController::class, 'index'])->add($tickets);
            $auth->post('/tickets', [TicketController::class, 'store'])->add($tickets);
            $auth->get('/tickets/catalog', [TicketController::class, 'catalog'])->add($tickets);
            $auth->get('/tickets/queues', [TicketController::class, 'queues'])->add($handlers);
            $auth->get('/tickets/workload', [TicketController::class, 'workload'])->add(new RequirePermission(Permission::TICKETS_VIEW_ALL));
            $auth->get('/tickets/assignees', [TicketController::class, 'assignees'])->add($handlers);
            $auth->get('/tickets/requesters', [TicketController::class, 'requesters'])->add($handlers);
            $auth->get('/tickets/{id:[0-9]+}', [TicketController::class, 'show'])->add($tickets);
            $auth->patch('/tickets/{id:[0-9]+}', [TicketController::class, 'update'])->add($tickets);
            $auth->post('/tickets/{id:[0-9]+}/status', [TicketController::class, 'changeStatus'])->add($tickets);
            $auth->post('/tickets/{id:[0-9]+}/comments', [TicketController::class, 'comment'])->add($tickets);
            $auth->post('/tickets/{id:[0-9]+}/attachments', [TicketController::class, 'upload'])->add($tickets);
            $auth->get('/tickets/{id:[0-9]+}/attachments/{attachmentId:[0-9]+}', [TicketController::class, 'download'])->add($tickets);
            $auth->post('/tickets/{id:[0-9]+}/assets', [TicketController::class, 'linkAsset'])->add($tickets);
            $auth->delete('/tickets/{id:[0-9]+}/assets/{assetId:[0-9]+}', [TicketController::class, 'unlinkAsset'])->add($tickets);

            // Categorías de tickets (administración)
            $categories = new RequirePermission(Permission::CATEGORIES_MANAGE);
            $auth->get('/ticket-categories', [CategoryController::class, 'index'])->add($categories);
            $auth->post('/ticket-categories', [CategoryController::class, 'store'])->add($categories);
            $auth->patch('/ticket-categories/{id:[0-9]+}', [CategoryController::class, 'update'])->add($categories);
            $auth->delete('/ticket-categories/{id:[0-9]+}', [CategoryController::class, 'delete'])->add($categories);

            // SLA: la matriz y los objetivos los consulta el soporte; solo la administración los cambia.
            $auth->get('/sla/policies', [SlaController::class, 'index'])
                ->add(new RequirePermission(Permission::TICKETS_HANDLE, Permission::TICKETS_VIEW_ALL, Permission::SLA_MANAGE));
            $auth->patch('/sla/policies/{code:P[1-9]}', [SlaController::class, 'update'])
                ->add(new RequirePermission(Permission::SLA_MANAGE));

            // Inventario. Los equipos propios los consulta cualquier sesión; el resto exige
            // permisos del inventario (reparar y retirar se distinguen además en el servicio).
            $assetsView = new RequirePermission(Permission::ASSETS_VIEW);
            $assetsManage = new RequirePermission(Permission::ASSETS_MANAGE);
            $auth->get('/assets/mine', [AssetController::class, 'mine']);
            $auth->get('/assets', [AssetController::class, 'index'])->add($assetsView);
            $auth->get('/assets/catalog', [AssetController::class, 'catalog'])->add($assetsView);
            $auth->get('/assets/assignable-users', [AssetController::class, 'assignableUsers'])->add($assetsManage);
            $auth->get('/assets/{id:[0-9]+}', [AssetController::class, 'show'])->add($assetsView);
            $auth->post('/assets', [AssetController::class, 'store'])->add($assetsManage);
            $auth->patch('/assets/{id:[0-9]+}', [AssetController::class, 'update'])->add($assetsManage);
            $auth->post('/assets/{id:[0-9]+}/assign', [AssetController::class, 'assign'])->add($assetsManage);
            $auth->post('/assets/{id:[0-9]+}/return', [AssetController::class, 'return'])->add($assetsManage);
            $auth->post('/assets/{id:[0-9]+}/status', [AssetController::class, 'changeStatus'])
                ->add(new RequirePermission(Permission::ASSETS_REPAIR, Permission::ASSETS_MANAGE));

            // Categorías de activos y ubicaciones (administración)
            $assetCatalogs = new RequirePermission(Permission::ASSET_CATALOGS_MANAGE);
            foreach (['/asset-categories' => 'categories', '/locations' => 'locations'] as $path => $catalog) {
                $auth->get($path, [CatalogController::class, 'index'])->add($assetCatalogs)->setArgument('catalog', $catalog);
                $auth->post($path, [CatalogController::class, 'store'])->add($assetCatalogs)->setArgument('catalog', $catalog);
                $auth->patch($path . '/{id:[0-9]+}', [CatalogController::class, 'update'])->add($assetCatalogs)->setArgument('catalog', $catalog);
                $auth->delete($path . '/{id:[0-9]+}', [CatalogController::class, 'delete'])->add($assetCatalogs)->setArgument('catalog', $catalog);
            }

            // Registro de auditoría (solo lectura, administración)
            $auditView = new RequirePermission(Permission::AUDIT_VIEW);
            $auth->get('/audit', [AuditController::class, 'index'])->add($auditView);
            $auth->get('/audit/catalog', [AuditController::class, 'catalog'])->add($auditView);
            $auth->get('/audit/{id:[0-9]+}', [AuditController::class, 'show'])->add($auditView);

            // Notificaciones propias (cualquier sesión)
            $auth->get('/notifications', [NotificationController::class, 'index']);
            $auth->get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
            $auth->post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
            $auth->post('/notifications/{id:[0-9]+}/read', [NotificationController::class, 'markRead']);
        })
            // Orden de ejecución: Authenticate (último añadido) → Csrf → ruta.
            ->add(CsrfMiddleware::class)
            ->add(AuthenticateMiddleware::class);
    });
};
