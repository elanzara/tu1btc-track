<?php
/**
 * Instalador por consola: crea la base, las tablas y el usuario super admin.
 *
 *   C:\xampp\php\php.exe install\install.php --email=admin@dominio.com --nombre=Admin [--apellido=X] [--password=Clave123]
 *
 * Si no se pasa --password se genera una aleatoria y se muestra en pantalla.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$opts     = getopt('', ['email:', 'nombre:', 'apellido::', 'password::']);
$email    = normalize_email((string) ($opts['email'] ?? ''));
$nombre   = trim((string) ($opts['nombre'] ?? ''));
$apellido = trim((string) ($opts['apellido'] ?? ''));
$password = (string) ($opts['password'] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $nombre === '') {
    fwrite(STDERR, "Uso: php install/install.php --email=admin@dominio.com --nombre=Admin [--apellido=X] [--password=Clave123]\n");
    exit(1);
}

$generated = false;
if ($password === '') {
    $password  = 'Tu1' . bin2hex(random_bytes(6));
    $generated = true;
}
if ($error = validate_password($password, $password)) {
    fwrite(STDERR, "Contraseña inválida: $error\n");
    exit(1);
}

// 1. Base de datos (en PostgreSQL tiene que estar creada de antes)
if (!db_is_pgsql()) {
$server = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=utf8mb4', config('db.host'), config('db.port')),
    config('db.user'),
    config('db.pass'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$dbName = str_replace('`', '', config('db.name'));
$server->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
echo "Base `$dbName` lista.\n";
}

// 2. Tablas
if (db_is_pgsql()) {
    db()->exec(file_get_contents(APP_ROOT . '/database/schema_pgsql.sql'));
} else {
$sql = file_get_contents(APP_ROOT . '/database/schema.sql');
$sql = preg_replace('/^\s*--.*$/m', '', $sql);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    db()->exec($statement);
}
}
echo "Tablas creadas.\n";

// 3. Super admin
$existing = user_find_by_email($email);
if ($existing) {
    db()->prepare("UPDATE users SET rol = 'superadmin', activo = 1 WHERE id = ?")->execute([$existing['id']]);
    user_set_password((int) $existing['id'], $password);
    echo "El usuario $email ya existía: se lo dejó como super admin activo y se actualizó su contraseña.\n";
} else {
    user_create(
        ['nombre' => $nombre, 'apellido' => $apellido, 'email' => $email, 'rol' => 'superadmin', 'activo' => true],
        $password
    );
    echo "Super admin $email creado.\n";
}

if ($generated) {
    echo "Contraseña generada: $password\n";
    echo "Cambiala desde 'Mi perfil' después de ingresar.\n";
}
