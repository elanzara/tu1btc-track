<?php
declare(strict_types=1);

/**
 * Conexión PDO única por request a la base de la plataforma: MySQL/MariaDB o PostgreSQL según db.driver.
 * Las consultas tienen que servir para las dos: fechas calculadas en PHP (db_now), nada propio de un motor.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        if (db_is_pgsql()) {
            $pdo = pgsql_connect((array) config('db'));
            $pdo->exec('SET TIME ZONE ' . $pdo->quote(date_default_timezone_get()));
        } else {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                config('db.host'),
                config('db.port'),
                config('db.name'),
                config('db.charset')
            );
            $pdo = new PDO($dsn, config('db.user'), config('db.pass'), db_options());
            // Alinea la zona horaria de MySQL con la de PHP.
            $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
        }
    }
    return $pdo;
}

function db_is_pgsql(): bool
{
    return config('db.driver', 'mysql') === 'pgsql';
}

function db_options(): array
{
    return [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
}

/** Abre una conexión a PostgreSQL con host, port, name, user, pass y sslmode (opcional). */
function pgsql_connect(array $c): PDO
{
    $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;connect_timeout=5', $c['host'], $c['port'] ?? 5432, $c['name']);
    if (!empty($c['sslmode'])) {
        $dsn .= ';sslmode=' . $c['sslmode'];
    }
    $pdo = new PDO($dsn, $c['user'], $c['pass'], db_options());
    $pdo->exec("SET client_encoding TO 'UTF8'");
    return $pdo;
}

/** Fecha y hora para guardar o comparar en la base, corrida $seconds segundos respecto de ahora. */
function db_now(int $seconds = 0): string
{
    return date('Y-m-d H:i:s', time() + $seconds);
}
