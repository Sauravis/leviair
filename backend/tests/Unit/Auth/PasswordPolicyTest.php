<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Auth;

use Leviair\Auth\Domain\PasswordPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validas(): iterable
    {
        yield 'frase larga' => ['caballo grapa batería correcta'];
        yield 'exactamente 12' => ['Abcdefghijk1'];
        yield 'con acentos' => ['Contraseña.Ñandú.2026'];
        yield '128 caracteres' => [str_repeat('abcd', 32)];
    }

    #[Test]
    #[DataProvider('validas')]
    public function acepta_contrasenas_validas(string $password): void
    {
        self::assertNull(PasswordPolicy::violation($password, 'ana@leviair.test'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function noValidas(): iterable
    {
        yield 'corta' => ['Abc.123', 'al menos 12'];
        yield '11 caracteres' => ['Abcdefghij1', 'al menos 12'];
        yield 'larga' => [str_repeat('abcd', 32) . 'x', '128'];
        yield 'igual al correo' => ['ANA@leviair.test', 'correo'];
        yield 'repetitiva' => ['aaaaaaaaaaaaaaaa', 'simple'];
        yield 'pocos caracteres distintos' => ['abcabcabcabcabc', 'simple'];
    }

    #[Test]
    #[DataProvider('noValidas')]
    public function rechaza_contrasenas_debiles(string $password, string $expectedMessage): void
    {
        self::assertStringContainsString($expectedMessage, (string) PasswordPolicy::violation($password, 'ana@leviair.test'));
    }
}
