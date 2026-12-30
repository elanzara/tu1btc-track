<?php
declare(strict_types=1);

/* Trading futuros: plan de riesgo (versionado) y bitácora de operaciones por usuario. */

const FUTURES_DEFAULT_RULES = [
    ['id' => 'r1', 'text' => 'No superar el riesgo máximo por operación.', 'auto' => 'risk'],
    ['id' => 'r2', 'text' => 'No exceder el límite diario de operaciones.', 'auto' => 'maxops'],
    ['id' => 'r3', 'text' => 'No superar el límite de pérdida diaria.', 'auto' => 'dayloss'],
    ['id' => 'r4', 'text' => 'No aumentar el riesgo después de una pérdida.', 'auto' => 'riskup'],
];
const FUTURES_AUTO_RULES = ['risk', 'maxops', 'dayloss', 'riskup'];

/** Convierte "1.234,56", "1,234.56", "15,5" o "15.5" en float. NAN si no es número. */
function parse_amount(mixed $v): float
{
    if (is_int($v) || is_float($v)) {
        return (float) $v;
    }
    $t = preg_replace('/usdt|usd|[\s$%x]/i', '', (string) $v);
    if ($t === '' || $t === null) {
        return NAN;
    }
    $neg = (bool) preg_match('/^[-−]/u', $t);
    $t   = preg_replace('/^[-−]/u', '', $t);
    $lc  = strrpos($t, ',');
    $ld  = strrpos($t, '.');
    if ($lc !== false && $ld !== false) {
        $t = $lc > $ld ? str_replace(',', '.', str_replace('.', '', $t)) : str_replace(',', '', $t);
    } elseif ($lc !== false || $ld !== false) {
        // Un solo tipo de separador: "1.500" / "1,500" = miles; "15,5" / "15.5" = decimales.
        $sep   = $lc !== false ? ',' : '.';
        $parts = explode($sep, $t);
        $last  = end($parts);
        $head  = $parts[0];
        $miles = count($parts) > 2 || (strlen($last) === 3 && strlen($head) >= 1 && strlen($head) <= 3 && $head !== '0');
        $t = $miles ? implode('', $parts) : implode('.', $parts);
    }
    if (!preg_match('/^\d+(\.\d+)?$/', $t)) {
        return NAN;
    }
    return $neg ? -(float) $t : (float) $t;
}

/**
 * Precio de un activo: un solo punto o coma siempre es el decimal ("2.345" y "2,345" = 2,345),
 * porque en los precios los tres decimales son habituales. El resto se lee como parse_amount().
 */
function parse_price(mixed $v): float
{
    $t = preg_replace('/usdt|usd|[\s$%x]/i', '', (string) $v);
    if (preg_match('/^\d+[.,]\d+$/', (string) $t)) {
        return (float) str_replace(',', '.', (string) $t);
    }
    return parse_amount($v);
}

/* ── setups: los define el super admin (admin/setups.php); el usuario elige uno o combina varios ── */

/** ¿Ya se corrió el SQL de setups e imágenes? Si no, futuros sigue funcionando sin esas dos opciones. */
function futures_schema_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        try {
            db()->query('SELECT s.id, t.setups, t.charts FROM futures_setups s, futures_trades t LIMIT 0');
            $ready = true;
        } catch (PDOException $ex) {
            if (!in_array($ex->getCode(), ['42S02', '42S22', '42P01', '42703'], true)) {   // tabla o columna inexistente (MySQL y PostgreSQL)
                throw $ex;
            }
            $ready = false;
        }
    }
    return $ready;
}

/** Todos los setups, también los inactivos (hacen falta para mostrar las operaciones que ya los usan). */
function futures_setups(): array
{
    if (!futures_schema_ready()) {
        return [];
    }
    return array_map(static fn(array $s) => [
        'id'     => (int) $s['id'],
        'name'   => $s['name'],
        'active' => (bool) $s['active'],
    ], db()->query('SELECT id, name, active FROM futures_setups ORDER BY sort_order, LOWER(name)')->fetchAll());
}

