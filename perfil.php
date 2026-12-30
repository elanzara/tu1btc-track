<?php
require __DIR__ . '/app/bootstrap.php';

$user          = require_login();
$userId        = (int) $user['id'];
$passwordError = null;
$twoFaError    = null;
$tu1btcAccount  = tu1btc_manages($user['email']);   // la contraseña es la de TU1BTC: acá no se cambia
$postedPassword = fn (string $key) => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';

if (is_post()) {
    csrf_verify();
    if (is_impersonating()) {
        flash('error', 'Estás viendo la app como otro usuario: no podés cambiar su perfil, contraseña ni verificación en dos pasos. Hacelo desde Usuarios.');
        redirect('perfil.php');
    }

    switch (input('action')) {
        case 'password':
            if ($tu1btcAccount) {
                flash('error', 'Tu contraseña es la de TU1BTC: cambiala desde tu cuenta de TU1BTC.');
                redirect('perfil.php');
            }
            $current  = $postedPassword('current_password');
            $password = $postedPassword('password');
            $confirm  = $postedPassword('password_confirm');

            if (!password_verify($current, $user['password_hash'])) {
                $passwordError = 'La contraseña actual no es correcta.';
            } elseif (hash_equals($current, $password)) {
                $passwordError = 'La nueva contraseña debe ser distinta a la actual.';
            } else {
                $passwordError = validate_password($password, $confirm);
            }

            if ($passwordError === null) {
                user_set_password($userId, $password);
                refresh_session_auth($userId);
                flash('success', 'Tu contraseña se actualizó. Se cerraron tus otras sesiones abiertas.');
                redirect('perfil.php');
            }
            break;

        // Activación: se envía un código al email y se activa recién al confirmarlo.
        case '2fa_start':
        case '2fa_resend':
            if (!(int) $user['two_factor_enabled']) {
                $sent = two_factor_issue_code($user, 'enable_2fa');
                if ($sent['ok']) {
                    $_SESSION['2fa_enabling'] = true;
                    flash('success', 'Te enviamos un código a ' . mask_email($user['email']) . '.');
                } else {
                    $_SESSION['2fa_enabling'] = $_SESSION['2fa_enabling'] ?? false;
                    flash('error', $sent['error']);
                }
            }
            redirect('perfil.php#seguridad');

        case '2fa_confirm':
            $result = two_factor_verify_code($userId, 'enable_2fa', input('code'));
            if ($result['ok']) {
                unset($_SESSION['2fa_enabling']);
                two_factor_set_enabled($userId, true);
                flash('success', 'Listo: la verificación en dos pasos quedó activada. Desde ahora te pediremos un código al ingresar.');
                redirect('perfil.php#seguridad');
            }
            $twoFaError = $result['error'];
            break;

        case '2fa_cancel':
            unset($_SESSION['2fa_enabling']);
            redirect('perfil.php#seguridad');

        case '2fa_disable':
            $check = check_password($user['email'], $postedPassword('disable_password'), $user);
            if (!in_array($check, ['ok', 'local'], true)) {
                $twoFaError = $check === 'error' ? 'No pudimos comprobar tu contraseña. Probá en unos minutos.' : 'La contraseña no es correcta.';
                break;
            }
            two_factor_set_enabled($userId, false);
            flash('success', 'La verificación en dos pasos quedó desactivada.');
            redirect('perfil.php#seguridad');
    }
}

$twoFaEnabled = (bool) $user['two_factor_enabled'];
$enabling     = !$twoFaEnabled && !empty($_SESSION['2fa_enabling']);
$wait         = $enabling ? two_factor_seconds_until_resend($userId, 'enable_2fa') : 0;

view('header', ['pageTitle' => 'Mi perfil']);
?>
<div class="page-head">
    <h1 class="page-title">Mi perfil</h1>
</div>

