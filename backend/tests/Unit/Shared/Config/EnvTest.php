<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Shared\Config;

use Leviair\Shared\Config\Env;
use Leviair\Shared\Config\InvalidConfiguration;
use Leviair\Tests\Support\TemporaryEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    use TemporaryEnvironment;

    private const string KEY = 'LEVIAIR_TEST_VARIABLE';

    protected function tearDown(): void
    {
        $this->restoreEnv();
    }

    #[Test]
    public function devuelve_el_valor_por_defecto_si_la_variable_no_existe(): void
    {
        $this->setEnv(self::KEY, null);

        self::assertSame('defecto', Env::string(self::KEY, 'defecto'));
        self::assertTrue(Env::bool(self::KEY, true));
        self::assertSame(42, Env::int(self::KEY, 42));
    }

    #[Test]
    public function falla_si_falta_una_variable_obligatoria(): void
    {
        $this->setEnv(self::KEY, null);

        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage(self::KEY);

        Env::string(self::KEY);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function booleanos(): iterable
    {
        yield 'true' => ['true', true];
        yield 'false' => ['false', false];
        yield '1' => ['1', true];
        yield '0' => ['0', false];
        yield 'on' => ['on', true];
        yield 'off' => ['off', false];
    }

    #[Test]
    #[DataProvider('booleanos')]
    public function interpreta_booleanos(string $raw, bool $expected): void
    {
        $this->setEnv(self::KEY, $raw);

        self::assertSame($expected, Env::bool(self::KEY, !$expected));
    }

    #[Test]
    public function rechaza_booleanos_no_validos(): void
    {
        $this->setEnv(self::KEY, 'quizas');

        $this->expectException(InvalidConfiguration::class);

        Env::bool(self::KEY, false);
    }

    #[Test]
    public function rechaza_enteros_no_validos(): void
    {
        $this->setEnv(self::KEY, '12abc');

        $this->expectException(InvalidConfiguration::class);

        Env::int(self::KEY, 0);
    }
}
