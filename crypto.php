<?php
require __DIR__ . '/app/bootstrap.php';

$user = require_login();
require_access($user, 'crypto');

$market    = visible_markets($user)['crypto'];
$secciones = $market['sections'];

view('header', ['pageTitle' => $market['label'], 'activeNav' => 'crypto']);
?>
<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('index.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Inicio</a>
        <h1 class="page-title"><?= e($market['label']) ?></h1>
        <p class="muted">Elegí qué querés cargar.</p>
    </div>
</div>

<?php if (!$secciones): ?>
    <section class="card empty-state">
        <i class="fa-solid fa-lock empty-icon"></i>
        <p class="muted">Todavía no tenés secciones habilitadas en este mercado. Consultá con el administrador.</p>
    </section>
<?php else: ?>
    <section class="feature-grid feature-grid-4">
        <?php foreach ($secciones as $s): ?>
            <?php if ($s['href']): ?>
                <a class="card feature-card feature-link" href="<?= e(url($s['href'])) ?>">
                    <span class="feature-icon"><i class="<?= e($s['icon']) ?>"></i></span>
                    <h3><?= e($s['label']) ?></h3>
                    <p class="muted"><?= e($s['texto']) ?></p>
                    <span class="feature-cta">Ingresar <i class="fa-solid fa-arrow-right"></i></span>
                </a>
            <?php else: ?>
                <article class="card feature-card">
                    <span class="feature-icon"><i class="<?= e($s['icon']) ?>"></i></span>
                    <h3><?= e($s['label']) ?></h3>
                    <p class="muted"><?= e($s['texto']) ?></p>
                    <span class="badge badge-soon">Próximamente</span>
                </article>
            <?php endif; ?>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<?php view('footer'); ?>
