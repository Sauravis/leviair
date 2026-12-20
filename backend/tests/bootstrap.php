<?php

declare(strict_types=1);

use Phinx\Console\PhinxApplication;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

require dirname(__DIR__) . '/vendor/autoload.php';

// Sesiones de las pruebas en el directorio temporal (no en el volumen de la aplicación).
ini_set('session.save_path', sys_get_temp_dir());

// Esquema de la base de datos de pruebas siempre al día. Cada prueba de base de
// datos se ejecuta dentro de una transacción que se revierte al terminar.
$phinx = new PhinxApplication();
$phinx->setAutoExit(false);
$output = new BufferedOutput();
$exitCode = $phinx->run(new ArrayInput([
    'command' => 'migrate',
    '--environment' => 'testing',
    '--configuration' => dirname(__DIR__) . '/phinx.php',
]), $output);

if ($exitCode !== 0) {
    fwrite(STDERR, "No se pudo migrar la base de datos de pruebas:\n" . $output->fetch());
    exit(1);
}
