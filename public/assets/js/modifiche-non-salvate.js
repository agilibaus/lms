/**
 * «Hai modifiche non salvate. Uscire comunque?» (14/12, Alessandro).
 *
 * Nelle pagine interne, se in un modulo che salva (method="post") qualcosa
 * e' cambiato e non e' stato salvato, uscire dalla pagina chiede conferma:
 *
 *   - **un collegamento di Pistacchio**, anche nel menu: la domanda con la
 *     frase di Pistacchio. «Annulla» = si resta, con le modifiche;
 *   - **un altro modulo** inviato, per esempio «Esci» o un'eliminazione: la
 *     stessa domanda. Se il modulo inviato e' quello modificato, e' il
 *     salvataggio e si esce senza domande;
 *   - **chiudere la scheda, ricaricare, «Indietro» del browser, un indirizzo
 *     scritto a mano**: la domanda la fa il browser, con parole sue. Dal 2016
 *     i browser non mostrano piu' un testo scelto dalla pagina, per evitare
 *     che un sito trattenga chi vuole andarsene con messaggi ingannevoli.
 *
 * «Cambiato» vuol dire diverso da com'era quando la pagina e' arrivata: se
 * si scrive e poi si cancella, o «Annulla» rimette i valori (annulla.js),
 * non c'e' niente da perdere e non si chiede. L'editor delle lezioni
 * (TinyMCE) tiene il testo per conto suo: lo dice lui (isDirty).
 *
 * Non chiede per i collegamenti dentro il modulo modificato: «Annulla» che
 * esce senza salvare lo si preme per lasciare le modifiche. Un modulo che
 * non deve chiedere ha `data-senza-avviso`. I moduli con method="get"
 * (ricerche, filtri) non salvano niente e non contano.
 *
 * Gli esercizi H5P stanno in una cornice a parte e qui non si vedono.
 */
(function () {
    'use strict';

    var FRASE = 'Hai modifiche non salvate. Uscire comunque?';
    var iniziali = new Map();
    var uscitaPermessa = false;

    /**
     * L'uscita confermata (o il salvataggio) vale per l'uscita che segue
     * subito. Se poi la pagina resta, per esempio un modulo che scarica un
     * file, dopo due secondi le domande ripartono.
     */
    function permetti() {
        uscitaPermessa = true;
        window.setTimeout(function () { uscitaPermessa = false; }, 2000);
    }

    function osservati() {
        return Array.prototype.filter.call(document.forms, function (modulo) {
            return (modulo.getAttribute('method') || '').toLowerCase() === 'post'
                && !modulo.hasAttribute('data-senza-avviso');
        });
    }

    /** I campi gestiti da un editor TinyMCE: il loro valore lo tiene l'editor. */
    function editorDi(modulo) {
        if (!window.tinymce) {
            return [];
        }

        return window.tinymce.get().filter(function (editor) {
            var campo = editor.getElement();
            return campo && modulo.contains(campo);
        });
    }

    /** I campi che si possono modificare (niente nascosti e pulsanti). */
    function campi(modulo) {
        return Array.prototype.filter.call(modulo.elements, function (campo) {
            var tipo = (campo.type || '').toLowerCase();

            return ['hidden', 'submit', 'button', 'reset', 'image'].indexOf(tipo) === -1
                && campo.tagName !== 'FIELDSET' && campo.tagName !== 'OUTPUT';
        });
    }

    function valore(campo) {
        var tipo = (campo.type || '').toLowerCase();

        if (tipo === 'checkbox' || tipo === 'radio') {
            return campo.checked ? '1' : '0';
        }

        if (tipo === 'file') {
            return String(campo.files ? campo.files.length : 0);
        }

        if (campo.tagName === 'SELECT') {
            return Array.prototype.filter.call(campo.options, function (o) { return o.selected; })
                .map(function (o) { return o.value; }).join(',');
        }

        return campo.value;
    }

    /** Il valore di ogni campo, com'e' adesso. */
    function stato(modulo) {
        var valori = new Map();

        campi(modulo).forEach(function (campo) {
            valori.set(campo, valore(campo));
        });

        return valori;
    }

    /**
     * Confronta campo per campo con la fotografia. I campi passati a un
     * editor dopo la fotografia (TinyMCE parte dopo il caricamento) non si
     * confrontano: per loro risponde l'editor.
     */
    function modificato(modulo) {
        var prima = iniziali.get(modulo);

        if (!prima) {
            return false;
        }

        var editor = editorDi(modulo);
        var gestiti = editor.map(function (e) { return e.getElement(); });
        var diverso = false;

        prima.forEach(function (valorePrima, campo) {
            if (!diverso && gestiti.indexOf(campo) === -1 && valore(campo) !== valorePrima) {
                diverso = true;
            }
        });

        return diverso || editor.some(function (e) { return e.isDirty(); });
    }

    /** I moduli modificati, tranne quello indicato. */
    function modificatiTranne(escluso) {
        return osservati().filter(function (modulo) {
            return modulo !== escluso && modificato(modulo);
        });
    }

    function fotografa() {
        osservati().forEach(function (modulo) {
            iniziali.set(modulo, stato(modulo));
        });
    }

    // Dopo il caricamento: gli script della pagina hanno gia' sistemato i
    // campi (contatori, scelte collegate), e la fotografia e' «com'era».
    if (document.readyState === 'complete') {
        fotografa();
    } else {
        window.addEventListener('load', fotografa);
    }

    // Tornando con «Indietro» dalla cache del browser, la pagina e' quella
    // lasciata: le domande si rifanno da capo.
    window.addEventListener('pageshow', function (evento) {
        if (evento.persisted) {
            uscitaPermessa = false;
        }
    });

    // Un collegamento di Pistacchio.
    document.addEventListener('click', function (evento) {
        if (evento.defaultPrevented || evento.button !== 0
            || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) {
            return;
        }

        var link = evento.target.closest ? evento.target.closest('a[href]') : null;

        if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) {
            return;
        }

        var dove = new URL(link.href, window.location.href);

        if (dove.origin !== window.location.origin) {
            return;
        }

        // Un'ancora nella stessa pagina non esce.
        if (dove.hash !== '' && dove.pathname === window.location.pathname && dove.search === window.location.search) {
            return;
        }

        var modulo = link.closest('form');

        // Nessun altro modulo modificato: si esce senza domande, anche se
        // il collegamento sta nel modulo modificato («Annulla» che esce).
        if (modificatiTranne(modulo).length === 0) {
            permetti();
            return;
        }

        if (window.confirm(FRASE)) {
            permetti();
        } else {
            evento.preventDefault();
        }
    });

    // Un modulo inviato. Dopo gli altri gestori (bolla, non cattura): se un
    // «Eliminare…?» della pagina e' gia' stato annullato, qui non si chiede.
    document.addEventListener('submit', function (evento) {
        if (evento.defaultPrevented) {
            return;
        }

        if (modificatiTranne(evento.target).length > 0 && !window.confirm(FRASE)) {
            evento.preventDefault();
            return;
        }

        permetti();
    });

    // Chiusura della scheda, ricarica, «Indietro», un indirizzo scritto:
    // la domanda la fa il browser.
    window.addEventListener('beforeunload', function (evento) {
        if (uscitaPermessa || modificatiTranne(null).length === 0) {
            return;
        }

        evento.preventDefault();
        evento.returnValue = '';
    });
})();