/** Cantidad de operaciones que usan cada setup: [id => cantidad]. */
function futures_setups_usage(): array
{
    $n = [];
    foreach (db()->query('SELECT setups FROM futures_trades WHERE setups IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $json) {
        foreach (json_decode((string) $json, true) ?: [] as $id) {
            $n[(int) $id] = ($n[(int) $id] ?? 0) + 1;
        }
    }
    return $n;
}

/** Alta ($id null) o cambio de nombre. Devuelve el error o null. */
function futures_setup_save(?int $id, string $name): ?string
{
    $name = trim((string) preg_replace('/\s+/u', ' ', $name));
    if ($name === '') {
        return 'Escribí el nombre del setup.';
    }
    if (mb_strlen($name) > 40) {
        return 'El nombre del setup puede tener hasta 40 caracteres.';
    }
    $dup = db()->prepare('SELECT 1 FROM futures_setups WHERE LOWER(name) = ? AND id <> ?');
    $dup->execute([mb_strtolower($name), $id ?? 0]);
    if ($dup->fetchColumn()) {
        return 'Ya existe un setup con ese nombre.';
    }
    if ($id) {
        db()->prepare('UPDATE futures_setups SET name = ? WHERE id = ?')->execute([$name, $id]);
    } else {
        // Un setup nuevo se agrega al final del orden actual.
        $max = (int) db()->query('SELECT COALESCE(MAX(sort_order), 0) FROM futures_setups')->fetchColumn();
        db()->prepare('INSERT INTO futures_setups (name, sort_order) VALUES (?, ?)')->execute([$name, $max + 1]);
    }
    return null;
}

/** Guarda el orden de los setups según la secuencia de ids recibida (los que no estén se dejan como están). */
function futures_setups_reorder(array $ids): void
{
    $pdo  = db();
    $stmt = $pdo->prepare('UPDATE futures_setups SET sort_order = ? WHERE id = ?');
    $pos  = 0;
    $pdo->beginTransaction();
    try {
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $stmt->execute([$pos++, $id]);
            }
        }
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/* ── capturas del gráfico de cada operación (storage/trades, solo se ven por futuros_imagen.php) ──
   Seguridad: nunca se guarda lo que manda el navegador. Se comprueba que sea un JPEG real y el servidor lo
   vuelve a generar desde los píxeles, así cualquier código o dato escondido en el archivo se pierde. El nombre
   y la extensión los pone el servidor, y la carpeta no es accesible por web. */

const FUTURES_CHARTS_MAX       = 5;                  // imágenes por operación
const FUTURES_CHARTS_MAX_USER  = 2000;               // imágenes por usuario (para que nadie llene el disco)
const FUTURES_CHART_MAX_BYTES  = 2 * 1024 * 1024;
const FUTURES_CHART_MAX_SIDE   = 2560;               // px

function futures_chart_dir(): string
{
    $dir = APP_ROOT . '/storage/trades';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    // storage/ no se sube con el deploy: la protección se crea acá si falta
    if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir;
}

/** Verifica una imagen y devuelve [error, JPEG nuevo generado por el servidor]. */
function futures_chart_clean(mixed $dataUrl): array
{
    $bad    = ['Una de las imágenes no es válida. Subí una captura en JPG, PNG o WebP.', null];
    $prefix = 'data:image/jpeg;base64,';   // el navegador siempre la convierte a JPEG antes de mandarla
    if (!is_string($dataUrl) || !str_starts_with($dataUrl, $prefix)) {
        return $bad;
    }
    if (strlen($dataUrl) > FUTURES_CHART_MAX_BYTES * 1.4) {
        return ['Una de las imágenes es demasiado grande.', null];
    }
    $bin = base64_decode(substr($dataUrl, strlen($prefix)), true);
    if ($bin === false || !str_starts_with($bin, "\xFF\xD8\xFF")) {
        return $bad;
    }
    // Medidas antes de abrirla: evita imágenes chicas en bytes pero gigantes en memoria
    $info = @getimagesizefromstring($bin);
    if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] < 1 || $info[1] < 1) {
        return $bad;
    }
    if ($info[0] > FUTURES_CHART_MAX_SIDE || $info[1] > FUTURES_CHART_MAX_SIDE) {
        return ['Una de las imágenes tiene demasiada resolución.', null];
    }
    if (!function_exists('imagecreatefromstring')) {
        error_log('futures_chart_clean: falta la extensión GD de PHP');
        return ['El servidor no puede verificar imágenes en este momento. Guardá la operación sin imagen y avisanos.', null];
    }
    $img = @imagecreatefromstring($bin);
    if (!$img) {
        return $bad;
    }
    ob_start();
    $ok  = imagejpeg($img, null, 88);
    $new = (string) ob_get_clean();
    return $ok && $new !== '' ? [null, $new] : $bad;
}

