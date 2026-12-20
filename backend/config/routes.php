<?php

declare(strict_types=1);

use Leviair\Auth\Controller\AuthController;
use Leviair\Auth\Domain\Permission;
use Leviair\Auth\Middleware\AuthenticateMiddleware;
use Leviair\Auth\Middleware\CsrfMiddleware;
use Leviair\Auth\Middleware\RequirePermission;
use Leviair\Shared\Health\HealthController;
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
        })
            // Orden de ejecución: Authenticate (último añadido) → Csrf → ruta.
            ->add(CsrfMiddleware::class)
            ->add(AuthenticateMiddleware::class);
    });
};
