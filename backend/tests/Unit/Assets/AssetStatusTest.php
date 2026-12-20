<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Assets;

use Leviair\Assets\Domain\AssetStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AssetStatusTest extends TestCase
{
    /**
     * @return iterable<string, array{AssetStatus, AssetStatus, bool, AssetStatus|null}>
     */
    public static function transitions(): iterable
    {
        // Enviar a reparación: desde disponible o asignado (conserva el responsable).
        yield 'disponible → reparación' => [AssetStatus::Available, AssetStatus::InRepair, false, AssetStatus::InRepair];
        yield 'asignado → reparación' => [AssetStatus::Assigned, AssetStatus::InRepair, true, AssetStatus::InRepair];
        yield 'reparación → reparación' => [AssetStatus::InRepair, AssetStatus::InRepair, false, null];
        yield 'retirado → reparación' => [AssetStatus::Retired, AssetStatus::InRepair, false, null];

        // Reparado: vuelve a su responsable si lo tiene.
        yield 'reparado con responsable' => [AssetStatus::InRepair, AssetStatus::Available, true, AssetStatus::Assigned];
        yield 'reparado sin responsable' => [AssetStatus::InRepair, AssetStatus::Available, false, AssetStatus::Available];
        yield 'asignado → disponible (se devuelve, no se repara)' => [AssetStatus::Assigned, AssetStatus::Available, true, null];
        yield 'disponible → disponible' => [AssetStatus::Available, AssetStatus::Available, false, null];

        // Retirar: solo sin responsable, y es definitivo.
        yield 'disponible → retirado' => [AssetStatus::Available, AssetStatus::Retired, false, AssetStatus::Retired];
        yield 'reparación sin responsable → retirado' => [AssetStatus::InRepair, AssetStatus::Retired, false, AssetStatus::Retired];
        yield 'reparación con responsable → retirado' => [AssetStatus::InRepair, AssetStatus::Retired, true, null];
        yield 'asignado → retirado' => [AssetStatus::Assigned, AssetStatus::Retired, true, null];
        yield 'retirado → retirado' => [AssetStatus::Retired, AssetStatus::Retired, false, null];

        // «Asignado» solo se alcanza con la acción de asignar.
        yield 'disponible → asignado' => [AssetStatus::Available, AssetStatus::Assigned, false, null];
    }

    #[Test]
    #[DataProvider('transitions')]
    public function aplica_el_ciclo_de_vida(AssetStatus $from, AssetStatus $requested, bool $hasAssignee, ?AssetStatus $expected): void
    {
        self::assertSame($expected, $from->after($requested, $hasAssignee));
    }

    #[Test]
    public function solo_se_entrega_un_equipo_disponible_o_ya_asignado(): void
    {
        self::assertTrue(AssetStatus::Available->isAssignable());
        self::assertTrue(AssetStatus::Assigned->isAssignable());
        self::assertFalse(AssetStatus::InRepair->isAssignable());
        self::assertFalse(AssetStatus::Retired->isAssignable());
    }

    #[Test]
    public function la_devolucion_deja_el_equipo_disponible_salvo_en_reparacion(): void
    {
        self::assertSame(AssetStatus::Available, AssetStatus::Assigned->afterReturn());
        self::assertSame(AssetStatus::InRepair, AssetStatus::InRepair->afterReturn());
    }

    #[Test]
    public function ofrece_los_cambios_de_estado_posibles(): void
    {
        self::assertSame([AssetStatus::InRepair, AssetStatus::Retired], AssetStatus::Available->targets(false));
        self::assertSame([AssetStatus::InRepair], AssetStatus::Assigned->targets(true));
        self::assertSame([AssetStatus::Available], AssetStatus::InRepair->targets(true));
        self::assertSame([AssetStatus::Available, AssetStatus::Retired], AssetStatus::InRepair->targets(false));
        self::assertSame([], AssetStatus::Retired->targets(false));
    }
}