/** Verifica y guarda una captura. Devuelve [error, nombre del archivo]. */
function futures_chart_store(int $userId, mixed $dataUrl): array
{
    [$error, $jpeg] = futures_chart_clean($dataUrl);
    if ($error) {
        return [$error, null];
    }
    $dir = futures_chart_dir();
    if (count(glob($dir . '/' . $userId . '-*.jpg') ?: []) >= FUTURES_CHARTS_MAX_USER) {
        return ['Llegaste al máximo de imágenes guardadas. Quitá algunas de operaciones viejas.', null];
    }
    $name = $userId . '-' . bin2hex(random_bytes(16)) . '.jpg';
    if (!is_file($dir . '/.htaccess') || @file_put_contents($dir . '/' . $name, $jpeg) !== strlen($jpeg)) {
        error_log('futures_chart_store: no se pudo escribir en ' . $dir);
        futures_chart_unlink($name);
        return ['No se pudo guardar la imagen del gráfico en el servidor.', null];
    }
    @chmod($dir . '/' . $name, 0640);
    return [null, $name];
}

/** Nombres de archivo guardados en la columna charts. */
function futures_chart_names(?string $json): array
{
    return array_values(array_filter(json_decode((string) $json, true) ?: [], 'is_string'));
}

/** Identificador corto de una captura para el navegador (el nombre del archivo no se muestra). */
function futures_chart_key(string $name): string
{
    return substr($name, -12, 8);
}

/** Ruta de una captura guardada, o null si no existe. */
function futures_chart_path(?string $name): ?string
{
    if (!$name || !preg_match('/^\d+-[a-f0-9]{32}\.jpg$/', $name)) {
        return null;
    }
    $path = APP_ROOT . '/storage/trades/' . $name;
    return is_file($path) ? $path : null;
}

function futures_chart_unlink(?string $name): void
{
    $path = futures_chart_path($name);
    if ($path) {
        @unlink($path);
    }
}

/** Capturas de un usuario, o solo las de una de sus bitácoras (para borrarlas junto con las operaciones). */
function futures_charts_of(int $userId, ?int $accountId = null): array
{
    if (!futures_schema_ready()) {
        return [];
    }
    $stmt = db()->prepare('SELECT charts FROM futures_trades WHERE user_id = ? AND charts IS NOT NULL' . ($accountId ? ' AND account_id = ?' : ''));
    $stmt->execute($accountId ? [$userId, $accountId] : [$userId]);
    return array_merge([], ...array_map('futures_chart_names', $stmt->fetchAll(PDO::FETCH_COLUMN)));
}

/* ── bitácoras (cada una con su plan, capital y operaciones) ── */

const FUTURES_MAX_ACCOUNTS = 20;

/** Lista de bitácoras del usuario con un resumen (capital inicial, actual y cantidad de operaciones). */
function futures_accounts(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT a.id, a.name,
                (SELECT p.capital FROM futures_plans p WHERE p.account_id = a.id ORDER BY p.valid_from, p.id LIMIT 1) AS cap0,
                (SELECT COALESCE(SUM(t.pnl), 0) FROM futures_trades t WHERE t.account_id = a.id) AS pnl,
                (SELECT COUNT(*) FROM futures_trades t WHERE t.account_id = a.id) AS n
           FROM futures_accounts a WHERE a.user_id = ? ORDER BY a.created_at, a.id'
    );
    $stmt->execute([$userId]);
    return array_map(static fn(array $a) => [
        'id'      => (int) $a['id'],
        'name'    => $a['name'],
        'initial' => (float) $a['cap0'],
        'capital' => round((float) $a['cap0'] + (float) $a['pnl'], 2),
        'n'       => (int) $a['n'],
    ], $stmt->fetchAll());
}

