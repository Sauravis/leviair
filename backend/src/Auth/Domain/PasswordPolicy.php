<?php

declare(strict_types=1);

namespace Leviair\Auth\Domain;

/**
 * Política de contraseñas basada en longitud (recomendación NIST SP 800-63B):
 * mínimo 12 caracteres, máximo 128, distinta del correo y no trivial.
 */
final class PasswordPolicy
{
    public const int MIN_LENGTH = 12;
    public const int MAX_LENGTH = 128;

    /**
     * @return string|null mensaje de error, o null si la contraseña es válida
     */
    public static function violation(string $password, ?string $email = null): ?string
    {
        $length = mb_strlen($password);

        if ($length < self::MIN_LENGTH) {
            return sprintf('Debe tener al menos %d caracteres.', self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            return sprintf('No puede superar los %d caracteres.', self::MAX_LENGTH);
        }

        if ($email !== null && mb_strtolower($password) === mb_strtolower($email)) {
            return 'No puede ser igual al correo electrónico.';
        }

        if (count(array_unique(mb_str_split($password))) < 4) {
            return 'Es demasiado simple: usa más caracteres distintos.';
        }

        return null;
    }
}
