<?php

declare(strict_types=1);

use App\Core\Ritorno;
use App\Core\Agenda;
use App\Core\Csrf;
use App\Core\Url;
use App\Core\Icona;
use App\Auth\Auth;

/**
 * L'agenda: mese ed elenco.
 *
 * Due viste sulla stessa pagina e lo stesso indirizzo (`?vista=elenco`), non
 * due pagine: si passa dall'una all'altra senza perdere il posto, e il
 * collegamento che si manda a qualcuno porta la vista che si stava
 * guardando.
 *
 * @var string $vista
 * @var DateTimeImmutable $mese
 * @var list<array<string, mixed>> $eventi
 * @var array<string, list<array<string, mixed>>> $gruppi
 * @var list<list<array<string, mixed>>> $settimane
 * @var array{token: string, creato: ?string, usato: ?string}|null $calendario
 */

$esc = static fn (?string $v): string => htmlspecialchars((string) $v);
$adesso = new DateTimeImmutable('now');

/**
 * Una voce dell'elenco.
 *
 * Il tipo si vede da due cose insieme — un'etichetta scritta e un colore —
 * perche' il colore da solo non lo distingue chi non lo distingue (1.4.1
 * delle WCAG: «l'uso del colore»).
 */
/*
 * Il collegamento a un incontro, o al corso di un modulo che si apre, dice
 * che si parte dall'Agenda (17/11): la pagina torna qui, nella stessa vista
 * e nello stesso mese, invece che a «Sessioni live» o all'elenco dei corsi.
 */
$urlEvento = static fn (array $e): string => str_starts_with((string) $e['url'], '/live/') || str_starts_with((string) $e['url'], '/courses/')
    ? Ritorno::link((string) $e['url'], 'agenda', 0, $_GET)
    : (string) $e['url'];

