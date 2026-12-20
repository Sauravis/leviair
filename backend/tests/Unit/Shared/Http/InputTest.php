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
}
