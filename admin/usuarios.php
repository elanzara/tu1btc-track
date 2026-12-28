<?php
require dirname(__DIR__) . '/app/bootstrap.php';

$admin   = require_superadmin();
$query   = input('q', '', $_GET);
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$days    = in_array((int) ($_GET['dias'] ?? 0), BREACH_DAYS, true) ? (int) $_GET['dias'] : BREACH_DAYS[0];
$alerts  = breach_alerts($days);
$broke   = array_column(array_map(static fn($a) => [(int) $a['user']['id'], $a['n']], array_filter($alerts, static fn($a) => $a['answered'] === null)), 1, 0);

[$users, $total] = users_search($query, $page, $perPage);
$pages = max(1, (int) ceil($total / $perPage));
$permsByUser = permissions_for_users(array_column($users, 'id'));

$pageUrl = fn (int $p) => url('admin/usuarios.php') . '?' . http_build_query(array_filter(['q' => $query, 'page' => $p > 1 ? $p : null, 'dias' => $days !== BREACH_DAYS[0] ? $days : null]));

view('header', ['pageTitle' => 'Usuarios', 'activeNav' => 'usuarios']);
?>
<div class="page-head">
    <div>
        <h1 class="page-title">Usuarios</h1>
        <p class="muted"><?= $total ?> usuario<?= $total === 1 ? '' : 's' ?><?= $query !== '' ? ' encontrados' : ' en total' ?></p>
    </div>
    <a class="btn btn-pill" href="<?= e(url('admin/usuario_form.php')) ?>"><i class="fa-solid fa-user-plus"></i> Nuevo usuario</a>
</div>

<?php view('breach_alerts', ['alerts' => $alerts, 'days' => $days, 'full' => true]); ?>

