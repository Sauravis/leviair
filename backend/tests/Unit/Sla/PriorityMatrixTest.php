<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Sla;

use Leviair\Sla\Domain\Level;
use Leviair\Sla\Domain\PriorityMatrix;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PriorityMatrixTest extends TestCase
{
    /**
     * @return iterable<string, array{Level, Level, string}>
     */
    public static function combinations(): iterable
    {
        yield 'alto × alta' => [Level::High, Level::High, 'P1'];
        yield 'alto × media' => [Level::High, Level::Medium, 'P2'];
        yield 'alto × baja' => [Level::High, Level::Low, 'P3'];
        yield 'medio × alta' => [Level::Medium, Level::High, 'P2'];
        yield 'medio × media' => [Level::Medium, Level::Medium, 'P3'];
        yield 'medio × baja' => [Level::Medium, Level::Low, 'P4'];
        yield 'bajo × alta' => [Level::Low, Level::High, 'P3'];
        yield 'bajo × media' => [Level::Low, Level::Medium, 'P4'];
        yield 'bajo × baja' => [Level::Low, Level::Low, 'P4'];
    }

    #[Test]
    #[DataProvider('combinations')]
    public function calcula_la_prioridad_con_impacto_y_urgencia(Level $impact, Level $urgency, string $priority): void
    {
        self::assertSame($priority, PriorityMatrix::priorityFor($impact, $urgency));
    }

    #[Test]
    public function la_tabla_cubre_todas_las_combinaciones(): void
    {
        $table = PriorityMatrix::table();

        self::assertSame(Level::codes(), array_keys($table));
        foreach ($table as $row) {
            self::assertSame(Level::codes(), array_keys($row));
        }
    }

    #[Test]
    public function la_combinacion_por_defecto_es_p3(): void
    {
        // Un ticket del portal (sin impacto ni urgencia) conserva la prioridad media de la fase 2.
        self::assertSame('P3', PriorityMatrix::priorityFor(Level::Medium, Level::Medium));
    }
}
