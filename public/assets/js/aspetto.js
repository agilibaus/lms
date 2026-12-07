/**
 * «Aspetto» al telefono (30/10, Alessandro, A): le sezioni partono chiuse,
 * e si aprono una alla volta con un tocco sul titolo. Al computer restano
 * aperte, come prima. Senza JavaScript restano aperte anche al telefono.
 */
(function () {
    'use strict';

    if (!window.matchMedia('(max-width: 40rem)').matches) {
        return;
    }

    // Chiuse tutte tranne quella dell'indirizzo (#marchio, #sfondo): dopo
    // «Rimuovi il logo» si torna li', e si vede il risultato (07/12).
    var aperta = location.hash ? document.getElementById(location.hash.slice(1)) : null;

    document.querySelectorAll('details.aspetto-sezione').forEach(function (d) {
        d.open = d === aperta;
    });
})();
