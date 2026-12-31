<?php

declare(strict_types=1);

use App\Core\CalendarioIncontri;
use App\Core\Ritorno;
use App\Core\ContestoStudente;
use App\Core\Quando;
use App\Core\Csrf;
use App\Core\Ordinamento;
use App\Core\GroupLogo;
use App\Core\Icona;
use App\Models\GroupModel;

/** @var array $group */
/** @var array $tutors */
/** @var bool $canChooseTutor */
/** @var array $members */
/** @var array $courses */
/** @var array<int, int> $giaAperti per corso, i moduli gia' aperti per una data del corso passata (26/12) */
/** @var array<int, array{quanti: int, ultimo: string|null, questionari: bool, attestato: bool}> $incontri i corsi in cui contano (27/12) */
/** @var bool $creaIncontri chi guarda puo' creare un incontro */
/** @var array $availableStudents */
/** @var array $availableCourses */
/** @var bool|null $ciSonoCorsiAPagamento la riga sotto «Assegna corso» (06/11) */
/** @var bool $gestisceTutto l'admin e, dal 06/11, il supervisore: crea, assegna corsi, gestisce membri */
/** @var bool|null $puoEliminare solo l'admin elimina il gruppo (06/11) */
/** @var array{in_programma: list<array{id: int, title: string, starts_at: string}>, conclusi: int, domande: int}|null $eliminazione (20/11) */
/** @var bool|null $paginaApribile chi guarda apre la pagina del gruppo dei partecipanti (06/11) */
/** @var bool $avvisabile chi guarda puo' scrivere un avviso al gruppo (28/12) */
/** @var bool $gestisceMembri l'admin, o il tutor con «Membri dei gruppi» acceso */

$groupId = (int) $group['id'];

