<?php
require __DIR__ . '/app/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

if (isset($_GET['cancelar'])) {
    clear_pending_login();
}

$email = '';
$error = null;

if (is_post()) {
    csrf_verify();
    $email    = input('email');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (!recaptcha_verify()) {
        $error  = 'Confirmá que no sos un robot e intentá de nuevo.';
        $result = ['ok' => false, 'error' => $error];
    } else {
        $result = attempt_login($email, $password);
    }
    if ($result['ok']) {
        $user   = $result['user'];
        $target = take_intended_url();

        if ((int) $user['two_factor_enabled']) {
            start_pending_login($user, $target);
            $sent = two_factor_issue_code($user, 'login');
            if (!$sent['ok']) {
                flash('error', $sent['error']);
            }
            redirect('login_codigo.php');
        }

        login_user($user);
        header('Location: ' . $target);
        exit;
    }
    $error = $result['error'];
}

// Mensajes pendientes (sesión vencida, cierre de sesión, etc.)
$flashes = take_flashes();
view('auth_header', ['pageTitle' => 'Iniciar sesión']);
?>
<form method="post" action="<?= e(url('login.php')) ?>" class="login-form" novalidate>
    <?= csrf_field() ?>
    <img src="<?= e(asset('img/logo.png')) ?>" alt="TU1BTC" class="login-logo">
    <h2 class="login-title">Iniciar sesión</h2>

    <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><span><?= e($flash['message']) ?></span></div>
    <?php endforeach; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <div class="input-field">
        <i class="fas fa-envelope"></i>
        <input type="email" name="email" placeholder="Email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
    </div>
    <div class="input-field">
        <i class="fa-solid fa-key"></i>
        <input type="password" id="login-password" name="password" placeholder="Contraseña" autocomplete="current-password" required>
        <button type="button" class="input-icon-btn" data-toggle-password="login-password" aria-label="Mostrar contraseña">
            <i class="fa-solid fa-eye"></i>
        </button>
    </div>

    <?php if (recaptcha_enabled()): ?>
        <div class="login-recaptcha" style="display:flex;justify-content:center;margin:.25rem 0 1rem"><?= recaptcha_widget() ?></div>
    <?php endif; ?>

    <p class="change-pass">¿Olvidaste tu contraseña? Contactá al administrador.</p>
    <button type="submit" class="btn btn-pill">Ingresar</button>
</form>
<?= recaptcha_script_tag() ?>
<?php view('auth_footer'); ?>
