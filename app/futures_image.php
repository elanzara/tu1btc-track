<?php
declare(strict_types=1);

/*
 * Trading futuros: lectura de una captura de operación (tarjeta de PnL de Binance, BingX, etc.)
 * con Claude. Devuelve datos para PRE-COMPLETAR el formulario; nunca guarda la operación.
 * La imagen no se guarda en el servidor.
 */

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;

const FUTURES_IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

const FUTURES_IMAGE_PROMPT = <<<'TXT'
Sos un extractor de datos para una bitácora de trading de futuros perpetuos de criptomonedas.
Vas a recibir una captura de pantalla de un exchange (Binance, BingX, Bybit, OKX, Bitget, MEXC u otro):
normalmente una tarjeta de "compartir PnL" o una fila del historial de posiciones cerradas.

Extraé SOLO lo que se lee en la imagen. Si un dato no aparece, está cortado o no se puede leer con
seguridad, devolvé null en ese campo. Nunca inventes ni estimes valores.

Campos:
- is_trade: true si la imagen muestra una operación de futuros; false si es cualquier otra cosa.
- exchange: nombre del exchange según el logo o el texto (ej. "Binance", "BingX").
- symbol: par operado sin espacios ni barras ni la palabra perpetuo (ej. "BTCUSDT", "ETHUSDT").
- side: "LONG" o "SHORT" (Long/Buy/Compra = LONG; Short/Sell/Venta = SHORT).
- leverage: apalancamiento como número (ej. 20 para "20x").
- pnl_usdt: ganancia o pérdida realizada en USDT, con signo (negativo si es pérdida). Redondeá a 2 decimales.
- roi_percent: porcentaje de ROI/ROE de la posición, con signo (ej. -18.81). No es el PnL en USDT.
- entry_price y exit_price: precio de entrada y de salida/cierre (puede decir "Average Close Price").
  Si se ven truncados o no tienen sentido para el activo (ej. "55" para BTC), devolvé null.
- stop_loss_price: precio del stop loss (puede figurar como "SL", "Stop Loss", "TP/SL", "Stop price" o
  "Precio de activación" de una orden de stop) SOLO si la imagen lo muestra explícitamente; si no, null.
  No lo confundas con el precio de liquidación ni con el take profit.
- margin_usdt: margen inicial en USDT SOLO si la imagen lo muestra explícitamente; si no, null.
- datetime: fecha y hora que figura en la imagen, en formato "YYYY-MM-DD HH:MM" (o "YYYY-MM-DD HH:MM:SS").
- unreadable: lista breve, en español, de datos que se ven pero no se pudieron leer con seguridad.

Formato de números: cada exchange usa separadores distintos. En español, Binance usa punto para miles
y coma decimal ("55.844,15" = 55844.15; "-17,86" = -17.86). Otros usan coma para miles y punto decimal
("58,716.3" = 58716.3; "59,243" = 59243 si es un precio de BTC). Usá el contexto (magnitud lógica del
precio del activo) para interpretar cada número. Devolvé siempre números JSON con punto decimal.
TXT;

function futures_image_api_key(): string
{
    $key = trim((string) config('ai.api_key', ''));
    if ($key === '') {
        $key = trim((string) getenv('ANTHROPIC_API_KEY'));
    }
    return $key;
}

function futures_image_enabled(): bool
{
    return futures_image_api_key() !== '';
}

function futures_image_reads_today(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM futures_image_reads WHERE user_id = ? AND created_at >= ?');
    $stmt->execute([$userId, date('Y-m-d 00:00:00')]);
    return (int) $stmt->fetchColumn();
}