$ordineMembri = Ordinamento::daRichiesta([
    'nome' => ['full_name', Ordinamento::TESTO, 'email'],
    'email' => ['email', Ordinamento::TESTO],
    'dal' => ['joined_at', Ordinamento::DATA],
]);
$members = $ordineMembri->applica($members);
?>
<div class="page-header">
    <?php /* Dalla scheda di un utente si torna all'utente (17/11); altrimenti a «Gruppi». */ ?>
    <?php
    $ritorno = Ritorno::daRichiesta($_GET, ['scheda-utente']);
    $indietro = $ritorno !== null && \App\Models\UserModel::find($ritorno['id']) !== null
        ? [Ritorno::indirizzo($ritorno), 'Modifica utente']
        : ['/admin/groups', 'Gruppi'];
    ?>
    <a href="<?= htmlspecialchars($indietro[0]) ?>" class="back-link"><span class="back-link-testo"><?= htmlspecialchars($indietro[1]) ?></span></a>
    <h1><?= htmlspecialchars((string) $group['nome_staff']) ?></h1>
    <p class="page-subtitle">
        <?php /* Al singolare con uno (24/11): «1 corso assegnato», non «1 corsi assegnati». */ ?>
        <?= count($members) === 1 ? '1 membro' : count($members) . ' membri' ?> ·
        <?= count($courses) === 1 ? '1 corso assegnato' : count($courses) . ' corsi assegnati' ?> ·
        <?php if ($paginaApribile ?? true): ?>
            <a href="<?= htmlspecialchars(Ritorno::link('/gruppi/' . $groupId, 'scheda-gruppo', $groupId)) ?>">vai al gruppo</a> ·
        <?php endif; ?>
        <?php /* L'avviso (28/12): chi pone la domanda del giro, non il supervisore. */ ?>
        <?php if ($avvisabile): ?>
            <a href="/admin/groups/<?= $groupId ?>/avviso">avvisa il gruppo</a> ·
        <?php endif; ?>
        <a href="<?= htmlspecialchars(Ritorno::link('/reports/groups/' . $groupId, 'scheda-gruppo', $groupId, $_GET)) ?>">vedi report</a>
    </p>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<section class="card">
    <h2>Dati del gruppo</h2>
    <form action="/admin/groups/<?= $groupId ?>" method="post" class="form" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <?php require __DIR__ . '/_fields.php'; ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Salva</button>
            <a href="/admin/groups" class="btn btn-secondary">Annulla</a>
        </div>
    </form>

    <?php if (GroupLogo::url($group) !== null): ?>
        <?php /* Modulo a se': dentro quello dei dati sarebbe stato il primo
                 pulsante di invio, e premere Invio nel nome del gruppo
                 avrebbe rimosso l'immagine invece di salvare. */ ?>
        <form action="/admin/groups/<?= $groupId ?>/logo/elimina" method="post"
              onsubmit="return confirm('Rimuovere l\'immagine di questo gruppo?');">
            <?= Csrf::field() ?>
            <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Rimuovi immagine</button>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Corsi assegnati</h2>
    <p class="riquadro-intro">
        <?php if ($gestisceTutto): ?>
            Assegnare un corso a un gruppo iscrive tutti i membri del gruppo e chi entra dopo viene iscritto
            automaticamente. Un corso in bozza li iscrive quando viene pubblicato.
            Rimuovendo il corso le iscrizioni già create restano attive. Ciascun gruppo può avere le proprie
            date di apertura dei moduli.
        <?php else: ?>
            I corsi del gruppo li assegna l’Amministratore. Questo gruppo può avere le sue date di apertura.
        <?php endif; ?>
    </p>

    <?php if ($courses === []): ?>
        <p class="empty-state-small">Nessun corso assegnato.</p>
    <?php else: ?>
        <ul class="assign-list">
            <?php foreach ($courses as $course): ?>
                <li>
                    <a href="<?= htmlspecialchars(Ritorno::link('/admin/courses/' . (int) $course['id'] . '/edit', 'scheda-gruppo', $groupId)) ?>"><?= htmlspecialchars((string) $course['title']) ?></a>
                    <?php /* Le date dei moduli per questo gruppo (26/10, conflitto 3). */ ?>
                    <a href="/admin/groups/<?= $groupId ?>/courses/<?= (int) $course['id'] ?>/date" class="link-btn comando-con-icona"><?= Icona::svg('pencil') ?>Date dei moduli</a>
                    <?php if ($gestisceTutto): ?>
                        <form action="/admin/groups/<?= $groupId ?>/courses/<?= (int) $course['id'] ?>/delete" method="post"
                              onsubmit="return confirm('Rimuovere il corso dal gruppo? Gli iscritti restano tali.');">
                            <?= Csrf::field() ?>
                            <button type="submit" class="link-btn comando-con-icona"><?= Icona::svg('x-circle') ?>Rimuovi</button>
                        </form>
                    <?php endif; ?>
                </li>
                <?php /* Gli incontri in calendario (27/12, `CalendarioIncontri`). */ ?>
                <?php $suoi = $incontri[(int) $course['id']] ?? null; ?>
                <?php if ($suoi !== null): ?>
                    <li class="assign-avviso">
                        <?php if ($suoi['ultimo'] !== null): ?>
                            <p class="form-hint"><?= CalendarioIncontri::riga($suoi['quanti'], $suoi['ultimo'], $suoi['questionari'], null, $suoi['attestato']) ?></p>
                        <?php else: ?>
                            <div class="alert alert-warning"><p>
                                Nessun incontro in calendario: finché non li programmi, nessuno può completare il corso.
                                <?php if ($creaIncontri): ?>
                                    <a href="/live/create">Crea un incontro</a>.
                                <?php endif; ?>
                            </p></div>
                        <?php endif; ?>
                    </li>
                <?php endif; ?>
                <?php $aperti = $giaAperti[(int) $course['id']] ?? 0; ?>
                <?php if ($aperti > 0): ?>
                    <li class="assign-avviso">
                        <div class="alert alert-warning"><p>
                            <?= $aperti === 1
                                ? '1 modulo ha una data del corso già passata: per questo gruppo risulta già aperto.'
                                : $aperti . ' moduli hanno una data del corso già passata: per questo gruppo risultano già aperti.' ?>
                            <a href="/admin/groups/<?= $groupId ?>/courses/<?= (int) $course['id'] ?>/date">Imposta le date del gruppo</a>.
                        </p></div>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($availableCourses !== []): ?>
        <form action="/admin/groups/<?= $groupId ?>/courses" method="post" class="form form-inline">
            <?= Csrf::field() ?>
            <select name="course_id" aria-label="Corso da assegnare">
                <?php foreach ($availableCourses as $course): ?>
                    <option value="<?= (int) $course['id'] ?>">
                        <?= htmlspecialchars((string) $course['title']) ?><?= (int) $course['is_published'] === 0 ? ' (bozza)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary">Assegna corso</button>
        </form>
    <?php endif; ?>

    <?php if ($ciSonoCorsiAPagamento ?? false): ?>
        <p class="form-hint">I corsi a pagamento non si assegnano ai gruppi: non compaiono qui.</p>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Membri</h2>
    <?php if (!$gestisceMembri): ?>
        <p class="riquadro-intro">I membri del gruppo li gestisce l’Amministratore.</p>
    <?php endif; ?>

    <?php if ($members === []): ?>
        <p class="empty-state-small">Nessun membro.</p>
    <?php else: ?>
        <?php /* `tabella-schede`: sotto i 50 rem di spazio le righe diventano
                 schede. Serviva da sempre e non si vedeva, perche' con tre
                 membri di prova dai nomi corti la tabella ci stava: e' la
                 regola gia' scritta — «il controllo vede solo quello che i
                 dati gli mostrano». Con dei veri indirizzi email sfora di
                 172 px a 320 px di larghezza, misurati. */ ?>
        <div class="tabella-schede">
        <table class="data-table" role="table">
            <thead role="rowgroup">
            <tr role="row">
                <?= $ordineMembri->th('Nome', 'nome') ?>
                <?= $ordineMembri->th('Email', 'email') ?>
                <?= $ordineMembri->th('Nel gruppo dal', 'dal') ?>
                <?php if ($gestisceMembri): ?>
                    <th scope="col" role="columnheader" class="col-azioni"><span class="sr-only">Azioni</span></th>
                <?php endif; ?>
            </tr>
            </thead>
            <tbody role="rowgroup">
            <?php foreach ($members as $member): ?>
                <tr role="row">
                    <td role="cell" data-label="Nome"><a href="<?= htmlspecialchars(ContestoStudente::link((int) $member['id'], 'scheda-gruppo', $groupId, $_GET)) ?>"><?= htmlspecialchars((string) $member['full_name']) ?></a></td>
                    <td role="cell" data-label="Email"><?= htmlspecialchars((string) $member['email']) ?></td>
                    <td role="cell" data-label="Nel gruppo dal"><?= htmlspecialchars(Quando::dataOra((string) $member['joined_at'])) ?></td>
                    <?php if ($gestisceMembri): ?>
                    <td role="cell" class="row-actions col-azioni">
                        <form action="/admin/groups/<?= $groupId ?>/members/<?= (int) $member['id'] ?>/delete" method="post"
                              onsubmit="return confirm('Rimuovere questo membro dal gruppo? Le iscrizioni ai corsi restano attive.');">
                            <?= Csrf::field() ?>
                            <button type="submit" class="link-btn comando-con-icona"><?= Icona::svg('x-circle') ?>Rimuovi</button>
                        </form>
                    </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

    <?php if (!$gestisceMembri): ?>
        <?php /* Niente da aggiungere: lo fa l'amministrazione (26/10). */ ?>
    <?php elseif ($availableStudents !== []): ?>
        <form action="/admin/groups/<?= $groupId ?>/members" method="post" class="form form-inline">
            <?= Csrf::field() ?>
            <select name="user_id" aria-label="Studente da aggiungere">
                <?php foreach ($availableStudents as $student): ?>
                    <option value="<?= (int) $student['id'] ?>">
                        <?= htmlspecialchars((string) $student['full_name']) ?> — <?= htmlspecialchars((string) $student['email']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary">Aggiungi al gruppo</button>
        </form>
        <?php if (!$gestisceTutto): ?>
            <p class="form-hint">Puoi aggiungere gli studenti già iscritti ai corsi del gruppo, purché non facciano già parte di un altro gruppo per lo stesso corso.</p>
        <?php endif; ?>
    <?php elseif ($gestisceTutto): ?>
        <p class="form-hint">Tutti gli studenti registrati sono già nel gruppo.</p>
    <?php else: ?>
        <p class="form-hint">Nessuno studente da aggiungere: puoi aggiungere gli studenti già iscritti ai corsi del gruppo, purché non facciano già parte di un altro gruppo per lo stesso corso.</p>
    <?php endif; ?>
</section>

<?php /* Solo il comando, senza titolo (Elena, 07/10): un titolo «Elimina
         gruppo» sopra un comando «Elimina definitivamente» diceva la stessa
         cosa due volte, e sembrava una sezione con qualcosa dentro. La
         conferma prima di eliminare resta. Un `div` e non una `section`:
         senza titolo non e' una sezione della pagina. */ ?>
<?php /* Solo l'admin elimina un gruppo (06/11): il supervisore lo gestisce. */ ?>
<?php /* Che cosa vuol dire eliminarlo, accanto al comando (20/11,
         Alessandro, variante A): con incontri in programma il comando resta
         al suo posto, spento, e la frase dice di annullarli prima, con un
         collegamento a ciascuno; senza, il comando rosso e che cosa sparisce
         con il gruppo, la stessa frase della conferma. La regola sta in
         `GroupModel::eliminazione()`, e il server la rispetta anche lui. */ ?>
<?php if (($puoEliminare ?? false) && is_array($eliminazione ?? null)): ?>
<div class="card">
    <?php if ($eliminazione['in_programma'] !== []): ?>
        <?php
        $incontri = array_map(
            static fn (array $i): string => '<a href="/live/' . (int) $i['id'] . '">' . htmlspecialchars($i['title']) . '</a> ('
                . htmlspecialchars(Quando::dataOra($i['starts_at'])) . ')',
            $eliminazione['in_programma']
        );
        $ultimo = array_pop($incontri);
        $elenco = $incontri === [] ? $ultimo : implode(', ', $incontri) . ' e ' . $ultimo;
        ?>
        <div class="elimina-gruppo">
            <span class="comando-spento" aria-disabled="true"><?= Icona::svg('trash3') ?>Elimina gruppo</span>
            <p class="form-hint">
                Prima annulla <?= count($eliminazione['in_programma']) === 1 ? 'la sessione live in programma' : 'le sessioni live in programma' ?>
                del gruppo: <?= $elenco ?>.
                <?= count($eliminazione['in_programma']) === 1 ? 'Annullandola' : 'Annullandole' ?>, chi era invitato riceve l'avviso.
            </p>
        </div>
    <?php else: ?>
        <?php $sparisce = GroupModel::cosaSparisce($eliminazione); ?>
        <form action="/admin/groups/<?= $groupId ?>/delete" method="post" class="elimina-gruppo"
              onsubmit="return confirm(<?= htmlspecialchars((string) json_encode('Eliminare il gruppo «' . $group['nome_staff'] . '»? ' . $sparisce, JSON_UNESCAPED_UNICODE)) ?>);">
            <?= Csrf::field() ?>
            <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Elimina gruppo</button>
            <p class="form-hint"><?= htmlspecialchars($sparisce) ?></p>
        </form>
    <?php endif; ?>
</div>
<?php endif; ?>
