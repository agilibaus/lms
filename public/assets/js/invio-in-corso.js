/**
 * Il pulsante premuto aspetta (14/12, Alessandro, proposta C).
 *
 * Inviato un modulo che salva (method="post"), il pulsante premuto tiene la
 * sua scritta, mostra un cerchio che gira e non si puo' premere di nuovo:
 * con la rete lenta del telefono un secondo tocco manderebbe tutto due volte
 * (due iscrizioni, due email, due eliminazioni). Chi usa un lettore di
 * schermo sente «Attendi».
 *
 *   - **dove va il cerchio:** al posto dell'icona, se il pulsante ne ha una
 *     (stessa misura, la scritta non si muove); se no prima della scritta, e
 *     il pulsante resta largo almeno com'era (style.css, «Il pulsante che
 *     aspetta»);
 *   - **il secondo invio** dello stesso modulo, con un clic o con Invio, non
 *     parte;
 *   - **non si blocca** se l'invio non parte: un campo obbligatorio vuoto (il
 *     browser non manda nemmeno l'evento), un «Eliminare…?» a cui si risponde
 *     «Annulla», «Hai modifiche non salvate» a cui si risponde «Annulla». Per
 *     questo il blocco aspetta la fine dell'evento e guarda defaultPrevented;
 *   - **non si disabilita il pulsante:** un pulsante disabilitato non manda
 *     il suo name e value, e alcuni moduli li usano. Lo blocca questo script;
 *   - **tornando con «Indietro»** dalla cache del browser la pagina e' quella
 *     lasciata: i pulsanti tornano normali;
 *   - i moduli con method="get" (ricerche, filtri) non contano; un modulo
 *     che non deve aspettare ha `data-senza-attesa`.
 *
 * I file da scaricare (report, attestati, dati personali) arrivano da
 * collegamenti, non da moduli che salvano: la pagina non resta mai ferma
 * con un pulsante bloccato.
 */
(function () {
    'use strict';

    var annuncio = null;

    function annuncia(testo) {
        if (!annuncio) {
            annuncio = document.createElement('p');
            annuncio.className = 'sr-only';
            annuncio.setAttribute('role', 'status');
            document.body.appendChild(annuncio);
        }

        annuncio.textContent = testo;
    }

    function osservato(modulo) {
        return (modulo.getAttribute('method') || '').toLowerCase() === 'post'
            && !modulo.hasAttribute('data-senza-attesa');
    }

    function occupa(modulo, pulsante) {
        if (pulsante && pulsante.tagName === 'BUTTON') {
            var ruota = document.createElement('span');
            var icona = pulsante.querySelector('svg');

            ruota.className = 'ruota-attesa';
            ruota.setAttribute('aria-hidden', 'true');

            if (icona) {
                // Al posto dell'icona, della sua misura.
                var misura = icona.getBoundingClientRect();
                ruota.style.width = misura.width + 'px';
                ruota.style.height = misura.height + 'px';
                icona.after(ruota);
            } else {
                // Prima della scritta; il pulsante non si stringe.
                pulsante.style.minWidth = pulsante.getBoundingClientRect().width + 'px';
                pulsante.prepend(ruota);
            }
        }

        if (pulsante) {
            pulsante.classList.add('in-attesa');
            pulsante.setAttribute('aria-disabled', 'true');
        }

        annuncia('Attendi');
    }

    function liberaTutto() {
        document.querySelectorAll('form[data-invio-in-corso]').forEach(function (modulo) {
            modulo.removeAttribute('data-invio-in-corso');
        });
        document.querySelectorAll('.in-attesa').forEach(function (pulsante) {
            pulsante.classList.remove('in-attesa');
            pulsante.removeAttribute('aria-disabled');
            pulsante.style.minWidth = '';
        });
        document.querySelectorAll('.ruota-attesa').forEach(function (ruota) {
            ruota.remove();
        });
        if (annuncio) {
            annuncio.textContent = '';
        }
    }

    document.addEventListener('submit', function (evento) {
        var modulo = evento.target;

        if (!osservato(modulo)) {
            return;
        }

        // Gia' partito: il secondo invio non parte.
        if (modulo.hasAttribute('data-invio-in-corso')) {
            evento.preventDefault();
            return;
        }

        var pulsante = evento.submitter || null;

        // Segnato subito, perche' un doppio clic velocissimo trovi il segno;
        // il cerchio a evento finito: se qualcuno l'ha fermato (una conferma
        // con «Annulla»), l'invio non parte, il segno si toglie e il pulsante
        // resta com'e'.
        modulo.setAttribute('data-invio-in-corso', '');
        window.setTimeout(function () {
            if (evento.defaultPrevented) {
                modulo.removeAttribute('data-invio-in-corso');
            } else {
                occupa(modulo, pulsante);
            }
        }, 0);
    });

    // Un clic sul pulsante che aspetta non fa niente (anche se il modulo
    // non lo rimanderebbe comunque).
    document.addEventListener('click', function (evento) {
        var pulsante = evento.target.closest ? evento.target.closest('.in-attesa') : null;

        if (pulsante) {
            evento.preventDefault();
        }
    }, true);

    window.addEventListener('pageshow', function (evento) {
        if (evento.persisted) {
            liberaTutto();
        }
    });
})();
