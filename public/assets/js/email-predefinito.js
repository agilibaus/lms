/**
 * «Messaggi email»: il testo predefinito nei campi (05/12, Alessandro).
 * Lo stesso per il nome in Aspetto › «Logo, favicon e nome» (06/12), e per
 * titolo e sottotitolo in Video di benvenuto (06/12).
 *
 * Oggetto e testo di un'email arrivano con il predefinito gia' scritto,
 * quando non ce n'e' uno salvato. Finche' il campo contiene esattamente il
 * predefinito ha la classe `campo-predefinito`, che lo mostra in grigio
 * chiaro; cliccandoci diventa scuro (lo fa il foglio di stile, con
 * `:focus`). Appena il testo cambia la classe se ne va, e torna se il testo
 * ritorna il predefinito, anche con «Annulla» (`annulla.js` manda `input`
 * dopo il reset).
 *
 * Senza JavaScript la classe resta come l'ha messa il server: il campo
 * scritto torna grigio chiaro uscendone, ma si salva lo stesso.
 */
(function () {
    'use strict';

    function aggiorna(campo) {
        campo.classList.toggle('campo-predefinito', campo.value === campo.getAttribute('data-predefinito'));
    }

    var campi = document.querySelectorAll('[data-predefinito]');

    for (var i = 0; i < campi.length; i++) {
        aggiorna(campi[i]);
        campi[i].addEventListener('input', function (evento) {
            aggiorna(evento.target);
        });
    }
})();
