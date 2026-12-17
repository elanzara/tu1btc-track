<?php
/** Segundo paso del login: código enviado por email. */
require __DIR__ . '/app/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$user = pending_login_user();
if (!$user) {
    flash('info', 'Ingresá nuevamente con tu email y contraseña.');
    redirect('login.php');
}

$error = null;

if (is_post()) {
    csrf_verify();

    if (input('action') === 'resend') {
        $sent = two_factor_issue_code($user, 'login');
        flash($sent['ok'] ? 'success' : 'error', $sent['ok'] ? 'Te enviamos un código nuevo.' : $sent['error']);
        redirect('login_codigo.php');
    }

    $result = two_factor_verify_code((int) $user['id'], 'login', input('code'));
    if ($result['ok']) {
        $target = pending_login_intended();
        clear_pending_login();
        login_user($user);
        header('Location: ' . $target);
        exit;
    }
    $error = $result['error'];
}

$flashes = take_flashes();
$wait    = two_factor_seconds_until_resend((int) $user['id'], 'login');
view('auth_header', ['pageTitle' => 'Código de verificación']);
?>
<div class="login-form">
    <img src="<?= e(asset('img/logo.png')) ?>" alt="TU1BTC" class="login-logo">
    <span class="code-icon"><i class="fa-solid fa-envelope-open-text"></i></span>
    <h2 class="login-title">Verificá tu ingreso</h2>
    <p class="muted text-center">
        Te enviamos un código de 6 dígitos a <strong><?= e(mask_email($user['email'])) ?></strong>.
        Vence en <?= (int) config('two_factor.code_ttl_minutes', 10) ?> minutos.
    </p>

    <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><span><?= e($flash['message']) ?></span></div>
    <?php endforeach; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('login_codigo.php')) ?>" class="code-form" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="verify">
        <div class="input-field input-code <?= $error ? 'has-error' : '' ?>">
            <input type="text" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6"
                   autocomplete="one-time-code" placeholder="000000" required autofocus data-code-input>
        </div>
        <button type="submit" class="btn btn-pill">Verificar</button>
    </form>

    <form method="post" action="<?= e(url('login_codigo.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resend">
        <button type="submit" class="link-btn" data-cooldown="<?= (int) $wait ?>">
            <i class="fa-solid fa-rotate-right"></i> <span>Reenviar código</span>
        </button>
    </form>

    <p class="change-pass">Revisá también la carpeta de spam.</p>
    <a class="change-pass" href="<?= e(url('login.php?cancelar=1')) ?>"><i class="fa-solid fa-arrow-left"></i> Ingresar con otra cuenta</a>
</div>
<?php view('auth_footer'); ?>