$voce = static function (array $e) use ($esc, $adesso, $urlEvento): string {
    $incontro = $e['tipo'] === Agenda::INCONTRO;
    $fine = $e['fine'] ?? $e['inizio'];

    // «in corso» e «si puo' entrare» non si ricalcolano qui: arrivano
    // dalla query, dove la finestra e' scritta una volta sola per tutte
    // le pagine (`LiveSessionModel::FINESTRA_SELECT`). Prima erano due
    // confronti fatti in PHP, cioe' la stessa regola con un altro
    // orologio.
    $inCorso = $incontro && ($e['in_corso'] ?? false);
    $apribile = $incontro && ($e['apribile'] ?? false);

    $ora = $e['inizio']->format('H:i');
    $ora .= $incontro && $e['fine'] !== null ? '–' . $e['fine']->format('H:i') : '';

    // Una voce di un corso in bozza (27/11, Alessandro): sbiadita, con il
    // bordo tratteggiato e l'etichetta grigia «Bozza» accanto al titolo,
    // fuori dal collegamento.
    $bozza = (bool) ($e['bozza'] ?? false);
    // Un incontro di un modulo ancora chiuso (06/12, Alessandro): il titolo
    // senza collegamento, perche' la pagina non si apre, e sotto quando si
    // apre.
    $chiuso = (bool) ($e['chiuso'] ?? false);
    $titolo = $chiuso
        ? '<span class="agenda-titolo-chiuso">' . $esc((string) $e['titolo']) . '</span>'
        : '<a href="' . $esc($urlEvento($e)) . '">' . $esc((string) $e['titolo']) . '</a>';

    $html = '<li class="agenda-voce agenda-' . $esc($e['tipo']) . ($inCorso ? ' agenda-in-corso' : '') . ($bozza ? ' agenda-bozza' : '') . '">'
        . '<span class="agenda-quando"><span class="agenda-giorno">'
        . $esc($e['inizio']->format('d/m/Y')) . '</span> <span class="agenda-ora">' . $esc($ora) . '</span></span>'
        . '<span class="agenda-cosa">'
        . ($bozza ? '<span class="agenda-titolo-riga">' . $titolo . '<span class="badge">Bozza</span></span>' : $titolo)
        . '<span class="agenda-tipo">' . $esc(Agenda::etichettaTipo((string) $e['tipo'])) . '</span>'
        . ($e['contesto'] === '' ? '' : '<span class="agenda-contesto">' . $esc((string) $e['contesto']) . '</span>')
        . ($chiuso && $adesso <= $fine ? '<span class="nota">' . Agenda::fraseChiuso((string) $e['modulo'], $e['apertura']) . '</span>' : '')
        . '</span>'
        . '<span class="agenda-azioni">';

    if ($inCorso) {
        $html .= '<span class="badge badge-success">In corso</span>';
    }

    // Non per un incontro gia' finito: mettere in agenda un appuntamento
    // passato non serve a niente. La condizione e' la stessa con cui
    // `Agenda::raggruppa()` manda una voce nello Storico — la fine se c'e',
    // altrimenti l'inizio — cosi' il collegamento sparisce esattamente
    // quando la voce scende li' sotto.
    // E nemmeno a incontro cominciato (20/10, Alessandro): a quel punto si
    // entra, non si mette in calendario.
    if ($incontro && $adesso <= $fine && !$inCorso) {
        // «Aggiungi al calendario» e non «Al calendario»: in una riga di
        // comandi un'etichetta senza verbo non dice cosa succede a
        // cliccarla. Non «in agenda», che qui e' il nome della pagina:
        // il calendario di destinazione e' quello di chi legge.
        $html .= '<a href="/agenda/evento/' . (int) $e['id'] . '.ics">Aggiungi al calendario</a>';
    }

    // «Entra» per ultimo, appoggiato al margine destro; «Aggiungi al
    // calendario» alla sua sinistra (20/10, Alessandro).
    if ($apribile) {
        // In una scheda nuova, come in Sessioni live e nella lezione
        // (01/01/2027, Alessandro): chiudendo Meet l'Agenda e' ancora qui.
        $html .= '<a class="btn btn-primary btn-con-icona" href="/live/' . (int) $e['id'] . '/join" target="_blank" rel="noopener">'
            . Icona::svg('camera-video') . 'Entra<span class="sr-only"> (si apre in una nuova scheda)</span></a>';
    }

    return $html . '</span></li>';
};

/**
 * Il contenuto di una pillola del mese: l'ora, il titolo e, per le aperture
 * dell'Amministratore, per chi (27/11, Alessandro: «quando si apre un modulo e
 * per chi», a colpo d'occhio). Il tipo e la bozza per i lettori di schermo.
 */
$pillola = static function (array $e) use ($esc): string {
    return '<span class="agenda-pillola-ora">' . $esc($e['inizio']->format('H:i')) . '</span> '
        . $esc((string) $e['titolo'])
        . (($e['per'] ?? null) !== null ? '<span class="agenda-pillola-per">' . $esc((string) $e['per']) . '</span>' : '')
        . '<span class="sr-only"> — ' . $esc(Agenda::etichettaTipo((string) $e['tipo']))
        . (($e['bozza'] ?? false) ? ', in bozza' : '')
        . (($e['chiuso'] ?? false) ? ', ' . $esc(mb_strtolower(Agenda::ETICHETTA_CHIUSO)) : '') . '</span>';
};

/*
 * La pillola intera: un collegamento, o — per un incontro di un modulo
 * ancora chiuso (06/12, Alessandro, B) — un riquadro a righe che non porta da
 * nessuna parte, spiegato dalla legenda.
 */
$classiPillola = static fn (array $e): string => 'agenda-pillola agenda-' . $esc((string) $e['tipo'])
    . (($e['bozza'] ?? false) ? ' agenda-bozza' : '')
    . (($e['chiuso'] ?? false) ? ' agenda-chiuso' : '');

/** L'indirizzo di questa pagina con una vista o un mese diversi. */
$link = static function (string $v, ?DateTimeImmutable $m = null) use ($mese): string {
    $q = ['vista' => $v];

    if ($v === 'mese') {
        $q['mese'] = ($m ?? $mese)->format('Y-m');
    }

    return '/agenda?' . http_build_query($q);
};

