/**
 * Le date di una sessione live sbagliate per errore (15/12, Alessandro):
 * l'inizio oltre due anni da oggi (`data-entro`) o una durata oltre le 24
 * ore (`data-durata-max-ore`). L'errore compare subito sotto il campo, alla
 * scelta della data e all'invio, che si ferma: quanto scritto resta. Il
 * server controlla comunque, con le stesse frasi (`data-errore`).
 */
(function () {
    'use strict';

    var inizio = document.getElementById('starts_at');
    var fine = document.getElementById('ends_at');

    if (!inizio || !fine || !inizio.form) {
        return;
    }

    function errore(campo, testo) {
        var id = campo.id + '-errore';
        var vecchio = document.getElementById(id);

        if (vecchio) {
            vecchio.remove();
        }
        campo.removeAttribute('aria-invalid');
        campo.removeAttribute('aria-describedby');

        if (testo === null) {
            return;
        }

        var p = document.createElement('p');
        p.className = 'campo-errore';
        p.id = id;
        p.setAttribute('role', 'alert');
        p.textContent = testo;
        campo.after(p);
        campo.setAttribute('aria-invalid', 'true');
        campo.setAttribute('aria-describedby', id);
    }

    /** Controlla le due date; true se vanno bene. */
    function controlla() {
        var entro = inizio.getAttribute('data-entro') || '';
        var lontano = inizio.value !== '' && entro !== '' && inizio.value > entro;
        errore(inizio, lontano ? inizio.getAttribute('data-errore') : null);

        var ore = parseInt(fine.getAttribute('data-durata-max-ore') || '0', 10);
        var durata = inizio.value !== '' && fine.value !== ''
            ? (new Date(fine.value).getTime() - new Date(inizio.value).getTime()) / 3600000
            : 0;
        var lunga = ore > 0 && durata > ore;
        errore(fine, lunga ? fine.getAttribute('data-errore') : null);

        return !lontano && !lunga;
    }

    inizio.addEventListener('change', controlla);
    fine.addEventListener('change', controlla);

    inizio.form.addEventListener('submit', function (evento) {
        if (!controlla()) {
            evento.preventDefault();
            (inizio.getAttribute('aria-invalid') ? inizio : fine).focus();
        }
    });
})();
