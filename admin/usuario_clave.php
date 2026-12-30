<?php
require dirname(__DIR__) . '/app/bootstrap.php';

$admin  = require_superadmin();
$id     = (int) ($_GET['id'] ?? 0);
$target = $id > 0 ? user_find($id) : null;

if (!$target) {
    flash('error', 'El usuario no existe.');
    redirect('admin/usuarios.php');
}

$error = null;

if (is_post()) {
    csrf_verify();
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm  = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';
    $error    = validate_password($password, $confirm);

    if ($error === null) {
        user_set_password($id, $password);
        if ($id === (int) $admin['id']) {
            refresh_session_auth($id);
        }
        flash('success', 'Contraseña de ' . $target['email'] . ' actualizada. Sus sesiones abiertas se cerraron.');
        redirect('admin/usuarios.php');
    }
}

view('header', ['pageTitle' => 'Cambiar contraseña', 'activeNav' => 'usuarios']);
?>
<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('admin/usuarios.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Usuarios</a>
        <h1 class="page-title">Cambiar contraseña</h1>
        <p class="muted"><?= e(trim($target['nombre'] . ' ' . $target['apellido'])) ?> · <?= e($target['email']) ?></p>
    </div>
</div>

<section class="card card-narrow">
    <?php if (tu1btc_manages($target['email'])): ?>
        <div class="alert alert-info"><span>Este usuario ingresa con su contraseña de TU1BTC. La que guardes acá no le va a servir para entrar.</span></div>
    <?php endif; ?>
    <form method="post" class="form" novalidate>
        <?= csrf_field() ?>
        <?php view('password_fields', ['error' => $error, 'withGenerator' => true]); ?>
        <div class="form-actions">
            <a class="btn btn-ghost" href="<?= e(url('admin/usuarios.php')) ?>">Cancelar</a>
            <button type="submit" class="btn btn-pill">Guardar contraseña</button>
        </div>
    </form>
</section>
<?php view('footer'); ?>
