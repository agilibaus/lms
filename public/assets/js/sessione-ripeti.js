/**
 * «Ripeti l'incontro» in «Nuova sessione live» (25/12, Alessandro).
 *
 * Mostra solo i campi che servono alla ricorrenza scelta e, sotto, le date:
 * le calcola il server (`/live/ricorrenza`), cosi' quelle che si vedono sono
 * quelle che si creano. A ogni data si puo' togliere la spunta: la data
 * esclusa parte con il modulo (`escluse[]`), e resta esclusa anche se poi si
 * cambia un altro campo. Il pulsante dice quante sessioni crea.
 *
 * Un errore (la fine prima dell'inizio, troppe date) sta sopra l'elenco e
 * ferma l'invio, senza perdere quanto scritto; il server controlla comunque.
 */
(function () {
    'use strict';

    var casella = document.getElementById('ripeti');
    var inizio = document.getElementById('starts_at');
    var fine = document.getElementById('ends_at');

    if (!casella || !inizio || !fine || !casella.form || !window.fetch) {
        return;
    }

    var modulo = casella.form;
    var campi = document.getElementById('ripeti-campi');
    var tipo = document.getElementById('ricorrenza');
    var ogni = document.getElementById('ripeti-ogni');
    var unita = document.getElementById('ripeti-unita');
    var giorni = document.getElementById('ripeti-giorni');
    var mese = document.getElementById('ripeti-mese');
    var quanti = document.getElementById('ripeti-quanti');
    var entro = document.getElementById('ripeti-entro');
    var elenco = document.getElementById('ripeti-elenco');
    var riassunto = document.getElementById('ripeti-riassunto');
    var lista = document.getElementById('ripeti-date');
    var aiuto = document.getElementById('ripeti-aiuto');
    var pulsante = modulo.querySelector('.form-actions button[type="submit"]');
    var scritta = pulsante.textContent;

    var UNITA = {
        giornaliera: ['giorno', 'giorni'],
        settimanale: ['settimana', 'settimane'],
        mensile: ['mese', 'mesi']
    };

    var escluse = {};
    var date = [];
    var frase = '';
    var errore = null;
    var richiesta = 0;
    var attesa = null;
    var giornoInizio = null;

    function mostra(gruppo, si) {
        gruppo.hidden = !si;
        gruppo.disabled = !si;
    }

    function scelto(nome) {
        var campo = modulo.querySelector('input[name="' + nome + '"]:checked');
        return campo ? campo.value : '';
    }

    /** I campi che servono alla ricorrenza e alla fine scelte. */
    function disponi() {
        mostra(campi, casella.checked);
        mostra(giorni, tipo.value === 'settimanale');
        mostra(mese, tipo.value === 'mensile');
        unita.textContent = UNITA[tipo.value][ogni.value === '1' ? 0 : 1];
        quanti.disabled = scelto('fine_ripetizione') !== 'numero';
        entro.disabled = scelto('fine_ripetizione') !== 'data';
    }

    /** Il giorno dell'inizio c'e' sempre: spuntato e spento. */
    function giornoDellInizio(giorno) {
        if (giorno === giornoInizio) {
            return;
        }

        giorni.querySelectorAll('input').forEach(function (campo) {
            var suo = Number(campo.value) === giorno;

            if (suo) {
                campo.checked = true;
            } else if (Number(campo.value) === giornoInizio) {
                campo.checked = false;
            }
            campo.disabled = suo;
        });
        giornoInizio = giorno;
    }

    function vociDelMese(voci) {
        mese.querySelectorAll('input').forEach(function (campo) {
            var etichetta = campo.closest('label');
            var testo = voci[campo.value];

            etichetta.hidden = !testo;
            campo.disabled = !testo;
            if (testo) {
                etichetta.querySelector('span').textContent = testo;
            } else if (campo.checked) {
                mese.querySelector('input[value="giorno"]').checked = true;
            }
        });
    }

    function incluse() {
        return date.filter(function (d) { return !escluse[d.data]; });
    }

    /** «Ogni settimana il giovedì, fino al 04/03/2027 (8 date, 1 esclusa)». */
    function scriviRiassunto() {
        var fuori = date.length - incluse().length;

        riassunto.classList.remove('campo-errore');
        riassunto.textContent = frase + ' (' + date.length + ' date'
            + (fuori === 0 ? '' : ', ' + fuori + (fuori === 1 ? ' esclusa' : ' escluse')) + ')';
    }

    function aggiornaPulsante() {
        var n = casella.checked && !errore ? incluse().length : 0;
        pulsante.textContent = n > 1 ? 'Crea ' + n + ' sessioni' : scritta;
    }

    function orario() {
        return inizio.value.slice(11, 16) + '–' + fine.value.slice(11, 16);
    }

    function riga(d) {
        var li = document.createElement('li');
        var etichetta = document.createElement('label');
        var campo = document.createElement('input');
        var testo = document.createElement('span');
        var nascosto = document.createElement('input');

        etichetta.className = 'ripeti-scelta';
        campo.type = 'checkbox';
        nascosto.type = 'hidden';
        nascosto.name = 'escluse[]';
        nascosto.value = d.data;

        function scrivi() {
            var fuori = !!escluse[d.data];

            campo.checked = !fuori;
            nascosto.disabled = !fuori;
            li.classList.toggle('ripeti-esclusa', fuori);
            testo.textContent = '';
            if (fuori) {
                var barrata = document.createElement('s');
                barrata.textContent = d.testo;
                testo.append(barrata, ' esclusa');
            } else {
                testo.textContent = d.testo + ', ' + orario();
            }
        }

        campo.addEventListener('change', function (evento) {
            evento.stopPropagation();
            escluse[d.data] = !campo.checked;
            scrivi();
            scriviRiassunto();
            aggiornaPulsante();
        });
        scrivi();
        etichetta.append(campo, testo);
        li.append(etichetta, nascosto);

        return li;
    }

    function segnala(testo) {
        errore = testo;
        riassunto.classList.toggle('campo-errore', testo !== null);
        if (testo !== null) {
            riassunto.textContent = testo;
            date = [];
            lista.textContent = '';
        }
        lista.hidden = aiuto.hidden = testo !== null;
        mostra(elenco, true);
        aggiornaPulsante();
    }

    function chiedi() {
        disponi();
        if (!casella.checked) {
            errore = null;
            aggiornaPulsante();
            return;
        }

        var mia = ++richiesta;

        if (inizio.value === '' || fine.value === '') {
            segnala(null);
            date = [];
            lista.textContent = '';
            lista.hidden = aiuto.hidden = true;
            riassunto.textContent = 'Scegli l’inizio e la fine qui sopra: compariranno le date.';
            aggiornaPulsante();
            return;
        }

        entro.min = inizio.value.slice(0, 10);

        var dati = new URLSearchParams();
        new FormData(modulo).forEach(function (valore, nome) {
            if (['starts_at', 'ricorrenza', 'ogni', 'giorni[]', 'mensile', 'fine_ripetizione', 'quanti', 'entro'].indexOf(nome) !== -1) {
                dati.append(nome, valore);
            }
        });

        fetch('/live/ricorrenza?' + dati.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (risposta) {
                if (!risposta.ok) {
                    throw new Error(String(risposta.status));
                }
                return risposta.json();
            })
            .then(function (r) {
                if (mia !== richiesta) {
                    return;
                }
                giornoDellInizio(r.giorno);
                if (r.mensile) {
                    vociDelMese(r.mensile);
                }
                segnala(r.errore);
                if (r.errore !== null) {
                    return;
                }
                date = r.date;
                frase = r.riassunto;
                scriviRiassunto();
                lista.replaceChildren.apply(lista, date.map(riga));
                aggiornaPulsante();
            })
            .catch(function () {
                // Senza le date non si crea alla cieca: si dice e si riprova.
                if (mia === richiesta) {
                    segnala('Le date non si possono mostrare adesso: controlla la connessione e cambia un campo per riprovare.');
                }
            });
    }

    function traPoco() {
        window.clearTimeout(attesa);
        attesa = window.setTimeout(chiedi, 250);
        disponi();
    }

    casella.addEventListener('change', chiedi);
    campi.addEventListener('change', chiedi);
    campi.addEventListener('input', traPoco);
    inizio.addEventListener('change', chiedi);
    fine.addEventListener('change', chiedi);

    modulo.addEventListener('submit', function (evento) {
        if (!casella.checked) {
            return;
        }
        if (errore === null && date.length > 0 && incluse().length === 0) {
            segnalaVuoto();
        } else if (errore === null) {
            return;
        }
        evento.preventDefault();
        riassunto.scrollIntoView({ block: 'center' });
    });

    /** Tutte escluse: l'elenco resta, per rimetterne una. */
    function segnalaVuoto() {
        riassunto.classList.add('campo-errore');
        riassunto.textContent = 'Hai escluso tutte le date: lasciane almeno una.';
    }

    chiedi();
})();
