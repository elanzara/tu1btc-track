<?php
/** Acciones POST sobre un usuario: activar/desactivar (toggle), eliminar (delete), quitar la verificación en dos pasos (disable_2fa) e ingresar como el usuario (impersonate). */
require dirname(__DIR__) . '/app/bootstrap.php';

$admin = require_superadmin();

if (!is_post()) {
    redirect('admin/usuarios.php');
}
csrf_verify();

$id     = (int) ($_POST['id'] ?? 0);
$action = input('action');
$target = $id > 0 ? user_find($id) : null;

if (!$target) {
    flash('error', 'El usuario no existe.');
    redirect('admin/usuarios.php');
}
if ($action === 'impersonate') {
    $denied = impersonate_denied($admin, $target);
    if ($denied) {
        flash('error', $denied);
        redirect('admin/usuarios.php');
    }
    impersonate_start($admin, $target);
    flash('info', 'Estás viendo la app como ' . trim($target['nombre'] . ' ' . $target['apellido']) . '. Todo lo que hagas queda en su cuenta.');
    // Desde el aviso de incumplimientos: directo a sus operaciones fuera del plan
    $acc = futures_account_own($id, $_POST['bitacora'] ?? null);
    redirect($acc ? 'futuros.php?bitacora=' . $acc . '&ver=incumplimientos' : 'index.php');
}
if ($action === 'disable_2fa') {
    two_factor_set_enabled($id, false);
    flash('success', 'Verificación en dos pasos desactivada para ' . $target['email'] . '.');
    redirect('admin/usuario_form.php?id=' . $id);
}

if ($id === (int) $admin['id']) {
    flash('error', 'No podés desactivar ni eliminar tu propio usuario.');
    redirect('admin/usuarios.php');
}

switch ($action) {
    case 'toggle':
        $activate = !(int) $target['activo'];
        if (!$activate && is_last_active_superadmin($target)) {
            flash('error', 'No se puede desactivar al único super admin activo.');
            break;
        }
        user_set_active($id, $activate);
        flash('success', 'Usuario ' . $target['email'] . ($activate ? ' activado.' : ' desactivado.'));
        break;

    case 'delete':
        if (is_last_active_superadmin($target)) {
            flash('error', 'No se puede eliminar al único super admin activo.');
            break;
        }
        user_delete($id);
        flash('success', 'Usuario ' . $target['email'] . ' eliminado.');
        break;

    default:
        flash('error', 'Acción inválida.');
}

redirect('admin/usuarios.php');
