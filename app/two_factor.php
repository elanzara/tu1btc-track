<?php
declare(strict_types=1);

/**
 * Verificación en dos pasos por email.
 * Propósitos: 'login' (segundo paso al ingresar) y 'enable_2fa' (confirmar el email al activarla).
 */

const TWO_FACTOR_PURPOSES = ['login', 'enable_2fa'];

function two_factor_set_enabled(int $userId, bool $enabled): void
{
    db()->prepare('UPDATE users SET two_factor_enabled = ? WHERE id = ?')->execute([$enabled ? 1 : 0, $userId]);
    if (!$enabled) {
        db()->prepare('UPDATE email_codes SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$userId]);
    }
}

/** Segundos que faltan para poder pedir otro código mientras haya uno vigente (0 = ya se puede). */
function two_factor_seconds_until_resend(int $userId, string $purpose): int
{
    $stmt = db()->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM email_codes
         WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()'
    );
    $stmt->execute([$userId, $purpose]);
    $elapsed = $stmt->fetchColumn();
    if ($elapsed === null || $elapsed === false) {
        return 0;
    }
    return max(0, (int) config('two_factor.resend_cooldown_seconds', 60) - (int) $elapsed);
}

/**
 * Genera un código de 6 dígitos, invalida los anteriores y lo envía por email.
 * Devuelve ['ok' => true] o ['ok' => false, 'error' => '...'].
 */
function two_factor_issue_code(array $user, string $purpose): array
{
    $userId = (int) $user['id'];

    $wait = two_factor_seconds_until_resend($userId, $purpose);
    if ($wait > 0) {
        return ['ok' => false, 'error' => "Esperá $wait segundos para pedir otro código."];
    }

    $window = (int) config('two_factor.window_minutes', 15);
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM email_codes WHERE user_id = ? AND created_at >= NOW() - INTERVAL ? MINUTE'
    );
    $stmt->execute([$userId, $window]);
    if ((int) $stmt->fetchColumn() >= (int) config('two_factor.max_codes_per_window', 5)) {
        return ['ok' => false, 'error' => "Se enviaron demasiados códigos. Probá nuevamente en $window minutos."];
    }

    db()->prepare('UPDATE email_codes SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL')
        ->execute([$userId, $purpose]);

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $ttl  = (int) config('two_factor.code_ttl_minutes', 10);

    db()->prepare(
        'INSERT INTO email_codes (user_id, purpose, code_hash, expires_at, ip) VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE, ?)'
    )->execute([$userId, $purpose, password_hash($code, PASSWORD_DEFAULT), $ttl, client_ip()]);
    $codeId = (int) db()->lastInsertId();

    [$subject, $html, $text] = two_factor_email($user, $code, $purpose, $ttl);
    $name = trim($user['nombre'] . ' ' . $user['apellido']);

    if (!send_mail($user['email'], $name, $subject, $html, $text)) {
        db()->prepare('DELETE FROM email_codes WHERE id = ?')->execute([$codeId]);
        return ['ok' => false, 'error' => 'No pudimos enviar el email con el código. Intentá nuevamente en unos minutos.'];
    }

    return ['ok' => true];
}

/** Valida el código vigente del usuario. Devuelve ['ok' => true] o ['ok' => false, 'error' => '...']. */
function two_factor_verify_code(int $userId, string $purpose, string $code): array
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) {
        return ['ok' => false, 'error' => 'Ingresá el código de 6 dígitos.'];
    }

    $stmt = db()->prepare(
        'SELECT id, code_hash, attempts FROM email_codes
         WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$userId, $purpose]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['ok' => false, 'error' => 'El código expiró o ya no es válido. Pedí uno nuevo.'];
    }

    $max = (int) config('two_factor.max_attempts', 5);
    $attempts = (int) $row['attempts'] + 1;
    db()->prepare('UPDATE email_codes SET attempts = ? WHERE id = ?')->execute([$attempts, $row['id']]);

    if (password_verify($code, $row['code_hash'])) {
        db()->prepare('UPDATE email_codes SET used_at = NOW() WHERE id = ?')->execute([$row['id']]);
        return ['ok' => true];
    }

    if ($attempts >= $max) {
        db()->prepare('UPDATE email_codes SET used_at = NOW() WHERE id = ?')->execute([$row['id']]);
        return ['ok' => false, 'error' => 'Demasiados intentos con este código. Pedí uno nuevo.'];
    }

    $left = $max - $attempts;
    return ['ok' => false, 'error' => "Código incorrecto. Te queda" . ($left === 1 ? '' : 'n') . " $left intento" . ($left === 1 ? '' : 's') . '.'];
}

/** e***o@dominio.com */
function mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $len = mb_strlen($local);
    $masked = $len <= 2
        ? mb_substr($local, 0, 1) . '*'
        : mb_substr($local, 0, 1) . str_repeat('*', min(5, $len - 2)) . mb_substr($local, -1);
    return $masked . '@' . $domain;
}

/** Arma asunto, HTML y texto plano del email con el código. */
function two_factor_email(array $user, string $code, string $purpose, int $ttl): array
{
    $isLogin = $purpose === 'login';
    $subject = $isLogin
        ? "Tu código de ingreso: $code"
        : "Código para activar la verificación en dos pasos: $code";
    $intro = $isLogin
        ? 'Usá este código para completar tu ingreso a ' . config('app.name') . ':'
        : 'Usá este código para activar la verificación en dos pasos en tu cuenta:';

    ob_start();
    view('emails/code', [
        'nombre' => $user['nombre'],
        'intro'  => $intro,
        'code'   => $code,
        'ttl'    => $ttl,
    ]);
    $html = (string) ob_get_clean();

    $text = "Hola {$user['nombre']},\n\n$intro\n\n    $code\n\n"
          . "El código vence en $ttl minutos.\n"
          . "Si no fuiste vos, ignorá este email y te recomendamos cambiar tu contraseña.\n\n"
          . config('app.name');

    return [$subject, $html, $text];
}
