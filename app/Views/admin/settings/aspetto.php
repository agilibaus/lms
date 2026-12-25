<?php

declare(strict_types=1);

use App\Core\AuthLayout;
use App\Core\CampoContato;
use App\Core\Csrf;
use App\Core\FontLibrary;
use App\Core\Marchio;
use App\Core\Settings;
use App\Core\SfondoAccesso;
use App\Core\Theme;
use App\Core\Icona;

/**
 * @var string $layout
 * @var array<string, string> $choices
 * @var array<string, string> $values
 * @var array<string, string> $defaults
 * @var string $palette
 * @var array<string, array<string, string>> $tavolozze
 * @var string $primario
 * @var string $primarioInVigore
 * @var string $raggio
 * @var array<string, array<string, string>> $raggi
 * @var string $misuraTesto
 * @var array<string, array<string, string>> $misureTesto
 * @var string $coloreTesto
 * @var string $coloreTestoInVigore
 * @var string $misuraScena
 * @var array<string, array<string, string>> $misureScena
 * @var array<string, array<string, string|null>> $elementi
 * @var array<string, array<string, mixed>> $proprieta
 * @var array<string, array<string, string>> $ritocchi
 * @var string[] $catalogoFont
 * @var string $fontPubbliche
 * @var string $fontInterno
 * @var list<string> $fontScaricati
 * @var list<string> $fontNonRiconosciuti
 * @var array|null $lastUpdate
 */
?>
<div class="page-header">
    <a href="/admin/settings" class="back-link"><span class="back-link-testo">Impostazioni</span></a>
    <h1>Aspetto</h1>
    <p class="page-subtitle">
        Le impostazioni sono divise per dove fanno effetto: prima quelle
        che valgono su tutte le pagine, poi quelle che riguardano solo le cinque pagine
        pubbliche — accesso, registrazione, recupero password, nuova password e cambio
        password obbligato.
    </p>
</div>

<?php require __DIR__ . '/../_flash.php'; ?>

<?php
// «Logo, favicon e nome» (06/12) e «Sfondo» (07/12) stanno nel modulo con
// tutto il resto (07/12, Alessandro): un solo «Salva». Le rimozioni restano
// immediate, con la conferma: sono moduli a parte, qui fuori, che i pulsanti
// dentro il modulo grande richiamano con l'attributo `form`.
$haLogo = Marchio::haLogo();
$haFavicon = Marchio::haFavicon();
$nomeSalvato = Marchio::nomePersonalizzato();
$sfondoUrl = SfondoAccesso::immagineUrl();
$sfondoColore = SfondoAccesso::colore();
?>
<?php if ($haLogo): ?>
    <form id="marchio-logo-elimina" action="/admin/settings/aspetto/logo/elimina" method="post" hidden
          onsubmit="return confirm('Rimuovere il logo? Torna il fiore di Pistacchio.');">
        <?= Csrf::field() ?>
    </form>
<?php endif; ?>
<?php if ($haFavicon): ?>
    <form id="marchio-favicon-elimina" action="/admin/settings/aspetto/favicon/elimina" method="post" hidden
          onsubmit="return confirm('Rimuovere la favicon? Nella scheda del browser comparirà il logo, o il fiore di Pistacchio se non c’è un logo.');">
        <?= Csrf::field() ?>
    </form>
<?php endif; ?>
<?php if ($sfondoUrl !== null): ?>
    <form id="sfondo-immagine-elimina" action="/admin/settings/aspetto/sfondo/elimina" method="post" hidden
          onsubmit="return confirm('Rimuovere l’immagine di sfondo? Torna il colore.');">
        <?= Csrf::field() ?>
    </form>
<?php endif; ?>


<?php /* Al telefono (30/10, Alessandro, A) ogni sezione si apre e si chiude,
         e la pagina parte chiusa (aspetto.js); «Salva» resta in fondo allo
         schermo. Al computer tutto aperto, come prima, e i titoli non
         chiudono niente. */ ?>
