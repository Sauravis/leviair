<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Tickets;

use Leviair\Tickets\Domain\TicketStatus;
use Leviair\Tickets\Domain\TicketType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TicketDomainTest extends TestCase
{
    #[Test]
    public function el_codigo_se_deriva_del_tipo_y_del_id(): void
    {
        self::assertSame('INC-000042', TicketType::Incident->codeFor(42));
        self::assertSame('SOL-001234', TicketType::Request->codeFor(1234));
    }

    /**
     * @return iterable<string, array{string, int|null}>
     */
    public static function codigos(): iterable
    {
        yield 'código completo' => ['INC-000042', 42];
        yield 'minúsculas sin ceros' => ['sol-42', 42];
        yield 'sin guion' => ['INC42', 42];
        yield 'con almohadilla' => ['#42', 42];
        yield 'solo número' => ['42', 42];
        yield 'con espacios' => ['  INC-7  ', 7];
        yield 'texto' => ['impresora', null];
        yield 'cero' => ['INC-000000', null];
        yield 'prefijo desconocido' => ['ABC-12', null];
    }

    #[Test]
    #[DataProvider('codigos')]
    public function reconoce_codigos_en_la_busqueda(string $text, ?int $id): void
    {
        self::assertSame($id, TicketType::idFromCode($text));
    }

    #[Test]
    public function resuelto_y_cerrado_no_son_estados_abiertos(): void
    {
        self::assertSame(['new', 'assigned', 'in_progress', 'pending', 'reopened'], TicketStatus::openCodes());
    }

    #[Test]
    public function cerrado_es_definitivo_y_new_o_assigned_no_son_destinos_manuales(): void
    {
        self::assertSame([], TicketStatus::Closed->staffTargets());

        foreach (TicketStatus::cases() as $status) {
            self::assertNotContains(TicketStatus::New, $status->staffTargets());
            self::assertNotContains(TicketStatus::Assigned, $status->staffTargets());
        }
    }

    #[Test]
    public function resolver_y_reabrir_exigen_comentario(): void
    {
        $withComment = array_filter(TicketStatus::cases(), static fn(TicketStatus $status): bool => $status->requiresComment());

        self::assertSame([TicketStatus::Resolved, TicketStatus::Reopened], array_values($withComment));
    }
}
