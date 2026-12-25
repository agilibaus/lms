<?php

declare(strict_types=1);

use App\Auth\Auth;
use App\Core\AvatarImage;
use App\Core\PersonName;
use App\Controllers\ProfileController;
use App\Core\Csrf;
use App\Core\GroupLogo;
use App\Core\Welcome;
use App\Core\Icona;
use App\Core\Privacy;
use App\Core\RiepilogoPercorso;
use App\Core\Xlsx;

/** @var array $user */
/** @var array $groups */
/** @var int $maxAvatarMb */

$userId = (int) $user['id'];
$hasAvatar = !empty($user['avatar_path']);
// Il tutor ha sempre una foto (09/10, `AvatarImage::obbligatoria()`): la
// sostituisce, non la toglie.
$fotoObbligatoria = AvatarImage::obbligatoria((string) $user['role']);
?>
<div class="page-header">
    <h1>Il mio profilo</h1>
    <p class="page-subtitle">
        <?= htmlspecialchars(Auth::roleLabel((string) $user['role'])) ?> ·
        iscritto dal <?= date('d/m/Y', strtotime((string) $user['created_at'])) ?>
    </p>
</div>

<?php require __DIR__ . '/../admin/_flash.php'; ?>

<?php /* Chi carica la foto deve sapere prima dove andra' a finire (06/10,
         Elena): la frase dice il perimetro di `GroupPeers`, che e' la regola
         che lo fa rispettare; se cambia una, va cambiata l'altra. Prima del
         riquadro «Immagine» (25/11, Alessandro): vale per la foto e per la
         presentazione, che sta in «Dati personali». Solo al tutor e allo
         studente: lo staff non e' mai membro di un gruppo, e la frase per lui
         non era vera. */ ?>
<?php if ($fotoObbligatoria): ?>
    <p class="form-hint profilo-nota">
        La foto è obbligatoria, e si può sostituire ma non togliere: compare nella pagina dei tuoi
        gruppi e nel tuo benvenuto in cima ai corsi, dove la vedono i tuoi studenti e l'Amministratore.
        La presentazione è facoltativa.
    </p>
<?php elseif ($user['role'] === 'studente'): ?>
    <p class="form-hint profilo-nota">
        La foto e la presentazione sono facoltative. Compariranno nella pagina dei tuoi gruppi, dove le
        vedono i compagni di gruppo, il tutor e l'Amministratore.
    </p>
<?php endif; ?>

