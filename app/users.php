<?php
declare(strict_types=1);

const USER_ROLES = [
    'superadmin' => 'Super admin',
    'usuario'    => 'Usuario',
];

function normalize_email(string $email): string
{
    return mb_strtolower(trim($email));
}

function user_find(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function user_find_by_email(string $email): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([normalize_email($email)]);
    return $stmt->fetch() ?: null;
}

function user_email_exists(string $email, ?int $exceptId = null): bool
{
    $stmt = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
    $stmt->execute([normalize_email($email), $exceptId ?? 0]);
    return (bool) $stmt->fetchColumn();
}

/** Lista paginada con búsqueda por nombre, apellido o email. Devuelve [filas, total]. */
function users_search(string $query, int $page, int $perPage): array
{
    $where  = '';
    $params = [];
    if ($query !== '') {
        $like   = '%' . addcslashes(mb_strtolower($query), '%_\\') . '%';
        $where  = 'WHERE LOWER(nombre) LIKE :q1 OR LOWER(apellido) LIKE :q2 OR email LIKE :q3';
        $params = [':q1' => $like, ':q2' => $like, ':q3' => $like];
    }

    $count = db()->prepare("SELECT COUNT(*) FROM users $where");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $offset = max(0, ($page - 1) * $perPage);
    $stmt = db()->prepare(
        "SELECT id, nombre, apellido, email, rol, activo, two_factor_enabled, ultimo_login_at, created_at
         FROM users $where
         ORDER BY created_at DESC, id DESC
         LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);

    return [$stmt->fetchAll(), $total];
}

function user_create(array $data, string $password, ?int $createdBy = null): int
{
    $stmt = db()->prepare(
        'INSERT INTO users (nombre, apellido, email, password_hash, rol, activo, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $data['nombre'],
        $data['apellido'],
        normalize_email($data['email']),
        password_hash($password, PASSWORD_DEFAULT),
        $data['rol'],
        $data['activo'] ? 1 : 0,
        $createdBy,
    ]);
    return (int) db()->lastInsertId();
}

function user_update(int $id, array $data): void
{
    $stmt = db()->prepare(
        'UPDATE users SET nombre = ?, apellido = ?, email = ?, rol = ?, activo = ? WHERE id = ?'
    );
    $stmt->execute([
        $data['nombre'],
        $data['apellido'],
        normalize_email($data['email']),
        $data['rol'],
        $data['activo'] ? 1 : 0,
        $id,
    ]);
}

/** Cambia la clave e invalida las demás sesiones abiertas del usuario (auth_version). */
function user_set_password(int $id, string $password): void
{
    $stmt = db()->prepare(
        'UPDATE users SET password_hash = ?, auth_version = auth_version + 1 WHERE id = ?'
    );
    $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
}

function user_set_active(int $id, bool $active): void
{
    $stmt = db()->prepare('UPDATE users SET activo = ? WHERE id = ?');
    $stmt->execute([$active ? 1 : 0, $id]);
}

function user_delete(int $id): void
{
    $charts = futures_charts_of($id);
    db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    array_map('futures_chart_unlink', $charts);
}

function count_active_superadmins(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM users WHERE rol = 'superadmin' AND activo = 1")->fetchColumn();
}

/** True si el usuario es el único super admin activo (no se lo puede degradar, desactivar ni eliminar). */
function is_last_active_superadmin(array $user): bool
{
    return $user['rol'] === 'superadmin' && (int) $user['activo'] === 1 && count_active_superadmins() <= 1;
}

/** Valida los datos del formulario de usuario. Devuelve [datos, errores]. */
function validate_user_input(array $input, ?int $id = null): array
{
    $data = [
        'nombre'   => mb_substr(trim((string) ($input['nombre'] ?? '')), 0, 80),
        'apellido' => mb_substr(trim((string) ($input['apellido'] ?? '')), 0, 80),
        'email'    => normalize_email((string) ($input['email'] ?? '')),
        'rol'      => (string) ($input['rol'] ?? 'usuario'),
        'activo'   => !empty($input['activo']),
    ];
    $errors = [];

    if ($data['nombre'] === '') {
        $errors['nombre'] = 'Ingresá el nombre.';
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($data['email']) > 190) {
        $errors['email'] = 'Ingresá un email válido.';
    } elseif (user_email_exists($data['email'], $id)) {
        $errors['email'] = 'Ya existe un usuario con ese email.';
    }
    if (!array_key_exists($data['rol'], USER_ROLES)) {
        $errors['rol'] = 'Rol inválido.';
    }

    return [$data, $errors];
}

/** Devuelve el mensaje de error o null si la clave es válida. */
function validate_password(string $password, string $confirm): ?string
{
    $min = (int) config('security.password_min_length', 8);
    if (mb_strlen($password) < $min) {
        return "La contraseña debe tener al menos $min caracteres.";
    }
    if (strlen($password) > 72) {
        return 'La contraseña no puede superar los 72 caracteres.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'La contraseña debe incluir letras y números.';
    }
    if (!hash_equals($password, $confirm)) {
        return 'Las contraseñas no coinciden.';
    }
    return null;
}
