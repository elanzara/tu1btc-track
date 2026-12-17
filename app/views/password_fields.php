<?php
/** Campos "nueva contraseña" + "repetir" con botón de ver y de generar. */
/** @var string|null $error */
$minLength = (int) config('security.password_min_length', 8);
?>
<div class="form-row">
    <label class="form-label" for="password">Nueva contraseña</label>
    <div class="input-field <?= !empty($error) ? 'has-error' : '' ?>">
        <i class="fa-solid fa-key"></i>
        <input type="password" id="password" name="password" autocomplete="new-password" required minlength="<?= $minLength ?>" maxlength="72">
        <button type="button" class="input-icon-btn" data-toggle-password="password" aria-label="Mostrar contraseña"><i class="fa-solid fa-eye"></i></button>
    </div>
</div>
<div class="form-row">
    <label class="form-label" for="password_confirm">Repetir contraseña</label>
    <div class="input-field <?= !empty($error) ? 'has-error' : '' ?>">
        <i class="fa-solid fa-key"></i>
        <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required minlength="<?= $minLength ?>" maxlength="72">
        <button type="button" class="input-icon-btn" data-toggle-password="password_confirm" aria-label="Mostrar contraseña"><i class="fa-solid fa-eye"></i></button>
    </div>
    <?php if (!empty($error)): ?><p class="field-error"><?= e($error) ?></p><?php endif; ?>
    <p class="field-hint">
        Mínimo <?= $minLength ?> caracteres, con letras y números.
        <?php if (!empty($withGenerator)): ?>
            <button type="button" class="link-btn" data-generate-password="password,password_confirm">
                <i class="fa-solid fa-wand-magic-sparkles"></i> Generar una
            </button>
        <?php endif; ?>
    </p>
</div>
