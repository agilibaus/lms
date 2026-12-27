/**
 * «Nuova sessione live» e «Modifica sessione» (27/12, Alessandro): sotto
 * modulo e gruppo una frase sola dice per chi e' l'incontro e se conta per
 * completare il corso, e cambia con la scelta. Non blocca niente. I corsi
 * dei gruppi e i conti li scrive il server in `data-conti`: gruppo → corso →
 * «In calendario ce ne sono 2 di 4 previsti.», vuoto se il corso non prevede
 * incontri. Senza JavaScript resta la spiegazione dentro <noscript>.
 */
(function () {
    'use strict';

    var modulo = document.getElementById('module_id');
    var gruppo = document.getElementById('group_id');
    var posto = document.getElementById('sessione-scelta');

    if (!modulo || !gruppo || !posto) {
        return;
    }

    var conti = JSON.parse(posto.getAttribute('data-conti') || '{}');

    function scelta(campo) {
        var voce = campo.options[campo.selectedIndex];

        return voce && voce.value !== '0' ? voce : null;
    }

    /** [classe, frase] */
    function frase(m, g) {
        if (!m && !g) {
            return ['form-hint', 'Scegli un gruppo, un modulo o tutti e due.'];
        }

        if (!g) {
            return m.hasAttribute('data-previsti')
                ? ['alert alert-warning', 'Senza gruppo l’incontro conta per tutti gli iscritti al corso, anche delle altre edizioni.']
                : ['alert alert-info', 'L’incontro è per tutti gli iscritti al corso che non l’hanno ancora finito.'];
        }

        var nome = g.getAttribute('data-nome');
        var inizio = 'L’incontro è per il gruppo ' + nome;

        if (!m) {
            return ['alert alert-info', inizio + ' e non conta per completare alcun corso.'];
        }

        var conto = (conti[g.value] || {})[m.getAttribute('data-corso')];

        // Solo l'Amministratore puo' arrivarci: al tutor il server lo rifiuta.
        if (conto === undefined) {
            return ['alert alert-warning', 'Il corso di questo modulo non è assegnato al gruppo ' + nome + '.'];
        }

        return ['alert alert-info', conto === ''
            ? inizio + ' e non conta per completare il corso.'
            : inizio + ' e conta per completare il corso. ' + conto];
    }

    function aggiorna() {
        var detto = frase(scelta(modulo), scelta(gruppo));
        var riga = document.createElement('p');
        var blocco = document.createElement(detto[0] === 'form-hint' ? 'p' : 'div');

        blocco.className = detto[0];

        if (blocco.tagName === 'P') {
            blocco.textContent = detto[1];
        } else {
            riga.textContent = detto[1];
            blocco.appendChild(riga);
        }

        posto.replaceChildren(blocco);
    }

    modulo.addEventListener('change', aggiorna);
    gruppo.addEventListener('change', aggiorna);
    aggiorna();
})();
