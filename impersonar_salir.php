<?php
/** Termina "ver como usuario" y vuelve al super admin original. */
require __DIR__ . '/app/bootstrap.php';

if (!is_post()) {
    redirect('index.php');
}
csrf_verify();

$viewedId = impersonate_stop();
if (!$viewedId) {
    redirect('index.php');
}
$viewed = $viewedId > 0 ? user_find($viewedId) : null;
flash('success', 'Volviste a tu usuario' . ($viewed ? ' (dejaste de ver la app como ' . trim($viewed['nombre'] . ' ' . $viewed['apellido']) . ')' : '') . '.');
redirect('admin/usuarios.php');
