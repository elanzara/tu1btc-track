<?php
/** Setups de trading futuros: alta, cambio de nombre, activar/desactivar y eliminar. */
require dirname(__DIR__) . '/app/bootstrap.php';

$admin = require_superadmin();

if (!futures_schema_ready()) {
    flash('error', 'Para usar los setups falta correr el SQL de esta versión en la base de datos.');
    redirect('index.php');
}

if (is_post()) {
    csrf_verify();

    // Reordenar (drag-and-drop): llega la secuencia de ids y se responde en JSON, sin recargar.
    if (input('action') === 'reorder') {
        futures_setups_reorder(array_map('intval', (array) ($_POST['ids'] ?? [])));
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }

    $id     = (int) ($_POST['id'] ?? 0);
    $setup  = null;
    foreach (futures_setups() as $s) {
        if ($s['id'] === $id) {
            $setup = $s;
        }
    }
    $action = input('action');
    if ($action !== 'create' && !$setup) {
        flash('error', 'El setup no existe.');
        redirect('admin/setups.php');
    }

    switch ($action) {
        case 'create':
        case 'rename':
            $error = futures_setup_save($setup['id'] ?? null, input('name'));
            flash($error ? 'error' : 'success', $error ?? ($setup ? 'Nombre actualizado.' : 'Setup creado.'));
            break;

        case 'toggle':
            db()->prepare('UPDATE futures_setups SET active = ? WHERE id = ?')->execute([$setup['active'] ? 0 : 1, $id]);
            flash('success', 'Setup «' . $setup['name'] . '» ' . ($setup['active'] ? 'desactivado: ya no se ofrece en operaciones nuevas.' : 'activado.'));
            break;

        case 'delete':
            if (!empty(futures_setups_usage()[$id])) {
                flash('error', 'Ese setup ya tiene operaciones registradas: desactivalo para no perder las estadísticas.');
                break;
            }
            db()->prepare('DELETE FROM futures_setups WHERE id = ?')->execute([$id]);
            flash('success', 'Setup «' . $setup['name'] . '» eliminado.');
            break;

        default:
            flash('error', 'Acción inválida.');
    }
    redirect('admin/setups.php');
}

$setups = futures_setups();
$usage  = futures_setups_usage();

view('header', ['pageTitle' => 'Setups', 'activeNav' => 'setups']);
?>
<div class="page-head">
    <div>
        <h1 class="page-title">Setups</h1>
        <p class="muted">Los que creás acá aparecen al registrar una operación en Trading futuros. Cada usuario elige uno o combina varios (por ejemplo, Mecha 4h + ABC micro).</p>
    </div>
</div>

<section class="card">
    <form method="post" class="search-bar">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div class="input-field">
            <i class="fa-solid fa-layer-group"></i>
            <input type="text" name="name" maxlength="40" required placeholder="Nombre del setup nuevo (ej. Mecha 4h)" aria-label="Nombre del setup nuevo">
        </div>
        <button type="submit" class="btn btn-sm">Agregar</button>
    </form>

    <?php if (!$setups): ?>
        <div class="empty-state">
            <i class="fa-solid fa-layer-group empty-icon"></i>
            <p class="muted">Todavía no hay setups. Mientras no cargues ninguno, los usuarios registran sin elegir setup.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table" id="setups-table">
                <thead>
                <tr>
                    <th aria-label="Orden"></th>
                    <th>Nombre</th>
                    <th>Estado</th>
                    <th>Operaciones</th>
                    <th class="text-right">Acciones</th>
                </tr>
                </thead>
                <tbody id="setups-rows" data-csrf="<?= e(csrf_token()) ?>">
                <?php foreach ($setups as $s): $n = $usage[$s['id']] ?? 0; ?>
                    <tr data-id="<?= $s['id'] ?>">
                        <td class="setup-drag" data-label="Orden">
                            <span class="drag-handle" draggable="true" title="Arrastrá para reordenar" aria-label="Arrastrá para reordenar"><i class="fa-solid fa-grip-vertical"></i></span>
                        </td>
                        <td data-label="Nombre">
                            <form method="post" class="setup-name">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="rename">
                                <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                <div class="input-field">
                                    <input type="text" name="name" value="<?= e($s['name']) ?>" maxlength="40" required aria-label="Nombre del setup">
                                </div>
                                <button type="submit" class="icon-btn" title="Guardar nombre"><i class="fa-solid fa-floppy-disk"></i></button>
                            </form>
                        </td>
                        <td data-label="Estado">
                            <span class="badge <?= $s['active'] ? 'badge-green' : 'badge-red' ?>"><?= $s['active'] ? 'Activo' : 'Inactivo' ?></span>
                        </td>
                        <td data-label="Operaciones"><?= $n ?></td>
                        <td class="text-right">
                            <div class="row-actions">
                                <form method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                    <button type="submit" class="icon-btn" title="<?= $s['active'] ? 'Desactivar' : 'Activar' ?>"><i class="fa-solid <?= $s['active'] ? 'fa-eye-slash' : 'fa-eye' ?>"></i></button>
                                </form>
                                <?php if (!$n): ?>
                                    <form method="post" data-confirm="¿Eliminar el setup «<?= e($s['name']) ?>»?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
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
        <p class="field-hint">Arrastrá desde <i class="fa-solid fa-grip-vertical"></i> para ordenarlos; el orden se guarda solo y es el que ven los usuarios al registrar una operación. Si cambiás un nombre, también cambia en las operaciones que ya lo usan. Un setup con operaciones no se puede eliminar: se desactiva y sus estadísticas se conservan.</p>
        <p id="setups-order-note" class="field-hint" role="status" aria-live="polite"></p>
    <?php endif; ?>
</section>

<style>
    #setups-table .setup-drag { width: 2.5rem; text-align: center; }
    #setups-table .drag-handle { cursor: grab; color: var(--muted, #8b8f96); padding: .25rem; touch-action: none; }
    #setups-table .drag-handle:active { cursor: grabbing; }
    #setups-table tr.dragging { opacity: .5; }
    #setups-order-note.is-error { color: var(--danger, #e5484d); }
</style>
<?php view('footer', ['extraJs' => [asset_v('js/setups-sort.js')]]); ?>
