/*
 * Il colore dello sfondo della pagina di accesso (07/12, Alessandro), in
 * Impostazioni › Aspetto: il campo di testo e' quello che si salva; il
 * quadratino accanto sceglie a vista e scrive nel campo, e il campo, quando
 * e' un colore valido, aggiorna il quadratino. «Svuota campo» toglie il
 * colore scritto: salvando torna quello della tavolozza, che il quadratino
 * mostra subito.
 */
(function () {
    'use strict';

    document.querySelectorAll('.sfondo-colore-campi').forEach(function (riga) {
        var scelta = riga.querySelector('.sfondo-colore-scelta');
        var codice = riga.querySelector('.sfondo-colore-codice');
        var svuota = riga.querySelector('.sfondo-colore-svuota');

        if (!scelta || !codice) {
            return;
        }

        scelta.addEventListener('input', function () {
            codice.value = scelta.value.toUpperCase();
        });

        codice.addEventListener('input', function () {
            var v = codice.value.trim();
            if (v !== '' && v.charAt(0) !== '#') {
                v = '#' + v;
            }
            if (/^#[0-9a-fA-F]{6}$/.test(v)) {
                scelta.value = v.toLowerCase();
            }
        });

        if (svuota) {
            svuota.addEventListener('click', function () {
                codice.value = '';
                scelta.value = scelta.getAttribute('data-tavolozza') || scelta.value;
                codice.focus();
            });
        }
    });
})();
