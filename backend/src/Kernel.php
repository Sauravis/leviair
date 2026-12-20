<?php

declare(strict_types=1);

namespace Leviair;

use DI\Container;
use DI\ContainerBuilder;
use Slim\App;
use Slim\Factory\AppFactory;

/**
 * Construye el contenedor y la aplicación Slim. Lo usan public/index.php,
 * bin/console y las pruebas de API.
 */
final class Kernel
{
    /**
     * @param array<string, mixed> $overrides definiciones que reemplazan a las por defecto (pruebas)
     */
    public static function container(array $overrides = []): Container
    {
        $builder = new ContainerBuilder();
        $builder->useAutowiring(true);
        $builder->addDefinitions(require self::configDir() . '/container.php');

        if ($overrides !== []) {
            $builder->addDefinitions($overrides);
        }

        return $builder->build();
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return App<Container>
     */
    public static function create(array $overrides = []): App
    {
        $app = AppFactory::createFromContainer(self::container($overrides));

        (require self::configDir() . '/middleware.php')($app);
        (require self::configDir() . '/routes.php')($app);

        return $app;
    }

    private static function configDir(): string
    {
        return dirname(__DIR__) . '/config';
    }
}
