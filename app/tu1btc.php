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

/* ── Sincronización de mercados ──────────────────────────────────────────────
   En cada login validado por TU1BTC se habilitan en la plataforma los mercados que el usuario
   tiene vigentes en TU1BTC, por dos vías (cualquiera alcanza):
     • Membresía vigente  → membershipdb.membership_manual / membershipdb.member (por customerEmail)
     • Formación vigente  → coursesdb.inscription (por idUser = uuid) → coursesdb.valid_subscription → mercado
   Cada mercado de TU1BTC (un subscriptionId) se traduce a permisos de la plataforma con 'market_map'.
   Todo es SOLO LECTURA sobre otras bases de TU1BTC, con timeout corto; ante cualquier error la
   sincronización se saltea sin pisar los permisos existentes (devuelve null). */

/** Conexión de solo lectura a otra base del mismo PostgreSQL de TU1BTC (membresías, cursos). */
function tu1btc_db_named(string $name): PDO
{
    static $pool = [];
    if (!isset($pool[$name])) {
        $c = (array) config('tu1btc');
        $c['name'] = $name;
        $pdo = pgsql_connect($c);
        $pdo->exec('SET default_transaction_read_only = on');
        $pdo->exec('SET statement_timeout = 3000');   // ninguna consulta de sync frena el login
        $pool[$name] = $pdo;
    }
    return $pool[$name];
}

/** uuid del usuario en TU1BTC (para las formaciones, que se vinculan por id y no por email). */
function tu1btc_user_id(string $email): ?string
{
    $stmt = tu1btc_db()->prepare(sprintf(
        'SELECT %s FROM %s WHERE LOWER(TRIM(%s)) = ? LIMIT 1',
        tu1btc_name('id_column', 'id'),
        tu1btc_name('table', 'users'),
        tu1btc_name('email_column', 'email')
    ));
    $stmt->execute([normalize_email($email)]);
    $id = $stmt->fetchColumn();
    return is_string($id) && $id !== '' ? $id : null;
}

/** subscriptionId (mercados de TU1BTC) que el usuario tiene vigentes por membresía o formación. */
function tu1btc_active_subscription_ids(string $email): array
{
    $now   = time();
    $email = normalize_email($email);
    $ids   = [];

    // Membresías vigentes (manual + automática): activas y no vencidas (endInSeconds es texto con el epoch).
    $membershipDb = (string) config('tu1btc.membership_db', '');
    if ($membershipDb !== '') {
        $pdo = tu1btc_db_named($membershipDb);
        foreach (['membership_manual', 'member'] as $table) {   // nombres fijos, no vienen del usuario
            $stmt = $pdo->prepare(
                'SELECT "subscriptionId" FROM "' . $table . '"
                 WHERE LOWER(TRIM("customerEmail")) = :email
                   AND status = \'active\'
                   AND "endInSeconds" ~ \'^[0-9]+$\'
                   AND "endInSeconds"::bigint > :now'
            );
            $stmt->execute([':email' => $email, ':now' => $now]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $sid) {
                if (is_string($sid) && $sid !== '') {
                    $ids[$sid] = true;
                }
            }
        }
    }

    // Formaciones vigentes: inscripción no dada de baja, sin vencer; el curso define el mercado.
    $coursesDb = (string) config('tu1btc.courses_db', '');
    $uid       = $coursesDb !== '' ? tu1btc_user_id($email) : null;
    if ($uid !== null) {
        $stmt = tu1btc_db_named($coursesDb)->prepare(
            'SELECT DISTINCT vs."idSubscription"
             FROM inscription i
             JOIN valid_subscription vs ON vs."idCourse" = i."idCourse"
             WHERE i."idUser" = :uid
               AND i."deleteAt" IS NULL
               AND vs."deleteAt" IS NULL
               AND (i."endInSeconds" IS NULL OR i."endInSeconds" = 0 OR i."endInSeconds" > :now)'
        );
        $stmt->execute([':uid' => $uid, ':now' => $now]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            if (is_string($sid) && $sid !== '') {
                $ids[$sid] = true;
            }
        }
    }

    return array_keys($ids);
}

/**
 * Permisos de la plataforma que le corresponden al usuario según TU1BTC (membresías + formaciones vigentes).
 * Devuelve la lista de claves (['crypto','crypto.futuros',...]), o null si la sincronización está apagada
 * o no se pudo consultar, para que el login NO pise los permisos existentes ante un error.
 */
function tu1btc_market_permissions(string $email): ?array
{
    if (!tu1btc_enabled() || !config('tu1btc.sync_markets', false)) {
        return null;
    }
    $map = (array) config('tu1btc.market_map', []);
    if (!$map) {
        return null;
    }
    try {
        $subs = tu1btc_active_subscription_ids($email);
    } catch (Throwable $ex) {
        error_log('Sync mercados TU1BTC: ' . $ex->getMessage());
        return null;
    }
    $perms = [];
    foreach ($subs as $sid) {
        foreach ((array) ($map[$sid] ?? []) as $perm) {
            $perms[(string) $perm] = true;
        }
    }
    return array_keys($perms);
}
