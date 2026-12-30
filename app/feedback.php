<?php
declare(strict_types=1);

/*
 * Feedback: mensajes que un super admin le deja a un usuario (ej. "Raúl, estás sobreapalancado").
 * El usuario los ve en la sección Feedback, en Inicio y en el Panel de futuros, y le llega un aviso por email.
 */

const FEEDBACK_MAX_CHARS = 2000;

/** Mensajes de un usuario, del más nuevo al más viejo, con el nombre de quien lo escribió. */
function feedback_list(int $userId, int $limit = 200): array
{
    $stmt = db()->prepare(
        "SELECT f.id, f.message, f.emailed, f.read_at, f.created_at,
                TRIM(CONCAT(COALESCE(a.nombre, ''), ' ', COALESCE(a.apellido, ''))) AS author
           FROM user_feedback f LEFT JOIN users a ON a.id = f.author_id
          WHERE f.user_id = ? ORDER BY f.created_at DESC, f.id DESC LIMIT " . max(1, $limit)
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function feedback_unread_count(int $userId): int
{
    static $cache = [];
    if (!isset($cache[$userId])) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM user_feedback WHERE user_id = ? AND read_at IS NULL');
        $stmt->execute([$userId]);
        $cache[$userId] = (int) $stmt->fetchColumn();
    }
    return $cache[$userId];
}

/** Último mensaje sin leer (para mostrarlo en Inicio y en el Panel), o null. */
function feedback_latest_unread(int $userId): ?array
{
    $stmt = db()->prepare(
        "SELECT f.id, f.message, f.created_at, TRIM(CONCAT(COALESCE(a.nombre, ''), ' ', COALESCE(a.apellido, ''))) AS author
           FROM user_feedback f LEFT JOIN users a ON a.id = f.author_id
          WHERE f.user_id = ? AND f.read_at IS NULL ORDER BY f.created_at DESC, f.id DESC LIMIT 1"
    );
    $stmt->execute([$userId]);
    return $stmt->fetch() ?: null;
}

/** Datos para la pestaña Feedback de Trading futuros (null si al usuario no le corresponde verla). */
function futures_feedback_boot(array $user): ?array
{
    if (!feedback_visible_for($user)) {
        return null;
    }
    $items = array_map(static fn(array $f) => [
        'id'     => (int) $f['id'],
        'author' => $f['author'] !== '' ? $f['author'] : 'Administrador',
        'msg'    => $f['message'],
        'at'     => strtotime($f['created_at']) * 1000,
        'unread' => $f['read_at'] === null,
    ], feedback_list((int) $user['id']));
    return [
        'n'     => count(array_filter($items, static fn(array $f) => $f['unread'])),
        'items' => $items,
        'admin' => (bool) impersonator(),   // el super admin viendo la cuenta puede escribir y borrar
        'max'   => FEEDBACK_MAX_CHARS,
    ];
}

/** Marca como leídos los mensajes; con $upTo, solo hasta ese id (los que el usuario llegó a ver). */
function feedback_mark_read(int $userId, ?int $upTo = null): void
{
    db()->prepare('UPDATE user_feedback SET read_at = ? WHERE user_id = ? AND read_at IS NULL AND id <= ?')
        ->execute([db_now(), $userId, $upTo ?? PHP_INT_MAX]);
}

/** Lo ve en la app: usuarios comunes y el usuario que el super admin está viendo. */
function feedback_visible_for(?array $user): bool
{
    return $user !== null && (!is_superadmin($user) || is_impersonating());
}

/**
 * Envía un feedback del super admin $author al usuario $target y lo avisa por email.
 * Devuelve [errores, emailOk] (emailOk = null si no se intentó mandar el mail).
 */
function feedback_send(array $author, array $target, mixed $message, bool $notify = true): array
{
    $message = trim(str_replace("\r\n", "\n", (string) $message));
    $e = [];
    if (!is_superadmin($author)) $e[] = 'Solo un super admin puede enviar feedback.';
    if ((int) $author['id'] === (int) $target['id']) $e[] = 'No podés enviarte feedback a vos mismo.';
    if ($message === '') $e[] = 'Escribí el mensaje.';
    elseif (mb_strlen($message) > FEEDBACK_MAX_CHARS) $e[] = 'El mensaje puede tener hasta ' . FEEDBACK_MAX_CHARS . ' caracteres.';
    if ($e) {
        return [$e, null];
    }

    db()->prepare('INSERT INTO user_feedback (user_id, author_id, message) VALUES (?, ?, ?)')
        ->execute([(int) $target['id'], (int) $author['id'], $message]);
    $id = (int) db()->lastInsertId();

    $emailOk = null;
    if ($notify) {
        $emailOk = feedback_email($target, $author, $message);
        if ($emailOk) {
            db()->prepare('UPDATE user_feedback SET emailed = 1 WHERE id = ?')->execute([$id]);
        }
    }
    return [[], $emailOk];
}

function feedback_delete(int $id): void
{
    db()->prepare('DELETE FROM user_feedback WHERE id = ?')->execute([$id]);
}

/** URL absoluta de la app (para el link del email). */
function app_absolute_url(string $path): string
{
    $public = rtrim((string) config('app.public_url', ''), '/');
    if ($public === '') {
        $host   = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $public = (is_https() ? 'https' : 'http') . '://' . $host;
        return $public . url($path);
    }
    return $public . '/' . ltrim($path, '/');
}

/** Email de aviso con el mensaje completo y un botón para verlo en la app. */
function feedback_email_html(array $target, array $author, string $message): string
{
    ob_start();
    view('emails/feedback', [
        'nombre'  => $target['nombre'],
        'autor'   => trim($author['nombre'] . ' ' . $author['apellido']),
        'mensaje' => $message,
        'link'    => app_absolute_url('feedback.php'),
    ]);
    return (string) ob_get_clean();
}

function feedback_email(array $target, array $author, string $message): bool
{
    $autor = trim($author['nombre'] . ' ' . $author['apellido']);
    $text  = "Hola {$target['nombre']},\n\n$autor te dejó un nuevo feedback en " . config('app.name') . ":\n\n"
           . $message . "\n\nVer en la app: " . app_absolute_url('feedback.php') . "\n";
    return send_mail(
        $target['email'],
        trim($target['nombre'] . ' ' . $target['apellido']),
        'Tenés un nuevo feedback en ' . config('app.name'),
        feedback_email_html($target, $author, $message),
        $text
    );
}
