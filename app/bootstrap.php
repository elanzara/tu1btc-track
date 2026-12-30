<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/vendor/autoload.php';
require APP_ROOT . '/app/helpers.php';
require APP_ROOT . '/app/session.php';
require APP_ROOT . '/app/db.php';
require APP_ROOT . '/app/csrf.php';
require APP_ROOT . '/app/users.php';
require APP_ROOT . '/app/mailer.php';
require APP_ROOT . '/app/two_factor.php';
require APP_ROOT . '/app/tu1btc.php';
require APP_ROOT . '/app/recaptcha.php';
require APP_ROOT . '/app/auth.php';
require APP_ROOT . '/app/markets.php';
require APP_ROOT . '/app/futures.php';
require APP_ROOT . '/app/futures_image.php';
require APP_ROOT . '/app/feedback.php';
require APP_ROOT . '/app/alerts.php';

date_default_timezone_set(config('app.timezone'));

if (config('app.env') === 'local') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

if (PHP_SAPI !== 'cli') {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');

    // Content-Security-Policy: segunda barrera contra XSS. Los scripts en línea llevan un nonce por pedido;
    // los estilos permiten 'unsafe-inline' porque la app usa atributos style= en muchos lugares (quitarlos
    // sería un refactor grande y un estilo inyectado es mucho menos peligroso que un script).
    // Cuando el login usa reCAPTCHA, Google necesita cargar su script (google.com + gstatic.com) y mostrar
    // la casilla dentro de un iframe (frame-src). Si reCAPTCHA está apagado, la política queda igual que antes.
    $recaptchaOn = config('recaptcha.enabled', false)
        && config('recaptcha.site_key') && config('recaptcha.secret');
    $gScript = $recaptchaOn ? ' https://www.google.com https://www.gstatic.com' : '';
    $gFrame  = $recaptchaOn ? "frame-src https://www.google.com; " : '';

    header("Content-Security-Policy: "
        . "default-src 'self'; "
        . "script-src 'self' 'nonce-" . csp_nonce() . "'" . $gScript . "; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com; "
        . "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com; "
        . "img-src 'self' data: blob:; "
        . "connect-src 'self'; "
        . $gFrame
        . "manifest-src 'self'; "
        . "worker-src 'self'; "
        . "object-src 'none'; "
        . "base-uri 'self'; "
        . "form-action 'self'; "
        . "frame-ancestors 'none'");

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    if (ini_get('session.save_handler') === 'files' && ($sessionDir = session_dir())) {
        session_set_save_handler(new AppSessionHandler($sessionDir), true);
        ini_set('session.gc_probability', '1');   // la limpieza de las vencidas queda a cargo de la app
        ini_set('session.gc_divisor', '200');
    }
    ini_set('session.gc_maxlifetime', (string) (session_seconds() + 3600));
    session_name(config('security.session_name'));
    session_set_cookie_params([
        'lifetime' => session_seconds(),
        'path'     => rtrim(config('app.base_url'), '/') . '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
