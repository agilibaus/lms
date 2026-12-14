/**
 * «Copia» (14/12, Alessandro): App\Core\Copia.
 *
 * Copia il valore del campo (o il testo dell'elemento) indicato in
 * `data-copia`. Poi, per due secondi, il comando dice «Copiato» e il
 * lettore di schermo lo sente. Il comando nasce `hidden`: lo accende questo
 * script, perche' senza non farebbe niente.
 *
 * Gli appunti del browser (navigator.clipboard) funzionano solo su https e
 * su localhost. Altrove (un'installazione di prova su http) si seleziona il
 * testo e si copia alla vecchia maniera; se nemmeno questo riesce, il testo
 * resta selezionato e si copia a mano.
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

        annuncio.textContent = '';
        window.setTimeout(function () { annuncio.textContent = testo; }, 50);
    }

    function seleziona(elemento) {
        if (typeof elemento.select === 'function') {
            elemento.focus();
            elemento.select();
            return;
        }

        var intervallo = document.createRange();
        intervallo.selectNodeContents(elemento);
        var selezione = window.getSelection();
        selezione.removeAllRanges();
        selezione.addRange(intervallo);
    }

    function allaVecchia(elemento) {
        seleziona(elemento);
        try {
            return document.execCommand('copy');
        } catch (e) {
            return false;
        }
    }

    function fatto(comando) {
        comando.classList.add('copiato');
        annuncia('Copiato');
        window.clearTimeout(comando.attesaCopia);
        comando.attesaCopia = window.setTimeout(function () {
            comando.classList.remove('copiato');
        }, 2000);
    }

    document.querySelectorAll('[data-copia]').forEach(function (comando) {
        var elemento = document.getElementById(comando.getAttribute('data-copia'));

        if (!elemento) {
            return;
        }

        comando.hidden = false;
        comando.addEventListener('click', function () {
            var testo = 'value' in elemento ? elemento.value : elemento.textContent.trim();

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(testo).then(function () {
                    fatto(comando);
                }, function () {
                    if (allaVecchia(elemento)) {
                        fatto(comando);
                    } else {
                        annuncia('Testo selezionato: copialo a mano');
                    }
                });
            } else if (allaVecchia(elemento)) {
                fatto(comando);
            } else {
                annuncia('Testo selezionato: copialo a mano');
            }
        });
    });
})();
