<?php

declare(strict_types=1);

namespace Leviair\Tickets\Domain;

/**
 * Incidencia: algo que funcionaba ha dejado de hacerlo. Solicitud: petición de algo nuevo.
 *
 * El código visible (INC-000042, SOL-000042) se deriva del tipo y del id: no se
 * guarda, así que siempre es único y coherente aunque el técnico reclasifique el ticket.
 */
enum TicketType: string
{
    case Incident = 'incident';
    case Request = 'request';

    public function prefix(): string
    {
        return match ($this) {
            self::Incident => 'INC',
            self::Request => 'SOL',
        };
    }

    public function codeFor(int $id): string
    {
        return sprintf('%s-%06d', $this->prefix(), $id);
    }

    /**
     * Id del ticket si el texto es un código (INC-000042, sol-42, #42 o 42).
     */
    public static function idFromCode(string $text): ?int
    {
        if (preg_match('/^(?:(?:INC|SOL)-?|#)?0*(\d{1,9})$/i', trim($text), $matches) !== 1) {
            return null;
        }

        $id = (int) $matches[1];

        return $id > 0 ? $id : null;
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn(self $type): string => $type->value, self::cases());
    }
}
