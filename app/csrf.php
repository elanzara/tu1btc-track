<?php
declare(strict_types=1);

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Corta el request si el token del formulario no coincide con el de la sesión. */
function csrf_verify(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        flash('error', 'La sesión del formulario expiró. Volvé a intentarlo.');
        header('Location: ' . ($_SERVER['REQUEST_URI'] ?? url()));
        exit;
    }
}