$titoliGruppi = [
    'oggi' => 'Oggi',
    'settimana' => 'Nei prossimi sette giorni',
    'prossimi' => 'Pianificato',
];
?>
<div class="page-header">
    <h1>Agenda</h1>
    <p class="page-subtitle">
        <?php /* Per ruolo (27/11, Alessandro): l'Amministratore vede tutto, il
                 tutor e l'assistente i loro gruppi, anche le bozze. */ ?>
        <?php if (Auth::hasRole('admin')): ?>
            Tutti gli incontri dal vivo e tutte le aperture dei moduli, anche dei corsi in bozza, con i
            gruppi a cui si riferiscono.
        <?php elseif (Auth::hasRole('tutor')): ?>
            Gli incontri dal vivo e le aperture dei moduli dei tuoi gruppi, anche dei corsi in bozza.
        <?php elseif (Auth::hasRole('assistente')): ?>
            Gli incontri dal vivo e le aperture dei moduli dei gruppi dei tuoi tutor, anche dei corsi in bozza.
        <?php else: ?>
            Qui puoi consultare gli appuntamenti dei tuoi corsi e dei tuoi gruppi e scoprire quando
            saranno disponibili i nuovi moduli.
        <?php endif; ?>
    </p>
</div>

<?php require __DIR__ . '/../admin/_flash.php'; ?>

<?php /* Le due viste sono un gruppo di collegamenti, non una tendina:
         sono due, si vedono tutte e due, e quella attiva si riconosce
         anche da `aria-current` e non solo dal colore. */ ?>
<?php /* «Mese» per primo: e' la vista d'ingresso (05/12, Alessandro). */ ?>
<nav class="agenda-viste" aria-label="Come vedere l'agenda">
    <a href="<?= $esc($link('mese')) ?>" class="<?= $vista === 'mese' ? 'attiva' : '' ?>"
       <?= $vista === 'mese' ? 'aria-current="page"' : '' ?>>Mese</a>
    <a href="<?= $esc($link('elenco')) ?>" class="<?= $vista === 'elenco' ? 'attiva' : '' ?>"
       <?= $vista === 'elenco' ? 'aria-current="page"' : '' ?>>Elenco</a>
</nav>

<?php /* Senza niente in agenda, l'elenco dice che cosa comparira'; il mese
         mostra la sua griglia vuota, senza la frase (05/12, Alessandro, A). */ ?>
<?php if ($eventi === [] && $vista === 'elenco'): ?>
    <p class="empty-state">
        Non c'è ancora niente in agenda. Qui compariranno gli incontri dal vivo dei tuoi
        corsi e dei tuoi gruppi, e i moduli che si aprono a una data.
    </p>
<?php elseif ($vista === 'elenco'): ?>
    <?php foreach ($titoliGruppi as $chiave => $titolo): ?>
        <?php if ($gruppi[$chiave] !== []): ?>
            <section class="agenda-gruppo">
                <h2><?= $esc($titolo) ?></h2>
                <ul class="agenda-elenco">
                    <?php foreach ($gruppi[$chiave] as $e): ?>
                        <?= $voce($e) ?>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    <?php endforeach; ?>

    <?php if ($gruppi['oggi'] === [] && $gruppi['settimana'] === [] && $gruppi['prossimi'] === []): ?>
        <p class="empty-state">Niente in programma. Qui sotto puoi vedere lo storico.</p>
    <?php endif; ?>

    <?php if ($gruppi['passati'] !== []): ?>
        <?php /* Il passato c'e' ma sta chiuso: serve per ricordare, non per
                 programmare, e aperto spingerebbe in fondo le cose che
                 contano. */ ?>
        <details class="agenda-passati">
            <?php /* Il titolo sta dentro al `summary` e non accanto: lo
                     Storico e' il quarto gruppo dell'elenco, quindi un `h2`
                     come gli altri tre — stessa misura senza doverla
                     ridichiarare, e un lettore di schermo annuncia quattro
                     sezioni invece di tre piu' un bottone. Un `h2` come
                     primo figlio di `summary` e' HTML valido e non salta
                     nessun livello: sopra c'e' l'h1 della pagina. */ ?>
            <summary><h2>Storico (<?= count($gruppi['passati']) ?>)</h2></summary>
            <ul class="agenda-elenco">
                <?php foreach ($gruppi['passati'] as $e): ?>
                    <?= $voce($e) ?>
                <?php endforeach; ?>
            </ul>
        </details>
    <?php endif; ?>
