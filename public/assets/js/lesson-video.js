/**
 * Video della lezione: copertina di avvio e sblocco del pulsante "Segna
 * come completata".
 *
 * Due cose distinte, di proposito. La copertina è presentazione e vale per
 * ogni video, qualunque sia il provider: senza, una lezione con video su
 * Bunny e una con video caricato avrebbero un aspetto diverso per una ragione
 * tecnica che allo studente non dice niente. Lo sblocco è una regola
 * didattica: dal 27/10 vale per ogni lezione con il video, anche con testo,
 * allegati o esercizi (il riquadro lo dichiara con data-attende-avvio).
 * La frase sotto il pulsante la compone lesson-completa.js.
 *
 * Il video di un servizio esterno sblocca il pulsante quando scorre davvero,
 * non quando si tocca la copertina (02/01/2027, Alessandro): Safari su iPhone
 * non lo fa partire da solo, e al primo tocco il pulsante era già acceso. Che
 * scorra lo dice il lettore, attraverso lesson-tracking.js.
 *
 * La copertina è nascosta nell'HTML e la scopre questo script: senza
 * JavaScript resta invisibile e il player si comporta come ha sempre fatto,
 * invece di lasciare davanti un'immagine che nessuno può togliere.
 */
(function () {
    'use strict';

    var box = document.getElementById('lesson-video');

    if (box === null) {
        return;
    }

    var facade = box.querySelector('[data-avvio]');
    // Possono essere due: "Riprendi da 12:04" e "Guarda da capo". Ciascuno
    // porta in data-da il secondo da cui far partire il video.
    var startButtons = box.querySelectorAll('[data-avvia]');
    var embed = box.querySelector('.video-embed');
    var video = box.querySelector('video');
    var iframe = box.querySelector('iframe[data-src]');

    // --- sblocco del pulsante -----------------------------------------

    var waits = box.hasAttribute('data-attende-avvio');
    var key = 'lezione-avviata:' + (box.getAttribute('data-lesson') || '');

    function remembered() {
        try {
            return window.sessionStorage.getItem(key) === '1';
        } catch (e) {
            // Navigazione privata o archiviazione bloccata: si prosegue senza
            // memoria, non è un motivo per bloccare nessuno.
            return false;
        }
    }

    function remember() {
        try {
            window.sessionStorage.setItem(key, '1');
        } catch (e) {
            // Vedi sopra: il pulsante si sblocca comunque per questa visita.
        }
    }

    // «Guarda» e non «avvia» (27/10, Alessandro): basta avviarlo, ma
    // l'invito e' a guardarlo tutto.
    function unlock() {
        if (window.LezioneCompleta) {
            window.LezioneCompleta.manca('video', null);
        }
    }

    if (waits && window.LezioneCompleta && !remembered()) {
        window.LezioneCompleta.manca('video', 'guarda il video');
    }

    // Quanto si aspetta che il lettore esterno dia segno di sé. Se tace (rete,
    // libreria assente, un servizio che non parla con la pagina) il pulsante
    // si sblocca lo stesso: uno studente bloccato e' un danno vero.
    var ATTESA_LETTORE_MS = 10000;
    var attesa = null;

    // Riprendere dal minuto 7 conta come avvio: chi torna su una lezione
    // gia' cominciata non deve rifarla da capo per sbloccare il pulsante.
    function sblocca() {
        window.clearTimeout(attesa);
        remember();
        unlock();
    }

    box.addEventListener('lezione:lettore-pronto', function () {
        window.clearTimeout(attesa);
    });
    box.addEventListener('lezione:video-scorre', sblocca);
    box.addEventListener('lezione:lettore-errore', sblocca);

    function started() {
        if (iframe === null) {
            sblocca();
        } else {
            attesa = window.setTimeout(sblocca, ATTESA_LETTORE_MS);
        }

        // Lo sa anche chi si occupa della modalità senza distrazioni: prima
        // dell'avvio il player è nascosto dietro la copertina, e allargarlo
        // darebbe una pagina nera attorno a un riquadro che non c'è.
        box.dispatchEvent(new CustomEvent('lezione:video-avviato'));
    }

    // --- copertina ---------------------------------------------------

    function reveal() {
        facade.hidden = false;
        box.classList.add('has-facade');
    }

    function play(from) {
        var start = Math.max(0, parseInt(from, 10) || 0);

        facade.hidden = true;
        box.classList.remove('has-facade');

        if (iframe !== null) {
            var src = iframe.getAttribute('data-src');

            // Il punto di partenza si passa nell'indirizzo con "t=", cioè
            // prima che il player esista: è il modo che non dipende
            // dall'API. Se poi l'API risponde, lesson-tracking.js la userà
            // per i salti successivi; se non risponde, la ripresa funziona
            // lo stesso — è la regola di questo lavoro, il peggio che può
            // succedere è il comportamento di prima.
            if (start > 0) {
                src += (src.indexOf('?') === -1 ? '?' : '&') + 't=' + start;
            }

            // L'avvio automatico serve perché il clic sulla copertina valga
            // anche come clic sul play: altrimenti sarebbero due.
            iframe.setAttribute('src', src);
            iframe.removeAttribute('data-src');
        } else if (video !== null) {
            if (start > 0) {
                try {
                    video.currentTime = start;
                } catch (e) {
                    // Metadati non ancora pronti: riparte da capo, che è il
                    // comportamento di prima.
                }
            }

            var attempt = video.play();

            // Se il browser rifiuta l'avvio automatico resta il player con i
            // suoi comandi, già visibile: non si perde niente.
            if (attempt !== undefined && attempt !== null && typeof attempt.catch === 'function') {
                attempt.catch(function () {});
            }
        }

        started();
    }

    if (facade !== null && startButtons.length > 0 && embed !== null && (iframe !== null || video !== null)) {
        reveal();

        Array.prototype.forEach.call(startButtons, function (btn) {
            btn.addEventListener('click', function () {
                play(btn.getAttribute('data-da'));
            });
        });
    }

    // Il video sul nostro server può essere avviato anche dai comandi del
    // player, quando la copertina è già stata tolta.
    if (video !== null) {
        video.addEventListener('play', started);
    }
}());
