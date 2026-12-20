<?php

declare(strict_types=1);

namespace Leviair\Tickets\Service;

use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * Archivos adjuntos en disco, fuera de la raíz web (storage/uploads). Cada archivo
 * se guarda con un nombre aleatorio sin extensión: el nombre original solo está en
 * la base de datos, así que no se puede adivinar ni ejecutar nada subido.
 */
final readonly class AttachmentStorage
{
    private const string NAME_PATTERN = '/^[a-f0-9]{64}$/';

    public function __construct(private string $directory) {}

    /**
     * @return string nombre con el que se ha guardado
     */
    public function store(UploadedFileInterface $file): string
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0o770, true) && !is_dir($this->directory)) {
            throw new RuntimeException('No se pudo crear el directorio de adjuntos.');
        }

        $name = bin2hex(random_bytes(32));
        $file->moveTo($this->path($name));

        return $name;
    }

    public function path(string $storedName): string
    {
        if (preg_match(self::NAME_PATTERN, $storedName) !== 1) {
            throw new RuntimeException('Nombre de adjunto no válido.');
        }

        return $this->directory . '/' . $storedName;
    }

    public function exists(string $storedName): bool
    {
        return is_file($this->path($storedName));
    }

    public function delete(string $storedName): void
    {
        $path = $this->path($storedName);
        if (is_file($path)) {
            unlink($path);
        }
    }
}