<?php else: ?>
    <?php
    $precedente = $mese->modify('-1 month');
    $successivo = $mese->modify('+1 month');
    ?>
    <?php /* `agenda-mese` e' un contenitore: sotto i 36 rem di spazio
             (il telefono) al posto della griglia ci sono un calendario
             piccolo e, sotto, il giorno scelto (30/10, Alessandro, C).
             Sette colonne in 320 px darebbero caselle di 40 px, dove un
             titolo non ci sta. Anche il cambio di mese sta qui dentro, per
             seguire la stessa soglia: al telefono le frecce ai lati e il
             mese al centro, su una riga; i nomi dei mesi accanto restano
             per i lettori di schermo. */ ?>
    <div class="agenda-mese">
    <nav class="agenda-mesi" aria-label="Cambia mese">
        <a class="btn btn-secondary agenda-freccia" href="<?= $esc($link('mese', $precedente)) ?>" rel="prev">
            <span class="freccia-triangolo" aria-hidden="true"></span><span class="agenda-mesi-nome"> <?= $esc(Agenda::nomeMese($precedente)) ?></span>
        </a>
        <h2><?= $esc(Agenda::nomeMese($mese)) ?></h2>
        <a class="btn btn-secondary agenda-freccia" href="<?= $esc($link('mese', $successivo)) ?>" rel="next">
            <span class="agenda-mesi-nome"><?= $esc(Agenda::nomeMese($successivo)) ?> </span><span class="freccia-triangolo freccia-avanti" aria-hidden="true"></span>
        </a>
    </nav>
        <table class="agenda-griglia" role="table">
            <caption class="sr-only">
                <?= $esc(Agenda::nomeMese($mese)) ?>: i giorni con un incontro o l'apertura di un modulo.
            </caption>
            <thead role="rowgroup">
                <tr role="row">
                    <?php foreach (Agenda::nomiGiorni() as $g): ?>
                        <th scope="col" role="columnheader">
                            <span aria-hidden="true"><?= $esc(mb_substr($g, 0, 3)) ?></span>
                            <span class="sr-only"><?= $esc($g) ?></span>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody role="rowgroup">
                <?php foreach ($settimane as $settimana): ?>
                    <tr role="row">
                        <?php foreach ($settimana as $casella): ?>
                            <?php
                            $g = $casella['giorno'];
                            $oggi = $g->format('Y-m-d') === $adesso->format('Y-m-d');
                            ?>
                            <td role="cell"
                                class="<?= $casella['fuori'] ? 'fuori-mese' : '' ?> <?= $oggi ? 'oggi' : '' ?>">
                                <span class="agenda-numero"<?= $oggi ? ' aria-label="Oggi, ' . (int) $g->format('j') . '"' : '' ?>>
                                    <?= (int) $g->format('j') ?>
                                </span>
                                <?php foreach ($casella['eventi'] as $e): ?>
                                    <?php /* `title`: la tipologia compare passandoci sopra
                                             con il mouse. E' l'attributo del browser e non
                                             una finestrella disegnata da noi, che dentro a
                                             una cella di tabella e' la cosa che prima o poi
                                             qualcosa ritaglia (vedi la 0089). Non si vede
                                             da tastiera ne' col dito: per quelli ci sono la
                                             legenda qui sotto e il testo nascosto nel
                                             collegamento. */ ?>
                                    <?php if ($e['chiuso'] ?? false): ?>
                                        <span class="<?= $classiPillola($e) ?>"
                                              title="<?= $esc(Agenda::etichettaTipo((string) $e['tipo']) . ' · ' . Agenda::ETICHETTA_CHIUSO) ?>">
                                            <?= $pillola($e) ?>
                                        </span>
                                    <?php else: ?>
                                    <a class="<?= $classiPillola($e) ?>"
                                       title="<?= $esc(Agenda::etichettaTipo((string) $e['tipo']) . (($e['bozza'] ?? false) ? ' · In bozza' : '')) ?>"
                                       href="<?= $esc($urlEvento($e)) ?>">
                                        <?= $pillola($e) ?>
                                    </a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php
        // Il telefono (30/10, Alessandro, C): un calendario piccolo, con un
        // puntino per impegno del colore del suo tipo e oggi nel cerchio, e
        // sotto il giorno scelto. Senza JavaScript si vedono tutti i giorni
        // con impegni, uno sotto l'altro; con, solo quello scelto (all'avvio
        // oggi, o il primo con impegni), e toccando un giorno si passa al
        // suo (`agenda-mese.js`). Sul computer non si vede: c'e' la griglia.
        $giorni = [];
        foreach ($settimane as $settimana) {
            foreach ($settimana as $casella) {
                $chiave = $casella['giorno']->format('Y-m-d');
                if (!$casella['fuori'] && ($casella['eventi'] !== [] || $chiave === $adesso->format('Y-m-d'))) {
                    $giorni[$chiave] = $casella;
                }
            }
        }
        ?>
        <table class="agenda-mini">
            <caption class="sr-only"><?= $esc(Agenda::nomeMese($mese)) ?>: tocca un giorno con impegni per vederli.</caption>
            <thead>
                <tr>
                    <?php foreach (Agenda::nomiGiorni() as $g): ?>
                        <th scope="col"><span aria-hidden="true"><?= $esc(mb_strtoupper(mb_substr($g, 0, 1))) ?></span><span class="sr-only"><?= $esc($g) ?></span></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($settimane as $settimana): ?>
                    <tr>
                        <?php foreach ($settimana as $casella): ?>
                            <?php
                            $g = $casella['giorno'];
                            $chiave = $g->format('Y-m-d');
                            $oggi = $chiave === $adesso->format('Y-m-d');
                            $numero = (int) $g->format('j');
                            $quanti = count($casella['eventi']);
                            ?>
                            <td class="<?= $casella['fuori'] ? 'fuori-mese' : '' ?><?= $oggi ? ' oggi' : '' ?><?= $quanti > 0 ? ' con-impegni' : '' ?>">
                                <?php if (!$casella['fuori'] && isset($giorni[$chiave])): ?>
                                    <a class="agenda-mini-giorno" href="#giorno-<?= $esc($chiave) ?>">
                                        <span class="agenda-mini-numero" aria-hidden="true"><?= $numero ?></span>
                                        <span class="agenda-punti" aria-hidden="true">
                                            <?php foreach (array_slice($casella['eventi'], 0, 3) as $e): ?><span class="agenda-punto agenda-<?= $esc((string) $e['tipo']) ?><?= ($e['bozza'] ?? false) ? ' agenda-bozza' : '' ?><?= ($e['chiuso'] ?? false) ? ' agenda-chiuso' : '' ?>"></span><?php endforeach; ?>
                                        </span>
                                        <span class="sr-only"><?= $esc(Agenda::dataEstesa($g)) ?><?= $oggi ? ', oggi' : '' ?>: <?= $quanti === 0 ? 'nessun impegno' : ($quanti === 1 ? '1 impegno' : $quanti . ' impegni') ?></span>
                                    </a>
                                <?php else: ?>
                                    <span class="agenda-mini-numero"><?= $numero ?></span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="agenda-giorni">
            <?php if ($giorni === []): ?>
                <p class="empty-state-small">Nessun impegno in questo mese.</p>
            <?php endif; ?>
            <?php foreach ($giorni as $chiave => $casella): ?>
                <?php $oggi = $chiave === $adesso->format('Y-m-d'); ?>
                <section class="agenda-giorno<?= $oggi ? ' oggi' : '' ?>" id="giorno-<?= $esc($chiave) ?>">
                    <h3><?= $esc(Agenda::dataEstesa($casella['giorno'])) ?><?php if ($oggi): ?> <span class="badge agenda-badge-oggi">Oggi</span><?php endif; ?></h3>
                    <?php if ($casella['eventi'] === []): ?>
                        <p class="empty-state-small">Nessun impegno.</p>
                    <?php endif; ?>
                    <?php foreach ($casella['eventi'] as $e): ?>
                        <?php if ($e['chiuso'] ?? false): ?>
                            <span class="<?= $classiPillola($e) ?>"><?= $pillola($e) ?></span>
                        <?php else: ?>
                        <a class="<?= $classiPillola($e) ?>" href="<?= $esc($urlEvento($e)) ?>">
                            <?= $pillola($e) ?>
                        </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>
            <p class="riquadro-intro agenda-giorni-aiuto">Tocca un altro giorno con i puntini per vederne gli impegni.</p>
        </div>
    </div>
    <script src="<?= App\Core\Risorsa::url('/assets/js/agenda-mese.js') ?>"></script>

    <?php /* La legenda sta **sotto** alla griglia e non sopra: si guarda
             la prima volta, o quando un colore non torna, non a ogni
             visita. Le due voci sono le stesse di `Agenda::etichettaTipo()`,
             cosi' la legenda non puo' chiamare le cose in un modo diverso
             da come le chiama l'elenco.

             E' una legenda, non una decorazione: dice che cosa vuol dire
             ciascun colore. Non basta pero' per il criterio 1.4.1 delle WCAG,
             che chiede un segno oltre al colore: nella griglia incontro e
             apertura si distinguono solo dal colore, per scelta (10/12,
             Alessandro: niente icone). Per questo i due fondi differiscono
             anche per chiarezza, non solo per tinta (tests/agenda_colori.js).
             Il quadratino e' `aria-hidden`: a chi legge con un lettore di
             schermo non dice niente, e il testo accanto dice tutto. */ ?>
    <?php
    // «In bozza» (27/11, Alessandro) solo nei mesi che ne hanno, con il segno
    // di ciascun tipo che compare in bozza.
    // Allo stesso modo «Si apre con il rispettivo modulo» (06/12) solo nei
    // mesi con un incontro di un modulo ancora chiuso.
    $tipiInBozza = [];
    $conChiusi = false;
    foreach ($settimane as $settimana) {
        foreach ($settimana as $casella) {
            foreach ($casella['eventi'] as $e) {
                if (!$casella['fuori'] && ($e['bozza'] ?? false)) {
                    $tipiInBozza[(string) $e['tipo']] = true;
                }
                if (!$casella['fuori'] && ($e['chiuso'] ?? false)) {
                    $conChiusi = true;
                }
            }
        }
    }
    ?>
    <?php /* Senza niente in agenda non c'e' niente da spiegare: niente legenda. */ ?>
    <?php if ($eventi !== []): ?>
    <ul class="agenda-legenda">
        <?php foreach ([Agenda::INCONTRO, Agenda::APERTURA] as $tipo): ?>
            <li>
                <span class="agenda-segno agenda-<?= $esc($tipo) ?>" aria-hidden="true"></span>
                <?= $esc(Agenda::etichettaTipo($tipo)) ?>
            </li>
        <?php endforeach; ?>
        <?php if ($tipiInBozza !== []): ?>
            <li class="agenda-legenda-bozza">
                <?php foreach ([Agenda::INCONTRO, Agenda::APERTURA] as $tipo): ?>
                    <?php if (isset($tipiInBozza[$tipo])): ?>
                        <span class="agenda-segno agenda-<?= $esc($tipo) ?> agenda-bozza" aria-hidden="true"></span>
                    <?php endif; ?>
                <?php endforeach; ?>
                In bozza
            </li>
        <?php endif; ?>
        <?php if ($conChiusi): ?>
            <li class="agenda-legenda-chiuso">
                <span class="agenda-segno agenda-incontro agenda-chiuso" aria-hidden="true"></span>
                <?= $esc(Agenda::ETICHETTA_CHIUSO) ?>
            </li>
        <?php endif; ?>
    </ul>
    <?php endif; ?>
