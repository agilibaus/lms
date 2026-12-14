/**
 * Anteprima dell'immagine scelta, prima di salvare (14/12, Alessandro).
 *
 * Il campo file dice dove va l'anteprima con il suo id: l'immagine con
 * `data-anteprima-di="<id>"` e' il posto dell'immagine finale (quella
 * attuale, o una vuota e nascosta se non ce n'e'), con la sua forma. Scelto
 * un file, li' compare l'immagine scelta; gli elementi con
 * `data-anteprima-nascondi` spariscono (le iniziali, «Immagine attuale:»),
 * quelli con `data-anteprima-mostra` compaiono (la frase «Anteprima: …»).
 * Tolto il file, o premuto «Annulla» dove c'e' un pulsante di reset, torna
 * tutto com'era.
 *
 * Peso e formato si controllano subito (`data-anteprima-max-byte`, e i
 * formati di `accept`): se non vanno, il campo si svuota e sotto compare
 * l'errore. Il server controlla comunque: questo evita solo di scoprirlo
 * dopo l'invio. L'immagine resta sul dispositivo finche' non si salva.
 */
(function () {
    'use strict';

    var NOMI = {
        'image/png': 'PNG',
        'image/jpeg': 'JPG',
        'image/gif': 'GIF',
        'image/webp': 'WebP'
    };

    function formati(tipi) {
        var nomi = tipi.map(function (t) { return NOMI[t] || t; });
        if (nomi.length < 2) {
            return nomi.join('');
        }
        return nomi.slice(0, -1).join(', ') + ' o ' + nomi[nomi.length - 1];
    }

    function megabyte(byte) {
        return String(Math.round(byte / 1024 / 1024 * 10) / 10).replace('.', ',');
    }

    function avvia(input) {
        var id = input.id;
        var posto = document.querySelector('img[data-anteprima-di="' + id + '"]');
        if (!posto) {
            return;
        }

        var nascondi = document.querySelectorAll('[data-anteprima-nascondi="' + id + '"]');
        var mostra = document.querySelectorAll('[data-anteprima-mostra="' + id + '"]');
        var originale = {
            src: posto.getAttribute('src'),
            alt: posto.getAttribute('alt') || '',
            hidden: posto.hidden
        };
        var tipi = (input.getAttribute('accept') || '').split(',')
            .map(function (t) { return t.trim(); })
            .filter(function (t) { return t !== ''; });
        var maxByte = parseInt(input.getAttribute('data-anteprima-max-byte') || '0', 10);
        var descritto = input.getAttribute('aria-describedby');
        var indirizzo = null;
        var errore = null;

        function togliErrore() {
            if (!errore) {
                return;
            }
            errore.remove();
            errore = null;
            input.removeAttribute('aria-invalid');
            if (descritto) {
                input.setAttribute('aria-describedby', descritto);
            } else {
                input.removeAttribute('aria-describedby');
            }
        }

        function mostraErrore(testo) {
            errore = document.createElement('p');
            errore.className = 'campo-errore';
            errore.id = id + '-errore';
            errore.setAttribute('role', 'alert');
            errore.textContent = testo;
            // Accanto al campo; dove il campo sta in riga con il suo
            // pulsante (il profilo), sotto la riga.
            var dopo = input.closest('.form-inline') || input;
            dopo.after(errore);
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', (descritto ? descritto + ' ' : '') + errore.id);
        }

        function ripristina() {
            if (indirizzo) {
                URL.revokeObjectURL(indirizzo);
                indirizzo = null;
            }
            if (originale.src === null) {
                posto.removeAttribute('src');
            } else {
                posto.setAttribute('src', originale.src);
            }
            posto.setAttribute('alt', originale.alt);
            posto.hidden = originale.hidden;
            nascondi.forEach(function (e) { e.hidden = false; });
            mostra.forEach(function (e) { e.hidden = true; });
        }

        function aggiorna() {
            togliErrore();
            ripristina();

            var file = input.files && input.files[0];
            if (!file) {
                return;
            }

            // Un file senza tipo (raro) lo giudica il server.
            if (file.type !== '' && tipi.length > 0 && tipi.indexOf(file.type) === -1) {
                input.value = '';
                mostraErrore('Questo formato non è accettato: scegli un’immagine ' + formati(tipi) + '.');
                return;
            }
            if (maxByte > 0 && file.size > maxByte) {
                input.value = '';
                mostraErrore('L’immagine pesa più di ' + megabyte(maxByte) + ' MB: scegline una più leggera.');
                return;
            }

            indirizzo = URL.createObjectURL(file);
            posto.setAttribute('src', indirizzo);
            if (originale.alt !== '') {
                posto.setAttribute('alt', 'Anteprima dell’immagine scelta');
            }
            posto.hidden = false;
            nascondi.forEach(function (e) { e.hidden = true; });
            mostra.forEach(function (e) { e.hidden = false; });
        }

        // Un file che il browser non sa mostrare: torna l'immagine di prima,
        // e decide il server.
        posto.addEventListener('error', function () {
            if (indirizzo) {
                ripristina();
            }
        });

        input.addEventListener('change', aggiorna);

        if (input.form) {
            input.form.addEventListener('reset', function () {
                window.setTimeout(aggiorna, 0);
            });
        }
    }

    document.querySelectorAll('input[type="file"][id]').forEach(avvia);
})();
