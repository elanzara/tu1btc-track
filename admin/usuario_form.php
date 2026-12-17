<?php
/** Alta y modificación de usuarios. Sin ?id es alta; con ?id es edición. */
require dirname(__DIR__) . '/app/bootstrap.php';

$admin  = require_superadmin();
$id     = (int) ($_GET['id'] ?? 0);
$target = null;

if ($id > 0) {
    $target = user_find($id);
    if (!$target) {
        flash('error', 'El usuario no existe.');
        redirect('admin/usuarios.php');
    }
}

$isEdit   = $target !== null;
$isSelf   = $isEdit && (int) $target['id'] === (int) $admin['id'];
// Ni uno mismo ni el último super admin activo pueden perder el rol o quedar inactivos.
$lockRole = $isEdit && ($isSelf || is_last_active_superadmin($target));

$data = $isEdit
    ? ['nombre' => $target['nombre'], 'apellido' => $target['apellido'], 'email' => $target['email'], 'rol' => $target['rol'], 'activo' => (bool) $target['activo']]
    : ['nombre' => '', 'apellido' => '', 'email' => '', 'rol' => 'usuario', 'activo' => true];
$errors = [];
$passwordError = null;
// Accesos: un usuario nuevo arranca con todo habilitado; el admin destilda lo que no corresponda.
$perms = $isEdit ? array_keys(user_permissions($id)) : all_permission_keys();

if (is_post()) {
    csrf_verify();
    [$data, $errors] = validate_user_input($_POST, $isEdit ? $id : null);
    $perms = array_values(array_filter((array) ($_POST['perms'] ?? []), 'is_string'));

    if ($lockRole) {
        $data['rol']    = $target['rol'];
        $data['activo'] = true;
    }

    if (!$isEdit) {
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirm  = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';
        $passwordError = validate_password($password, $confirm);
    }

    if (!$errors && $passwordError === null) {
        if ($isEdit) {
            user_update($id, $data);
            user_set_permissions($id, $perms);
            flash('success', 'Usuario actualizado.');
        } else {
            $newId = user_create($data, $password, (int) $admin['id']);
            user_set_permissions($newId, $perms);
            flash('success', 'Usuario ' . $data['email'] . ' creado.');
        }
        redirect('admin/usuarios.php');
    }
}