<div class="grid-2">
    <div class="stack">
        <section class="card">
            <h2 class="card-title"><i class="fa-solid fa-id-card"></i> Mis datos</h2>
            <dl class="data-list">
                <dt>Nombre</dt><dd><?= e(trim($user['nombre'] . ' ' . $user['apellido'])) ?></dd>
                <dt>Email</dt><dd><?= e($user['email']) ?></dd>
                <dt>Rol</dt><dd><?= e(USER_ROLES[$user['rol']] ?? $user['rol']) ?></dd>
                <dt>Último ingreso</dt><dd><?= e(format_datetime($user['ultimo_login_at'])) ?></dd>
                <dt>Alta</dt><dd><?= e(format_datetime($user['created_at'])) ?></dd>
            </dl>
        </section>

        <section class="card" id="seguridad">
            <div class="card-title-row">
                <h2 class="card-title"><i class="fa-solid fa-shield-halved"></i> Verificación en dos pasos</h2>
                <span class="badge <?= $twoFaEnabled ? 'badge-green' : 'badge-gray' ?>"><?= $twoFaEnabled ? 'Activada' : 'Desactivada' ?></span>
            </div>
            <p class="muted">
                Al ingresar, además de tu contraseña te pediremos un código de 6 dígitos que te enviamos a
                <strong><?= e($user['email']) ?></strong>.
            </p>

            <?php if ($twoFaError): ?>
                <div class="alert alert-error mt-sm"><span><?= e($twoFaError) ?></span></div>
            <?php endif; ?>

            <?php if ($twoFaEnabled): ?>
                <form method="post" class="form mt-sm" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="2fa_disable">
                    <div class="form-row">
                        <label class="form-label" for="disable_password">Para desactivarla, confirmá tu contraseña</label>
                        <div class="input-field">
                            <i class="fa-solid fa-lock"></i>
                            <input type="password" id="disable_password" name="disable_password" autocomplete="current-password" required>
                            <button type="button" class="input-icon-btn" data-toggle-password="disable_password" aria-label="Mostrar contraseña"><i class="fa-solid fa-eye"></i></button>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-ghost">Desactivar</button>
                    </div>
                </form>

            <?php elseif ($enabling): ?>
                <form method="post" class="form mt-sm" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="2fa_confirm">
                    <div class="form-row">
                        <label class="form-label">Ingresá el código que te enviamos</label>
                        <div class="input-field input-code <?= $twoFaError ? 'has-error' : '' ?>">
                            <input type="text" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6"
                                   autocomplete="one-time-code" placeholder="000000" required autofocus data-code-input>
                        </div>
                        <p class="field-hint">Vence en <?= (int) config('two_factor.code_ttl_minutes', 10) ?> minutos. Revisá también la carpeta de spam.</p>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-pill">Confirmar y activar</button>
                    </div>
                </form>
                <div class="inline-actions">
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="2fa_resend">
                        <button type="submit" class="link-btn" data-cooldown="<?= (int) $wait ?>">
                            <i class="fa-solid fa-rotate-right"></i> <span>Reenviar código</span>
                        </button>
                    </form>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="2fa_cancel">
                        <button type="submit" class="link-btn link-muted">Cancelar</button>
                    </form>
                </div>

            <?php else: ?>
                <form method="post" class="form-actions mt-sm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="2fa_start">
                    <button type="submit" class="btn btn-pill"><i class="fa-solid fa-envelope"></i> Activar</button>
                </form>
            <?php endif; ?>
        </section>
    </div>

    <section class="card">
        <h2 class="card-title"><i class="fa-solid fa-key"></i> Cambiar contraseña</h2>
        <?php if ($tu1btcAccount): ?>
        <p class="muted">Ingresás con tu cuenta de TU1BTC. Para cambiar la contraseña, hacelo desde TU1BTC.</p>
        <?php else: ?>
        <form method="post" class="form" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <div class="form-row">
                <label class="form-label" for="current_password">Contraseña actual</label>
                <div class="input-field">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                    <button type="button" class="input-icon-btn" data-toggle-password="current_password" aria-label="Mostrar contraseña"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>
            <?php view('password_fields', ['error' => $passwordError, 'withGenerator' => false]); ?>
            <div class="form-actions">
                <button type="submit" class="btn btn-pill">Guardar contraseña</button>
            </div>
        </form>
        <?php endif; ?>
    </section>
</div>
<?php view('footer'); ?>
