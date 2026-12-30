<?php
declare(strict_types=1);

/** Lee un valor de config/config.php usando notación con puntos: config('db.host'). */
function config(string $key, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $config = require APP_ROOT . '/config/config.php';
    }
    $value = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/** Escapa texto para imprimir en HTML. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Nonce único por pedido para los scripts en línea (lo usa la cabecera Content-Security-Policy). */
function csp_nonce(): string
{
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

function url(string $path = ''): string
{
    return rtrim(config('app.base_url'), '/') . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

/** Igual que asset() pero con ?v=fecha de modificación: el navegador baja el archivo de nuevo cuando cambia. */
function asset_v(string $path): string
{
    $file = APP_ROOT . '/assets/' . ltrim($path, '/');
    return asset($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Cuánto dura la sesión desde que se ingresa (una semana si config.php no dice otra cosa). */
function session_seconds(): int
{
    return max(1, (int) config('security.session_days', 7)) * 86400;
}

/**
 * Carpeta propia para las sesiones (sin acceso web, como todo storage/). En la carpeta general del hosting
 * las borra su limpieza automática, que no sabe que estas duran una semana. Null si no se puede usar.
 */
function session_dir(): ?string
{
    $dir = APP_ROOT . '/storage/sesiones';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    // storage/ no se sube con el deploy: la protección se crea acá si falta
    if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return is_dir($dir) && is_writable($dir) ? $dir : null;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** Lee un string de $_POST/$_GET recortado; ignora arrays u otros tipos. */
function input(string $key, string $default = '', ?array $source = null): string
{
    $source ??= $_POST;
    $value = $source[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $flashes;
}

function format_datetime(?string $value): string
{
    return $value ? date('d/m/Y H:i', strtotime($value)) : '—';
}

function initials(array $user): string
{
    $first = mb_substr($user['nombre'] ?? '', 0, 1);
    $last  = mb_substr($user['apellido'] ?? '', 0, 1);
    return mb_strtoupper($first . $last) ?: '?';
}

/** Renderiza una vista de app/views con variables. */
function view(string $name, array $vars = []): void
{
    extract($vars, EXTR_SKIP);
    require APP_ROOT . '/app/views/' . $name . '.php';
}
