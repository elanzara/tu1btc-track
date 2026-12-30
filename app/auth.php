<?php
declare(strict_types=1);

/**
 * Usuario logueado o null. Cierra la sesión si el usuario fue desactivado,
 * si su clave cambió en otra sesión (auth_version) o si pasó una semana desde que ingresó.
 */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;

    if (empty($_SESSION['uid'])) {
        return null;
    }

    if (time() - (int) ($_SESSION['login_at'] ?? 0) > session_seconds()) {
        logout_user();
        flash('info', 'Por seguridad, la sesión se cierra una vez por semana. Ingresá nuevamente.');
        return null;
    }

    $found = user_find((int) $_SESSION['uid']);
    if (!$found || !(int) $found['activo'] || (int) $found['auth_version'] !== (int) ($_SESSION['auth_version'] ?? 0)) {
        // Si se estaba viendo la app como otro usuario y ese usuario ya no es válido, se vuelve al admin.
        if (is_impersonating() && impersonate_stop()) {
            flash('info', 'El usuario que estabas viendo ya no está disponible. Volviste a tu usuario.');
            return $user = current_user_reload();
        }
        logout_user();
        return null;
    }
    // Ver como otro usuario: el super admin original tiene que seguir siendo válido.
    if (is_impersonating() && !impersonator()) {
        logout_user();
        return null;
    }

    return $user = $found;
}

/** Vuelve a leer el usuario de la sesión (tras cambiar de usuario dentro del mismo pedido). */
function current_user_reload(): ?array
{
    $found = !empty($_SESSION['uid']) ? user_find((int) $_SESSION['uid']) : null;
    if (!$found || !(int) $found['activo'] || (int) $found['auth_version'] !== (int) ($_SESSION['auth_version'] ?? 0)) {
        logout_user();
        return null;
    }
    return $found;
}

/* ── Ver la app como otro usuario (solo super admin) ──
   La sesión pasa a ser la del usuario elegido y guarda al admin original en $_SESSION['impersonator'].
   Desde el aviso superior se vuelve al usuario propio. */

function is_impersonating(): bool
{
    return !empty($_SESSION['impersonator']['uid']);
}

/** Super admin que está viendo la app como otro usuario, o null si no hay o ya no es válido. */
function impersonator(): ?array
{
    static $cache = [];
    if (!is_impersonating()) {
        return null;
    }
    $imp = $_SESSION['impersonator'];
    $key = (int) $imp['uid'] . ':' . (int) $imp['auth_version'];
    if (!array_key_exists($key, $cache)) {
        $admin = user_find((int) $imp['uid']);
        $cache[$key] = $admin && (int) $admin['activo'] && $admin['rol'] === 'superadmin'
            && (int) $admin['auth_version'] === (int) $imp['auth_version'] ? $admin : null;
    }
    return $cache[$key];
}

/** Motivo por el que no se puede ver la app como $target, o null si se puede. */
function impersonate_denied(array $admin, array $target): ?string
{
    if ((int) $target['id'] === (int) $admin['id']) return 'Ya estás usando tu propio usuario.';
    if ($target['rol'] === 'superadmin') return 'No se puede ingresar como otro super admin.';
    if (!(int) $target['activo']) return 'El usuario está inactivo: activalo primero para ingresar como él.';
    if (is_impersonating()) return 'Ya estás viendo la app como otro usuario. Volvé a tu usuario primero.';
    return null;
}

function impersonate_start(array $admin, array $target): void
{
    session_regenerate_id(true);
    $_SESSION['impersonator'] = ['uid' => (int) $admin['id'], 'auth_version' => (int) $admin['auth_version'], 'since' => time()];
    $_SESSION['uid']           = (int) $target['id'];
    $_SESSION['auth_version']  = (int) $target['auth_version'];
    unset($_SESSION['fx_account'], $_SESSION['_intended']);
    // No se toca ultimo_login_at del usuario: no es un ingreso suyo.
}

/** Vuelve al super admin original. Devuelve el id del usuario que se estaba viendo (0 si no había). */
function impersonate_stop(): int
{
    if (!is_impersonating()) {
        return 0;
    }
    $viewed = (int) ($_SESSION['uid'] ?? 0);
    $imp    = $_SESSION['impersonator'];
    session_regenerate_id(true);
    $_SESSION['uid']           = (int) $imp['uid'];
    $_SESSION['auth_version']  = (int) $imp['auth_version'];
    unset($_SESSION['impersonator'], $_SESSION['fx_account']);
    return $viewed ?: -1;
}

