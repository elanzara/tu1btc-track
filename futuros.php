<?php
require __DIR__ . '/app/bootstrap.php';

$user = require_login();
require_access($user, 'crypto', 'futuros');

$boot = [
    'api'      => url('futuros_api.php'),
    'csrf'     => csrf_token(),
    'back'     => url('crypto.php'),
    'nombre'   => $user['nombre'],
    'rules'    => FUTURES_DEFAULT_RULES,
    'chart'    => url('futuros_imagen.php'),
    'chartMax' => futures_schema_ready() ? FUTURES_CHARTS_MAX : 0,
    'shareImg' => ['logo' => asset('img/logo.png'), 'dir' => asset('img/compartir'),
        // versión de las imágenes: cambia cuando se reemplaza alguna, así el navegador no usa la guardada
        'v' => max(array_map('filemtime', glob(APP_ROOT . '/assets/img/compartir/*.*') ?: [__FILE__]))],
    'feedback' => futures_feedback_boot($user),
    'open'     => ($_GET['ver'] ?? '') === 'incumplimientos' ? 'out' : null,   // desde el aviso del super admin
    'state'    => futures_state((int) $user['id'], futures_account_current((int) $user['id'], $_GET['bitacora'] ?? null)),
];

view('header', [
    'pageTitle' => 'Trading futuros',
    'activeNav' => 'futuros',
    'extraCss'  => [asset('css/futuros.css') . '?v=' . filemtime(APP_ROOT . '/assets/css/futuros.css')],
]);
?>
<div id="fx">
    <!-- barra del módulo -->
    <header class="fx-top" id="fx-top" hidden>
        <div class="fx-top-in">
            <a class="fx-back" href="<?= e(url('crypto.php')) ?>" aria-label="Volver a Mercado Crypto"><i class="fa-solid fa-arrow-left"></i></a>
            <button type="button" class="fx-ev fx-acc" data-act="acc" title="Cambiar de bitácora" aria-haspopup="dialog"><b><span id="fx-acc-n">Trading futuros</span><i class="fa-solid fa-chevron-down"></i></b><span id="fx-day"></span></button>
            <nav class="fx-tabs" id="fx-tabs" aria-label="Secciones"></nav>
            <div class="fx-top-r">
                <div class="fx-cap"><span>Capital actual</span><b id="fx-cap"></b></div>
                <button type="button" class="fx-btn ghost sm fx-calc-b" data-act="calc" title="Calculadora de palanca" aria-label="Calculadora de palanca"><i class="fa-solid fa-calculator"></i><span>Calculadora</span></button>
                <button type="button" class="fx-btn sm" data-act="new"><i class="fa-solid fa-plus"></i>Registrar</button>
            </div>
        </div>
    </header>

    <main>
        <section class="fx-view" id="fx-v-ob" hidden></section>
        <section class="fx-view" id="fx-v-panel" hidden></section>
        <section class="fx-view" id="fx-v-log" hidden></section>
        <section class="fx-view" id="fx-v-bal" hidden></section>
        <section class="fx-view" id="fx-v-plan" hidden></section>
        <section class="fx-view" id="fx-v-fb" hidden></section>
    </main>

    <nav class="fx-bnav" id="fx-bnav" aria-label="Secciones" hidden></nav>

    <!-- panel lateral de registro -->
    <div class="fx-dr" id="fx-dr" hidden>
        <div class="fx-dr-back" data-act="close"></div>
        <div class="fx-dr-p" role="dialog" aria-modal="true" aria-labelledby="fx-dt">
            <div class="fx-dr-h"><div><span class="fx-k gd" id="fx-dk"></span><h3 id="fx-dt"></h3></div><button type="button" class="fx-x" data-act="close" aria-label="Cerrar">✕</button></div>
            <div class="fx-dr-b" id="fx-db"></div>
            <div class="fx-dr-f" id="fx-df"></div>
        </div>
    </div>

    <!-- panel lateral: calculadora de palanca -->
    <div class="fx-dr" id="fx-cdr" hidden>
        <div class="fx-dr-back" data-act="cclose"></div>
        <div class="fx-dr-p" role="dialog" aria-modal="true" aria-labelledby="fx-ct">
            <div class="fx-dr-h"><div><span class="fx-k gd">Calculadora</span><h3 id="fx-ct">Palanca según tu <span class="gt">stop</span></h3></div><button type="button" class="fx-x" data-act="cclose" aria-label="Cerrar">✕</button></div>
            <div class="fx-dr-b" id="fx-cb"></div>
            <div class="fx-dr-f" id="fx-cf"></div>
        </div>
    </div>

    <div class="fx-modal" id="fx-modal" role="dialog" aria-modal="true" hidden><div class="fx-mbox" id="fx-mbox"></div></div>
    <div class="fx-toasts" id="fx-toasts" aria-live="polite"></div>
</div>
<script nonce="<?= e(csp_nonce()) ?>">window.FX_BOOT = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<?php view('footer', ['extraJs' => [asset('js/futuros-compartir.js') . '?v=' . filemtime(APP_ROOT . '/assets/js/futuros-compartir.js'), asset('js/futuros.js') . '?v=' . filemtime(APP_ROOT . '/assets/js/futuros.js')]]); ?>
