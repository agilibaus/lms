/**
 * «Nuova sessione live» e «Modifica sessione» (27/12, Alessandro): sotto
 * modulo e gruppo una frase sola dice per chi e' l'incontro e se conta per
 * completare il corso, e cambia con la scelta. Non blocca niente. I corsi
 * di ogni gruppo li scrive il server in `data-corsi`; `data-contano` e' sui
 * moduli dei corsi in cui gli incontri contano. Senza JavaScript resta la
 * spiegazione dentro <noscript>.
 */
(function () {
    'use strict';

    var modulo = document.getElementById('module_id');
    var gruppo = document.getElementById('group_id');
    var posto = document.getElementById('sessione-scelta');

    if (!modulo || !gruppo || !posto) {
        return;
    }

    var corsi = JSON.parse(posto.getAttribute('data-corsi') || '{}');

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
            return m.hasAttribute('data-contano')
                ? ['alert alert-warning', 'Senza gruppo l’incontro conta per tutti gli iscritti al corso, anche delle altre edizioni.']
                : ['alert alert-info', 'L’incontro è per tutti gli iscritti al corso che non l’hanno ancora finito.'];
        }

        var nome = g.getAttribute('data-nome');
        var inizio = 'L’incontro è per il gruppo ' + nome;

        if (!m) {
            return ['alert alert-info', inizio + ' e non conta per completare alcun corso.'];
        }

        // Solo l'Amministratore puo' arrivarci: al tutor il server lo rifiuta.
        if ((corsi[g.value] || []).indexOf(Number(m.getAttribute('data-corso'))) < 0) {
            return ['alert alert-warning', 'Il corso di questo modulo non è assegnato al gruppo ' + nome + '.'];
        }

        return ['alert alert-info', inizio + (m.hasAttribute('data-contano') ? ' e conta' : ' e non conta') + ' per completare il corso.'];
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