function is_superadmin(?array $user): bool
{
    return $user !== null && $user['rol'] === 'superadmin';
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? null;
        redirect('login.php');
    }
    return $user;
}

function require_superadmin(): array
{
    $user = require_login();
    if (!is_superadmin($user)) {
        http_response_code(403);
        view('header', ['pageTitle' => 'Acceso denegado']);
        view('forbidden');
        view('footer');
        exit;
    }
    return $user;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid']           = (int) $user['id'];
    $_SESSION['auth_version']  = (int) $user['auth_version'];
    $_SESSION['login_at']      = time();

    db()->prepare('UPDATE users SET ultimo_login_at = ?, ultimo_login_ip = ? WHERE id = ?')
        ->execute([db_now(), client_ip(), $user['id']]);
}

/** Limpia la sesión pero la mantiene viva (con nuevo id) para poder mostrar mensajes flash. */
function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

/** Actualiza la versión de auth en la sesión actual (tras cambiar la propia clave). */
function refresh_session_auth(int $userId): void
{
    $user = user_find($userId);
    if ($user) {
        session_regenerate_id(true);
        $_SESSION['auth_version'] = (int) $user['auth_version'];
    }
}

function login_is_locked(string $email, string $ip): bool
{
    $minutes = (int) config('security.login_lockout_minutes', 15);
    $since   = date('Y-m-d H:i:s', time() - $minutes * 60);

    $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND success = 0 AND created_at >= ?');
    $stmt->execute([$email, $since]);
    if ((int) $stmt->fetchColumn() >= (int) config('security.login_max_attempts', 5)) {
        return true;
    }

    $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND success = 0 AND created_at >= ?');
    $stmt->execute([$ip, $since]);
    return (int) $stmt->fetchColumn() >= (int) config('security.login_max_attempts_ip', 30);
}

function login_record_attempt(string $email, string $ip, bool $success): void
{
    if ($success) {
        // Un login correcto resetea los fallos de ese email.
        db()->prepare('DELETE FROM login_attempts WHERE email = ? AND success = 0')->execute([$email]);
    }
    db()->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, ?)')
        ->execute([$email, $ip, $success ? 1 : 0]);

    // Limpieza ocasional de registros viejos.
    if (random_int(1, 100) === 1) {
        db()->prepare('DELETE FROM login_attempts WHERE created_at < ?')->execute([db_now(-30 * 86400)]);
    }
}

/**
 * Comprueba la contraseña: primero en TU1BTC y, solo si el email no existe ahí, en la plataforma.
 * Así una contraseña vieja de la plataforma no sirve para saltear la de TU1BTC.
 * Devuelve 'ok' (clave de TU1BTC), 'local' (clave de la plataforma), 'bad' o 'error' (TU1BTC no responde).
 */
function check_password(string $email, string $password, ?array $user): string
{
    $external = tu1btc_check($email, $password);
    if (in_array($external, ['ok', 'bad', 'error'], true)) {
        return $external;
    }
    // Si el usuario no existe se verifica igual contra un hash ficticio para no revelar por tiempo de respuesta.
    $hash = $user['password_hash'] ?? '$2y$10$jDUn0R1ZA6LC/HVQI3EUqOWh8bp.iICkdc1MXk6THp0ZSJfHIbLIq';
    return password_verify($password, $hash) && $user !== null ? 'local' : 'bad';
}

/**
 * Valida email + clave. Devuelve ['ok' => true, 'user' => [...]] o ['ok' => false, 'error' => '...'].
 */