/** Devuelve el id si la bitácora es del usuario; si no, null. */
function futures_account_own(int $userId, mixed $accountId): ?int
{
    $id = filter_var($accountId, FILTER_VALIDATE_INT);
    if (!$id) {
        return null;
    }
    $stmt = db()->prepare('SELECT 1 FROM futures_accounts WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);
    return $stmt->fetchColumn() ? (int) $id : null;
}

/** Bitácora activa: la pedida (si es del usuario), la última usada en la sesión o la primera. null si no tiene ninguna. */
function futures_account_current(int $userId, mixed $wanted = null): ?int
{
    $id = futures_account_own($userId, $wanted) ?? futures_account_own($userId, $_SESSION['fx_account'] ?? null);
    if (!$id) {
        $stmt = db()->prepare('SELECT id FROM futures_accounts WHERE user_id = ? ORDER BY created_at, id LIMIT 1');
        $stmt->execute([$userId]);
        $id = (int) $stmt->fetchColumn() ?: null;
    }
    $_SESSION['fx_account'] = $id;
    return $id;
}

function futures_account_name_check(int $userId, string $name, ?int $exceptId = null): array
{
    $e = [];
    if ($name === '') {
        $e[] = 'Poné un nombre a la bitácora (ej. "Cuenta real" o "Reto 20 → 500").';
    } else {
        $stmt = db()->prepare('SELECT COUNT(*) FROM futures_accounts WHERE user_id = ? AND LOWER(name) = ? AND id <> ?');
        $stmt->execute([$userId, mb_strtolower($name), $exceptId ?? 0]);
        if ($stmt->fetchColumn()) {
            $e[] = 'Ya tenés una bitácora con ese nombre.';
        }
    }
    return $e;
}

function futures_account_rename(int $userId, int $accountId, mixed $name): array
{
    $name = mb_substr(trim((string) $name), 0, 60);
    $e = futures_account_name_check($userId, $name, $accountId);
    if ($e) {
        return $e;
    }
    db()->prepare('UPDATE futures_accounts SET name = ? WHERE id = ? AND user_id = ?')->execute([$name, $accountId, $userId]);
    return [];
}

/** Borra la bitácora con su plan y todas sus operaciones. */
function futures_account_delete(int $userId, int $accountId): void
{
    $charts = futures_charts_of($userId, $accountId);
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM futures_trades WHERE account_id = ? AND user_id = ?')->execute([$accountId, $userId]);
    $pdo->prepare('DELETE FROM futures_plans WHERE account_id = ? AND user_id = ?')->execute([$accountId, $userId]);
    $pdo->prepare('DELETE FROM futures_accounts WHERE id = ? AND user_id = ?')->execute([$accountId, $userId]);
    $pdo->commit();
    array_map('futures_chart_unlink', $charts);
    if (($_SESSION['fx_account'] ?? null) === $accountId) {
        unset($_SESSION['fx_account']);
    }
}

function futures_plans(int $userId, ?int $accountId): array
{
    if (!$accountId) {
        return [];
    }
    $stmt = db()->prepare('SELECT * FROM futures_plans WHERE user_id = ? AND account_id = ? ORDER BY valid_from, id');
    $stmt->execute([$userId, $accountId]);
    return array_map(static fn(array $p) => [
        'id'         => (int) $p['id'],
        'capital'    => (float) $p['capital'],
        'riskPct'    => (float) $p['risk_pct'],
        'maxOps'     => (int) $p['max_ops'],
        'maxLossPct' => (float) $p['max_loss_pct'],
        'rules'      => json_decode($p['rules'], true) ?: [],
        'note'       => $p['note'],
        'from'       => strtotime($p['valid_from']) * 1000,
        'at'         => strtotime($p['created_at']) * 1000,
    ], $stmt->fetchAll());
}

function futures_trades(int $userId, ?int $accountId): array
{
    if (!$accountId) {
        return [];
    }
    $stmt = db()->prepare('SELECT * FROM futures_trades WHERE user_id = ? AND account_id = ? ORDER BY traded_at, id');
    $stmt->execute([$userId, $accountId]);
    return array_map(static fn(array $t) => [
        'id'      => (int) $t['id'],
        'ts'      => strtotime($t['traded_at']) * 1000,
        'dt'      => substr(str_replace(' ', 'T', $t['traded_at']), 0, 16),
        'asset'   => $t['asset'],
        'side'    => $t['side'],
        'capRef'  => (float) $t['cap_ref'],
        'margin'  => (float) $t['margin'],
        'lev'     => (float) $t['leverage'],
        'entry'   => $t['entry_price'] !== null ? (float) $t['entry_price'] : null,
        'sl'      => $t['stop_loss'] !== null ? (float) $t['stop_loss'] : null,
        'result'  => $t['result'],
        'pnl'     => (float) $t['pnl'],
        'riskUsd' => (float) $t['risk_usd'],
        'plan'    => (bool) $t['followed_plan'],
        'broken'  => json_decode((string) $t['broken_rules'], true) ?: [],
        'setup'   => $t['setup'],
        'setups'  => array_map('intval', json_decode((string) ($t['setups'] ?? ''), true) ?: []),
        'charts'  => array_map('futures_chart_key', futures_chart_names($t['charts'] ?? null)),
        'notes'   => $t['notes'],
        'created' => strtotime($t['created_at']) * 1000,
    ], $stmt->fetchAll());
}

function futures_state(int $userId, ?int $accountId): array
{
    return [
        'accounts' => futures_accounts($userId),
        'account'  => $accountId,
        'plans'    => futures_plans($userId, $accountId),
        'trades'   => futures_trades($userId, $accountId),
        'setups'   => futures_setups(),
    ];
}

/**
 * Valida y guarda una nueva versión del plan. Con $accountId null crea una bitácora nueva
 * (nombre en $in['name']) con este plan como inicial. Devuelve [errores, id de la bitácora].
 */
function futures_plan_save(int $userId, ?int $accountId, array $in): array
{
    $plans   = futures_plans($userId, $accountId);
    $isFirst = !$plans;
    $name    = mb_substr(trim((string) ($in['name'] ?? '')), 0, 60);
    $capital = $isFirst ? parse_amount($in['capital'] ?? '') : $plans[0]['capital'];
    $risk    = parse_amount($in['riskPct'] ?? '');
    $maxOps  = filter_var($in['maxOps'] ?? '', FILTER_VALIDATE_INT);
    $maxLoss = parse_amount($in['maxLossPct'] ?? '');
    $note    = mb_substr(trim((string) ($in['note'] ?? '')), 0, 160);

    $rules = [];
    $n = 0;
    foreach ((array) ($in['rules'] ?? []) as $r) {
        if (!is_array($r)) {
            continue;
        }
        $text = mb_substr(trim((string) ($r['text'] ?? '')), 0, 120);
        if ($text === '') {
            continue;
        }
        $auto = in_array($r['auto'] ?? null, FUTURES_AUTO_RULES, true) ? $r['auto'] : null;
        $id   = preg_match('/^[a-z0-9]{1,16}$/i', (string) ($r['id'] ?? '')) ? (string) $r['id'] : 'u' . bin2hex(random_bytes(4));
        $rules[] = ['id' => $id, 'text' => $text, 'auto' => $auto];
        if (++$n >= 20) {
            break;
        }
    }

    $e = [];
    if (!($capital > 0)) $e[] = 'Ingresá tu capital inicial en USDT (mayor que 0).';
    if (!($risk > 0 && $risk <= 100)) $e[] = 'El riesgo máximo por operación debe estar entre 0 y 100%.';
    if ($maxOps === false || $maxOps < 1 || $maxOps > 100) $e[] = 'El máximo de operaciones diarias debe estar entre 1 y 100.';
    if (!($maxLoss > 0 && $maxLoss <= 100)) $e[] = 'La pérdida máxima diaria debe estar entre 0 y 100%.';
    if ($maxLoss > 0 && $risk > 0 && $maxLoss < $risk) $e[] = 'La pérdida máxima diaria no puede ser menor que el riesgo de una sola operación.';
    if (!$rules) $e[] = 'Dejá al menos una regla en tu plan.';
    if (!$accountId) {
        array_unshift($e, ...futures_account_name_check($userId, $name));
        $cnt = db()->prepare('SELECT COUNT(*) FROM futures_accounts WHERE user_id = ?');
        $cnt->execute([$userId]);
        if ((int) $cnt->fetchColumn() >= FUTURES_MAX_ACCOUNTS) $e[] = 'Llegaste al máximo de ' . FUTURES_MAX_ACCOUNTS . ' bitácoras.';
    }
    if ($e) {
        return [$e, null];
    }

    $pdo = db();
    $pdo->beginTransaction();
    if (!$accountId) {
        $pdo->prepare('INSERT INTO futures_accounts (user_id, name) VALUES (?, ?)')->execute([$userId, $name]);
        $accountId = (int) $pdo->lastInsertId();
    }
    // La primera versión vale desde siempre; las siguientes, desde ahora.
    $from = $isFirst ? '2000-01-01 00:00:00' : date('Y-m-d H:i:s');
    $pdo->prepare(
        'INSERT INTO futures_plans (user_id, account_id, capital, risk_pct, max_ops, max_loss_pct, rules, note, valid_from) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $userId, $accountId, round($capital, 2), round($risk, 2), $maxOps, round($maxLoss, 2),
        json_encode($rules, JSON_UNESCAPED_UNICODE), $note !== '' ? $note : ($isFirst ? 'Plan inicial' : 'Ajuste del plan'), $from,
    ]);
    $pdo->commit();
    return [[], $accountId];
}

