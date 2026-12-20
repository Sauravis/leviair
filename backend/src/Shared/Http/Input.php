<?php

declare(strict_types=1);

namespace Leviair\Shared\Http;

use DateTimeImmutable;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Lectura tipada y validada del cuerpo JSON de una petición.
 *
 * Acumula los errores por campo y los lanza juntos con validate(), para que el
 * formulario pueda mostrarlos todos a la vez. Los campos ausentes devuelven null;
 * así sirve tanto para altas (campos obligatorios) como para PATCH (parciales).
 */
final class Input
{
    /** @var array<string, string> */
    private array $errors = [];

    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(private readonly array $data) {}

    public static function fromRequest(ServerRequestInterface $request): self
    {
        $body = $request->getParsedBody();

        return new self(is_array($body) ? $body : []);
    }

    public function has(string $field): bool
    {
        return array_key_exists($field, $this->data);
    }

    public function string(string $field, int $maxLength, bool $required = true): ?string
    {
        if (!$this->has($field) || $this->data[$field] === null) {
            if ($required) {
                $this->addError($field, 'Este campo es obligatorio.');
            }

            return null;
        }

        $value = $this->data[$field];
        if (!is_string($value)) {
            $this->addError($field, 'Debe ser un texto.');

            return null;
        }

        $value = trim($value);
        if ($value === '') {
            if ($required) {
                $this->addError($field, 'Este campo es obligatorio.');
            }

            return null;
        }

        if (mb_strlen($value) > $maxLength) {
            $this->addError($field, sprintf('No puede superar los %d caracteres.', $maxLength));

            return null;
        }

        return $value;
    }

    public function email(string $field, bool $required = true): ?string
    {
        $value = $this->string($field, 190, $required);
        if ($value === null) {
            return null;
        }

        $value = mb_strtolower($value);
        if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->addError($field, 'Introduce un correo electrónico válido.');

            return null;
        }

        return $value;
    }

    /**
     * Texto sin recortar (contraseñas): se validan los caracteres tal cual.
     */
    public function rawString(string $field, bool $required = true): ?string
    {
        $value = $this->data[$field] ?? null;

        if (!is_string($value) || $value === '') {
            if ($required || ($value !== null && $value !== '')) {
                $this->addError($field, 'Este campo es obligatorio.');
            }

            return null;
        }

        return $value;
    }

    public function int(string $field, bool $required = true): ?int
    {
        if (!$this->has($field) || $this->data[$field] === null) {
            if ($required) {
                $this->addError($field, 'Este campo es obligatorio.');
            }

            return null;
        }

        $value = $this->data[$field];
        if (!is_int($value) || $value < 1) {
            $this->addError($field, 'Valor no válido.');

            return null;
        }

        return $value;
    }

    public function bool(string $field, bool $required = true): ?bool
    {
        if (!$this->has($field)) {
            if ($required) {
                $this->addError($field, 'Este campo es obligatorio.');
            }

            return null;
        }

        if (!is_bool($this->data[$field])) {
            $this->addError($field, 'Debe ser verdadero o falso.');

            return null;
        }

        return $this->data[$field];
    }

    /**
     * Fecha de calendario en formato AAAA-MM-DD (sin hora), validada de verdad (no acepta 2026-02-30).
     */
    public function date(string $field, bool $required = true): ?string
    {
        $value = $this->string($field, 10, $required);
        if ($value === null) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            $this->addError($field, 'Introduce una fecha válida (AAAA-MM-DD).');

            return null;
        }

        return $value;
    }

    /**
     * Importe no negativo con dos decimales como máximo. Se devuelve como texto
     * ('1234.50') para guardarlo en una columna DECIMAL sin errores de redondeo.
     */
    public function amount(string $field, float $max, bool $required = true): ?string
    {
        if (!$this->has($field) || $this->data[$field] === null) {
            if ($required) {
                $this->addError($field, 'Este campo es obligatorio.');
            }

            return null;
        }

        $value = $this->data[$field];
        if (!is_int($value) && !is_float($value)) {
            $this->addError($field, 'Debe ser un número.');

            return null;
        }
        if ($value < 0 || $value > $max) {
            $this->addError($field, sprintf('Debe estar entre 0 y %s.', number_format($max, 2, ',', '.')));

            return null;
        }
        if (abs(round($value, 2) - $value) > 1e-9) {
            $this->addError($field, 'Usa como máximo dos decimales.');

            return null;
        }

        return sprintf('%.2f', $value);
    }

    /**
     * @param list<string> $allowed
     */
    public function oneOf(string $field, array $allowed, bool $required = true): ?string
    {
        $value = $this->string($field, 64, $required);
        if ($value !== null && !in_array($value, $allowed, true)) {
            $this->addError($field, 'Valor no permitido.');

            return null;
        }

        return $value;
    }

    /**
     * @return list<int>|null
     */
    public function intList(string $field, bool $required = true): ?array
    {
        if (!$this->has($field)) {
            if ($required) {
                $this->addError($field, 'Este campo es obligatorio.');
            }

            return null;
        }

        $value = $this->data[$field];
        if (!is_array($value) || !array_is_list($value)) {
            $this->addError($field, 'Debe ser una lista.');

            return null;
        }

        foreach ($value as $item) {
            if (!is_int($item) || $item < 1) {
                $this->addError($field, 'La lista contiene valores no válidos.');

                return null;
            }
        }

        return array_values(array_unique($value));
    }

    public function addError(string $field, string $message): void
    {
        $this->errors[$field] ??= $message;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    /**
     * @throws ApiException si hay errores acumulados
     */
    public function validate(): void
    {
        if ($this->errors !== []) {
            throw ApiException::validation($this->errors);
        }
    }
}
