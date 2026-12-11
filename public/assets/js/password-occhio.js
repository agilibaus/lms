/*
 * L'occhio nei campi della propria password (11/12, Alessandro): mostra la
 * password in chiaro e la rinasconde. Il pulsante nasce nascosto: lo accende
 * questo script, cosi' senza JavaScript il campo resta com'era.
 *
 * aria-pressed dice lo stato (premuto = in chiaro); il nome non cambia. Prima
 * di inviare il modulo ogni campo torna «password», perche' il browser e i
 * gestori delle password lo riconoscano come tale.
 */
(function () {
    'use strict';

    var pulsanti = document.querySelectorAll('.campo-password-occhio');

    Array.prototype.forEach.call(pulsanti, function (pulsante) {
        var campo = pulsante.parentNode.querySelector('input');

        if (campo === null) {
            return;
        }

        pulsante.hidden = false;

        pulsante.addEventListener('click', function () {
            var mostra = campo.type === 'password';
            campo.type = mostra ? 'text' : 'password';
            pulsante.setAttribute('aria-pressed', mostra ? 'true' : 'false');
        });

        if (campo.form !== null) {
            campo.form.addEventListener('submit', function () {
                campo.type = 'password';
                pulsante.setAttribute('aria-pressed', 'false');
            });
        }
    });
})();