/**
 * Capital de referencia de una operación (no lo elige el usuario):
 * alta = capital actual de la bitácora (capital inicial + P&L acumulado); edición = el que se guardó al registrarla.
 */
function futures_trade_cap_ref(int $userId, int $accountId, ?int $id): float
{
    if ($id) {
        $stmt = db()->prepare('SELECT cap_ref FROM futures_trades WHERE id = ? AND user_id = ? AND account_id = ?');
        $stmt->execute([$id, $userId, $accountId]);
        $v = $stmt->fetchColumn();
        if ($v !== false) {
            return (float) $v;
        }
    }
    $plans = futures_plans($userId, $accountId);
    if (!$plans) {
        return NAN;
    }
    $stmt = db()->prepare('SELECT COALESCE(SUM(pnl), 0) FROM futures_trades WHERE user_id = ? AND account_id = ?');
    $stmt->execute([$userId, $accountId]);
    return round($plans[0]['capital'] + (float) $stmt->fetchColumn(), 2);
}

/** Valida y guarda (alta o edición) una operación de la bitácora. Devuelve [errores, id]. */
function futures_trade_save(int $userId, int $accountId, array $in): array
{
    $id     = filter_var($in['id'] ?? null, FILTER_VALIDATE_INT) ?: null;
    $old    = null;
    if ($id) {
        $stmt = db()->prepare('SELECT * FROM futures_trades WHERE id = ? AND user_id = ? AND account_id = ?');
        $stmt->execute([$id, $userId, $accountId]);
        $old = $stmt->fetch() ?: null;
        if (!$old) {
            return [['La operación no existe en esta bitácora.'], null];
        }
    }
    $dt     = (string) ($in['dt'] ?? '');
    $ts     = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $dt) ? strtotime($dt) : false;
    $asset  = strtoupper(preg_replace('/[^A-Za-z0-9.\-\/]/', '', (string) ($in['asset'] ?? '')));
    $asset  = substr($asset, 0, 20);
    $result = in_array($in['result'] ?? '', ['WIN', 'LOSS', 'BE'], true) ? $in['result'] : null;
    $capRef = futures_trade_cap_ref($userId, $accountId, $id);   // no editable: lo fija el servidor
    $margin = parse_amount($in['margin'] ?? '');
    $lev    = parse_amount($in['lev'] ?? '');
    $entryIn = trim((string) ($in['entry'] ?? ''));
    $slIn    = trim((string) ($in['sl'] ?? ''));
    $entry  = $entryIn === '' ? null : parse_price($entryIn);
    $sl     = $slIn === '' ? null : parse_price($slIn);
    // La dirección no la elige el usuario: stop por debajo de la entrada = Long, por encima = Short.
    $side   = $entry > 0 && $sl > 0 && $entry !== $sl ? ($sl < $entry ? 'LONG' : 'SHORT') : null;
    // Operaciones de antes de que los precios fueran obligatorios: se pueden editar sin completarlos.
    $noPrices = $old && ($old['entry_price'] === null || $old['stop_loss'] === null) && ($entry === null || $sl === null);
    if ($noPrices) {
        $side = $old['side'];
    }
    $pnlAbs = parse_amount($in['pnl'] ?? '');
    $risk   = parse_amount($in['risk'] ?? '');
    $plan   = $in['plan'] ?? null;
    $broken = array_values(array_filter((array) ($in['broken'] ?? []), static fn($x) => is_string($x) && preg_match('/^[a-z0-9]{1,16}$/i', $x)));
    $notes  = mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500);
    // Setups elegidos: activos, o inactivos que la operación ya tenía.
    $oldSetups = $old ? array_map('intval', json_decode((string) ($old['setups'] ?? ''), true) ?: []) : [];
    $all       = futures_setups();
    $active    = array_column(array_filter($all, static fn(array $s) => $s['active']), 'id');
    $allowed   = array_filter(array_column($all, 'id'), static fn(int $x) => in_array($x, $active, true) || in_array($x, $oldSetups, true));
    $wanted    = array_filter((array) ($in['setups'] ?? []), 'is_int');
    $setups    = array_values(array_intersect($allowed, $wanted));
    sort($setups);
    $keepOldSetup = $old && !$oldSetups && !$setups;   // operación vieja que se edita sin elegir setup nuevo

    $e = [];
    if ($ts === false) $e[] = 'Indicá la fecha y hora.';
    elseif ($ts > time() + 6 * 3600) $e[] = 'La fecha no puede estar en el futuro.';
    if ($asset === '') $e[] = 'Escribí el activo operado.';
    if (!($capRef > 0) && futures_plans($userId, $accountId)) $e[] = 'Tu capital actual es 0 o negativo: no se pueden registrar operaciones.';
    if (!($margin > 0)) $e[] = 'El margen utilizado debe ser mayor que 0.';
    elseif ($capRef > 0 && $margin > $capRef) $e[] = 'El margen no puede superar tu capital de referencia.';
    if (!($lev >= 1 && $lev <= 200)) $e[] = 'El apalancamiento debe estar entre 1x y 200x.';
    if ($entry === null ? !$noPrices : !($entry > 0 && $entry < 1e12)) $e[] = 'Escribí el precio de entrada (mayor que 0).';
    if ($sl === null ? !$noPrices : !($sl > 0 && $sl < 1e12)) $e[] = 'Escribí el stop loss (mayor que 0).';
    if ($entry > 0 && $entry === $sl) $e[] = 'El stop loss no puede ser igual al precio de entrada.';
    if (!$result) $e[] = 'Elegí el resultado: Win, Loss o Break even.';
    elseif ($result !== 'BE' && !(abs($pnlAbs) > 0)) $e[] = 'Escribí el P&L en USDT (mayor que 0).';
    elseif ($result === 'BE' && ($in['pnl'] ?? '') !== '' && is_nan($pnlAbs)) $e[] = 'El P&L del break even debe ser un número.';
    if (!($risk > 0)) $e[] = 'Escribí el riesgo asumido en USDT (mayor que 0).';
    elseif ($capRef > 0 && $risk > $capRef) $e[] = 'El riesgo no puede superar tu capital de referencia.';
    if ($result === 'LOSS' && $capRef > 0 && abs($pnlAbs) > $capRef) $e[] = 'La pérdida no puede ser mayor que tu capital de referencia.';
    if (!$setups && $active && !$keepOldSetup) $e[] = 'Elegí el setup de la operación.';
    if (!is_bool($plan)) $e[] = 'Respondé si cumpliste tu plan.';   // qué regla se incumplió es opcional
    if (!futures_plans($userId, $accountId)) $e[] = 'Primero configurá tu plan.';
    if ($e) {
        return [$e, null];
    }

    // Capturas del gráfico: sin 'charts' quedan como estaban; si viene, es la lista completa y en orden:
    // identificador de una que ya tenía, o data URL de una nueva.
    $oldCharts = futures_chart_names($old['charts'] ?? null);
    $charts    = $oldCharts;
    $added     = [];
    if (array_key_exists('charts', $in) && futures_schema_ready()) {
        $list = is_array($in['charts']) ? array_values($in['charts']) : [];
        if (count($list) > FUTURES_CHARTS_MAX) {
            return [['Podés subir hasta ' . FUTURES_CHARTS_MAX . ' imágenes por operación.'], null];
        }
        $byKey  = array_combine(array_map('futures_chart_key', $oldCharts), $oldCharts);
        $charts = [];
        foreach ($list as $item) {
            $name = is_string($item) ? ($byKey[$item] ?? null) : null;
            if (!$name) {
                [$err, $name] = futures_chart_store($userId, $item);
                if ($err) {
                    array_map('futures_chart_unlink', $added);
                    return [[$err], null];
                }
                $added[] = $name;
            }
            $charts[] = $name;
        }
        $charts = array_values(array_unique($charts));
    }

    $pnl = match ($result) {
        'WIN'  => abs($pnlAbs),
        'LOSS' => -abs($pnlAbs),
        'BE'   => is_nan($pnlAbs) ? 0.0 : $pnlAbs,
    };
    $row = [
        date('Y-m-d H:i:s', $ts), $asset, $side, round($capRef, 2), round($margin, 2), round($lev, 2),
        $entry !== null ? round($entry, 8) : null, $sl !== null ? round($sl, 8) : null, $result,
        round($pnl, 2), round($risk, 2), $plan ? 1 : 0, $plan ? null : json_encode($broken),
        $keepOldSetup ? $old['setup'] : null, $setups ? json_encode($setups) : null, $notes, $charts ? json_encode($charts) : null,
    ];

    $new = ['setups', 'notes', 'charts'];
    if (!futures_schema_ready()) {
        $new = ['notes'];
        unset($row[14], $row[16]);   // setups y charts
        $row = array_values($row);
    }
    $cols = ['traded_at', 'asset', 'side', 'cap_ref', 'margin', 'leverage', 'entry_price', 'stop_loss', 'result',
             'pnl', 'risk_usd', 'followed_plan', 'broken_rules', 'setup', ...$new];

    try {
        if ($id) {
            db()->prepare(
                'UPDATE futures_trades SET ' . implode(' = ?, ', $cols) . ' = ? WHERE id = ? AND user_id = ? AND account_id = ?'
            )->execute([...$row, $id, $userId, $accountId]);
            array_map('futures_chart_unlink', array_diff($oldCharts, $charts));
            return [[], $id];
        }
        db()->prepare(
            'INSERT INTO futures_trades (' . implode(', ', $cols) . ', user_id, account_id)
             VALUES (' . implode(', ', array_fill(0, count($cols) + 2, '?')) . ')'
        )->execute([...$row, $userId, $accountId]);
        return [[], (int) db()->lastInsertId()];
    } catch (Throwable $ex) {
        array_map('futures_chart_unlink', $added);   // no dejar imágenes sueltas si falla la base
        throw $ex;
    }
}

function futures_trade_delete(int $userId, int $accountId, int $id): void
{
    $charts = [];
    if (futures_schema_ready()) {
        $stmt = db()->prepare('SELECT charts FROM futures_trades WHERE id = ? AND user_id = ? AND account_id = ?');
        $stmt->execute([$id, $userId, $accountId]);
        $charts = futures_chart_names($stmt->fetchColumn() ?: null);
    }
    db()->prepare('DELETE FROM futures_trades WHERE id = ? AND user_id = ? AND account_id = ?')->execute([$id, $userId, $accountId]);
    array_map('futures_chart_unlink', $charts);
}
