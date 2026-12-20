<?php

declare(strict_types=1);

namespace Leviair;

use DI\Container;
use DI\ContainerBuilder;
use Slim\App;
use Slim\Factory\AppFactory;

/**
 * Construye la aplicación Slim. Lo usan public/index.php y las pruebas de API.
 */
final class Kernel
{
    /**
     * @param array<string, mixed> $overrides definiciones del contenedor que reemplazan a las por defecto (pruebas)
     *
     * @return App<Container>
     */
    public static function create(array $overrides = []): App
    {
        $configDir = dirname(__DIR__) . '/config';

        $builder = new ContainerBuilder();
        $builder->useAutowiring(true);
        $builder->addDefinitions(require $configDir . '/container.php');

        if ($overrides !== []) {
            $builder->addDefinitions($overrides);
        }

        $container = $builder->build();

        $app = AppFactory::createFromContainer($container);

        (require $configDir . '/middleware.php')($app);
        (require $configDir . '/routes.php')($app);

        return $app;
    }
}
