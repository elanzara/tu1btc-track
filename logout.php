<?php
require __DIR__ . '/app/bootstrap.php';

if (is_post()) {
    csrf_verify();
    logout_user();
    flash('success', 'Cerraste sesión correctamente.');
}

redirect('login.php');
