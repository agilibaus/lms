/**
 * «Nuova sessione live» e «Modifica sessione» dell'Amministratore (27/12):
 * scelto un modulo di un corso che prevede incontri, e nessun gruppo, avvisa
 * che l'incontro conta per tutti gli iscritti, di ogni edizione. Non blocca
 * niente: un corso senza gruppi si fa proprio cosi'. Senza JavaScript resta
 * la spiegazione sotto i due campi.
 */
(function () {
    'use strict';

    var modulo = document.getElementById('module_id');
    var gruppo = document.getElementById('group_id');
    var avviso = document.getElementById('senza-gruppo');

    if (!modulo || !gruppo || !avviso) {
        return;
    }

    function aggiorna() {
        var scelto = modulo.options[modulo.selectedIndex];

        avviso.hidden = gruppo.value !== '0' || !scelto || !scelto.hasAttribute('data-previsti');
    }

    modulo.addEventListener('change', aggiorna);
    gruppo.addEventListener('change', aggiorna);
    aggiorna();
})();
