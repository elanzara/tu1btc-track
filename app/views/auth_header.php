<?php
/** Apertura de las pantallas de acceso (login y código). */
/** @var string $pageTitle */
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($pageTitle) ?> · <?= e(config('app.name')) ?></title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/favicon.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Rubik:wght@300..800&family=Inter:wght@200..700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link rel="stylesheet" href="<?= e(asset_v('css/app.css')) ?>">
    <script nonce="<?= e(csp_nonce()) ?>">try{if(localStorage.getItem('theme')==='dark')document.documentElement.classList.add('dark')}catch(e){}</script>
    <?php view('pwa_head'); ?>
</head>
<body class="login-page" style="background-image: url('<?= e(asset('img/login-bg.png')) ?>');">

<button type="button" class="icon-btn login-theme-toggle" id="dark-mode-toggle" aria-label="Cambiar modo oscuro">
    <i class="fa-solid fa-moon"></i>
</button>

<div class="login-container">
    <section class="login-form-side">
