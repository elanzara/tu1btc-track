<?php
declare(strict_types=1);

/**
 * reCAPTCHA v2 ("No soy un robot") en el login. Se activa y se configura en config.php → 'recaptcha'.
 * Si no está configurado, todo queda inactivo y el login funciona igual que antes.
 */
function recaptcha_enabled(): bool
{
    return (bool) config('recaptcha.enabled', false)
        && (string) config('recaptcha.site_key', '') !== ''
        && (string) config('recaptcha.secret', '') !== '';
}

function recaptcha_site_key(): string
{
    return (string) config('recaptcha.site_key', '');
}

/** Script de la API de Google; se incluye una sola vez en la página del login. */
function recaptcha_script_tag(): string
{
    return recaptcha_enabled()
        ? '<script src="https://www.google.com/recaptcha/api.js" async defer></script>'
        : '';
}

/** Widget "No soy un robot" para poner dentro del formulario. */
function recaptcha_widget(): string
{
    return recaptcha_enabled()
        ? '<div class="g-recaptcha" data-sitekey="' . e(recaptcha_site_key()) . '"></div>'
        : '';
}

/**
 * Verifica contra Google el token que mandó el navegador. Ante un error de red se responde true: no se
 * bloquea el login por una caída de Google (el límite de intentos sigue protegiendo). Un token vacío o
 * inválido sí se rechaza.
 */
function recaptcha_verify(): bool
{
    if (!recaptcha_enabled()) {
        return true;
    }
    $token = $_POST['g-recaptcha-response'] ?? '';
    if (!is_string($token) || $token === '') {
        return false;
    }

    $post = http_build_query([
        'secret'   => (string) config('recaptcha.secret', ''),
        'response' => $token,
        'remoteip' => client_ip(),
    ]);
    $url = 'https://www.google.com/recaptcha/api/siteverify';

    try {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $post,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_CONNECTTIMEOUT => 5,
            ]);
            $body = curl_exec($ch);
            $err  = curl_error($ch);
            curl_close($ch);
        } else {
            // Respaldo si no está la extensión cURL.
            $ctx  = stream_context_create(['http' => [
                'method'        => 'POST',
                'header'        => 'Content-Type: application/x-www-form-urlencoded',
                'content'       => $post,
                'timeout'       => 5,
                'ignore_errors' => true,
            ]]);
            $body = @file_get_contents($url, false, $ctx);
            $err  = 'file_get_contents';
        }

        if ($body === false) {
            error_log('reCAPTCHA: no se pudo verificar (' . $err . ')');
            return true;   // no bloquear el login por una caída de la verificación
        }
        $data = json_decode((string) $body, true);
        return is_array($data) && !empty($data['success']);
    } catch (\Throwable $e) {
        error_log('reCAPTCHA: ' . $e->getMessage());
        return true;
    }
}
