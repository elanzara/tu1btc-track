<?php
declare(strict_types=1);

/*
 * Avisos para el super admin: qué usuarios incumplieron las reglas de SU propio plan de Trading futuros.
 * futures_breaches() revisa cada operación igual que evaluate() de assets/js/futuros.js: si cambia una, cambiar la otra.
 */

const FUTURES_TOLERANCE = 0.02;   // 2 % de margen antes de marcar una infracción (igual que CFG.tolerancia)
const BREACH_DAYS       = [7, 30];

/** Operaciones que rompieron el plan vigente en ese momento: [['trade' => …, 'rules' => [['label', 'detail', 'value'], …]], …]. */
function futures_breaches(array $plans, array $trades): array
{
    if (!$plans) {
        return [];
    }
    usort($trades, static fn($a, $b) => [$a['ts'], $a['created'], $a['id']] <=> [$b['ts'], $b['created'], $b['id']]);
    $tol  = 1 + FUTURES_TOLERANCE;
    $cap  = $plans[0]['capital'];
    $days = [];
    $prev = null;
    $out  = [];
    foreach ($trades as $t) {
        $plan = $plans[0];
        foreach ($plans as $p) {
            if ($p['from'] <= $t['ts']) $plan = $p;
        }
        $auto = $byId = [];
        foreach ($plan['rules'] as $r) {
            $byId[$r['id']] = $r;
            if (!empty($r['auto'])) $auto[$r['auto']] ??= $r;
        }
        $date    = substr($t['dt'], 0, 10);
        $day     = $days[$date] ?? ['n' => 0, 'pnl' => 0.0, 'cap0' => $cap];
        $ref     = $t['capRef'] > 0 ? $t['capRef'] : $cap;
        $maxRisk = $ref * $plan['riskPct'] / 100;
        $lim     = $day['cap0'] * $plan['maxLossPct'] / 100;
        $over    = $t['riskUsd'] > $maxRisk * $tol + 0.005;

        $rules = [];
        $add   = static function (array $r, string $detail = '', float $value = 0.0) use (&$rules): void {
            $label = rtrim(trim($r['text']), '.');
            $rules[$label] ??= ['label' => $label, 'detail' => $detail, 'value' => $value];
        };
        if (isset($auto['risk']) && $over) {
            $pct = $ref > 0 ? $t['riskUsd'] / $ref * 100 : 0;
            $add($auto['risk'], 'arriesgó hasta ' . futures_pct($pct) . ', su máximo es ' . futures_pct($plan['riskPct']), $pct);
        }
        if (isset($auto['maxops']) && $day['n'] + 1 > $plan['maxOps']) {
            $add($auto['maxops'], 'hizo hasta ' . ($day['n'] + 1) . ' en un día, su máximo es ' . $plan['maxOps'], $day['n'] + 1);
        }
        if (isset($auto['dayloss']) && $lim > 0 && (-$day['pnl'] >= $lim - 0.005 || -($day['pnl'] + $t['pnl']) > $lim * $tol + 0.005)) {
            $add($auto['dayloss'], 'su máximo es ' . futures_pct($plan['maxLossPct']) . ' por día');
        }
        if (isset($auto['riskup']) && $prev && $prev['result'] === 'LOSS' && $t['riskUsd'] > $prev['riskUsd'] * $tol + 0.005 && $over) {
            $add($auto['riskup']);
        }
        if (!$t['plan']) {   // el usuario marcó que no cumplió su plan
            foreach ($t['broken'] as $id) {
                if (isset($byId[$id])) $add($byId[$id]);
            }
            if (!$rules) $add(['text' => 'Marcó que no cumplió su plan, sin decir qué regla']);
        }
        if ($rules) {
            $out[] = ['trade' => $t, 'rules' => array_values($rules)];
        }

        $cap = round($cap + $t['pnl'], 2);
        $day['n']++;
        $day['pnl']  = round($day['pnl'] + $t['pnl'], 2);
        $days[$date] = $day;
        $prev        = $t;
    }
    return $out;
}

function futures_pct(float $n): string
{
    return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',') . '%';
}

/**
 * Usuarios que incumplieron reglas de su plan en los últimos $days días, del que más incumplió al que menos.
 * 'answered' = null si hay incumplimientos sin responder; si ya se le escribió después de registrarlos, la fecha de ese feedback.
 * Con incumplimientos sin responder solo se cuentan esos.
 */
function breach_alerts(int $days = 7): array
{
    static $cache = [];
    if (isset($cache[$days])) {
        return $cache[$days];
    }
    $since = strtotime('-' . $days . ' days');
    $stmt  = db()->prepare(
        "SELECT DISTINCT a.id, a.name, a.user_id
           FROM futures_trades t JOIN futures_accounts a ON a.id = t.account_id JOIN users u ON u.id = a.user_id
          WHERE t.traded_at >= ? AND u.rol = 'usuario' AND u.activo = 1"
    );
    $stmt->execute([date('Y-m-d H:i:s', $since)]);

    $found = [];
    foreach ($stmt->fetchAll() as $a) {
        $uid = (int) $a['user_id'];
        $aid = (int) $a['id'];
        foreach (futures_breaches(futures_plans($uid, $aid), futures_trades($uid, $aid)) as $b) {
            if ($b['trade']['ts'] >= $since * 1000) {
                $found[$uid][] = $b + ['account' => $aid, 'name' => $a['name']];
            }
        }
    }

    $out  = [];
    $last = db()->prepare('SELECT MAX(created_at) FROM user_feedback WHERE user_id = ?');
    foreach ($found as $uid => $list) {
        $user = user_find($uid);
        if (!$user || !can_access($user, 'crypto', 'futuros')) {
            continue;
        }
        $last->execute([$uid]);
        $fb      = $last->fetchColumn() ?: null;
        $pending = $fb ? array_values(array_filter($list, static fn($b) => $b['trade']['created'] > strtotime($fb) * 1000)) : $list;
        $use     = $pending ?: $list;
        usort($use, static fn($a, $b) => $b['trade']['ts'] <=> $a['trade']['ts']);

        $rules = $accounts = [];
        foreach ($use as $b) {
            $accounts[$b['account']] ??= ['id' => $b['account'], 'name' => $b['name'], 'n' => 0];
            $accounts[$b['account']]['n']++;
            foreach ($b['rules'] as $r) {
                $x = $rules[$r['label']] ?? ['n' => 0] + $r;
                if ($r['value'] > $x['value']) {   // se muestra el peor caso
                    $x['value']  = $r['value'];
                    $x['detail'] = $r['detail'];
                }
                $x['n']++;
                $rules[$r['label']] = $x;
            }
        }
        usort($rules, static fn($a, $b) => $b['n'] <=> $a['n']);
        $out[] = [
            'user'     => $user,
            'n'        => count($use),
            'last'     => intdiv($use[0]['trade']['ts'], 1000),
            'rules'    => $rules,
            'accounts' => array_values($accounts),
            'answered' => $pending ? null : $fb,
        ];
    }
    usort($out, static fn($a, $b) => [$a['answered'] !== null, $b['n'], $b['last']] <=> [$b['answered'] !== null, $a['n'], $a['last']]);
    return $cache[$days] = $out;
}

/** Solo los que todavía no recibieron feedback por esos incumplimientos. */
function breach_alerts_pending(int $days = 7): array
{
    return array_values(array_filter(breach_alerts($days), static fn($a) => $a['answered'] === null));
}
