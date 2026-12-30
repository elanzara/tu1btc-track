<?php
declare(strict_types=1);

/**
 * Login con la cuenta de TU1BTC: se consulta la base de TU1BTC (otra base PostgreSQL) solo para comprobar
 * email y contraseña, nunca se escribe. Todo lo demás usa la base de la plataforma.
 * Se activa y se configura en config.php → 'tu1btc'.
 */
function tu1btc_enabled(): bool
{
    return (bool) config('tu1btc.enabled', false);
}

function tu1btc_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = pgsql_connect((array) config('tu1btc'));
        $pdo->exec('SET default_transaction_read_only = on');
    }
    return $pdo;
}

/** Nombre de tabla o columna de la configuración, validado (no se puede pasar como parámetro). */
function tu1btc_name(string $key, string $default): string
{
    $name = (string) config('tu1btc.' . $key, $default);
    if (!preg_match('/^[A-Za-z_]\w*(\.[A-Za-z_]\w*)?$/', $name)) {
        throw new RuntimeException("Nombre inválido en config tu1btc.$key");
    }
    return '"' . str_replace('.', '"."', $name) . '"';
}

/**
 * Hashes de las cuentas de TU1BTC con ese email (vacío si no existe). Una cuenta inactiva o eliminada
 * figura como null: existe, así que no se usa la clave de la plataforma, pero no puede entrar.
 */
function tu1btc_hashes(string $email): array
{
    $ok = [];
    if (config('tu1btc.active_column')) {
        $ok[] = tu1btc_name('active_column', '') . ' IS TRUE';
    }
    if (config('tu1btc.deleted_column')) {
        $ok[] = tu1btc_name('deleted_column', '') . ' IS NULL';
    }
    $stmt = tu1btc_db()->prepare(sprintf(
        'SELECT CASE WHEN %s THEN %s END FROM %s WHERE LOWER(TRIM(%s)) = ?',
        $ok ? implode(' AND ', $ok) : 'TRUE',
        tu1btc_name('password_column', 'password'),
        tu1btc_name('table', 'users'),
        tu1btc_name('email_column', 'email')
    ));
    $stmt->execute([normalize_email($email)]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Comprueba email y contraseña en TU1BTC:
 * 'off' (no configurado) | 'missing' (el email no está en TU1BTC) | 'ok' | 'bad' | 'error' (no se pudo consultar).
 */
function tu1btc_check(string $email, string $password): string
{
    if (!tu1btc_enabled()) {
        return 'off';
    }
    try {
        $hashes = tu1btc_hashes($email);
    } catch (Throwable $ex) {
        error_log('Login TU1BTC: ' . $ex->getMessage());
        return 'error';
    }
    foreach ($hashes as $hash) {
        if (is_string($hash) && password_verify($password, $hash)) {
            return 'ok';
        }
    }
    return $hashes ? 'bad' : 'missing';
}

/** ¿La contraseña de este email es la de TU1BTC? Ante un error de conexión se responde que sí: no se toca la local. */
function tu1btc_manages(string $email): bool
{
    if (!tu1btc_enabled()) {
        return false;
    }
    try {
        return (bool) tu1btc_hashes($email);
    } catch (Throwable $ex) {
        error_log('Login TU1BTC: ' . $ex->getMessage());
        return true;
    }
}