<section class="card">
    <h2>Immagine</h2>

    <div class="avatar-editor">
        <?php /* L'anteprima dell'immagine scelta prende il posto di quella
                 attuale, o della sagoma (anteprima-immagine.js, 14/12). */ ?>
        <?php if ($hasAvatar): ?>
            <img class="avatar avatar-lg" src="/utenti/<?= $userId ?>/immagine" alt="La tua immagine del profilo"
                 data-anteprima-di="profilo-avatar">
        <?php else: ?>
            <img class="avatar avatar-lg" alt="" data-anteprima-di="profilo-avatar" hidden>
            <span class="avatar avatar-lg avatar-placeholder" aria-hidden="true" data-anteprima-nascondi="profilo-avatar"><?= App\Core\Icona::svg('person', 'sagoma') ?></span>
        <?php endif; ?>

        <div class="avatar-editor-actions">
            <form action="/profilo/immagine" method="post" enctype="multipart/form-data" class="form form-inline">
                <?= Csrf::field() ?>
                <?php /* I quattro formati che il server accetta (AvatarImage::EXTENSIONS),
                   come nel pannello: «image/*» proponeva anche gli SVG (17/10). */ ?>
                <input type="file" id="profilo-avatar" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp" required
                       aria-label="Nuova immagine del profilo" data-anteprima-max-byte="<?= AvatarImage::MAX_BYTES ?>">
                <button type="submit" class="btn btn-secondary"><?= $hasAvatar ? 'Sostituisci' : 'Carica' ?></button>
            </form>
            <p class="form-hint" data-anteprima-mostra="profilo-avatar" hidden>
                Anteprima: premi «<?= $hasAvatar ? 'Sostituisci' : 'Carica' ?>» per salvarla.
            </p>
            <p class="form-hint">
                PNG, JPG, GIF o WebP, fino a <?= $maxAvatarMb ?>&nbsp;MB. Viene ritagliata quadrata al centro
                e ridotta: non serve prepararla prima.<?php /* Solo allo studente (25/12, Alessandro):
                la foto del tutor e' obbligatoria. */ ?><?= $user['role'] === 'studente'
                    ? ' Se non carichi una foto, al suo posto compare una sagoma.' : '' ?>

            </p>
            <?php if ($hasAvatar && !$fotoObbligatoria): ?>
                <form action="/profilo/immagine/elimina" method="post"
                      onsubmit="return confirm('Rimuovere l’immagine del profilo?');">
                    <?= Csrf::field() ?>
                    <button type="submit" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Rimuovi immagine</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="card">
    <h2>Dati personali</h2>
    <form action="/profilo" method="post" class="form">
        <?= Csrf::field() ?>

        <label for="first_name">Nome</label>
        <input type="text" id="first_name" name="first_name" maxlength="100" required autocomplete="given-name"
               value="<?= htmlspecialchars((string) $user['first_name']) ?>">

        <label for="last_name">Cognome</label>
        <input type="text" id="last_name" name="last_name" maxlength="100" required autocomplete="family-name"
               value="<?= htmlspecialchars((string) $user['last_name']) ?>">

        <label for="email">Email</label>
        <input type="email" id="email" value="<?= htmlspecialchars((string) $user['email']) ?>" disabled>
        <p class="form-hint">
            <?php if (App\Auth\Auth::hasRole('admin')): ?>
                L'email è la credenziale di accesso: si cambia da Utenti, nella tua scheda.
            <?php else: ?>
                L'email è la credenziale di accesso e non si cambia da qui: scrivi a chi amministra la
                piattaforma.
            <?php endif; ?>
        </p>

        <label for="city">Città (facoltativo)</label>
        <input type="text" id="city" name="city" maxlength="120"
               value="<?= htmlspecialchars((string) ($user['city'] ?? '')) ?>">

        <label for="phone">Telefono (facoltativo)</label>
        <input type="text" id="phone" name="phone" maxlength="40"
               value="<?= htmlspecialchars((string) ($user['phone'] ?? '')) ?>">

        <?php if (Auth::can('course.welcome_own')): ?>
            <?php /* Solo per chi carica il proprio benvenuto (07/10): e' l'indirizzo
                     che i suoi studenti vedono nel benvenuto in cima ai corsi, e puo'
                     essere diverso da quello con cui accede. */ ?>
            <label for="contact_email">Email per gli studenti (facoltativa)</label>
            <input type="email" id="contact_email" name="contact_email" maxlength="255"
                   value="<?= htmlspecialchars((string) ($user['contact_email'] ?? '')) ?>">
            <p class="form-hint">
                Compare ai tuoi studenti nel tuo benvenuto, in cima ai corsi dei tuoi gruppi.
                Può essere diversa dall'email con cui accedi, che non viene mai mostrata.
            </p>
        <?php endif; ?>

        <?php if (ProfileController::conPresentazione()): ?>
        <?php
        /*
         * Il contatore e' quello delle risposte aperte dei questionari
         * (patch 0108), con le stesse classi e lo stesso script: sopra il
         * campo, a destra, scala mentre si scrive, letto da un lettore di
         * schermo come descrizione del campo e non a ogni tasto. Le classi si
         * chiamano `quiz-open-*` perche' e' li' che e' nato.
         *
         * Il numero di partenza lo scrive il server, contando quello che c'e'
         * gia': senza JavaScript il contatore resta fermo, e qui il campo non
         * parte vuoto come una risposta nuova — «1000 caratteri rimasti»
         * sopra una presentazione gia' scritta sarebbe falso.
         */
        $bio = (string) ($user['bio'] ?? '');
        // Gli a capo contati uno, come li conta il campo: una presentazione
        // salvata prima del 10/10 puo' averli ancora come \r\n.
        $restano = max(0, ProfileController::MAX_BIO_CHARS - mb_strlen(str_replace("\r\n", "\n", $bio)));
        ?>
        <?php /* Etichetta e contatore sulla stessa riga (chiesto da Elena):
                 messo sopra il campo, il contatore spingeva l'etichetta una
                 riga piu' in alto, lontana dal campo che nomina. */ ?>
        <div class="quiz-open-wrap campo-contato">
            <div class="campo-contato-testa">
                <label for="bio">Presentazione</label>
                <span class="quiz-open-count" id="bio-resta" data-max="<?= ProfileController::MAX_BIO_CHARS ?>">
                    <?= $restano ?> <?= $restano === 1 ? 'carattere rimasto' : 'caratteri rimasti' ?>
                </span>
            </div>
            <textarea id="bio" name="bio" rows="5" maxlength="<?= ProfileController::MAX_BIO_CHARS ?>"
                      class="quiz-open-answer" aria-describedby="bio-resta bio-aiuto"><?= htmlspecialchars($bio) ?></textarea>
        </div>
        <p class="form-hint" id="bio-aiuto">
            <?php if (Auth::hasRole('tutor')): ?>
                Due righe su di te. Facoltativa: se la scrivi, gli studenti dei tuoi gruppi la leggono nella
                pagina del gruppo.
            <?php else: ?>
                Due righe su di te: da dove arrivi, perché segui questi corsi. Facoltativa: se la scrivi, i
                compagni dei tuoi gruppi la leggono nella pagina del gruppo.
            <?php endif; ?>
        </p>
        <?php endif; ?>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Salva</button>
            <button type="reset" class="btn btn-secondary">Annulla</button>
        </div>
    </form>
