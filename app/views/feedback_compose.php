<?php
/**
 * Formulario para que el super admin envíe un feedback.
 * @var string   $action   URL del POST
 * @var array    $target   usuario destinatario
 * @var int|null $targetId si el POST necesita el id (ficha de usuario)
 * @var string   $draft    texto a conservar si hubo error
 */
?>
<form method="post" action="<?= e($action) ?>" class="form fb-compose">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="send">
    <?php if (!empty($targetId)): ?><input type="hidden" name="id" value="<?= (int) $targetId ?>"><?php endif; ?>
    <div class="form-row">
        <label class="form-label" for="fb-message">Nuevo mensaje para <?= e($target['nombre']) ?></label>
        <textarea id="fb-message" name="message" class="fb-textarea" rows="4" maxlength="<?= FEEDBACK_MAX_CHARS ?>" required
                  placeholder="Ej: <?= e($target['nombre']) ?>, te estás sobreapalancando. Bajá la palanca: estás arriesgando de más."><?= e($draft ?? '') ?></textarea>
        <p class="field-hint">Le llega un aviso por email a <?= e($target['email']) ?> y lo ve en su sección Feedback.</p>
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-pill"><i class="fa-solid fa-paper-plane"></i> Enviar feedback</button>
    </div>
</form>