function futures_image_log(int $userId, bool $ok, string $exchange = '', int $in = 0, int $out = 0, string $error = ''): void
{
    db()->prepare('INSERT INTO futures_image_reads (user_id, ok, exchange, input_tokens, output_tokens, error) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$userId, $ok ? 1 : 0, mb_substr($exchange, 0, 40), $in, $out, mb_substr($error, 0, 255)]);
}

/** Esquema de salida: todos los campos obligatorios; los opcionales admiten null. */
function futures_image_schema(): array
{
    $num  = ['anyOf' => [['type' => 'number'], ['type' => 'null']]];
    $str  = ['anyOf' => [['type' => 'string'], ['type' => 'null']]];
    $prop = [
        'is_trade'    => ['type' => 'boolean'],
        'exchange'    => $str,
        'symbol'      => $str,
        'side'        => ['anyOf' => [['type' => 'string', 'enum' => ['LONG', 'SHORT']], ['type' => 'null']]],
        'leverage'    => $num,
        'pnl_usdt'    => $num,
        'roi_percent' => $num,
        'entry_price' => $num,
        'exit_price'  => $num,
        'stop_loss_price' => $num,
        'margin_usdt' => $num,
        'datetime'    => $str,
        'unreadable'  => ['type' => 'array', 'items' => ['type' => 'string']],
    ];
    return ['type' => 'object', 'properties' => $prop, 'required' => array_keys($prop), 'additionalProperties' => false];
}

/**
 * Lee la imagen (data URL base64) y devuelve [errores, resultado].
 * resultado = ['fields' => campos del formulario, 'info' => datos de contexto, 'warnings' => avisos, 'missing' => campos sin dato]
 */
function futures_image_read(int $userId, mixed $dataUrl): array
{
    if (!futures_image_enabled()) {
        return [['La lectura de imágenes no está configurada (falta la API key de Anthropic).'], null];
    }
    if (!is_string($dataUrl) || !preg_match('#^data:(image/[a-z]+);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
        return [['No se recibió una imagen válida.'], null];
    }
    $bin = base64_decode($m[2], true);
    $max = (float) config('ai.max_image_mb', 5) * 1024 * 1024;
    if ($bin === false || $bin === '') {
        return [['No se recibió una imagen válida.'], null];
    }
    if (strlen($bin) > $max) {
        return [['La imagen es demasiado grande (máximo ' . config('ai.max_image_mb', 5) . ' MB).'], null];
    }
    // Tipo real según el contenido, no según lo que declara el navegador.
    $info = @getimagesizefromstring($bin);
    $mime = $info['mime'] ?? '';
    if (!in_array($mime, FUTURES_IMAGE_TYPES, true)) {
        return [['Formato no soportado. Usá PNG, JPG, WEBP o GIF.'], null];
    }

    $limit = (int) config('ai.daily_limit', 30);
    if ($limit > 0 && futures_image_reads_today($userId) >= $limit) {
        return [['Llegaste al límite de ' . $limit . ' lecturas de imágenes por hoy. Podés cargar la operación a mano.'], null];
    }

    try {
        $client = new Client(
            apiKey: futures_image_api_key(),
            requestOptions: ['timeout' => (float) config('ai.timeout_seconds', 60), 'maxRetries' => 1],
        );
        $msg = $client->beta->messages->create(
            maxTokens: 4000,
            model: (string) config('ai.model', 'claude-opus-5-5'),
            system: FUTURES_IMAGE_PROMPT,
            messages: [[
                'role'    => 'user',
                'content' => [
                    ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $mime, 'data' => base64_encode($bin)]],
                    ['type' => 'text', 'text' => 'Extraé los datos de esta operación.'],
                ],
            ]],
            outputConfig: [
                'effort' => (string) config('ai.effort', 'low'),
                'format' => ['type' => 'json_schema', 'schema' => futures_image_schema()],
            ],
            // Si el modelo rechaza la solicitud por política, el servidor reintenta con el modelo de respaldo por defecto.
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );
    } catch (AuthenticationException | PermissionDeniedException $e) {
        futures_image_log($userId, false, error: 'auth: ' . $e->getMessage());
        return [['La API key de Anthropic no es válida o no tiene permisos. Revisala en config/config.php.'], null];
    } catch (RateLimitException $e) {
        futures_image_log($userId, false, error: 'rate: ' . $e->getMessage());
        return [['El servicio de lectura está saturado en este momento. Probá de nuevo en un minuto.'], null];
    } catch (PaymentRequiredException $e) {
        futures_image_log($userId, false, error: 'billing: ' . $e->getMessage());
        return [['La cuenta de Anthropic no tiene créditos. Cargá saldo en platform.claude.com → Billing.'], null];
    } catch (BadRequestException $e) {
        futures_image_log($userId, false, error: 'bad: ' . $e->getMessage());
        if (stripos($e->getMessage(), 'credit balance') !== false) {
            return [['La cuenta de Anthropic no tiene créditos. Cargá saldo en platform.claude.com → Billing.'], null];
        }
        error_log('futures_image 400: ' . $e->getMessage());
        return [['No se pudo procesar la imagen. Probá con otra captura.'], null];
    } catch (APIStatusException $e) {
        futures_image_log($userId, false, error: 'status: ' . $e->getMessage());
        error_log('futures_image status: ' . $e->getMessage());
        return [['El servicio de lectura respondió con un error. Probá de nuevo en unos minutos.'], null];
    } catch (APIConnectionException $e) {
        futures_image_log($userId, false, error: 'conn: ' . $e->getMessage());
        return [['No se pudo conectar con el servicio de lectura. Revisá la conexión a internet del servidor.'], null];
    }

    $in  = (int) ($msg->usage->inputTokens ?? 0);
    $out = (int) ($msg->usage->outputTokens ?? 0);

    if ($msg->stopReason === 'refusal') {
        futures_image_log($userId, false, '', $in, $out, 'refusal');
        return [['No se pudo leer esta imagen. Cargá la operación a mano.'], null];
    }
    $raw = null;
    foreach ($msg->content as $block) {
        if ($block->type === 'text') {
            $raw = json_decode($block->text, true);
            break;
        }
    }
    if (!is_array($raw) || $msg->stopReason === 'max_tokens') {
        futures_image_log($userId, false, '', $in, $out, 'respuesta inválida: ' . (string) $msg->stopReason);
        return [['No se pudo interpretar la lectura. Probá de nuevo o cargá la operación a mano.'], null];
    }

    $exchange = is_string($raw['exchange'] ?? null) ? trim($raw['exchange']) : '';
    futures_image_log($userId, true, $exchange, $in, $out);

    if (empty($raw['is_trade'])) {
        return [['La imagen no parece ser una operación de futuros. Subí la tarjeta de PnL o el historial de la posición cerrada.'], null];
    }
    return [[], futures_image_normalize($raw)];
}

