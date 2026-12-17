<?php
declare(strict_types=1);

/*
 * Catálogo de mercados y secciones: única fuente para el menú lateral, Inicio, las pantallas de
 * cada mercado y los permisos por usuario. Para sumar una sección nueva, agregarla acá
 * ('href' => null mientras esté en construcción) y ya aparece para configurar en el ABM de usuarios.
 *
 * Permisos (tabla user_permissions): 'crypto' = ve el mercado; 'crypto.futuros' = ve esa sección.
 * El super admin ve todo sin necesidad de permisos.
 */
const MARKETS = [
    'crypto' => [
        'label' => 'Mercado Crypto', 'icon' => 'fa-brands fa-bitcoin', 'href' => 'crypto.php',
        'texto' => 'Bitcoin y otras criptomonedas.',
        'sections' => [
            'futuros'   => ['label' => 'Trading futuros', 'icon' => 'fa-solid fa-chart-line', 'href' => 'futuros.php', 'texto' => 'Cargá tus operaciones de futuros.'],
            'spot'      => ['label' => 'Spot',            'icon' => 'fa-solid fa-coins',      'href' => null,          'texto' => 'Cargá tus compras y ventas spot.'],
            // 'hidden' => true: oculta por ahora (no aparece en menú, Inicio, Mercado Crypto ni permisos); se conservan los permisos guardados.
            'scaloneta' => ['label' => 'La Scaloneta',    'icon' => 'fa-solid fa-futbol',     'href' => null,          'texto' => 'Cargá tus operaciones de La Scaloneta.', 'hidden' => true],
            'atrevida'  => ['label' => 'La Atrevida',     'icon' => 'fa-solid fa-bolt',       'href' => null,          'texto' => 'Cargá tus operaciones de La Atrevida.',  'hidden' => true],
        ],
    ],
    'americano' => [
        'label' => 'Mercado Americano', 'icon' => 'fa-solid fa-flag-usa', 'href' => null,
        'texto' => 'Acciones, ETFs y bonos de EE.UU.',
        'sections' => [],
    ],
    'argentino' => [
        'label' => 'Mercado Argentino', 'icon' => 'fa-solid fa-building-columns', 'href' => null,
        'texto' => 'Acciones, CEDEARs, bonos y ONs.',
        'sections' => [],
    ],
];

/** Todas las claves de permiso posibles ('crypto', 'crypto.futuros', ...). */
function all_permission_keys(): array
{
    $keys = [];
    foreach (MARKETS as $m => $market) {
        $keys[] = $m;
        foreach (array_keys($market['sections']) as $s) {
            $keys[] = "$m.$s";
        }
    }
    return $keys;
}

function user_permissions(int $userId): array
{
    static $cache = [];
    if (!isset($cache[$userId])) {
        $stmt = db()->prepare('SELECT perm FROM user_permissions WHERE user_id = ?');
        $stmt->execute([$userId]);
        $cache[$userId] = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    return $cache[$userId];
}

/** Permisos de varios usuarios a la vez: [user_id => [perm => true]]. */
function permissions_for_users(array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $stmt = db()->prepare('SELECT user_id, perm FROM user_permissions WHERE user_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $stmt->execute($ids);
    $out = array_fill_keys($ids, []);
    foreach ($stmt->fetchAll() as $row) {
        $out[(int) $row['user_id']][$row['perm']] = true;
    }
    return $out;
}

/** Resumen corto de accesos: [['Crypto', '1/4'], ['Argentino', null]]. */
function permissions_summary(array $perms): array
{
    $out = [];
    foreach (MARKETS as $m => $market) {
        if (!isset($perms[$m])) {
            continue;
        }
        $shown = array_keys(array_filter($market['sections'], static fn($s) => empty($s['hidden'])));
        $total = count($shown);
        $on    = count(array_filter($shown, static fn($s) => isset($perms["$m.$s"])));
        $out[] = [preg_replace('/^Mercado\s+/u', '', $market['label']), $total ? "$on/$total" : null];
    }
    return $out;
}

/** Guarda los permisos: descarta claves inexistentes y secciones cuyo mercado no está habilitado. */
function user_set_permissions(int $userId, array $keys): void
{
    $valid = array_flip(all_permission_keys());
    $keys  = array_unique(array_filter($keys, static fn($k) => is_string($k) && isset($valid[$k])));
    $set   = array_flip($keys);
    $keys  = array_filter($keys, static fn($k) => !str_contains($k, '.') || isset($set[explode('.', $k)[0]]));

    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM user_permissions WHERE user_id = ?')->execute([$userId]);
    $ins = $pdo->prepare('INSERT INTO user_permissions (user_id, perm) VALUES (?, ?)');
    foreach ($keys as $k) {
        $ins->execute([$userId, $k]);
    }
    $pdo->commit();
}

function can_access(?array $user, string $market, ?string $section = null): bool
{
    if (!$user || !isset(MARKETS[$market]) || ($section !== null && !isset(MARKETS[$market]['sections'][$section]))) {
        return false;
    }
    if ($section !== null && !empty(MARKETS[$market]['sections'][$section]['hidden'])) {
        return false;   // sección oculta: nadie la ve, ni el super admin
    }
    if (is_superadmin($user)) {
        return true;
    }
    $perms = user_permissions((int) $user['id']);
    return isset($perms[$market]) && ($section === null || isset($perms["$market.$section"]));
}

/** Catálogo filtrado a lo que el usuario puede ver. */
function visible_markets(?array $user): array
{
    $out = [];
    foreach (MARKETS as $m => $market) {
        if (!can_access($user, $m)) {
            continue;
        }
        $market['sections'] = array_filter(
            $market['sections'],
            static fn($s) => can_access($user, $m, $s),
            ARRAY_FILTER_USE_KEY
        );
        $out[$m] = $market;
    }
    return $out;
}

/** Corta con 403 si el usuario no tiene acceso al mercado / sección. */
function require_access(array $user, string $market, ?string $section = null): void
{
    if (can_access($user, $market, $section)) {
        return;
    }
    http_response_code(403);
    view('header', ['pageTitle' => 'Acceso denegado']);
    view('forbidden');
    view('footer');
    exit;
}
