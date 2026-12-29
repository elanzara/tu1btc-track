<?php
declare(strict_types=1);

/**
 * Sesiones en la carpeta propia (session_dir()), sin depender de session.save_path: hay hostings que no dejan
 * cambiarlo y su limpieza automática borraría las sesiones antes de la semana.
 * Los ids empiezan con "s7": así se nota, mirando la cookie, que se está usando esta carpeta.
 */
final class AppSessionHandler extends SessionHandler implements SessionUpdateTimestampHandlerInterface
{
    public function __construct(private string $dir)
    {
    }

    public function open(string $path, string $name): bool
    {
        return parent::open($this->dir, $name);
    }

    public function create_sid(): string
    {
        return 's7' . parent::create_sid();
    }

    /** Solo se aceptan ids creados por la app (modo estricto). */
    public function validateId(string $id): bool
    {
        return preg_match('/^s7[A-Za-z0-9,-]+$/', $id) === 1 && is_file($this->dir . '/sess_' . $id);
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return parent::write($id, $data);
    }

    public function gc(int $max_lifetime): int|false
    {
        return parent::gc(session_seconds() + 3600);
    }
}
