<?php
/**
 * Lista de mensajes de feedback.
 * @var array       $items      filas de feedback_list()
 * @var bool        $adminView  true = la ve un super admin (muestra estado de lectura/email y botón eliminar)
 * @var string|null $deleteUrl  acción POST para eliminar (solo con $adminView)
 * @var int|null    $targetId   usuario dueño de los mensajes (para el POST de eliminar)
 * @var string      $emptyText
 */
$adminView = $adminView ?? false;
?>
<?php if (!$items): ?>
    <div class="fb-empty">
        <i class="fa-regular fa-comments"></i>
        <p class="muted"><?= e($emptyText ?? 'Todavía no hay mensajes.') ?></p>
    </div>
<?php else: ?>
    <ul class="fb-list">
        <?php foreach ($items as $f): $unread = $f['read_at'] === null; ?>
            <li class="fb-item <?= $unread ? 'unread' : '' ?>">
                <div class="fb-item-h">
                    <span class="fb-author"><i class="fa-solid fa-user-tie"></i> <?= e($f['author'] !== '' ? $f['author'] : 'Administrador') ?></span>
                    <span class="fb-date"><?= e(format_datetime($f['created_at'])) ?></span>
                    <?php if ($unread): ?><span class="badge badge-orange"><?= $adminView ? 'Sin leer' : 'Nuevo' ?></span><?php endif; ?>
                    <?php if ($adminView && !$unread): ?><span class="badge badge-green" title="Leído el <?= e(format_datetime($f['read_at'])) ?>"><i class="fa-solid fa-check-double"></i> Leído</span><?php endif; ?>
                    <?php if ($adminView && !(int) $f['emailed']): ?><span class="badge badge-red" title="No se pudo enviar el aviso por email">Sin email</span><?php endif; ?>
                    <?php if ($adminView && !empty($deleteUrl)): ?>
                        <form method="post" action="<?= e($deleteUrl) ?>" class="fb-del" data-confirm="¿Eliminar este mensaje? El usuario deja de verlo.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="feedback_id" value="<?= (int) $f['id'] ?>">
                            <?php if (!empty($targetId)): ?><input type="hidden" name="id" value="<?= (int) $targetId ?>"><?php endif; ?>
                            <button type="submit" class="icon-btn icon-btn-danger" title="Eliminar mensaje"><i class="fa-solid fa-trash"></i></button>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="fb-msg"><?= nl2br(e($f['message'])) ?></div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
