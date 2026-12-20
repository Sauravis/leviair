<?php

declare(strict_types=1);

use Leviair\Shared\Health\HealthController;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/*
 * Rutas de la API. Todas cuelgan de /api/v1.
 */
return static function (App $app): void {
    // No usar "static": Slim vincula el closure del grupo al contenedor.
    $app->group('/api/v1', function (RouteCollectorProxy $api): void {
        $api->get('/health', HealthController::class);
    });
};