function attempt_login(string $email, string $password): array
{
    $email = normalize_email($email);
    $ip    = client_ip();

    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Ingresá tu email y contraseña.'];
    }

    if (login_is_locked($email, $ip)) {
        $minutes = (int) config('security.login_lockout_minutes', 15);
        return ['ok' => false, 'error' => "Demasiados intentos fallidos. Probá nuevamente en $minutes minutos."];
    }

    $user  = user_find_by_email($email);
    $check = check_password($email, $password, $user);

    if ($check === 'error') {
        return ['ok' => false, 'error' => 'No pudimos comprobar tu cuenta de TU1BTC. Probá nuevamente en unos minutos.'];
    }

    // Un único mensaje para todo fallo de credenciales (clave incorrecta, cuenta no cargada en la
    // plataforma o usuario desactivado): no revela si el email existe ni en qué estado está, para evitar
    // que alguien enumere usuarios. El motivo real queda en el log del servidor.
    $genericError = 'Email o contraseña incorrectos.';

    if ($check === 'bad') {
        login_record_attempt($email, $ip, false);
        return ['ok' => false, 'error' => $genericError];
    }
    if ($user === null) {
        // La clave de TU1BTC es correcta y el usuario todavía no está en la plataforma: se da de alta
        // automáticamente en su primer ingreso. Solo las cuentas ACTIVAS y no eliminadas de TU1BTC llegan
        // hasta acá (las inactivas o eliminadas no validan la contraseña), así no se trasladan las de baja.
        // La contraseña local es aleatoria porque la real siempre la valida TU1BTC; el nombre es provisorio
        // (lo puede completar el usuario en su perfil o el super admin).
        $nombre = explode('@', $email)[0];
        try {
            user_create([
                'nombre'   => $nombre,
                'apellido' => '',
                'email'    => $email,
                'rol'      => 'usuario',
                'activo'   => 1,
            ], bin2hex(random_bytes(32)));
            error_log('Login: alta automática de cuenta de TU1BTC en la plataforma: ' . $email);
        } catch (\Throwable $e) {
            // Puede fallar si dos ingresos simultáneos la crean a la vez: se reintenta buscándola abajo.
            error_log('Login: el alta automática falló para ' . $email . ': ' . $e->getMessage());
        }

        $user = user_find_by_email($email);
        if ($user === null) {
            login_record_attempt($email, $ip, false);
            return ['ok' => false, 'error' => $genericError];
        }
    }

    if (!(int) $user['activo']) {
        login_record_attempt($email, $ip, false);
        error_log('Login: usuario desactivado intentó ingresar: ' . $email);
        return ['ok' => false, 'error' => $genericError];
    }

    if ($check === 'local' && password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    // Sincroniza los mercados del usuario con sus membresías/formaciones vigentes en TU1BTC. Solo para
    // logins validados por TU1BTC (no locales) y usuarios que no son super admin (el super admin ve todo).
    // Habilita lo vigente y quita lo vencido; nunca borra los datos cargados. Si TU1BTC no responde,
    // tu1btc_market_permissions() devuelve null y se dejan los permisos como están.
    if ($check === 'ok' && $user['rol'] !== 'superadmin') {
        $perms = tu1btc_market_permissions($email);
        if ($perms !== null) {
            try {
                user_set_permissions((int) $user['id'], $perms);
            } catch (\Throwable $e) {
                error_log('Sync mercados TU1BTC: no se pudieron guardar los permisos de ' . $email . ': ' . $e->getMessage());
            }
        }
    }

    login_record_attempt($email, $ip, true);
    return ['ok' => true, 'user' => $user];
}

/**
 * Login en espera del código por email: la clave ya se validó pero todavía no hay sesión iniciada.
 */
function start_pending_login(array $user, string $intended): void
{
    session_regenerate_id(true);
    $_SESSION['2fa_pending'] = [
        'uid'          => (int) $user['id'],
        'auth_version' => (int) $user['auth_version'],
        'started_at'   => time(),
        'intended'     => $intended,
    ];
}

/** Usuario con login pendiente de código, o null si no hay, venció o el usuario cambió. */
function pending_login_user(): ?array
{
    $pending = $_SESSION['2fa_pending'] ?? null;
    if (!is_array($pending)) {
        return null;
    }
    $ttl = (int) config('two_factor.pending_login_minutes', 15) * 60;
    $user = time() - (int) $pending['started_at'] <= $ttl ? user_find((int) $pending['uid']) : null;

    if (!$user || !(int) $user['activo'] || !(int) $user['two_factor_enabled']
        || (int) $user['auth_version'] !== (int) $pending['auth_version']) {
        clear_pending_login();
        return null;
    }
    return $user;
}

function pending_login_intended(): string
{
    return $_SESSION['2fa_pending']['intended'] ?? url('index.php');
}

function clear_pending_login(): void
{
    unset($_SESSION['2fa_pending']);
}

/** URL a la que volver después del login (solo rutas internas de la app). */
function take_intended_url(): string
{
    $intended = $_SESSION['_intended'] ?? '';
    unset($_SESSION['_intended']);
    $base = rtrim(config('app.base_url'), '/') . '/';
    if (is_string($intended) && str_starts_with($intended, $base) && !str_contains($intended, '//') && !str_contains($intended, 'login.php')) {
        return $intended;
    }
    return url('index.php');
}
