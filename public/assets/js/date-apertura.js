/**
 * Le date di apertura dei moduli (15/12, Alessandro): nella scheda del
 * modulo e nelle «Date dei moduli» di un gruppo.
 *
 *   - Oltre due anni da oggi (`data-entro`) e' un errore di battitura: la
 *     frase `data-errore` sotto il campo, e l'invio si ferma. Il server
 *     controlla comunque.
 *   - Un ordine delle aperture diverso da quello dei moduli puo' essere
 *     voluto: solo un avviso sotto il campo (`data-avviso`), l'invio passa.
 *     Nella scheda del modulo il campo conosce l'apertura piu' tarda dei
 *     moduli prima (`data-dopo`) e la piu' presto di quelli dopo
 *     (`data-prima`); nella pagina del gruppo ogni riga vale la sua data, o
 *     quella del corso (`data-corso`) se vuota. I moduli senza data non
 *     contano.
 *
 * Si controlla all'apertura della pagina, a ogni data scelta e all'invio.
 */
(function () {
    'use strict';

    var campi = Array.prototype.slice.call(document.querySelectorAll('input[type="datetime-local"][data-entro]'));

    if (campi.length === 0) {
        return;
    }

    var messaggi = new WeakMap();
    var descritti = new WeakMap();
    var numero = 0;

    campi.forEach(function (c) {
        descritti.set(c, c.getAttribute('aria-describedby') || '');
        messaggi.set(c, {});
    });

    /** Mette (o toglie, con testo null) il messaggio `tipo` sotto il campo. */
    function messaggio(campo, tipo, testo) {
        var suoi = messaggi.get(campo);

        if (suoi[tipo]) {
            suoi[tipo].remove();
            delete suoi[tipo];
        }

        if (testo) {
            var p = document.createElement('p');
            p.id = 'data-apertura-' + tipo + '-' + (++numero);
            p.className = tipo === 'errore' ? 'campo-errore' : 'campo-avviso';
            p.setAttribute('role', tipo === 'errore' ? 'alert' : 'status');
            p.textContent = testo;
            // L'errore prima dell'avviso: e' quello che ferma.
            (tipo === 'avviso' && suoi.errore ? suoi.errore : campo).after(p);
            suoi[tipo] = p;
        }

        var ids = [descritti.get(campo)];
        ['errore', 'avviso'].forEach(function (t) {
            if (suoi[t]) {
                ids.push(suoi[t].id);
            }
        });
        var tutti = ids.filter(function (x) { return x !== ''; }).join(' ');

        if (tutti === '') {
            campo.removeAttribute('aria-describedby');
        } else {
            campo.setAttribute('aria-describedby', tutti);
        }

        if (suoi.errore) {
            campo.setAttribute('aria-invalid', 'true');
        } else {
            campo.removeAttribute('aria-invalid');
        }
    }

    function lontana(c) {
        return c.value !== '' && c.value > (c.getAttribute('data-entro') || '');
    }

    /** Controlla tutto; true se niente ferma l'invio. */
    function controlla() {
        var buono = true;

        campi.forEach(function (c) {
            messaggio(c, 'errore', lontana(c) ? c.getAttribute('data-errore') : null);
            buono = buono && !lontana(c);
        });

        // Una data gia' segnalata come errore non conta per l'ordine: e'
        // da correggere, non da confrontare.

        campi.forEach(function (c) {
            var avviso = c.getAttribute('data-avviso') || (c.form && c.form.getAttribute('data-avviso')) || '';
            var fuori = false;

            if (c.hasAttribute('data-dopo') || c.hasAttribute('data-prima')) {
                var dopo = c.getAttribute('data-dopo') || '';
                var prima = c.getAttribute('data-prima') || '';
                fuori = c.value !== '' && !lontana(c) && ((dopo !== '' && c.value < dopo) || (prima !== '' && c.value > prima));
            } else if (c.hasAttribute('data-corso')) {
                var vale = function (x) { return lontana(x) ? '' : (x.value || x.getAttribute('data-corso') || ''); };
                var mia = vale(c);
                var indice = campi.indexOf(c);
                fuori = mia !== '' && campi.slice(0, indice).some(function (x) {
                    return x.form === c.form && x.hasAttribute('data-corso') && vale(x) > mia;
                });
            }

            messaggio(c, 'avviso', fuori ? avviso : null);
        });

        return buono;
    }

    campi.forEach(function (c) {
        c.addEventListener('change', controlla);
    });

    var moduli = [];
    campi.forEach(function (c) {
        if (c.form && moduli.indexOf(c.form) === -1) {
            moduli.push(c.form);
        }
    });

    moduli.forEach(function (f) {
        f.addEventListener('submit', function (evento) {
            if (!controlla()) {
                evento.preventDefault();
                var primo = campi.filter(function (c) { return c.getAttribute('aria-invalid') === 'true'; })[0];
                if (primo) {
                    primo.focus();
                }
            }
        });
    });

    controlla();
})();
