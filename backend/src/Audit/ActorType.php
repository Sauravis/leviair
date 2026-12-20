<?php

declare(strict_types=1);

namespace Leviair\Audit;

/**
 * Quién origina una entrada de auditoría.
 */
enum ActorType: string
{
    /** Un usuario con sesión iniciada (o que demuestra su identidad, como al restablecer la contraseña). */
    case User = 'user';

    /** El propio sistema: worker, tareas periódicas, consola y automatismos. */
    case System = 'system';

    /** Una petición sin identidad comprobada: inicios de sesión fallidos o solicitudes de recuperación. */
    case Anonymous = 'anonymous';

    /** Las entradas anteriores a la fase 5 no guardaban el tipo: sin autor eran del sistema. */
    public static function resolve(?string $stored, ?int $userId): self
    {
        return self::tryFrom((string) $stored) ?? ($userId === null ? self::System : self::User);
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn(self $type): string => $type->value, self::cases());
    }
}
