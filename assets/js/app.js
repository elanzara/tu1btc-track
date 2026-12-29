(function () {
    'use strict';

    // Modo oscuro (se recuerda en el navegador).
    const root = document.documentElement;
    const themeBtn = document.getElementById('dark-mode-toggle');
    const syncThemeIcon = () => {
        if (!themeBtn) return;
        const icon = themeBtn.querySelector('i');
        icon.className = root.classList.contains('dark') ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
    };
    syncThemeIcon();
    themeBtn?.addEventListener('click', () => {
        root.classList.toggle('dark');
        try { localStorage.setItem('theme', root.classList.contains('dark') ? 'dark' : 'light'); } catch (e) {}
        document.getElementById('theme-color')?.setAttribute('content', root.classList.contains('dark') ? '#1e1e1e' : '#ffffff');
        syncThemeIcon();
    });

    // Menú de usuario.
    const userMenu = document.querySelector('.user-menu');
    const userTrigger = document.getElementById('user-menu-trigger');
    userTrigger?.addEventListener('click', (ev) => {
        ev.stopPropagation();
        const open = userMenu.classList.toggle('open');
        userTrigger.setAttribute('aria-expanded', String(open));
    });
    document.addEventListener('click', (ev) => {
        if (userMenu && !userMenu.contains(ev.target)) {
            userMenu.classList.remove('open');
            userTrigger?.setAttribute('aria-expanded', 'false');
        }
    });
    document.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape') userMenu?.classList.remove('open');
    });

    // Menú lateral (hamburguesa).
    const side = document.getElementById('side-menu');
    const sideBackdrop = document.getElementById('side-backdrop');
    const sideToggle = document.getElementById('side-toggle');
    const setSide = (open) => {
        if (!side) return;
        if (open) sideBackdrop.hidden = false;
        requestAnimationFrame(() => {
            side.classList.toggle('open', open);
            sideBackdrop.classList.toggle('on', open);
        });
        if (!open) setTimeout(() => { if (!side.classList.contains('open')) sideBackdrop.hidden = true; }, 300);
        side.setAttribute('aria-hidden', String(!open));
        sideToggle?.setAttribute('aria-expanded', String(open));
        root.classList.toggle('side-locked', open);
        if (open) document.getElementById('side-close')?.focus();
    };
    sideToggle?.addEventListener('click', () => setSide(true));
    document.getElementById('side-close')?.addEventListener('click', () => setSide(false));
    sideBackdrop?.addEventListener('click', () => setSide(false));
    document.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape' && side?.classList.contains('open')) setSide(false);
    });
    document.querySelectorAll('.side-parent').forEach((btn) => {
        btn.addEventListener('click', () => {
            const open = btn.closest('.side-group').classList.toggle('open');
            btn.setAttribute('aria-expanded', String(open));
        });
    });

    // Accesos por usuario: el mercado habilita/deshabilita sus opciones; aviso para super admin.
    const permBlock = document.getElementById('perm-block');
    if (permBlock) {
        const syncMarket = (box) => {
            const market = box.closest('.perm-market');
            const sections = market.querySelectorAll('[data-perm-section]');
            market.classList.toggle('on', box.checked);
            sections.forEach((s) => { s.disabled = !box.checked; });
            const count = market.querySelector('[data-perm-count]');
            if (count) {
                const n = [...sections].filter((s) => s.checked).length;
                count.textContent = box.checked ? `${n} de ${sections.length} opciones` : 'Sin acceso';
            }
        };
        permBlock.querySelectorAll('[data-perm-market]').forEach((box) => {
            syncMarket(box);
            box.addEventListener('change', () => {
                // Al habilitar un mercado sin opciones marcadas, se marcan todas.
                const sections = box.closest('.perm-market').querySelectorAll('[data-perm-section]');
                if (box.checked && ![...sections].some((s) => s.checked)) sections.forEach((s) => { s.checked = true; });
                syncMarket(box);
            });
        });
        permBlock.querySelectorAll('[data-perm-section]').forEach((s) => {
            s.addEventListener('change', () => syncMarket(s.closest('.perm-market').querySelector('[data-perm-market]')));
        });
        document.getElementById('rol')?.addEventListener('change', (ev) => {
            permBlock.dataset.superadmin = ev.target.value === 'superadmin' ? '1' : '0';
        });
    }

    // Cerrar alertas.
    document.querySelectorAll('.alert-close').forEach((btn) => {
        btn.addEventListener('click', () => btn.closest('.alert')?.remove());
    });

    // Confirmación en formularios con data-confirm.
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (ev) => {
            if (!window.confirm(form.dataset.confirm)) ev.preventDefault();
        });
    });

    // Mostrar / ocultar contraseña.
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.togglePassword);
            if (!input) return;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.querySelector('i').className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
        });
    });

    // Campo de código: solo dígitos y envío automático al completar los 6.
    document.querySelectorAll('[data-code-input]').forEach((input) => {
        input.addEventListener('input', () => {
            input.value = input.value.replace(/\D/g, '').slice(0, 6);
            if (input.value.length === 6) input.form?.requestSubmit();
        });
    });

    // Botón "Reenviar código" deshabilitado durante la espera.
    document.querySelectorAll('[data-cooldown]').forEach((btn) => {
        let left = parseInt(btn.dataset.cooldown, 10) || 0;
        if (left <= 0) return;
        const label = btn.querySelector('span');
        const original = label.textContent;
        btn.disabled = true;
        const tick = () => {
            if (left <= 0) {
                btn.disabled = false;
                label.textContent = original;
                return;
            }
            label.textContent = `${original} (${left}s)`;
            left--;
            setTimeout(tick, 1000);
        };
        tick();
    });

    // Generador de contraseñas: completa los campos indicados y las deja visibles.
    const generatePassword = (length = 14) => {
        const lower = 'abcdefghijkmnpqrstuvwxyz';
        const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        const digits = '23456789';
        const symbols = '!@#$%*?';
        const all = lower + upper + digits + symbols;
        const pick = (set) => set[crypto.getRandomValues(new Uint32Array(1))[0] % set.length];
        const chars = [pick(lower), pick(upper), pick(digits), pick(symbols)];
        while (chars.length < length) chars.push(pick(all));
        for (let i = chars.length - 1; i > 0; i--) {
            const j = crypto.getRandomValues(new Uint32Array(1))[0] % (i + 1);
            [chars[i], chars[j]] = [chars[j], chars[i]];
        }
        return chars.join('');
    };
    document.querySelectorAll('[data-generate-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const value = generatePassword();
            btn.dataset.generatePassword.split(',').forEach((id) => {
                const input = document.getElementById(id.trim());
                if (input) { input.value = value; input.type = 'text'; }
            });
            document.querySelectorAll('[data-toggle-password] i').forEach((i) => { i.className = 'fa-solid fa-eye-slash'; });
            navigator.clipboard?.writeText(value).catch(() => {});
        });
    });
})();
