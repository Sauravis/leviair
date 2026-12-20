<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Shared\Http;

use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\Input;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class InputTest extends TestCase
{
    #[Test]
    public function recorta_textos_y_normaliza_correos(): void
    {
        $input = new Input(['name' => '  Ana  ', 'email' => ' ANA@Leviair.Test ']);

        self::assertSame('Ana', $input->string('name', 10));
        self::assertSame('ana@leviair.test', $input->email('email'));
        self::assertFalse($input->hasErrors());
    }

    #[Test]
    public function acumula_todos_los_errores_por_campo(): void
    {
        $input = new Input(['name' => str_repeat('x', 11), 'email' => 'no', 'age' => '3', 'groups' => [1, 'a'], 'active' => 'sí']);

        $input->string('name', 10);
        $input->email('email');
        $input->int('age');
        $input->intList('groups');
        $input->bool('active');
        $input->string('missing', 10);

        try {
            $input->validate();
            self::fail('Debía lanzar una excepción de validación.');
        } catch (ApiException $e) {
            self::assertSame(422, $e->status);
            self::assertSame(['name', 'email', 'age', 'groups', 'active', 'missing'], array_keys((array) ($e->details['fields'] ?? [])));
        }
    }

    #[Test]
    public function los_campos_opcionales_ausentes_devuelven_null_sin_error(): void
    {
        $input = new Input([]);

        self::assertNull($input->string('phone', 30, required: false));
        self::assertNull($input->int('departmentId', required: false));
        self::assertNull($input->intList('groupIds', required: false));
        self::assertNull($input->bool('isActive', required: false));
        self::assertFalse($input->hasErrors());
    }

    #[Test]
    public function elimina_duplicados_en_listas(): void
    {
        self::assertSame([3, 1], (new Input(['ids' => [3, 1, 3]]))->intList('ids'));
    }

    #[Test]
    public function oneof_solo_acepta_valores_permitidos(): void
    {
        $input = new Input(['role' => 'root']);

        self::assertNull($input->oneOf('role', ['user', 'admin']));
        self::assertTrue($input->hasErrors());
    }

    #[Test]
    public function valida_fechas_de_calendario_reales(): void
    {
        $input = new Input(['ok' => '2026-02-28', 'leap' => '2026-02-29', 'format' => '28/02/2026', 'empty' => '']);

        self::assertSame('2026-02-28', $input->date('ok'));
        self::assertNull($input->date('leap'));
        self::assertNull($input->date('format'));
        self::assertNull($input->date('empty', required: false));
        self::assertNull($input->date('missing', required: false));

        try {
            $input->validate();
            self::fail('Debía lanzar una excepción de validación.');
        } catch (ApiException $e) {
            self::assertSame(['leap', 'format'], array_keys((array) ($e->details['fields'] ?? [])));
        }
    }

    #[Test]
    public function valida_importes_con_dos_decimales_como_maximo(): void
    {
        $input = new Input(['int' => 1200, 'float' => 1249.9, 'cents' => 0.1 + 0.2, 'negative' => -1, 'decimals' => 10.005, 'text' => '10', 'big' => 1000]);

        self::assertSame('1200.00', $input->amount('int', 5000));
        self::assertSame('1249.90', $input->amount('float', 5000));
        self::assertSame('0.30', $input->amount('cents', 5000));
        self::assertNull($input->amount('negative', 5000));
        self::assertNull($input->amount('decimals', 5000));
        self::assertNull($input->amount('text', 5000));
        self::assertNull($input->amount('big', 999.99));
        self::assertNull($input->amount('missing', 5000, required: false));

        try {
            $input->validate();
            self::fail('Debía lanzar una excepción de validación.');
        } catch (ApiException $e) {
            self::assertSame(['negative', 'decimals', 'text', 'big'], array_keys((array) ($e->details['fields'] ?? [])));
        }
    }
}
