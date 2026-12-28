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
const FUTURES_SETUPS = ['MECHA', 'ABC', 'MECHA_ABC', 'OTROS'];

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
        $stmt = db()->prepare('SELECT COUNT(*) FROM futures_accounts WHERE user_id = ? AND name = ? AND id <> ?');
        $stmt->execute([$userId, $name, $exceptId ?? 0]);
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
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM futures_trades WHERE account_id = ? AND user_id = ?')->execute([$accountId, $userId]);
    $pdo->prepare('DELETE FROM futures_plans WHERE account_id = ? AND user_id = ?')->execute([$accountId, $userId]);
    $pdo->prepare('DELETE FROM futures_accounts WHERE id = ? AND user_id = ?')->execute([$accountId, $userId]);
    $pdo->commit();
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
    $dt     = (string) ($in['dt'] ?? '');
    $ts     = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $dt) ? strtotime($dt) : false;
    $asset  = strtoupper(preg_replace('/[^A-Za-z0-9.\-\/]/', '', (string) ($in['asset'] ?? '')));
    $asset  = substr($asset, 0, 20);
    $side   = in_array($in['side'] ?? '', ['LONG', 'SHORT'], true) ? $in['side'] : null;
    $result = in_array($in['result'] ?? '', ['WIN', 'LOSS', 'BE'], true) ? $in['result'] : null;
    $capRef = futures_trade_cap_ref($userId, $accountId, $id);   // no editable: lo fija el servidor
    $margin = parse_amount($in['margin'] ?? '');
    $lev    = parse_amount($in['lev'] ?? '');
    $entryIn = trim((string) ($in['entry'] ?? ''));
    $slIn    = trim((string) ($in['sl'] ?? ''));
    $entry  = $entryIn === '' ? null : parse_price($entryIn);   // opcionales
    $sl     = $slIn === '' ? null : parse_price($slIn);
    $pnlAbs = parse_amount($in['pnl'] ?? '');
    $risk   = parse_amount($in['risk'] ?? '');
    $plan   = $in['plan'] ?? null;
    $broken = array_values(array_filter((array) ($in['broken'] ?? []), static fn($x) => is_string($x) && preg_match('/^[a-z0-9]{1,16}$/i', $x)));
    $notes  = mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500);
    $setup  = in_array($in['setup'] ?? null, FUTURES_SETUPS, true) ? $in['setup'] : null;   // opcional

    $e = [];
    if ($ts === false) $e[] = 'Indicá la fecha y hora.';
    elseif ($ts > time() + 6 * 3600) $e[] = 'La fecha no puede estar en el futuro.';
    if ($asset === '') $e[] = 'Escribí el activo operado.';
    if (!$side) $e[] = 'Elegí Long o Short.';
    if (!($capRef > 0) && futures_plans($userId, $accountId)) $e[] = 'Tu capital actual es 0 o negativo: no se pueden registrar operaciones.';
    if (!($margin > 0)) $e[] = 'El margen utilizado debe ser mayor que 0.';
    elseif ($capRef > 0 && $margin > $capRef) $e[] = 'El margen no puede superar tu capital de referencia.';
    if (!($lev >= 1 && $lev <= 200)) $e[] = 'El apalancamiento debe estar entre 1x y 200x.';
    if ($entry !== null && !($entry > 0 && $entry < 1e12)) $e[] = 'El precio de entrada debe ser un número mayor que 0 (o dejalo vacío).';
    if ($sl !== null && !($sl > 0 && $sl < 1e12)) $e[] = 'El stop loss debe ser un número mayor que 0 (o dejalo vacío).';
    if ($entry > 0 && $sl > 0 && $side && $entry < 1e12 && $sl < 1e12) {
        if ($side === 'LONG' && $sl >= $entry) $e[] = 'En un Long el stop loss tiene que estar por debajo del precio de entrada.';
        if ($side === 'SHORT' && $sl <= $entry) $e[] = 'En un Short el stop loss tiene que estar por encima del precio de entrada.';
    }
    if (!$result) $e[] = 'Elegí el resultado: Win, Loss o Break even.';
    elseif ($result !== 'BE' && !(abs($pnlAbs) > 0)) $e[] = 'Escribí el P&L en USDT (mayor que 0).';
    elseif ($result === 'BE' && ($in['pnl'] ?? '') !== '' && is_nan($pnlAbs)) $e[] = 'El P&L del break even debe ser un número.';
    if (!($risk > 0)) $e[] = 'Escribí el riesgo asumido en USDT (mayor que 0).';
    elseif ($capRef > 0 && $risk > $capRef) $e[] = 'El riesgo no puede superar tu capital de referencia.';
    if ($result === 'LOSS' && $capRef > 0 && abs($pnlAbs) > $capRef) $e[] = 'La pérdida no puede ser mayor que tu capital de referencia.';
    if (!is_bool($plan)) $e[] = 'Respondé si cumpliste tu plan.';   // qué regla se incumplió es opcional
    if (!futures_plans($userId, $accountId)) $e[] = 'Primero configurá tu plan.';
    if ($e) {
        return [$e, null];
    }
    if ($id) {
        $exists = db()->prepare('SELECT 1 FROM futures_trades WHERE id = ? AND user_id = ? AND account_id = ?');
        $exists->execute([$id, $userId, $accountId]);
        if (!$exists->fetchColumn()) {
            return [['La operación no existe en esta bitácora.'], null];
        }
    }

    $pnl = match ($result) {
        'WIN'  => abs($pnlAbs),
        'LOSS' => -abs($pnlAbs),
        'BE'   => is_nan($pnlAbs) ? 0.0 : $pnlAbs,
    };
    $row = [
        date('Y-m-d H:i:s', $ts), $asset, $side, round($capRef, 2), round($margin, 2), round($lev, 2),
        $entry !== null ? round($entry, 8) : null, $sl !== null ? round($sl, 8) : null, $result,
        round($pnl, 2), round($risk, 2), $plan ? 1 : 0, $plan ? null : json_encode($broken), $setup, $notes,
    ];

    if ($id) {
        $stmt = db()->prepare(
            'UPDATE futures_trades SET traded_at = ?, asset = ?, side = ?, cap_ref = ?, margin = ?, leverage = ?, entry_price = ?, stop_loss = ?, result = ?,
             pnl = ?, risk_usd = ?, followed_plan = ?, broken_rules = ?, setup = ?, notes = ? WHERE id = ? AND user_id = ? AND account_id = ?'
        );
        $stmt->execute([...$row, $id, $userId, $accountId]);
        return [[], $id];
    }

    db()->prepare(
        'INSERT INTO futures_trades (traded_at, asset, side, cap_ref, margin, leverage, entry_price, stop_loss, result, pnl, risk_usd, followed_plan, broken_rules, setup, notes, user_id, account_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([...$row, $userId, $accountId]);
    return [[], (int) db()->lastInsertId()];
}

function futures_trade_delete(int $userId, int $accountId, int $id): void
{
    db()->prepare('DELETE FROM futures_trades WHERE id = ? AND user_id = ? AND account_id = ?')->execute([$id, $userId, $accountId]);
}