/** Valida y convierte la lectura en valores del formulario + avisos. */
function futures_image_normalize(array $r): array
{
    $n = static fn (string $k): ?float => isset($r[$k]) && is_numeric($r[$k]) && is_finite((float) $r[$k]) ? (float) $r[$k] : null;
    $f = [];
    $w = [];

    // Activo
    if (is_string($r['symbol'] ?? null)) {
        $sym = strtoupper($r['symbol']);
        $sym = preg_replace('/PERPETU(O|AL)|PERP|SWAP/', '', $sym);
        $sym = preg_replace('/[^A-Z0-9]/', '', $sym);
        if ($sym !== '' && strlen($sym) <= 20) {
            $f['asset'] = $sym;
        }
    }

    // Dirección
    if (in_array($r['side'] ?? null, ['LONG', 'SHORT'], true)) {
        $f['side'] = $r['side'];
    }

    // Apalancamiento
    $lev = $n('leverage');
    if ($lev !== null) {
        if ($lev >= 1 && $lev <= 200) {
            $f['lev'] = round($lev, 2);
        } else {
            $w[] = 'El apalancamiento leído (' . $lev . 'x) está fuera de rango; revisalo.';
        }
    }

    // PnL y resultado
    $pnl = $n('pnl_usdt');   // sin redondear: se usa también para calcular el margen
    if ($pnl !== null) {
        $f['pnl']    = round($pnl, 2);
        $f['result'] = $pnl > 0 ? 'WIN' : ($pnl < 0 ? 'LOSS' : 'BE');
    }

    // Margen: el que muestra la imagen o PnL ÷ ROI
    $roi    = $n('roi_percent');
    $margin = $n('margin_usdt');
    $entry  = $n('entry_price');
    $exit   = $n('exit_price');
    if ($margin !== null && $margin > 0) {
        $f['margin'] = round($margin, 2);
    } elseif ($pnl !== null && $roi !== null && abs($roi) >= 0.01 && $pnl != 0.0) {
        if (($pnl > 0) !== ($roi > 0)) {
            $w[] = 'El PnL y el ROI % tienen signos distintos; no se calculó el margen.';
        } else {
            $f['margin']    = round(abs($pnl / $roi * 100), 2);
            $f['marginCalc'] = true;
        }
    }

    // Precio de entrada y stop loss (opcionales)
    if ($entry !== null && $entry > 0) {
        $f['entry'] = round($entry, 8);
    }
    $sl = $n('stop_loss_price');
    if ($sl !== null && $sl > 0) {
        $side = $f['side'] ?? null;
        if ($entry > 0 && $side && (($side === 'LONG' && $sl >= $entry) || ($side === 'SHORT' && $sl <= $entry))) {
            $w[] = 'El stop loss leído (' . $sl . ') no tiene sentido para un ' . ucfirst(strtolower($side)) . '; no se completó.';
        } else {
            $f['sl'] = round($sl, 8);
        }
    }

    // Control cruzado: el ROI que surge de los precios debería parecerse al informado (las comisiones lo mueven un poco).
    if ($entry > 0 && $exit > 0 && isset($f['lev'], $f['side']) && $roi !== null) {
        $implied = ($exit - $entry) / $entry * $f['lev'] * 100 * ($f['side'] === 'LONG' ? 1 : -1);
        if (abs($implied - $roi) > max(5.0, abs($roi) * 0.35)) {
            $w[] = 'Los precios de entrada/salida no coinciden con el ROI leído; revisá dirección, apalancamiento y PnL.';
        }
    }

    // Fecha y hora
    if (is_string($r['datetime'] ?? null)) {
        $s  = trim($r['datetime']);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $s) ?: DateTimeImmutable::createFromFormat('!Y-m-d H:i', $s);
        if ($dt) {
            if ($dt->getTimestamp() > time() + 6 * 3600) {
                $w[] = 'La fecha de la imagen está en el futuro; se dejó la fecha actual.';
            } else {
                $f['dt'] = $dt->format('Y-m-d\TH:i');
            }
        }
    }

    foreach (($r['unreadable'] ?? []) as $u) {
        if (is_string($u) && trim($u) !== '') {
            $w[] = 'No se pudo leer con seguridad: ' . mb_substr(trim($u), 0, 160);
        }
    }

    $labels  = ['dt' => 'fecha', 'asset' => 'activo', 'side' => 'dirección', 'lev' => 'apalancamiento', 'margin' => 'margen', 'pnl' => 'P&L'];
    $missing = array_values(array_diff_key($labels, $f));

    return [
        'fields'   => $f,
        'info'     => [
            'exchange' => is_string($r['exchange'] ?? null) ? mb_substr(trim($r['exchange']), 0, 40) : '',
            'entry'    => $entry,
            'exit'     => $exit,
            'roi'      => $roi,
        ],
        'warnings' => $w,
        'missing'  => $missing,
    ];
}