<?php endif; ?>

<?php /* Il calendario esterno sta in fondo: si configura una volta sola,
         e in cima ruberebbe spazio a quello che si guarda ogni giorno. */ ?>
<section class="card agenda-calendario">
    <h2 class="sottotitolo">Calendario personale</h2>

    <?php if ($calendario === null): ?>
        <p>
            Puoi aggiungere questa agenda a Google Calendar, a Calendario di Apple o a
            Outlook: si aggiorna da sola, e i nuovi incontri compaiono lì senza che tu
            debba rifare niente.
        </p>
        <p class="form-hint">
            Verrà creato un indirizzo personale. <strong>Chi ha quell'indirizzo vede i tuoi
            impegni</strong> senza bisogno di entrare in Pistacchio: trattalo come una
            password, e se ti sfugge puoi rigenerarlo da qui — il collegamento vecchio
            smette di funzionare.
        </p>
        <form method="post" action="/agenda/calendario" class="agenda-crea">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-primary">Crea l'indirizzo del calendario</button>
        </form>
    <?php else: ?>
        <?php $indirizzo = Url::to('/calendario/' . $calendario['token'] . '.ics'); ?>
        <p>Incolla questo indirizzo nel tuo calendario, alla voce «iscriviti a un calendario»:</p>
        <p class="agenda-indirizzo-riga">
            <code class="agenda-indirizzo" id="agenda-indirizzo"><?= $esc($indirizzo) ?></code>
            <?= App\Core\Copia::comando('agenda-indirizzo', 'l’indirizzo del calendario') ?>
        </p>
        <?= App\Core\Copia::script() ?>

        <?php
        /*
         * Le due date dicono quello che serve per decidere se tenere
         * l'indirizzo o rigenerarlo: da quando esiste, e se qualcuno lo
         * sta ancora leggendo. Una lettura che non ci si spiega è il
         * segnale per cui il pulsante «Rigenera» sta lì sotto.
         *
         * Chi aveva creato l'indirizzo prima che le date esistessero non
         * ce le ha: lo si dice, invece di inventare un giorno.
         */
        $quando = static function (?string $valore) use ($esc): string {
            if ($valore === null || $valore === '') {
                return 'data non registrata';
            }

            $t = strtotime($valore);

            return $t === false ? 'data non registrata' : $esc(date('d/m/Y H:i', $t));
        };
        ?>
        <dl class="agenda-dati">
            <div>
                <dt>Creato</dt>
                <dd><?= $quando($calendario['creato']) ?></dd>
            </div>
            <div>
                <dt>Ultima lettura</dt>
                <dd>
                    <?= $calendario['usato'] === null && $calendario['creato'] !== null
                        ? 'mai: il calendario non è ancora stato aperto da nessun programma'
                        : $quando($calendario['usato']) ?>
                </dd>
            </div>
        </dl>

        <p class="form-hint">
            <strong>Chi ha questo indirizzo vede i tuoi impegni</strong> senza entrare in
            Pistacchio. Se l'ultima lettura non ti risulta, o se lo hai mandato a qualcuno
            per sbaglio, rigeneralo: quello vecchio smette di funzionare subito.
        </p>
        <div class="form-actions">
            <form method="post" action="/agenda/calendario">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-secondary">Rigenera l'indirizzo</button>
            </form>
            <form method="post" action="/agenda/calendario/dimentica">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-secondary btn-con-icona"><?= Icona::svg('x-circle') ?>Disattiva</button>
            </form>
        </div>
    <?php endif; ?>
</section>
