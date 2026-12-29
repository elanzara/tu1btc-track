/* App instalable: registra el service worker y maneja los botones "Instalar app" ([data-app-install]). */
(function () {
    'use strict';
    const base = new URL('../../', document.currentScript.src);   // carpeta de la plataforma
    const hide = 'app-card-no';
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const card = document.getElementById('app-card');
    let prompt = null;

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => navigator.serviceWorker.register(new URL('sw.js', base)).catch(() => {}));
    }

    const show = (on) => {
        document.querySelectorAll('.app-install').forEach((b) => { b.hidden = !on; });
        let no = false;
        try { no = Date.now() - Number(localStorage.getItem(hide) || 0) < 30 * 864e5; } catch (e) {}   // "Ahora no" dura 30 días
        if (card) card.hidden = !on || no || !matchMedia('(max-width: 900px)').matches;
    };

    const iosSteps = () => {
        document.querySelector('.app-steps')?.remove();
        const d = document.createElement('dialog');
        d.className = 'app-steps';
        d.setAttribute('aria-labelledby', 'app-steps-t');
        d.innerHTML = '<h3 id="app-steps-t">Instalar en iPhone o iPad</h3><ol>' +
            '<li>Tocá <b>Compartir</b> <i class="fa-solid fa-arrow-up-from-bracket"></i>. Si no lo ves, está dentro de los tres puntitos.</li>' +
            '<li>Bajá y elegí <b>Agregar a inicio</b>.</li><li>Tocá <b>Agregar</b>.</li></ol>' +
            '<p class="muted">La primera vez que abras la app te va a pedir tu email y contraseña.</p>' +
            '<button type="button" class="btn btn-pill">Entendido</button>';
        d.querySelector('button').addEventListener('click', () => d.close());
        d.addEventListener('click', (ev) => { if (ev.target === d) d.close(); });
        d.addEventListener('close', () => d.remove());
        document.body.appendChild(d);
        d.showModal();
    };

    window.addEventListener('beforeinstallprompt', (ev) => { ev.preventDefault(); prompt = ev; show(true); });
    window.addEventListener('appinstalled', () => { prompt = null; show(false); });
    if (ios && !standalone) show(true);

    document.querySelectorAll('[data-app-install]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!prompt) { if (ios) iosSteps(); return; }
            const p = prompt; prompt = null;   // el navegador deja usarlo una sola vez
            p.prompt();
            await p.userChoice;
            show(false);
        });
    });
    document.getElementById('app-card-x')?.addEventListener('click', () => {
        try { localStorage.setItem(hide, String(Date.now())); } catch (e) {}
        card.hidden = true;
    });
})();
