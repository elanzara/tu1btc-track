<?php
/* API JSON del módulo Trading futuros. Todas las acciones son del usuario logueado. */
require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function api_out(array $data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = current_user();
if (!$user) {
    api_out(['ok' => false, 'errors' => ['Tu sesión expiró. Volvé a ingresar.'], 'login' => true], 401);
}
if (!can_access($user, 'crypto', 'futuros')) {
    api_out(['ok' => false, 'errors' => ['No tenés acceso a Trading futuros.']], 403);
}
$uid = (int) $user['id'];

if (!is_post()) {
    $acc = futures_account_current($uid, $_GET['account'] ?? null);
    api_out(['ok' => true, 'state' => futures_state($uid, $acc)]);
}

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
    api_out(['ok' => false, 'errors' => ['La sesión expiró. Recargá la página.']], 403);
}

$in = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) {
    api_out(['ok' => false, 'errors' => ['Solicitud inválida.']], 400);
}

$data = is_array($in['data'] ?? null) ? $in['data'] : [];

// Bitácora sobre la que se trabaja (la que tiene abierta el usuario)
$acc = futures_account_own($uid, $in['account'] ?? null);
function need_account(?int $acc): int
{
    if (!$acc) {
        api_out(['ok' => false, 'errors' => ['La bitácora no existe. Recargá la página.']], 404);
    }
    return $acc;
}

switch ($in['action'] ?? '') {
    case 'plan_save':
        // create = nueva bitácora con este plan inicial
        [$errors, $acc] = futures_plan_save($uid, empty($data['create']) ? need_account($acc) : null, $data);
        if (!$errors) $_SESSION['fx_account'] = $acc;
        api_out($errors ? ['ok' => false, 'errors' => $errors] : ['ok' => true, 'state' => futures_state($uid, $acc)]);

    case 'account_select':
        $acc = need_account(futures_account_own($uid, $data['id'] ?? null));
        $_SESSION['fx_account'] = $acc;
        api_out(['ok' => true, 'state' => futures_state($uid, $acc)]);

    case 'account_rename':
        $target = need_account(futures_account_own($uid, $data['id'] ?? null));
        $errors = futures_account_rename($uid, $target, $data['name'] ?? '');
        api_out($errors ? ['ok' => false, 'errors' => $errors] : ['ok' => true, 'state' => futures_state($uid, $acc)]);

    case 'account_delete':
        $target = need_account(futures_account_own($uid, $data['id'] ?? null));
        futures_account_delete($uid, $target);
        $acc = futures_account_current($uid, $acc === $target ? null : $acc);
        api_out(['ok' => true, 'state' => futures_state($uid, $acc)]);

    case 'trade_save':
        [$errors, $id] = futures_trade_save($uid, need_account($acc), $data);
        api_out($errors ? ['ok' => false, 'errors' => $errors] : ['ok' => true, 'id' => $id, 'state' => futures_state($uid, $acc)]);

    case 'trade_delete':
        futures_trade_delete($uid, need_account($acc), (int) ($data['id'] ?? 0));
        api_out(['ok' => true, 'state' => futures_state($uid, $acc)]);

    case 'feedback_read':
        // El usuario abrió la pestaña: ve los mensajes y quedan leídos. Si la abre el super admin, no se marcan.
        $fb = futures_feedback_boot($user);
        if ($fb && !$fb['admin'] && $fb['n']) feedback_mark_read($uid, max(array_column($fb['items'], 'id')));
        api_out(['ok' => true, 'feedback' => $fb]);

    case 'feedback_send':
    case 'feedback_delete':
        $admin = impersonator();
        if (!$admin) {
            api_out(['ok' => false, 'errors' => ['Solo un super admin puede hacer eso.']], 403);
        }
        $emailOk = null;
        if ($in['action'] === 'feedback_send') {
            [$errors, $emailOk] = feedback_send($admin, $user, is_string($data['message'] ?? null) ? $data['message'] : '');
            if ($errors) api_out(['ok' => false, 'errors' => $errors]);
        } else {
            $fid = (int) ($data['id'] ?? 0);
            if (in_array($fid, array_map('intval', array_column(feedback_list($uid), 'id')), true)) feedback_delete($fid);
        }
        api_out(['ok' => true, 'emailOk' => $emailOk, 'feedback' => futures_feedback_boot($user)]);

    default:
        api_out(['ok' => false, 'errors' => ['Acción desconocida.']], 400);
}