<section class="card">
    <form method="get" class="search-bar">
        <div class="input-field">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="search" name="q" value="<?= e($query) ?>" placeholder="Buscar por nombre, apellido o email">
        </div>
        <button type="submit" class="btn btn-sm">Buscar</button>
        <?php if ($query !== ''): ?>
            <a class="btn btn-sm btn-ghost" href="<?= e(url('admin/usuarios.php')) ?>">Limpiar</a>
        <?php endif; ?>
    </form>

    <?php if (!$users): ?>
        <div class="empty-state">
            <i class="fa-solid fa-users-slash empty-icon"></i>
            <p class="muted">No se encontraron usuarios.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Email</th>
                    <th>Rol</th>
                    <th>Estado</th>
                    <th>Accesos</th>
                    <th>2 pasos</th>
                    <th>Último ingreso</th>
                    <th class="text-right">Acciones</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <?php $isSelf = (int) $u['id'] === (int) $admin['id']; ?>
                    <tr>
                        <td data-label="Nombre">
                            <div class="user-cell">
                                <span class="avatar avatar-sm"><?= e(initials($u)) ?></span>
                                <span><?= e(trim($u['nombre'] . ' ' . $u['apellido'])) ?><?= $isSelf ? ' <small class="muted">(vos)</small>' : '' ?></span>
                                <?php if (isset($broke[(int) $u['id']])): ?><a class="badge badge-red" href="#incumplimientos" title="<?= $broke[(int) $u['id']] ?> operaciones fuera de su plan en los últimos <?= $days ?> días"><i class="fa-solid fa-triangle-exclamation"></i> Incumple</a><?php endif; ?>
                            </div>
                        </td>
                        <td data-label="Email"><?= e($u['email']) ?></td>
                        <td data-label="Rol">
                            <span class="badge <?= $u['rol'] === 'superadmin' ? 'badge-orange' : 'badge-gray' ?>"><?= e(USER_ROLES[$u['rol']] ?? $u['rol']) ?></span>
                        </td>
                        <td data-label="Estado">
                            <span class="badge <?= (int) $u['activo'] ? 'badge-green' : 'badge-red' ?>"><?= (int) $u['activo'] ? 'Activo' : 'Inactivo' ?></span>
                        </td>
                        <td data-label="Accesos">
                            <?php if ($u['rol'] === 'superadmin'): ?>
                                <span class="badge badge-orange">Todo</span>
                            <?php else: ?>
                                <?php $summary = permissions_summary($permsByUser[(int) $u['id']] ?? []); ?>
                                <span class="perm-summary">
                                    <?php foreach ($summary as [$name, $count]): ?>
                                        <span class="badge badge-gray"><?= e($name) ?><?= $count ? ' ' . e($count) : '' ?></span>
                                    <?php endforeach; ?>
                                    <?php if (!$summary): ?><span class="badge badge-red">Sin accesos</span><?php endif; ?>
                                </span>
                            <?php endif; ?>
                        </td>
                        <td data-label="2 pasos">
                            <?php if ((int) $u['two_factor_enabled']): ?>
                                <span class="badge badge-green" title="Verificación en dos pasos activada"><i class="fa-solid fa-shield-halved"></i> Sí</span>
                            <?php else: ?>
                                <span class="badge badge-gray">No</span>
                            <?php endif; ?>
                        </td>
                        <td data-label="Último ingreso"><?= e(format_datetime($u['ultimo_login_at'])) ?></td>
                        <td class="text-right">
                            <div class="row-actions">
                                <?php if (!impersonate_denied($admin, $u)): ?>
                                    <form method="post" action="<?= e(url('admin/usuario_accion.php')) ?>"
                                          data-confirm="¿Ingresar a la app como <?= e(trim($u['nombre'] . ' ' . $u['apellido'])) ?>? Vas a ver y usar su cuenta; volvés a la tuya desde el aviso de arriba.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="action" value="impersonate">
                                        <button type="submit" class="icon-btn" title="Ingresar como este usuario"><i class="fa-solid fa-user-secret"></i></button>
                                    </form>
                                <?php endif; ?>
                                <?php if (!$isSelf): ?>
                                    <a class="icon-btn" href="<?= e(url('admin/usuario_form.php?id=' . (int) $u['id'])) ?>#feedback" title="Enviar feedback"><i class="fa-regular fa-comments"></i></a>
                                <?php endif; ?>
                                <a class="icon-btn" href="<?= e(url('admin/usuario_form.php?id=' . (int) $u['id'])) ?>" title="Editar"><i class="fa-solid fa-pen"></i></a>
                                <a class="icon-btn" href="<?= e(url('admin/usuario_clave.php?id=' . (int) $u['id'])) ?>" title="Cambiar contraseña"><i class="fa-solid fa-key"></i></a>
                                <?php if (!$isSelf): ?>
                                    <form method="post" action="<?= e(url('admin/usuario_accion.php')) ?>"
                                          data-confirm="<?= (int) $u['activo'] ? '¿Desactivar a ' . e($u['email']) . '? No podrá ingresar.' : '¿Activar a ' . e($u['email']) . '?' ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="action" value="toggle">
                                        <button type="submit" class="icon-btn" title="<?= (int) $u['activo'] ? 'Desactivar' : 'Activar' ?>">
                                            <i class="fa-solid <?= (int) $u['activo'] ? 'fa-user-slash' : 'fa-user-check' ?>"></i>
                                        </button>
                                    </form>
                                    <form method="post" action="<?= e(url('admin/usuario_accion.php')) ?>"
                                          data-confirm="¿Eliminar definitivamente a <?= e($u['email']) ?>? Esta acción no se puede deshacer.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <button type="submit" class="icon-btn icon-btn-danger" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="pagination">
                <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>">&laquo; Anterior</a><?php endif; ?>
                <span>Página <?= $page ?> de <?= $pages ?></span>
                <?php if ($page < $pages): ?><a href="<?= e($pageUrl($page + 1)) ?>">Siguiente &raquo;</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php view('footer'); ?>
