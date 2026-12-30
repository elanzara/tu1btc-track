<?php
require __DIR__ . '/app/bootstrap.php';

$user = require_login();

// Las estadísticas de usuarios solo las ve el super admin; el usuario final no.
$stats = null;
if (is_superadmin($user)) {
    $stmt = db()->prepare(
        'SELECT COUNT(*) AS total, SUM(CASE WHEN activo = 1 THEN 1 ELSE 0 END) AS activos,
                SUM(CASE WHEN ultimo_login_at >= ? THEN 1 ELSE 0 END) AS recientes FROM users'
    );
    $stmt->execute([db_now(-7 * 86400)]);
    $stats = $stmt->fetch();
}

view('header', ['pageTitle' => 'Inicio', 'activeNav' => 'inicio']);
?>
<section class="hero">
    <h1 class="h1_main">¡Bienvenido, <?= e($user['nombre']) ?>!</h1>
    <p class="muted">Este es tu panel para registrar y seguir tus inversiones.</p>
</section>

<?php view('pwa_install'); ?>

<?php if (feedback_visible_for($user) && ($fb = feedback_latest_unread((int) $user['id']))): $fbN = feedback_unread_count((int) $user['id']); ?>
    <a class="card fb-card" href="<?= e(url('feedback.php')) ?>">
        <span class="fb-card-ico"><i class="fa-regular fa-comments"></i></span>
        <span class="fb-card-b">
            <span class="fb-card-k">Nuevo feedback<?= $fbN > 1 ? ' · ' . $fbN . ' sin leer' : '' ?> · <?= e($fb['author'] !== '' ? $fb['author'] : 'Administrador') ?></span>
            <span class="fb-card-m"><?= e(mb_strimwidth($fb['message'], 0, 220, '…')) ?></span>
        </span>
        <span class="fb-card-cta">Ver <i class="fa-solid fa-arrow-right"></i></span>
    </a>
<?php endif; ?>

<?php if ($stats && ($alerts = breach_alerts_pending())): ?>
    <?php view('breach_alerts', ['alerts' => $alerts, 'days' => BREACH_DAYS[0]]); ?>
<?php endif; ?>

<?php if ($stats): ?>
    <section class="stats">
        <div class="stat card">
            <span class="stat-label">Usuarios registrados</span>
            <span class="stat-value"><?= (int) $stats['total'] ?></span>
        </div>
        <div class="stat card">
            <span class="stat-label">Usuarios activos</span>
            <span class="stat-value"><?= (int) $stats['activos'] ?></span>
        </div>
        <div class="stat card">
            <span class="stat-label">Ingresaron en los últimos 7 días</span>
            <span class="stat-value"><?= (int) $stats['recientes'] ?></span>
        </div>
    </section>
<?php endif; ?>

<?php $markets = visible_markets($user); ?>
<?php if (!$markets): ?>
    <section class="card empty-state">
        <i class="fa-solid fa-lock empty-icon"></i>
        <p class="muted">Todavía no tenés mercados habilitados. Consultá con el administrador.</p>
    </section>
<?php else: ?>
    <section class="feature-grid">
        <?php foreach ($markets as $m): ?>
            <?php if ($m['href']): ?>
                <a class="card feature-card feature-link" href="<?= e(url($m['href'])) ?>">
                    <span class="feature-icon"><i class="<?= e($m['icon']) ?>"></i></span>
                    <h3><?= e($m['label']) ?></h3>
                    <p class="muted"><?= e($m['texto']) ?></p>
                    <span class="feature-cta">Ingresar <i class="fa-solid fa-arrow-right"></i></span>
                </a>
            <?php else: ?>
                <article class="card feature-card">
                    <span class="feature-icon"><i class="<?= e($m['icon']) ?>"></i></span>
                    <h3><?= e($m['label']) ?></h3>
                    <p class="muted"><?= e($m['texto']) ?></p>
                    <span class="badge badge-soon">Próximamente</span>
                </article>
            <?php endif; ?>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<?php view('footer'); ?>
