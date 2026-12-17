<?php
/** Feedback desde la ficha del usuario: enviar (send) o eliminar (delete) un mensaje. */
require dirname(__DIR__) . '/app/bootstrap.php';

$admin = require_superadmin();
if (!is_post()) {
    redirect('admin/usuarios.php');
}
csrf_verify();

$id     = (int) ($_POST['id'] ?? 0);
$target = $id > 0 ? user_find($id) : null;
if (!$target) {
    flash('error', 'El usuario no existe.');
    redirect('admin/usuarios.php');
}
$back = 'admin/usuario_form.php?id=' . $id . '#feedback';

if (input('action') === 'delete') {
    $fid = (int) ($_POST['feedback_id'] ?? 0);
    $own = db()->prepare('SELECT 1 FROM user_feedback WHERE id = ? AND user_id = ?');
    $own->execute([$fid, $id]);
    if ($own->fetchColumn()) {
        feedback_delete($fid);
        flash('success', 'Mensaje eliminado.');
    }
    redirect($back);
}

[$errors, $emailOk] = feedback_send($admin, $target, $_POST['message'] ?? '');
if ($errors) {
    foreach ($errors as $err) {
        flash('error', $err);
    }
    $_SESSION['fb_draft'] = [$id, (string) ($_POST['message'] ?? '')];
} else {
    flash($emailOk ? 'success' : 'error', $emailOk
        ? 'Feedback enviado a ' . $target['nombre'] . ' y avisado por email.'
        : 'Feedback guardado, pero no se pudo enviar el aviso por email.');
}
redirect($back);