</section>

<?php if (Auth::hasRole('studente')): ?>
    <?php
    /*
     * Come compare agli altri studenti (07/10). Un riquadro suo, con il suo
     * salvataggio, e non piu' dentro i dati anagrafici (Elena: troppe cose
     * in un riquadro solo). Il titolo e' quello di ogni riquadro, 1 rem,
     * piu' grande delle scelte a 0,95: con la `legend` di prima era il
     * contrario, 0,90 contro 0,95.
     *
     * Ogni scelta mostra come si vedrebbe il proprio nome, cosi' non serve
     * immaginarlo. Il `fieldset` resta per raggruppare le tre scelte, con la
     * `legend` per i lettori di schermo; a vista il titolo e' quello del
     * riquadro.
     */
    $scelta = ($user['name_display'] ?? '') === '' ? PersonName::PRESELEZIONATA : PersonName::display((string) $user['name_display']);
    $esempi = [
        PersonName::FULL => trim($user['first_name'] . ' ' . $user['last_name']),
        PersonName::FIRST => (string) $user['first_name'],
        PersonName::INITIALS => PersonName::initials((string) $user['first_name'], (string) $user['last_name']),
    ];
    ?>
    <section class="card">
        <h2>Come ti vedono gli altri studenti</h2>
        <form action="/profilo/come-ti-vedono" method="post" class="form">
            <?= Csrf::field() ?>
            <fieldset class="checkbox-group scelta-nome">
                <legend class="sr-only">Come ti vedono gli altri studenti</legend>
                <?php foreach (PersonName::SCELTE as $valore => $etichetta): ?>
                    <label class="checkbox-label">
                        <input type="radio" name="name_display" value="<?= $valore ?>" <?= $valore === $scelta ? 'checked' : '' ?>>
                        <span><?= htmlspecialchars($etichetta) ?> <span class="scelta-nome-esempio">— «<?= htmlspecialchars($esempi[$valore]) ?>»</span></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <p class="form-hint">
                Il tutor e l'Amministratore vedono sempre nome e cognome, e l'attestato li riporta per
                intero.
            </p>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Salva</button>
                <button type="reset" class="btn btn-secondary">Annulla</button>
            </div>
        </form>
    </section>
<?php endif; ?>

