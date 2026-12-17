<?php
/**
 * Sección Feedback: mensajes que el super admin le dejó al usuario.
 * Si un super admin está viendo la app como este usuario, además puede escribirle desde acá
 * (y verlo no marca los mensajes como leídos).
 */
require __DIR__ . '/app/bootstrap.php';

$user  = require_login();
$admin = impersonator();   // super admin viendo la app como este usuario, o null
$draft = '';

if (is_superadmin($user) && !$admin) {
    flash('info', 'Para enviar feedback, entrá a la ficha del usuario en Usuarios o ingresá a la app como él.');
    redirect('admin/usuarios.php');
}

if (is_post()) {
    csrf_verify();
    if (!$admin) {
        redirect('feedback.php');
    }
    if (input('action') === 'delete') {
        $fid  = (int) ($_POST['feedback_id'] ?? 0);
        $own  = db()->prepare('SELECT 1 FROM user_feedback WHERE id = ? AND user_id = ?');
        $own->execute([$fid, (int) $user['id']]);
        if ($own->fetchColumn()) {
            feedback_delete($fid);
            flash('success', 'Mensaje eliminado.');
        }
        redirect('feedback.php');
    }
    [$errors, $emailOk] = feedback_send($admin, $user, $_POST['message'] ?? '');
    if (!$errors) {
        flash($emailOk ? 'success' : 'error', $emailOk
            ? 'Feedback enviado a ' . $user['nombre'] . ' y avisado por email.'
            : 'Feedback guardado, pero no se pudo enviar el aviso por email.');
        redirect('feedback.php');
    }
    foreach ($errors as $err) {
        flash('error', $err);
    }
    $draft = (string) ($_POST['message'] ?? '');
}

$items = feedback_list((int) $user['id']);
// El usuario los está viendo: quedan leídos (se resaltan los nuevos solo en esta vista). El admin no los marca.
if (!$admin) {
    feedback_mark_read((int) $user['id']);
}

view('header', ['pageTitle' => 'Feedback', 'activeNav' => 'feedback']);
?>
<div class="page-head">
    <div>
        <h1 class="page-title">Feedback</h1>
        <p class="muted"><?= $admin
            ? 'Mensajes para ' . e(trim($user['nombre'] . ' ' . $user['apellido'])) . '. Lo que envíes acá sale firmado por vos.'
            : 'Comentarios y recomendaciones sobre tu trading.' ?></p>
    </div>
</div>

<?php if ($admin): ?>
    <section class="card card-narrow">
        <h2 class="card-title"><i class="fa-solid fa-paper-plane"></i> Enviar feedback</h2>
        <?php view('feedback_compose', ['action' => url('feedback.php'), 'target' => $user, 'draft' => $draft]); ?>
    </section>
<?php endif; ?>

<section class="card card-narrow <?= $admin ? 'mt' : '' ?>">
    <?php if ($admin): ?><h2 class="card-title"><i class="fa-regular fa-comments"></i> Historial</h2><?php endif; ?>
    <?php view('feedback_list', [
        'items'     => $items,
        'adminView' => (bool) $admin,
        'deleteUrl' => $admin ? url('feedback.php') : null,
        'emptyText' => $admin ? 'Todavía no le enviaste mensajes.' : 'Todavía no tenés mensajes. Cuando el equipo te deje un feedback, lo vas a ver acá y te avisamos por email.',
    ]); ?>
</section>
<?php view('footer'); ?>