$title = $isEdit ? 'Editar usuario' : 'Nuevo usuario';
view('header', ['pageTitle' => $title, 'activeNav' => 'usuarios']);
?>
<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('admin/usuarios.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Usuarios</a>
        <h1 class="page-title"><?= e($title) ?></h1>
    </div>
    <?php if ($isEdit && !impersonate_denied($admin, $target)): ?>
        <form method="post" action="<?= e(url('admin/usuario_accion.php')) ?>"
              data-confirm="¿Ingresar a la app como <?= e(trim($target['nombre'] . ' ' . $target['apellido'])) ?>? Vas a ver y usar su cuenta; volvés a la tuya desde el aviso de arriba.">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $target['id'] ?>">
            <input type="hidden" name="action" value="impersonate">
            <button type="submit" class="btn btn-pill"><i class="fa-solid fa-user-secret"></i> Ingresar como este usuario</button>
        </form>
    <?php endif; ?>
</div>

<section class="card card-narrow">
    <form method="post" class="form" novalidate>
        <?= csrf_field() ?>

        <div class="form-grid">
            <div class="form-row">
                <label class="form-label" for="nombre">Nombre *</label>
                <div class="input-field <?= isset($errors['nombre']) ? 'has-error' : '' ?>">
                    <i class="fas fa-user"></i>
                    <input type="text" id="nombre" name="nombre" value="<?= e($data['nombre']) ?>" maxlength="80" required>
                </div>
                <?php if (isset($errors['nombre'])): ?><p class="field-error"><?= e($errors['nombre']) ?></p><?php endif; ?>
            </div>
            <div class="form-row">
                <label class="form-label" for="apellido">Apellido</label>
                <div class="input-field">
                    <i class="fas fa-user"></i>
                    <input type="text" id="apellido" name="apellido" value="<?= e($data['apellido']) ?>" maxlength="80">
                </div>
            </div>
        </div>

        <div class="form-row">
            <label class="form-label" for="email">Email *</label>
            <div class="input-field <?= isset($errors['email']) ? 'has-error' : '' ?>">
                <i class="fas fa-envelope"></i>
                <input type="email" id="email" name="email" value="<?= e($data['email']) ?>" maxlength="190" required autocomplete="off">
            </div>
            <?php if (isset($errors['email'])): ?><p class="field-error"><?= e($errors['email']) ?></p><?php endif; ?>
        </div>

        <div class="form-grid">
            <div class="form-row">
                <label class="form-label" for="rol">Rol</label>
                <div class="input-field">
                    <i class="fa-solid fa-user-shield"></i>
                    <select id="rol" name="rol" <?= $lockRole ? 'disabled' : '' ?>>
                        <?php foreach (USER_ROLES as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $data['rol'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($lockRole): ?>
                    <p class="field-hint"><?= $isSelf ? 'No podés cambiar tu propio rol ni desactivarte.' : 'Es el único super admin activo.' ?></p>
                <?php endif; ?>
            </div>
            <div class="form-row">
                <span class="form-label">Estado</span>
                <label class="switch">
                    <input type="checkbox" name="activo" value="1" <?= $data['activo'] ? 'checked' : '' ?> <?= $lockRole ? 'disabled' : '' ?>>
                    <span class="switch-track"></span>
                    <span>Activo (puede ingresar)</span>
                </label>
            </div>
        </div>

        <hr class="divider">
        <div class="form-row perm-block" id="perm-block" data-superadmin="<?= $data['rol'] === 'superadmin' ? '1' : '0' ?>">
            <span class="form-label">Accesos</span>
            <p class="field-hint">Elegí qué mercados ve el usuario y, dentro de cada uno, qué opciones.</p>
            <p class="field-hint perm-admin-note"><i class="fa-solid fa-circle-info"></i> Los super admin ven todos los mercados y opciones. Lo que marques acá aplica si deja de ser super admin.</p>
            <?php $permSet = array_flip($perms); ?>
            <div class="perm-tree">
                <?php foreach (MARKETS as $mKey => $market): $mOn = isset($permSet[$mKey]); ?>
                    <div class="perm-market <?= $mOn ? 'on' : '' ?>">
                        <label class="perm-head">
                            <input type="checkbox" name="perms[]" value="<?= e($mKey) ?>" data-perm-market <?= $mOn ? 'checked' : '' ?>>
                            <span class="perm-ico"><i class="<?= e($market['icon']) ?>"></i></span>
                            <span class="perm-name"><?= e($market['label']) ?></span>
                            <?php if ($market['sections']): ?>
                                <span class="perm-count" data-perm-count></span>
                            <?php endif; ?>
                        </label>
                        <?php if ($market['sections']): ?>
                            <div class="perm-sections">
                                <?php foreach ($market['sections'] as $sKey => $section): $key = "$mKey.$sKey"; ?>
                                    <?php if (!empty($section['hidden'])): ?>
                                        <?php // Sección oculta: no se muestra, pero se conserva el permiso que ya tenía. ?>
                                        <?php if (isset($permSet[$key])): ?><input type="hidden" name="perms[]" value="<?= e($key) ?>"><?php endif; ?>
                                        <?php continue; ?>
                                    <?php endif; ?>
                                    <label class="perm-section">
                                        <input type="checkbox" name="perms[]" value="<?= e($key) ?>" data-perm-section <?= isset($permSet[$key]) ? 'checked' : '' ?> <?= $mOn ? '' : 'disabled' ?>>
                                        <i class="<?= e($section['icon']) ?>"></i>
                                        <span><?= e($section['label']) ?></span>
                                        <?php if (!$section['href']): ?><em class="side-soon">Pronto</em><?php endif; ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="perm-empty">Todavía no tiene opciones. Cuando se agreguen, se configuran acá.</p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if (!$isEdit): ?>
            <hr class="divider">
            <?php view('password_fields', ['error' => $passwordError, 'withGenerator' => true]); ?>
        <?php else: ?>
            <p class="field-hint">
                Para cambiar la contraseña usá
                <a href="<?= e(url('admin/usuario_clave.php?id=' . $id)) ?>">Cambiar contraseña</a>.
            </p>
        <?php endif; ?>

        <div class="form-actions">
            <a class="btn btn-ghost" href="<?= e(url('admin/usuarios.php')) ?>">Cancelar</a>
            <button type="submit" class="btn btn-pill"><?= $isEdit ? 'Guardar cambios' : 'Crear usuario' ?></button>
        </div>
    </form>
</section>

<?php if ($isEdit): ?>
    <section class="card card-narrow mt">
        <div class="card-title-row">
            <h2 class="card-title"><i class="fa-solid fa-shield-halved"></i> Verificación en dos pasos</h2>
            <span class="badge <?= (int) $target['two_factor_enabled'] ? 'badge-green' : 'badge-gray' ?>"><?= (int) $target['two_factor_enabled'] ? 'Activada' : 'Desactivada' ?></span>
        </div>
        <?php if ((int) $target['two_factor_enabled']): ?>
            <p class="muted">Si el usuario perdió acceso a su email, podés desactivarla para que ingrese solo con su contraseña. Podrá volver a activarla desde su perfil.</p>
            <form method="post" action="<?= e(url('admin/usuario_accion.php')) ?>" class="form-actions"
                  data-confirm="¿Desactivar la verificación en dos pasos de <?= e($target['email']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $target['id'] ?>">
                <input type="hidden" name="action" value="disable_2fa">
                <button type="submit" class="btn btn-ghost">Desactivar verificación</button>
            </form>
        <?php else: ?>
            <p class="muted">La activa cada usuario desde <strong>Mi perfil</strong>, confirmando un código enviado a su email.</p>
        <?php endif; ?>
    </section>

    <?php if (!$isSelf):
        $fbItems = feedback_list((int) $target['id']);
        $fbDraft = '';
        if (($_SESSION['fb_draft'][0] ?? null) === (int) $target['id']) {
            $fbDraft = (string) $_SESSION['fb_draft'][1];
        }
        unset($_SESSION['fb_draft']);
    ?>
        <section class="card card-narrow mt" id="feedback">
            <div class="card-title-row">
                <h2 class="card-title"><i class="fa-regular fa-comments"></i> Feedback</h2>
                <?php $fbUnread = count(array_filter($fbItems, static fn($f) => $f['read_at'] === null)); ?>
                <span class="badge <?= $fbUnread ? 'badge-orange' : 'badge-gray' ?>"><?= count($fbItems) ?> mensaje<?= count($fbItems) === 1 ? '' : 's' ?><?= $fbUnread ? ' · ' . $fbUnread . ' sin leer' : '' ?></span>
            </div>
            <?php view('feedback_compose', ['action' => url('admin/usuario_feedback.php'), 'target' => $target, 'targetId' => (int) $target['id'], 'draft' => $fbDraft]); ?>
            <div class="fb-sep"></div>
            <?php view('feedback_list', [
                'items'     => $fbItems,
                'adminView' => true,
                'deleteUrl' => url('admin/usuario_feedback.php'),
                'targetId'  => (int) $target['id'],
                'emptyText' => 'Todavía no le enviaste mensajes.',
            ]); ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
<?php view('footer'); ?>
