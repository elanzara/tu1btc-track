/**
 * Reordenar setups arrastrando (solo pantalla de admin). Se arrastra desde la manija de cada fila;
 * al soltar se guarda el nuevo orden con un POST (action=reorder) que responde en JSON, sin recargar.
 */
(function () {
    'use strict';

    var tbody = document.getElementById('setups-rows');
    if (!tbody) {
        return;
    }

    var note = document.getElementById('setups-order-note');
    var dragRow = null;

    function setNote(text, isError) {
        if (!note) {
            return;
        }
        note.textContent = text || '';
        note.classList.toggle('is-error', !!isError);
    }

    // Fila sobre cuyo medio superior está el cursor (para insertar antes); null = al final.
    function rowAfter(y) {
        var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr:not(.dragging)'));
        for (var i = 0; i < rows.length; i++) {
            var box = rows[i].getBoundingClientRect();
            if (y < box.top + box.height / 2) {
                return rows[i];
            }
        }
        return null;
    }

    function saveOrder() {
        var ids = Array.prototype.slice.call(tbody.querySelectorAll('tr'))
            .map(function (tr) { return tr.getAttribute('data-id'); })
            .filter(Boolean);

        var data = new FormData();
        data.append('action', 'reorder');
        data.append('_csrf', tbody.getAttribute('data-csrf') || '');
        ids.forEach(function (id) { data.append('ids[]', id); });

        setNote('Guardando orden…', false);
        fetch(window.location.href, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'fetch' }
        })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
            .then(function (j) {
                if (j && j.ok) {
                    setNote('Orden guardado.', false);
                } else {
                    setNote('No se pudo guardar el orden. Recargá la página.', true);
                }
            })
            .catch(function () {
                setNote('No se pudo guardar el orden. Recargá la página.', true);
            });
    }

    tbody.addEventListener('dragstart', function (e) {
        var handle = e.target.closest ? e.target.closest('.drag-handle') : null;
        if (!handle) {
            e.preventDefault();   // solo se arrastra desde la manija
            return;
        }
        dragRow = handle.closest('tr');
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', ''); } catch (err) { /* Firefox lo exige */ }
        // Deja aplicar la clase después de tomar la imagen fantasma.
        window.setTimeout(function () { if (dragRow) { dragRow.classList.add('dragging'); } }, 0);
    });

    tbody.addEventListener('dragover', function (e) {
        if (!dragRow) {
            return;
        }
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        var after = rowAfter(e.clientY);
        if (after === null) {
            tbody.appendChild(dragRow);
        } else if (after !== dragRow) {
            tbody.insertBefore(dragRow, after);
        }
    });

    tbody.addEventListener('drop', function (e) {
        e.preventDefault();
    });

    tbody.addEventListener('dragend', function () {
        if (!dragRow) {
            return;
        }
        dragRow.classList.remove('dragging');
        dragRow = null;
        saveOrder();
    });
})();