<?php if ($groups !== []): ?>
    <section class="card">
        <h2>I miei gruppi</h2>
        <ul class="assign-list">
            <?php foreach ($groups as $group): ?>
                <li>
                    <?php $logo = GroupLogo::url($group); ?>
                    <?php if ($logo !== null): ?>
                        <img src="<?= htmlspecialchars($logo) ?>" alt="" class="group-logo" loading="lazy">
                    <?php else: ?>
                        <span class="group-logo group-logo-placeholder"
                              style="--logo-hue: <?= GroupLogo::hue((int) $group['id']) ?>;" aria-hidden="true">
                            <?= htmlspecialchars(GroupLogo::initials((string) $group['name'])) ?>
                        </span>
                    <?php endif; ?>

                    <span class="assign-info">
                        <a href="/gruppi/<?= (int) $group['id'] ?>"><?= htmlspecialchars((string) $group['name']) ?></a>
                        <span class="cell-sub">
                            <?= $group['tutor_name'] !== null
                                ? 'tutor: ' . htmlspecialchars((string) $group['tutor_name'])
                                : 'nessun tutor' ?>
                            · dal <?= date('d/m/Y', strtotime((string) $group['joined_at'])) ?>
                        </span>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php /* Il video di benvenuto (18/12, Alessandro): un riquadro suo, fatto
         come «Password», dopo «I miei gruppi». Prima era un collegamento
         fuori dai riquadri, fra Password e Privacy. Solo per lo studente,
         l'unico che lo vede al primo accesso, e solo se un video c'e'
         davvero: una voce che porta a una pagina vuota e' peggio di una
         voce che manca. */ ?>
<?php if ($user['role'] === 'studente' && Welcome::configurato()): ?>
    <section class="card">
        <h2>Video di benvenuto</h2>
        <p class="riquadro-intro">Il video che hai visto al primo accesso alla piattaforma.</p>
        <p>
            <a href="<?= Welcome::PAGE ?>" class="btn btn-secondary">Rivedi il video di benvenuto</a>
        </p>
    </section>
<?php endif; ?>

<section class="card">
    <h2>Password</h2>
    <p class="riquadro-intro">
        Per cambiarla ti verrà chiesta quella attuale. Le altre sessioni aperte con la
        password precedente vengono chiuse.
    </p>
    <p>
        <a href="<?= Auth::PASSWORD_PAGE ?>" class="btn btn-secondary">Cambia password</a>
    </p>
</section>

<?php /* Privacy (18/11): solo per gli studenti, che sono i genitori a cui si
         rivolge l'informativa. La cancellazione e' un collegamento a una
         pagina che spiega e chiede conferma, non un pulsante che agisce.
         Dal 18/12 (Alessandro) tre blocchi uguali, ciascuno con il comando
         e sotto la sua frase: «Scarica i tuoi dati» (19/11, l'XLSX; senza
         l'estensione zip non c'e'), «Scarica il tuo percorso» (il PDF per
         corso, `RiepilogoPercorso`: senza corsi non c'e') e la
         cancellazione, con il cestino come «Rimuovi immagine» (18/12):
         tutti e due fanno perdere qualcosa. */ ?>
<?php if ($user['role'] === 'studente'): ?>
    <section class="card">
        <h2>Privacy</h2>
        <?php if (Privacy::inVigore() !== null): ?>
            <p class="riquadro-intro">Come trattiamo i tuoi dati lo spiega l’<a href="<?= htmlspecialchars(Privacy::link('profilo')) ?>">Informativa sulla privacy</a>.</p>
        <?php endif; ?>
        <?php if (Xlsx::disponibile()): ?>
            <div class="comando-con-frase">
                <a href="/profilo/i-tuoi-dati" class="btn btn-secondary btn-con-icona"><?= Icona::svg('download') ?>Scarica i tuoi dati</a>
                <p class="form-hint">Tutti i dati che Pistacchio conserva su di te, in un foglio di calcolo da aprire con Excel o con altre applicazioni.</p>
            </div>
        <?php endif; ?>
        <?php if (RiepilogoPercorso::disponibile($userId)): ?>
            <div class="comando-con-frase">
                <a href="/profilo/il-tuo-percorso" class="btn btn-secondary btn-con-icona"><?= Icona::svg('download') ?>Scarica il tuo percorso</a>
                <p class="form-hint">Il riepilogo di ogni corso: lezioni, incontri e risultati, un PDF per corso. È da leggere, non è un attestato.</p>
            </div>
        <?php endif; ?>
        <div class="comando-con-frase">
            <a href="/profilo/cancellazione" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Chiedi la cancellazione dei tuoi dati</a>
            <p class="form-hint">L’accesso si chiude subito e l’account viene cancellato entro un mese.</p>
        </div>
    </section>
<?php endif; ?>

<script src="<?= App\Core\Risorsa::url('/assets/js/quiz-open-count.js') ?>"></script>
