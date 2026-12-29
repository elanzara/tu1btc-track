<?php /** Aviso de Inicio y pasos para iPhone de la app instalable. Todo arranca oculto: lo muestra pwa.js si se puede instalar. */ ?>
<section class="card app-card" id="app-card" hidden>
    <img src="<?= e(asset_v('img/app/icono-192.png')) ?>" alt="" width="56" height="56">
    <div class="app-card-b">
        <strong>Instalá TU1BTC en tu celular</strong>
        <span class="muted">Entrá con un toque, a pantalla completa.</span>
    </div>
    <button type="button" class="btn btn-pill" data-app-install>Instalar</button>
    <button type="button" class="icon-btn app-card-x" id="app-card-x" aria-label="Ahora no"><i class="fa-solid fa-xmark"></i></button>
</section>
