<?php
/**
 * Cartel para el super admin: usuarios que incumplieron las reglas de su propio plan.
 * @var array    $alerts filas de breach_alerts()
 * @var int      $days   período revisado
 * @var bool     $full   true = panel de Usuarios (elige período y avisa si no hay nadie); false = Inicio
 */
$full    = $full ?? false;
$pending = count(array_filter($alerts, static fn($a) => $a['answered'] === null));
$shown   = $full ? $alerts : array_slice($alerts, 0, 5);
?>
<section class="card br-card <?= $pending ? '' : 'ok' ?>" id="incumplimientos">
    <div class="br-head">
        <span class="br-ico"><i class="fa-solid <?= $pending ? 'fa-triangle-exclamation' : 'fa-circle-check' ?>"></i></span>
        <div class="br-title">
            <h2><?= $pending
                ? $pending . ($pending === 1 ? ' usuario está incumpliendo su plan' : ' usuarios están incumpliendo su plan')
                : 'Nadie tiene incumplimientos sin responder' ?></h2>
            <p class="muted">Trading futuros, últimos <?= $days ?> días. Se revisa cada operación contra las reglas que puso cada usuario.</p>
        </div>
        <?php if ($full): ?>
            <nav class="br-days" aria-label="Período">
                <?php foreach (BREACH_DAYS as $d): ?>
                    <a class="<?= $d === $days ? 'on' : '' ?>" href="<?= e(url('admin/usuarios.php' . ($d === BREACH_DAYS[0] ? '' : '?dias=' . $d))) ?>"><?= $d ?> días</a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </div>

    <?php if ($shown): ?>
        <ul class="br-list">
            <?php foreach ($shown as $a): $u = $a['user']; $name = trim($u['nombre'] . ' ' . $u['apellido']); ?>
                <li class="br-item <?= $a['answered'] ? 'done' : '' ?>">
                    <span class="avatar avatar-sm"><?= e(initials($u)) ?></span>
                    <div class="br-body">
                        <div class="br-who">
                            <strong><?= e($name) ?></strong>
                            <span class="badge <?= $a['answered'] ? 'badge-gray' : 'badge-red' ?>"><?= $a['n'] ?> <?= $a['n'] === 1 ? 'operación' : 'operaciones' ?> fuera del plan</span>
                            <?php if ($a['answered']): ?><span class="badge badge-green"><i class="fa-solid fa-check"></i> Ya le escribiste el <?= e(date('d/m', strtotime($a['answered']))) ?></span><?php endif; ?>
                            <small class="muted">Última: <?= e(date('d/m H:i', $a['last'])) ?></small>
                        </div>
                        <ul class="br-rules">
                            <?php foreach ($a['rules'] as $r): ?>
                                <li><b>×<?= $r['n'] ?></b> <?= e($r['label']) ?><?php if ($r['detail'] !== ''): ?> <span class="muted">(<?= e($r['detail']) ?>)</span><?php endif; ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="br-acts">
                        <?php foreach ($a['accounts'] as $acc): ?>
                            <form method="post" action="<?= e(url('admin/usuario_accion.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <input type="hidden" name="action" value="impersonate">
                                <input type="hidden" name="bitacora" value="<?= (int) $acc['id'] ?>">
                                <button type="submit" class="btn btn-sm" title="Entrás a la cuenta de <?= e($name) ?>, en su bitácora «<?= e($acc['name']) ?>»"><i class="fa-solid fa-eye"></i> <?= count($a['accounts']) > 1 ? 'Ver ' . e($acc['name']) : 'Ver operaciones' ?></button>
                            </form>
                        <?php endforeach; ?>
                        <a class="btn btn-sm btn-ghost" href="<?= e(url('admin/usuario_form.php?id=' . (int) $u['id'])) ?>#feedback"><i class="fa-regular fa-comments"></i> Escribirle</a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (count($alerts) > count($shown)): ?>
            <p class="br-more"><a href="<?= e(url('admin/usuarios.php')) ?>#incumplimientos">Ver los <?= count($alerts) ?> usuarios <i class="fa-solid fa-arrow-right"></i></a></p>
        <?php endif; ?>
    <?php endif; ?>
</section>