<form action="/admin/settings/aspetto" method="post" enctype="multipart/form-data" class="form aspetto-modulo">
    <?= Csrf::field() ?>

    <div class="gruppo-impostazioni">
        <h2 class="gruppo-titolo">Tutta la piattaforma</h2>
        <p class="riquadro-intro">Valgono ovunque: pagine pubbliche, corsi, report, pannello.</p>

    <details class="card aspetto-sezione marchio" id="marchio" open>
        <summary class="aspetto-sommario"><h3>Logo, favicon e nome</h3></summary>
        <p class="form-hint" style="margin-top: 0;">Quelli dell’organizzazione che eroga i corsi. Dove si parla del programma resta «<?= htmlspecialchars(Marchio::NOME_PREDEFINITO) ?>».</p>

        <div class="marchio-blocco">
            <div class="marchio-anteprima">
                <img src="<?= htmlspecialchars(Marchio::logoUrl()) ?>" alt="Il logo attuale" width="52" height="52"
                     data-anteprima-di="marchio-logo">
            </div>
            <div class="marchio-corpo">
                <h4 id="marchio-logo-titolo">Logo</h4>
                <input type="file" id="marchio-logo" name="logo" accept="image/png,image/jpeg,image/webp"
                       aria-labelledby="marchio-logo-titolo" aria-describedby="marchio-logo-aiuto"
                       data-anteprima-max-byte="<?= Marchio::MAX_BYTES ?>">
                <p class="form-hint" data-anteprima-mostra="marchio-logo" hidden>Anteprima: premi «Salva» per salvarla.</p>
                <p class="form-hint" id="marchio-logo-aiuto">
                    Quadrato: PNG, JPG o WebP, fino a 1 MB. Compare in alto nella barra laterale, nelle pagine di
                    accesso e nell'attestato. Se lo rimuovi senza caricarne un altro, torna il fiore di Pistacchio.
                </p>
                <?php if ($haLogo): ?>
                    <div class="marchio-comandi">
                        <button type="submit" form="marchio-logo-elimina" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Rimuovi il logo</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="marchio-blocco">
            <div class="marchio-anteprima">
                <img src="<?= htmlspecialchars(Marchio::faviconUrl()) ?>" alt="La favicon attuale" width="32" height="32"
                     data-anteprima-di="marchio-favicon">
            </div>
            <div class="marchio-corpo">
                <h4 id="marchio-favicon-titolo">Favicon</h4>
                <input type="file" id="marchio-favicon" name="favicon" accept="image/png,image/jpeg,image/webp"
                       aria-labelledby="marchio-favicon-titolo" aria-describedby="marchio-favicon-aiuto"
                       data-anteprima-max-byte="<?= Marchio::MAX_BYTES ?>">
                <p class="form-hint" data-anteprima-mostra="marchio-favicon" hidden>Anteprima: premi «Salva» per salvarla.</p>
                <p class="form-hint" id="marchio-favicon-aiuto">
                    L’icona nella scheda del browser. Quadrata: PNG, JPG o WebP, fino a 1 MB; le misure più diffuse
                    sono 32 × 32 e 48 × 48 pixel, e 180 × 180 per l’icona sul telefono. Se manca, o la rimuovi senza
                    caricarne un’altra, si usa il logo; senza logo, il fiore di Pistacchio.
                </p>
                <?php if ($haFavicon): ?>
                    <div class="marchio-comandi">
                        <button type="submit" form="marchio-favicon-elimina" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Rimuovi la favicon</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="marchio-blocco">
            <div class="marchio-anteprima"></div>
            <div class="marchio-corpo">
                <h4 id="marchio-nome-titolo">Nome</h4>
                <?php /* Come in Messaggi email (0552): il predefinito scritto nel
                         campo, in grigio chiaro finche' e' quello. */ ?>
                <input type="text" name="nome" maxlength="<?= Marchio::MAX_NOME ?>"
                       value="<?= htmlspecialchars(Marchio::nome()) ?>"
                       data-predefinito="<?= htmlspecialchars(Marchio::NOME_PREDEFINITO) ?>"
                       class="<?= $nomeSalvato ? '' : 'campo-predefinito' ?>"
                       aria-labelledby="marchio-nome-titolo" aria-describedby="marchio-nome-aiuto">
                <p class="form-hint" id="marchio-nome-aiuto">
                    Accanto al logo, nelle pagine di accesso, nel titolo della scheda del browser e nell'attestato.
                    Svuotando il campo torna «<?= htmlspecialchars(Marchio::NOME_PREDEFINITO) ?>».
                </p>
            </div>
        </div>
    </details>

    <details class="card aspetto-sezione" open>
        <summary class="aspetto-sommario"><h3>Colori</h3></summary>
        <p class="form-hint" style="margin-top: 0;">
            Valgono su tutte le pagine, non solo su quelle pubbliche.
            Le otto tavolozze sono state verificate sui contrasti prima di essere offerte:
            qualunque si scelga, i testi restano leggibili.
        </p>

        <?php
        // Un colore scritto a mano copre la tavolozza (31/10, Alessandro): la
        // tavolozza scelta si salva, ma quasi non si vede. Lo si dice qui, e
        // si dice se il colore viene dal file `.env`, dove il campo non serve.
        foreach ([
            [Theme::KEY_PRIMARY, 'Colore principale', 'il colore di pulsanti, collegamenti e voci evidenziate'],
            [Theme::KEY_TEXT_COLOR, 'Colore del testo', 'il colore dei testi'],
        ] as [$chiave, $nomeCampo, $che]):
            $valore = Theme::coloreValido((string) Settings::get($chiave, ''));
            if ($valore === null) {
                continue;
            } ?>
            <p class="alert alert-warning" role="note">
                <?php if (Settings::source($chiave) === 'file'): ?>
                    La riga <code><?= $chiave ?></code> del file <code>.env</code>
                    (<code><?= htmlspecialchars($valore) ?></code>), decide <?= $che ?>, qualunque
                    tavolozza tu scelga. Per usare il colore della tavolozza, togli quella riga.
                <?php else: ?>
                    Il campo «<?= $nomeCampo ?>» più sotto (<code><?= htmlspecialchars($valore) ?></code>),
                    decide <?= $che ?>, qualunque tavolozza tu scelga. Per usare il colore della
                    tavolozza, <a href="#<?= $chiave ?>">svuota il campo</a> e salva.
                <?php endif; ?>
            </p>
        <?php endforeach; ?>
        <fieldset class="tavolozze">
            <legend class="sr-only">Tavolozza</legend>
            <?php foreach ($tavolozze as $chiave => $t): ?>
                <label class="tavolozza">
                    <?php /* Riquadro stretto (21/11, Alessandro): i campioni a
                             tutta larghezza, sotto il nome centrato, sotto
                             ancora la scelta, centrata. I quadratini sono
                             decorazione: il nome dice gia' di quale tavolozza
                             si tratta, e un lettore di schermo leggerebbe tre
                             volte la stessa cosa. */ ?>
                    <span class="tavolozza-campioni" aria-hidden="true">
                        <span style="background: <?= htmlspecialchars($t['primary']) ?>"></span>
                        <span style="background: <?= htmlspecialchars($t['soft']) ?>"></span>
                        <span style="background: <?= htmlspecialchars($t['auth_bg']) ?>"></span>
                    </span>
                    <span class="tavolozza-nome"><?= htmlspecialchars($t['nome']) ?></span>
                    <input type="radio" name="<?= Theme::KEY_PALETTE ?>"
                           value="<?= htmlspecialchars($chiave) ?>"
                           <?= $palette === $chiave ? 'checked' : '' ?>>
                </label>
            <?php endforeach; ?>
        </fieldset>

        <label for="<?= Theme::KEY_PRIMARY ?>">Colore principale (facoltativo)</label>
        <input type="text" id="<?= Theme::KEY_PRIMARY ?>" name="<?= Theme::KEY_PRIMARY ?>"
               value="<?= htmlspecialchars($primario) ?>"
               placeholder="<?= htmlspecialchars($primarioInVigore) ?>"
               inputmode="text" spellcheck="false"
               aria-describedby="primario_aiuto">
        <p class="form-hint" id="primario_aiuto">
            Sostituisce il colore principale di qualunque tavolozza, e da lui
            vengono anche le sue sfumature. Si scrive come <code>#rrggbb</code>, per esempio
            per avvicinarlo al colore di un marchio. Con il campo vuoto vale quello della
            tavolozza, che è <code><?= htmlspecialchars($primarioInVigore) ?></code>.
            Un colore troppo chiaro viene rifiutato al salvataggio, con
            l’indicazione di quanto manca: sotto 4,5:1 di contrasto la scritta bianca sui
            pulsanti non si leggerebbe più.
        </p>

        <label for="<?= Theme::KEY_TEXT_COLOR ?>">Colore del testo (facoltativo)</label>
        <input type="text" id="<?= Theme::KEY_TEXT_COLOR ?>" name="<?= Theme::KEY_TEXT_COLOR ?>"
               value="<?= htmlspecialchars($coloreTesto) ?>"
               placeholder="<?= htmlspecialchars($coloreTestoInVigore) ?>"
               inputmode="text" spellcheck="false"
               aria-describedby="testo_aiuto">
        <p class="form-hint" id="testo_aiuto">
            Sostituisce il colore del testo di qualunque tavolozza: per
            esempio un grigio molto scuro al posto del quasi-nero predefinito, che è
            <code><?= htmlspecialchars($coloreTestoInVigore) ?></code>.
            Il grigio dei testi secondari non si imposta: viene ricavato da
            questo, schiarito fin dove resta leggibile. Due campi che devono stare in
            rapporto fra loro sono due modi di sbagliare invece di uno.
            Il controllo è fatto su tutti i fondi su cui il testo finisce, <em>comprese le
            tinte tenui di tutte e otto le tavolozze</em>: così il colore resta valido
            anche cambiando tavolozza.
        </p>
    </details>

    <details class="card aspetto-sezione" open>
        <summary class="aspetto-sommario"><h3>Caratteri</h3></summary>
        <?php /* Il riquadro rifatto il 21/11 (Alessandro, variante A del
                 mockup): i due campi affiancati, ciascuno con la sua
                 anteprima; sotto, i caratteri gia' sul server. */ ?>
        <p class="form-hint caratteri-intro">
            Dal catalogo di Google Fonts. Quando si sceglie un carattere, è Pistacchio a scaricarlo una
            volta sola e poi a servirlo. Con il campo vuoto l'applicazione usa il carattere di sistema e le
            pagine pubbliche Albert Sans.
        </p>

        <?php /* Una tendina da 1941 voci sarebbe inservibile; un `datalist`
                 lascia scrivere le prime lettere e propone le corrispondenze,
                 e senza JavaScript resta un campo di testo che funziona lo
                 stesso. */ ?>
        <datalist id="catalogo-caratteri">
            <?php foreach ($catalogoFont as $famiglia): ?>
                <option value="<?= htmlspecialchars($famiglia) ?>"></option>
            <?php endforeach; ?>
        </datalist>

        <?php
        // La pila CSS di un carattere, come `Theme::bloccoFont()` scrive il
        // nome nel `@font-face`: solo lettere, cifre e spazi.
        $pila = static function (string $famiglia): string {
            return '"' . preg_replace('/[^A-Za-z0-9 ]/', '', $famiglia) . '", ' . FontLibrary::generico($famiglia);
        };
        $campiCarattere = [
            'font_interno' => [
                'etichetta' => 'Carattere dell’applicazione',
                'valore' => $fontInterno,
                'predefinito' => 'carattere di sistema',
                'pilaPredefinita' => '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif',
                'comando' => 'Torna al carattere di sistema',
                'aiuto' => 'Corsi, lezioni, report.',
            ],
            'font_pubbliche' => [
                'etichetta' => 'Carattere delle pagine pubbliche',
                'valore' => $fontPubbliche,
                'predefinito' => 'Albert Sans',
                'pilaPredefinita' => '"Albert Sans", sans-serif',
                'comando' => 'Torna ad Albert Sans',
                'aiuto' => 'Accesso, registrazione, password.',
            ],
        ];
        ?>
        <div class="caratteri-campi" data-caratteri-scaricati="<?= htmlspecialchars((string) json_encode($fontScaricati, JSON_UNESCAPED_UNICODE)) ?>">
            <?php foreach ($campiCarattere as $id => $c): ?>
                <?php $scelto = $c['valore'] !== '' && in_array($c['valore'], $fontScaricati, true); ?>
                <div class="caratteri-campo riquadro">
                    <label for="<?= $id ?>"><?= $c['etichetta'] ?></label>
                    <input type="text" id="<?= $id ?>" name="<?= $id ?>" list="catalogo-caratteri"
                           value="<?= htmlspecialchars($c['valore']) ?>"
                           placeholder="<?= htmlspecialchars($c['predefinito']) ?>" spellcheck="false"
                           aria-describedby="<?= $id ?>_aiuto" data-carattere>
                    <button type="button" class="link-btn comando-con-icona carattere-partenza" data-carattere-partenza="<?= $id ?>" hidden><?= Icona::svg('x-circle') ?><?= $c['comando'] ?></button>
                    <p class="form-hint" id="<?= $id ?>_aiuto"><?= $c['aiuto'] ?></p>
                    <?php /* L'anteprima: il carattere salvato, e con lo script
                             quello che si sta scegliendo (`caratteri-scelta.js`). */ ?>
                    <div class="carattere-anteprima" data-anteprima="<?= $id ?>"
                         data-predefinito="<?= htmlspecialchars($c['predefinito']) ?>"
                         data-pila-predefinita="<?= htmlspecialchars($c['pilaPredefinita']) ?>">
                        <small>Anteprima · <span data-anteprima-nome><?= htmlspecialchars($c['valore'] !== '' ? $c['valore'] : $c['predefinito']) ?></span></small>
                        <span class="carattere-anteprima-testo" data-anteprima-testo
                              style="font-family: <?= htmlspecialchars($scelto ? $pila($c['valore']) : $c['pilaPredefinita']) ?>">Il corso comincia lunedì alle 18:30</span>
                        <span class="carattere-anteprima-avviso" data-anteprima-avviso hidden></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php /* Che cosa c'e' davvero sul server (20/11): ogni carattere
                 scritto nel suo carattere; un file che non corrisponde a
                 nessuna famiglia si segnala, perche' Pistacchio lo ignora. */ ?>
        <div class="caratteri-server">
            <p class="caratteri-server-titolo">Sul server, pronti all’uso</p>
            <?php if ($fontScaricati === [] && $fontNonRiconosciuti === []): ?>
                <p class="form-hint">Ancora nessuno: il primo arriva quando scegli un carattere e salvi.</p>
            <?php else: ?>
                <p class="form-hint">Si scelgono nei due campi qui sopra e nel menu Formato › Caratteri dell’editor.</p>
                <ul class="caratteri-elenco">
                    <?php foreach ($fontScaricati as $f): ?>
                        <li class="caratteri-voce" style="font-family: <?= htmlspecialchars($pila($f)) ?>"><?= htmlspecialchars($f) ?></li>
                    <?php endforeach; ?>
                    <?php foreach ($fontNonRiconosciuti as $n): ?>
                        <li class="caratteri-voce caratteri-voce-sconosciuta"><code><?= htmlspecialchars($n) ?></code> <em>non riconosciuto</em></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p class="form-hint">
                Se il server non può uscire su internet per raggiungere Google, il carattere va messo a mano
                nella directory <code>storage/fonts/</code>, in formato
                <code>.woff2</code> e con il nome della famiglia in minuscolo, con i trattini al posto degli spazi:
                Playfair Display diventa <code>playfair-display.woff2</code>.
            </p>
        </div>
    </details>

    <details class="card aspetto-sezione" open>
        <summary class="aspetto-sommario"><h3>Forma e misura</h3></summary>
        <p class="form-hint" style="margin-top: 0;">
            Anche queste valgono su tutte le pagine.
        </p>

        <label for="<?= Theme::KEY_RADIUS ?>">Arrotondamento degli angoli</label>
        <select id="<?= Theme::KEY_RADIUS ?>" name="<?= Theme::KEY_RADIUS ?>"
                aria-describedby="raggio_aiuto">
            <?php foreach ($raggi as $chiave => $r): ?>
                <option value="<?= htmlspecialchars($chiave) ?>"
                        <?= $raggio === $chiave ? 'selected' : '' ?>>
                    <?= htmlspecialchars($r['nome']) ?>
                    (<?= htmlspecialchars($r['sm']) ?> / <?= htmlspecialchars($r['md']) ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <p class="form-hint" id="raggio_aiuto">
            Due valori per ogni livello: il primo veste campi e pulsanti, il secondo i
            riquadri.
        </p>

        <label for="<?= Theme::KEY_TEXT_SIZE ?>">Dimensione del testo</label>
        <select id="<?= Theme::KEY_TEXT_SIZE ?>" name="<?= Theme::KEY_TEXT_SIZE ?>"
                aria-describedby="misura_aiuto">
            <?php foreach ($misureTesto as $chiave => $m): ?>
                <option value="<?= htmlspecialchars($chiave) ?>"
                        <?= $misuraTesto === $chiave ? 'selected' : '' ?>>
                    <?= htmlspecialchars($m['nome']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="form-hint" id="misura_aiuto">
            Scala tutta l'interfaccia, non solo le lettere: nel foglio di
            stile quasi ogni misura è relativa a questa, quindi crescono insieme testo,
            riempimenti e spazi, e le proporzioni restano quelle. Non si scende sotto i
            15&nbsp;px. Chi ha bisogno di testo più grande può comunque ingrandire dal proprio
            browser, e continuerà a funzionare qualunque misura scegliate qui.
        </p>
    </details>

    </div>

    <div class="gruppo-impostazioni">
        <h2 class="gruppo-titolo">Solo le pagine pubbliche</h2>
        <p class="riquadro-intro">
            Accesso, registrazione, recupero password, nuova password e cambio password
            obbligato.
        </p>

    <details class="card aspetto-sezione" open>
        <summary class="aspetto-sommario"><h3>Struttura</h3></summary>

        <?php foreach ($choices as $valore => $etichetta): ?>
            <label class="checkbox-label">
                <input type="radio" name="AUTH_LAYOUT" value="<?= htmlspecialchars($valore) ?>"
                       <?= $layout === $valore ? 'checked' : '' ?>>
                <span><?= htmlspecialchars($etichetta) ?></span>
            </label>
        <?php endforeach; ?>
    </details>

    <details class="card aspetto-sezione marchio" id="sfondo" open>
        <summary class="aspetto-sommario"><h3>Sfondo</h3></summary>
        <p class="form-hint" style="margin-top: 0;">Dietro il modulo di accesso; nell’aspetto affiancato, la parte di sinistra. Senza immagine né colore resta quello della tavolozza scelta, con i tre cerchi.</p>

        <div class="marchio-blocco">
            <div class="marchio-anteprima sfondo-anteprima">
                <?php if ($sfondoUrl !== null): ?>
                    <img src="<?= htmlspecialchars($sfondoUrl) ?>" alt="L’immagine di sfondo attuale" width="96" height="60"
                         data-anteprima-di="sfondo-immagine">
                <?php else: ?>
                    <img alt="" width="96" height="60" data-anteprima-di="sfondo-immagine" hidden>
                    <span class="sfondo-tinta" style="background: <?= htmlspecialchars(SfondoAccesso::coloreInVigore()) ?>"
                          data-anteprima-nascondi="sfondo-immagine"></span>
                <?php endif; ?>
            </div>
            <div class="marchio-corpo">
                <h4 id="sfondo-immagine-titolo">Immagine</h4>
                <input type="file" id="sfondo-immagine" name="sfondo" accept="image/png,image/jpeg,image/webp"
                       aria-labelledby="sfondo-immagine-titolo" aria-describedby="sfondo-immagine-aiuto"
                       data-anteprima-max-byte="<?= SfondoAccesso::MAX_BYTES ?>">
                <p class="form-hint" data-anteprima-mostra="sfondo-immagine" hidden>Anteprima: premi «Salva» per salvarla.</p>
                <p class="form-hint" id="sfondo-immagine-aiuto">
                    PNG, JPG o WebP, fino a 2 MB; almeno <?= SfondoAccesso::MIN_LARGHEZZA ?> pixel di larghezza. Copre tutto lo
                    sfondo e prende il posto del colore. Se la rimuovi, torna il colore.
                </p>
                <?php if ($sfondoUrl !== null): ?>
                    <div class="marchio-comandi">
                        <button type="submit" form="sfondo-immagine-elimina" class="link-btn link-btn-danger comando-con-icona"><?= Icona::svg('trash3') ?>Rimuovi l’immagine</button>
                    </div>
                    <?php /* Il velo serve solo sopra un'immagine: compare con lei (08/12). */ ?>
                    <input type="hidden" name="<?= SfondoAccesso::KEY_VELO ?>" value="0">
                    <label class="checkbox-label ruoli-interruttore">
                        <input type="checkbox" name="<?= SfondoAccesso::KEY_VELO ?>" value="1" id="sfondo-velo"
                               aria-describedby="sfondo-velo-cosa" <?= SfondoAccesso::velo() ? 'checked' : '' ?>>
                        <span>
                            <span class="ruoli-interruttore-nome">Velo dietro i testi</span>
                            <span class="ruoli-interruttore-cosa" id="sfondo-velo-cosa">Acceso, mostra uno sfondo bianco semitrasparente sotto il marchio, il titolo e il testo della presentazione e la riga in fondo, perché si leggano su qualunque immagine.</span>
                        </span>
                    </label>
                <?php endif; ?>
            </div>
        </div>

        <div class="marchio-blocco">
            <div class="marchio-anteprima sfondo-anteprima">
                <span class="sfondo-tinta" style="background: <?= htmlspecialchars(SfondoAccesso::coloreInVigore()) ?>"></span>
            </div>
            <div class="marchio-corpo">
                <h4 id="sfondo-colore-titolo">Colore</h4>
                <?php /* Il campo di testo e' quello che si salva; il quadratino
                         accanto sceglie a vista e lo copia nel campo
                         (sfondo-colore.js). */ ?>
                <div class="sfondo-colore-campi">
                    <input type="color" class="sfondo-colore-scelta" value="<?= htmlspecialchars(SfondoAccesso::coloreInVigore()) ?>"
                           data-tavolozza="<?= htmlspecialchars(SfondoAccesso::coloreTavolozza()) ?>"
                           aria-label="Scegli il colore a vista">
                    <input type="text" name="<?= SfondoAccesso::KEY_COLORE ?>" class="sfondo-colore-codice" maxlength="7" spellcheck="false"
                           value="<?= htmlspecialchars(strtoupper($sfondoColore ?? '')) ?>"
                           placeholder="<?= htmlspecialchars(strtoupper(SfondoAccesso::coloreTavolozza())) ?>"
                           aria-labelledby="sfondo-colore-titolo" aria-describedby="sfondo-colore-aiuto">
                    <button type="button" class="link-btn comando-con-icona sfondo-colore-svuota"><?= Icona::svg('x-circle') ?>Svuota campo</button>
                </div>
                <p class="form-hint" id="sfondo-colore-aiuto">
                    Si vede quando non c’è un’immagine, al posto del colore della tavolozza; i tre cerchi restano.
                    Svuotando il campo torna quello della tavolozza.
                </p>
            </div>
        </div>
    </details>

    <details class="card aspetto-sezione" open>
        <summary class="aspetto-sommario"><h3>Testi della presentazione</h3></summary>
        <p class="form-hint" style="margin-top: 0;">
            Si vedono solo con l'aspetto affiancato, nella sezione di sinistra.
            Un campo lasciato vuoto usa il testo predefinito, quello che si legge in grigio.
        </p>

        <label for="<?= Theme::KEY_SCENE_SIZE ?>">Misura del titolo e del testo</label>
        <select id="<?= Theme::KEY_SCENE_SIZE ?>" name="<?= Theme::KEY_SCENE_SIZE ?>"
                aria-describedby="scena_aiuto">
            <?php foreach ($misureScena as $chiave => $m): ?>
                <option value="<?= htmlspecialchars($chiave) ?>"
                        <?= $misuraScena === $chiave ? 'selected' : '' ?>>
                    <?= htmlspecialchars($m['nome']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="form-hint" id="scena_aiuto">
            Riguarda solo queste due righe, non il resto della piattaforma.
            Titolo e testo crescono insieme, per non rompere il rapporto fra i due.
            Su schermo stretto si riducono in proporzione alla misura scelta.
        </p>

        <?= CampoContato::html('AUTH_SPLIT_TITLE', 'Titolo', 'AUTH_SPLIT_TITLE', AuthLayout::MAX_TITOLO,
            (string) $values['AUTH_SPLIT_TITLE'], 2, false, (string) $defaults['AUTH_SPLIT_TITLE']) ?>
        <p class="form-hint">
            Gli a capo scritti qui valgono anche nella pagina: decidono dove si spezza il
            titolo, invece di lasciarlo alla larghezza della finestra.
        </p>

        <?= CampoContato::html('AUTH_SPLIT_TEXT', 'Testo sotto il titolo', 'AUTH_SPLIT_TEXT', AuthLayout::MAX_TESTO,
            (string) $values['AUTH_SPLIT_TEXT'], 3, false, (string) $defaults['AUTH_SPLIT_TEXT']) ?>
        <script src="<?= App\Core\Risorsa::url('/assets/js/quiz-open-count.js') ?>"></script>
    </details>

    <?php /* Il <meta name="description"> delle pagine di accesso (12/12):
             senza predefinito, perche' parla dell'organizzazione. */ ?>
    <details class="card aspetto-sezione" open>
        <summary class="aspetto-sommario"><h3>Motori di ricerca</h3></summary>
        <p class="form-hint" style="margin-top: 0;">
            La frase che Google e gli altri motori di ricerca possono mostrare sotto il nome del sito nei risultati.
            Vale per le pagine pubbliche. Lasciando il campo vuoto, le pagine non mostrano alcuna descrizione.
        </p>

        <?= CampoContato::html(AuthLayout::KEY_DESCRIZIONE, 'Descrizione', AuthLayout::KEY_DESCRIZIONE, AuthLayout::MAX_DESCRIZIONE,
            (string) $values[AuthLayout::KEY_DESCRIZIONE], 4) ?>
        <?php /* Il contatore si collega ai campi che esistono quando lo script
                 gira: quello di «Testi della presentazione» parte prima di
                 questo riquadro, quindi ognuno porta il suo (lo script collega
                 ogni campo una volta sola). */ ?>
        <script src="<?= App\Core\Risorsa::url('/assets/js/quiz-open-count.js') ?>"></script>
    </details>

    <details class="card aspetto-sezione" open>
        <summary class="aspetto-sommario"><h3>Ritocchi ai singoli elementi</h3></summary>
        <p class="form-hint" style="margin-top: 0;">
            Per chi vuole scendere nel dettaglio: ogni elemento delle pagine pubbliche con
            le stesse sette possibilità. Tutto quello che si lascia su «Come adesso» non
            viene toccato, e un elemento mai aperto resta esattamente com'è.
            I colori passano dal controllo del contrasto, come altrove.
        </p>

        <?php foreach ($elementi as $chiave => $el): ?>
            <?php
            $suoi = $ritocchi[$chiave] ?? [];
            // Aperto se c'è già qualcosa dentro: chi torna sulla pagina deve
            // vedere subito dove ha messo le mani, senza aprire sei cassetti.
            $aperto = $suoi !== [];
            ?>
            <details class="ritocco" <?= $aperto ? 'open' : '' ?>>
                <summary>
                    <span class="ritocco-nome"><?= htmlspecialchars($el['nome']) ?></span>
                    <?php if ($aperto): ?>
                        <span class="badge badge-muted">Modificato</span>
                    <?php endif; ?>
                    <?php if ($el['solo'] !== null): ?>
                        <span class="badge">Solo affiancato</span>
                    <?php endif; ?>
                </summary>

                <p class="form-hint"><?= htmlspecialchars($el['descrizione']) ?></p>

                <div class="ritocco-campi">
                    <?php foreach ($proprieta as $nomeProp => $prop): ?>
                        <?php $id = 'el_' . $chiave . '_' . $nomeProp; ?>
                        <div class="ritocco-campo">
                            <label for="<?= $id ?>"><?= htmlspecialchars($prop['nome']) ?></label>
                            <?php if ($nomeProp === 'colore'): ?>
                                <input type="text" id="<?= $id ?>"
                                       name="elemento[<?= htmlspecialchars($chiave) ?>][colore]"
                                       value="<?= htmlspecialchars($suoi['colore'] ?? '') ?>"
                                       placeholder="come adesso" spellcheck="false">
                            <?php else: ?>
                                <select id="<?= $id ?>"
                                        name="elemento[<?= htmlspecialchars($chiave) ?>][<?= htmlspecialchars($nomeProp) ?>]">
                                    <?php foreach ($prop['valori'] as $valore => $etichetta): ?>
                                        <option value="<?= htmlspecialchars((string) $valore) ?>"
                                                <?= ($suoi[$nomeProp] ?? '') === (string) $valore ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($etichetta) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endforeach; ?>
    </details>

    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Salva</button>
        <a href="/admin/settings" class="btn btn-secondary">Annulla</a>
        <a href="/login" class="btn btn-secondary btn-con-icona" target="_blank" rel="noopener"><?= Icona::svg('box-arrow-up-right') ?>Vedi la pagina di accesso</a>
    </div>
    <?php /* Il costo del «Salva» unico (07/12, Alessandro). */ ?>
    <p class="form-hint aspetto-nota-salva">
        «Salva» salva tutta la pagina. Se qualcosa non va non si salva niente: compare il motivo, e le
        modifiche vanno rifatte.
    </p>
</form>
<script src="<?= App\Core\Risorsa::url('/assets/js/sfondo-colore.js') ?>"></script>
<script src="<?= App\Core\Risorsa::url('/assets/js/aspetto.js') ?>"></script>
<script src="<?= App\Core\Risorsa::url('/assets/js/caratteri-scelta.js') ?>"></script>
<script src="<?= App\Core\Risorsa::url('/assets/js/email-predefinito.js') ?>"></script>

<?php if ($lastUpdate !== null): ?>
    <p class="form-hint">
        Ultima modifica:
        <?= htmlspecialchars(date('d/m/Y H:i', (int) strtotime((string) $lastUpdate['updated_at'])))
            . ($lastUpdate['full_name'] !== null
                ? ' — ' . htmlspecialchars((string) $lastUpdate['full_name'])
                : '') ?>
    </p>
<?php endif; ?>
