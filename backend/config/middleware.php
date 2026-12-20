<?php

declare(strict_types=1);

use Leviair\Shared\Config\Settings;
use Leviair\Shared\Http\JsonErrorHandler;
use Leviair\Shared\Http\Middleware\RequestGuardMiddleware;
use Leviair\Shared\Session\SessionMiddleware;
use Psr\Container\ContainerInterface;
use Slim\App;

/*
 * Pila de middleware global. Slim ejecuta en orden inverso al de registro.
 * De fuera hacia dentro:
 *
 *   SessionMiddleware → ErrorMiddleware → RequestGuard → Routing → BodyParsing → (ruta)
 *
 * La sesión es la capa más externa para que también las respuestas de error
 * (p. ej. 401 por sesión caducada) puedan borrar la cookie.
 */
return static function (App $app): void {
    $container = $app->getContainer();
    assert($container instanceof ContainerInterface);

    $settings = $container->get(Settings::class);
    assert($settings instanceof Settings);

    $app->addBodyParsingMiddleware();
    $app->addRoutingMiddleware();
    $app->add(RequestGuardMiddleware::class);

    $errorMiddleware = $app->addErrorMiddleware($settings->debug, true, $settings->debug);
    $errorMiddleware->setDefaultErrorHandler($container->get(JsonErrorHandler::class));

    $app->add(SessionMiddleware::class);
};
