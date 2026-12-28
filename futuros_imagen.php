<?php
/* Captura del gráfico de una operación. Solo la ve el dueño de la operación (o el super admin al ingresar como él). */
require __DIR__ . '/app/bootstrap.php';

$user = current_user();
if (!$user || !can_access($user, 'crypto', 'futuros')) {
    http_response_code(403);
    exit('No tenés acceso a esta imagen.');
}
session_write_close();

if (!futures_schema_ready()) {
    http_response_code(404);
    exit;
}
$stmt = db()->prepare('SELECT charts FROM futures_trades WHERE id = ? AND user_id = ?');
$stmt->execute([(int) ($_GET['id'] ?? 0), (int) $user['id']]);
$path = null;
foreach (futures_chart_names($stmt->fetchColumn() ?: null) as $name) {
    if (futures_chart_key($name) === input('v', '', $_GET)) {
        $path = futures_chart_path($name);
    }
}
if (!$path) {
    http_response_code(404);
    exit('La imagen no existe.');
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="grafico.jpg"');
header("Content-Security-Policy: default-src 'none'; sandbox");   // aunque se abra sola, no puede ejecutar nada
header('Cache-Control: private, max-age=86400');
readfile($path);
