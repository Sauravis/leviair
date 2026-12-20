<?php

declare(strict_types=1);

use Leviair\Shared\Config\Settings;
use Leviair\Shared\Http\JsonErrorHandler;
use Psr\Container\ContainerInterface;
use Slim\App;

/*
 * Pila de middleware. Slim ejecuta en orden inverso al de registro:
 * el último añadido (ErrorMiddleware) es el más externo.
 */
return static function (App $app): void {
    $container = $app->getContainer();
    assert($container instanceof ContainerInterface);

    $settings = $container->get(Settings::class);
    assert($settings instanceof Settings);

    $app->addBodyParsingMiddleware();
    $app->addRoutingMiddleware();

    $errorMiddleware = $app->addErrorMiddleware($settings->debug, true, $settings->debug);
    $errorMiddleware->setDefaultErrorHandler($container->get(JsonErrorHandler::class));
};
