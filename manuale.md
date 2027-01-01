<p align="center"><img src="https://github.com/agilibaus/lms/blob/main/pistacchio_icon.png" title="Logo Pistacchio LMS" width="200" height="200"></p>

# Pistacchio LMS — Manuale

Il manuale completo dell'applicazione: come funziona ogni parte, le scelte fatte e perché.
Per una presentazione breve e l'installazione basta il [README](README.md). Questo testo era il
README fino alla versione 1.0.306, ed è in pari con la patch 0689 (versione 1.0.690, che è questo
aggiornamento).

Learning Management System leggero e moderno in PHP puro + MySQL.

## Stack
- PHP 8.1+ (nessun framework), PDO con prepared statements
- MySQL/MariaDB
- Composer per l'autoload PSR-4 + Dompdf (generazione degli attestati PDF)
- Frontend: CSS moderno (flexbox/grid, variabili CSS), nessuna dipendenza JS pesante
- Design: asciutto, moderno, mobile-first (sidebar a drawer sotto i 768px, via checkbox CSS senza JS)

## Funzionalità

- **Corsi** strutturati in Moduli → Lezioni, con video (Bunny/Cloudflare Stream o self-hosted) e materiali scaricabili
- **Editor di testo ricco** (TinyMCE incluso nel progetto) per il contenuto della lezione: formattazione, elenchi, tabelle, immagini caricate e video incorporati da YouTube/Vimeo
- **Questionari** con quattro tipi di domanda — scelta singola, vero/falso, risposta multipla e
  risposta aperta — riordinabili, con verifica automatica del punteggio
- **Attestati** di completamento generati in PDF, con i dati e la firma dell'ente e un codice di
  verifica pubblico; ogni corso sceglie se rilasciarli
- **Ogni corso sceglie quando è completato**: con le lezioni, o anche con tutti i questionari, e se
  contano gli incontri dal vivo
- **Report/dashboard** su progressi utente/corso, risultati dei questionari, presenze alle sessioni live e
  tempi di fruizione dei video, tutti scaricabili in CSV e XLSX
- **Rilascio progressivo**: ogni modulo puo' avere una data di apertura, con avviso via email
  agli iscritti il giorno in cui si apre; ogni gruppo può avere le sue date
- **Percorso**: il questionario di un modulo è il suo test d'uscita e si apre a lezioni fatte;
  la **verifica finale**, un modulo dichiarato tale, si apre a moduli completati
- **Cinque ruoli**, ciascuno con un **nucleo fisso** scritto nel codice e, per tre di loro,
  **cinque interruttori** che l'admin accende e spegne da Impostazioni › Ruoli
  (`App\Auth\Ruoli`, vedi **Ruoli**):
  
  | Ruolo | Ambito |
  |---|---|
  | `admin` | Tutto: corsi e contenuti, gruppi e loro corsi, utenti e iscrizioni, impostazioni; risponde come esperto. **Uno solo** |
  | `supervisore` | Costruisce i corsi **in bozza**: dati del corso, moduli, lezioni, questionari, verifica finale; non pubblica, e passa la bozza all'Amministratore. Per tutti i corsi: legge i contenuti dei pubblicati senza modificarli, report, gruppi (senza eliminarli), Bacheca e **gli studenti** (crea, importa, modifica, elimina) |
  | `tutor` | Legge i corsi e lavora sulla sua classe: cura i suoi gruppi, i loro incontri, la Bacheca e i report dei suoi studenti |
  | `assistente` | Affianca uno o piu' tutor (tabella `assistant_tutors`), in sola lettura: report, tentativi e incontri dei loro studenti, secondo gli interruttori |
  | `studente` | Si registra da solo, si iscrive ai corsi aperti o paga quelli a pagamento, svolge i questionari, scarica i propri attestati e i propri dati. **Solo lo studente** si iscrive ai corsi, entra nei gruppi, invia questionari e segna le lezioni come fatte |
- **Profilo personale**: ogni utente compila i propri dati e carica un'immagine, che compare tonda accanto al suo nome
- **Gruppi**: classi/coorti di studenti, con corsi assegnabili all'intero gruppo oltre che al singolo
  utente; un **codice identificativo** facoltativo distingue le edizioni dello stesso corso, e
  l'**avviso al gruppo** compare in cima a «I miei corsi»
- **Sessioni live** integrate con **Google Meet**, tramite Google Calendar API (`conferenceData`) — richiede un account di servizio Google con accesso al Calendar
- **Esercizi interattivi H5P** creati con Lumi: come questionario del modulo, con il punteggio, o
  dentro le lezioni, dove li mette chi scrive
- **Bacheca** di ogni corso: risorse condivise per categorie, pubblicate da admin e tutor e
  proposte dagli studenti
- **Tre parole** alla fine di ogni modulo, da rileggere negli incontri su Meet: il tutor le legge
  per gruppo, in una nuvola di parole
- **Coda delle email**: le email a più persone e quelle periodiche passano da una coda che le
  ritenta per 24 ore; quelle non partite si vedono e si rimandano dal pannello
- **Report** «Studenti fermi», «Griglia del corso» e «Questionari del corso», oltre ai tagli per
  corso, gruppo, studente, incontro e video; nei report di un corso si sceglie un gruppo o
  un'edizione
- **Corsi a pagamento** con Stripe (06/11): lo studente paga con il link di pagamento del corso e
  Pistacchio lo iscrive quando arriva l'avviso firmato di Stripe; i pagamenti ricevuti si vedono
  in Impostazioni › Pagamenti (vedi **Corsi a pagamento (Stripe)**)
- **Privacy** (18–19/11): l'informativa scritta dal pannello, con le sue versioni e l'avviso
  quando cambia; dal profilo lo studente scarica i suoi dati in un file Excel e il riepilogo dei
  suoi corsi in PDF, e può chiedere la cancellazione dei dati (vedi **Privacy**)
- **Comandi pianificati**: una pagina dice se girano, e un avviso compare quando uno è fermo
- **Una scala dei testi sola**, di sette misure, per tutte le pagine (vedi **La gerarchia dei
  riquadri**), un'interlinea sola e una scala degli spazi
- **Sorveglianza esterna** facoltativa con Healthchecks.io: comandi pianificati, posta, sito
  (`/salute`) e spazio del piano di hosting
- **L'organizzazione** sceglie logo, favicon e nome in Aspetto, e lo sfondo della pagina di
  accesso; in fondo a ogni pagina «Powered by Pistacchio LMS © anno»
- **Incontri** con gli inviti che partono da soli, e il link Meet solo dentro Pistacchio; un
  incontro si può ripetere, e una serie si sposta o si elimina insieme
- **Accesso**: lo studente da un dispositivo alla volta; sessioni di due ore e mezza senza
  richieste
- **Utenti** con tre stati, telefono e città, importazione che aggiunge i dati mancanti
- **Donazioni** con «Dona» e un link di Stripe, solo per gli studenti
- **Prevenzione degli errori**: l'avviso prima di uscire con modifiche non salvate, l'anteprima
  dell'immagine scelta, nessun doppio invio dello stesso modulo, le date sbagliate fermate

## Stato del progetto

In sviluppo iniziale.
- ✅ Schema database (`database/schema.sql`)
- ✅ Scaffold applicativo: router, autenticazione/sessioni, connessione PDO, layout responsive, lista/dettaglio corsi
- ✅ Moduli/lezioni con upload materiali ed embed video (Bunny/Cloudflare Stream o self-hosted)
- ✅ Questionari con quattro tipi di domanda, domande riordinabili, tentativi illimitati
- ✅ Sblocco progressivo dei moduli: per questionario obbligatorio e per data di apertura
- ✅ Attestati PDF con emissione automatica, revoca e verifica pubblica per codice
- ✅ Report per corso, studente, gruppo, incontro dal vivo e fruizione dei video, scaricabili
  in CSV e XLSX, con indice a riquadri, ricerca e paginazione
- ✅ Video di benvenuto al primo accesso dello studente, una volta sola e rivedibile dal profilo
- ✅ Importazione di utenti da file CSV, con anteprima e inviti mandati a scaglioni
- ✅ Tabelle ordinabili dal nome della colonna, dal server e senza JavaScript
- ✅ Agenda con vista a elenco e a mese, e calendario .ics da sottoscrivere
- ✅ Pannello di amministrazione: utenti, gruppi, corsi/iscrizioni e ruoli
- ✅ Protezione CSRF su tutte le richieste POST
- ✅ Sessioni live su Google Meet, con presenze e fallback a link manuale
- ✅ Procedura di installazione guidata dal browser
- ✅ Registrazione autonoma con verifica email, recupero password, catalogo e auto-iscrizione
- ✅ Editor ricco nella lezione, immagini caricate e materiali ordinabili
- ✅ Profilo personale con immagine
- ✅ Cambio password dal profilo e password temporanea dal pannello
- ✅ Video protetti: indirizzi Bunny Stream firmati e a scadenza
- ✅ Ripresa del video da dove si era rimasti e tracciatura dei tempi di fruizione
- ✅ Email di avviso quando si apre un modulo a rilascio programmato (comando da cron)
- ✅ Tutte le pagine responsive, verificate automaticamente a tre larghezze
- ✅ Controlli automatici di accessibilità e dei permessi per ruolo
- ✅ Bacheca delle risorse di ogni corso, con le proposte degli studenti
- ✅ Il ramo del corso nella barra laterale (Bacheca, L'esperto risponde, Il mio gruppo, Tre parole)
- ✅ Report «Studenti fermi» e «Griglia del corso»
- ✅ Tre parole alla fine di ogni modulo
- ✅ Esercizi H5P (Lumi) come questionario e nelle lezioni
- ✅ Questionari conclusi al 100%: si vedono spenti e non si rifanno
- ✅ Icone accanto ai comandi, secondo un vocabolario e dei principi scritti
- ✅ Versione in un file (`VERSION`) e pagina «Informazioni su Pistacchio LMS»
- ✅ Bacheca ed «L'esperto risponde» per modulo: la risorsa è di tutti, la persona è della classe
- ✅ Incontri: chi è atteso lo dice una regola sola; date dei moduli per gruppo
- ✅ Dopo il pagamento su Stripe si torna a Pistacchio, con la pagina «Pagamento ricevuto» (0333, 0335)
- ✅ Date uguali in tutta la piattaforma, «16/09/2026 18:00»; nei file scaricati date per Excel (0346, 0347)
- ✅ Dopo l'accesso si torna alla pagina chiesta, per esempio dal collegamento di un'email (0353)
- ✅ Supervisore «subito sotto l'admin»: report, gruppi e Bacheca di tutti i corsi (0354–0356), e i corsi pubblicati in sola lettura (0358)
- ✅ Tutor e assistente: il corso è dell'admin, il tutor lavora sulla sua classe
- ✅ Ruoli: un nucleo fisso e cinque interruttori che fanno quello che dicono
- ✅ Il questionario come test d'uscita del modulo, e la verifica finale del corso
- ✅ Revisione del codice prima della produzione (29/10): otto correzioni
- ✅ Corsi a pagamento con Stripe: link di pagamento, avvisi firmati, pagamenti ricevuti (0323, 0330)
- ✅ Le bozze non hanno iscritti: gli studenti dei gruppi si iscrivono alla pubblicazione (0327),
  e gli incontri di un corso in bozza non sono ancora loro (0328, 0329)
- ✅ «Amministratore» in tutti i testi che si leggono (0325)
- ✅ Le schede di «Esplora corsi» con il blocco finale in fondo, alla stessa altezza (0331)
- ✅ Solo lo studente invia questionari e segna lezioni; lo staff non è mai iscritto né membro di un gruppo (0360, 0362)
- ✅ La bozza è presso il supervisore o l'Amministratore, con un passaggio solo (0366)
- ✅ Il supervisore gestisce gli studenti (0367)
- ✅ La tabella delle rotte: per ogni rotta, che cosa risponde a ogni ruolo (0368); via il codice morto (0369, 0370)
- ✅ Questionari con dei tentativi: le domande si correggono, i voti si ricalcolano (0371); l'avanzamento si ricalcola quando il corso cambia (0372)
- ✅ Report: lo studente nel contesto di un corso o di un gruppo (0373), chi ha scaricato i materiali (0374)
- ✅ La pagina dei comandi pianificati, con un avviso se uno è fermo (0375, 0377, 0378)
- ✅ La chiave di Google salvata con il solo nome del file (0376)
- ✅ Ogni «indietro» torna alla pagina di partenza, anche dopo un salvataggio (0379, 0380)
- ✅ Privacy: informativa, avviso di aggiornamento, cancellazione dei dati (0381, 0382) e «Scarica i tuoi dati» (0390)
- ✅ Una scala dei testi di sette misure in tutto Pistacchio, e il piede della barra laterale (0383–0389)
- ✅ Nessun collegamento a pagine che chi lo vede non può aprire, e il controllo che lo verifica (0392)
- ✅ Utenti con gruppi, selezione e filtro (0395, 0407); materiali già in «Nuova lezione» (0396); formattazione libera nell'editor (0397)
- ✅ I caratteri con l'anteprima (0410) e otto tavolozze (0411)
- ✅ Sorveglianza esterna con Healthchecks.io, `/salute` e `bin/sorveglia` (0419, 0420)
- ✅ Una pagina d'errore vera (0426); etichette con una forma e tre colori (0427)
- ✅ Un'interlinea sola (0484); la scala degli spazi e il foglio di stile compatto (0523–0525)
- ✅ Database: ordinamento e modalità rigorosa fissati, nessuna query ripetuta nei cicli (0526–0537)
- ✅ Agenda con le aperture dei moduli per lo staff e le bozze segnate (0500–0503); la pagina del gruppo fino a 50 (0504)
- ✅ Il test di carico fuori dal repository (0544); `bin/avvisi` ogni quarto d'ora (0545)
- ✅ Installazione su SupportHost (03/12)
- ✅ I colori dell'esito fissi (0549); tre stati degli utenti (0550); l'Agenda sul mese (0551); il testo predefinito nei campi delle email (0552)
- ✅ Logo, favicon e nome dell'organizzazione (0553); sfondo della pagina di accesso (0559, 0567, 0568); Aspetto con un solo «Salva» (0562)
- ✅ Inviti automatici e link Meet solo dentro Pistacchio (0555); incontri di un modulo non ancora aperto (0554); «Elimina» in Sessioni live (0557)
- ✅ Benvenuto senza menu al primo accesso, titolo e sottotitolo modificabili (0556)
- ✅ «Powered by Pistacchio LMS © anno» (0558–0564); «Dona» (0565)
- ✅ La data di modifica negli indirizzi di foglio di stile e script (0569)
- ✅ Test di carico superato su SupportHost (09/12): 500 studenti, zero errori
- ✅ Lo studente da un dispositivo alla volta (0570, 0571); sessioni di due ore e mezza (0572)
- ✅ Telefono e città nella scheda e nell'importazione (0573, 0574)
- ✅ La lezione senza «Durata» e le medie della fruizione su tutti gli iscritti (0575, 0576)
- ✅ I colori dell'Agenda distinti in ogni tavolozza (0578)
- ✅ «Attestato» in tutto quello che si legge (0584); Impostazioni › Attestati, con ente, dati fiscali e firma (0593)
- ✅ Foto del telefono salvate dritte (0583); l'occhio nei campi della password (0587); anteprima dell'immagine scelta (0607)
- ✅ Cache di un anno per foglio di stile e script (0590); descrizione per i motori di ricerca (0591)
- ✅ Avviso sulle modifiche non salvate (0603), pulsante che aspetta (0605), «Copia» (0606)
- ✅ Il passo dopo una lezione completata (0611); date sbagliate fermate in sessioni e aperture (0612, 0614)
- ✅ Nel gruppo ci si vede come ci vedono gli altri, e la sagoma al posto delle iniziali (0616)
- ✅ «Scarica il tuo percorso», un PDF per corso (0620)
- ✅ Il tutor di un gruppo deve avere il ruolo di tutor (0623, 0624)
- ✅ Incontri che si ripetono (0633), da spostare o eliminare anche insieme ai successivi (0673)
- ✅ PHPStan a zero segnalazioni, test compresi (0637, 0638)
- ✅ Ogni corso sceglie quando è completato (0640), se contano gli incontri (0663) e se rilascia l'attestato (0682)
- ✅ Report: il tentativo con le risposte per lo staff (0641), «Questionari del corso» (0642), il menu «Gruppo» (0648)
- ✅ Le edizioni di un corso: Bacheca per modulo (0646), codice identificativo dei gruppi (0647, 0651)
- ✅ L'avviso al gruppo (0668, 0686–0688)
- ✅ Campi data, zoom e caselle a posto su iPhone e con ogni carattere (0675–0678, 0683, 0684)
- ✅ «Tre parole» non si chiedono più a corso completato (0685)

Ultimo aggiornamento del manuale: 01/01/2027, versione 1.0.690.

## Requisiti

- PHP **8.1 o superiore**, con estensioni `pdo_mysql`, `mbstring`, `dom`, `gd` (le ultime due richieste da Dompdf per gli attestati)
- Estensione `zip` per il download dei report in XLSX e per gli **esercizi H5P** (un file `.h5p`
  è un archivio zip). **Non è obbligatoria**: dove manca, il pulsante XLSX non compare e resta il
  CSV, e un file `.h5p` caricato viene rifiutato con un messaggio che lo dice. Serve anche a
  «Scarica i tuoi dati» e a «Scarica il tuo percorso» quando i corsi sono più di uno
- Facoltative anche `exif` (le foto scattate con il telefono si salvano dritte) e `intl` (l'ordine
  alfabetico con le lettere accentate)
- MySQL 8+ o MariaDB 10.6+
- Server web con supporto al rewrite degli URL (Apache + `mod_rewrite`, oppure Nginx configurato in modo equivalente)
- Composer (autoload PSR-4 e installazione di Dompdf: senza `composer install` gli attestati non possono essere generati)
- Estensioni `openssl` e `curl` per l'integrazione Google (già presenti in quasi tutte le installazioni)
- Per le sessioni live: un progetto Google Cloud con **Calendar API** abilitata e un account di servizio con delega a livello di dominio (vedi sotto). Senza, le sessioni restano utilizzabili con link Meet inseriti a mano
- **Accesso al cron** (o all'Utilità di pianificazione su Windows) per tre comandi: le email di apertura dei moduli a rilascio programmato, gli inviti agli utenti importati e `bin/avvisi` (conferme di iscrizione fatte dallo staff, inviti e promemoria degli incontri, email in coda, attestati dei corsi in cui contano gli incontri). Senza, il resto funziona: mancano quelle email

## Installazione

L'installazione si completa dal browser, con una procedura guidata: verifica dei requisiti,
creazione del database, l'Amministratore («Crea l'Amministratore.») e impostazioni facoltative.

1. **Metti i file sul server e installa le dipendenze**
   ```bash
   git clone https://github.com/agilibaus/lms.git
   cd lms
   composer install --no-dev
   chmod -R 775 storage/
   chmod 700 storage/sessions
   ```
   `storage/sessions` tiene le sessioni (vedi **Sicurezza: sessioni e file**): i nomi dei file
   contengono gli identificativi delle sessioni, e la cartella va chiusa agli altri utenti del
   server.
   `composer install` installa l'autoload PSR-4 e **Dompdf**, usato per gli attestati PDF, nelle
   versioni scritte in `composer.lock`. Con `--no-dev` resta fuori PHPStan, che serve solo a chi
   modifica il codice: lì si usa `composer install`.

2. **Imposta il document root sulla cartella `public/`**
   L'applicazione va servita con `public/` come document root (non la root del repo), così i
   file in `app/`, `config/`, `database/` restano fuori dall'accesso diretto via browser.

   Esempio Apache (VirtualHost):
   ```apache
   <VirtualHost *:80>
       ServerName lms.local
       DocumentRoot /percorso/al/progetto/public
       <Directory /percorso/al/progetto/public>
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```
   Servono `mod_rewrite` e `AllowOverride All`, altrimenti `.htaccess` viene ignorato e tutti
   gli indirizzi diversi da `/` rispondono 404.

   Per una prova rapida in locale, senza Apache:
   ```bash
   php -S localhost:8000 -t public
   ```

3. **Apri il sito nel browser**
   Finché manca il file `.env` vieni portato automaticamente su `/install`. Ti servono a
   portata di mano i dati del database: host, nome, utente e password. Se il database non
   esiste ancora, la procedura prova a crearlo con le stesse credenziali; se esiste, deve
   essere vuoto.

   I quattro passi sono: **requisiti** (versione PHP, estensioni, permessi di scrittura),
   **database** (connessione e importazione dello schema), **amministratore** (il tuo account,
   al posto di qualsiasi `INSERT` manuale) e **impostazioni** facoltative — indirizzo pubblico,
   fuso orario, Bunny/Cloudflare Stream e Google Meet, tutte compilabili anche in seguito.

4. **Al termine, elimina la cartella `public/install`**
   La procedura si disattiva da sola — scrive `storage/installed.lock`, e dal 16/10 è chiusa
   anche quando c'è il `.env`, senza leggerlo (per reinstallare da zero vanno tolti tutti e
   due) — ma rimuovere la cartella è la garanzia definitiva. Controlla anche che in `.env` ci sia `APP_DEBUG=0`: in produzione gli errori
   non devono finire sotto gli occhi degli utenti.

Se la cartella del progetto non è scrivibile, l'installer non può salvare `.env`: in quel caso
ti mostra il contenuto da creare a mano, e non scrive il file di lock finché la configurazione
non è a posto.

### Aggiornare un'installazione esistente
La procedura guidata serve solo alla prima installazione. Per aggiornare, tira le modifiche,
esegui `composer install --no-dev` e applica le eventuali migrazioni in `database/migrations/` (in
ordine di data) **subito dopo il `git pull`**, perché il codice nuovo può cercare colonne o
tabelle che ancora non ci sono, ad esempio:
```bash
mysql -u utente -p lms < database/migrations/2026_09_15_quiz_certificates.sql
```
Le più recenti sono nella tabella qui sotto, in fondo.

Le migrazioni vanno applicate **in ordine di data**, e ciascuna si puo' rieseguire senza
danni. Le piu' recenti:

| File | Cosa fa |
|---|---|
| `2026_09_17_logo_gruppo.sql` | colonna `logo_path` sui gruppi |
| `2026_09_18_ordine_corsi.sql` | colonna `position` sui corsi |
| `2026_09_29_tutor_assistenti.sql` | tabella `assistant_tutors`, un assistente puo' affiancare piu' tutor |
| `2026_09_30_cambio_password.sql` | cambio password dal profilo |
| `2026_09_30_fruizione_video.sql` | ripresa del video e tracciatura dei tempi |
| `2026_09_30_rimozione_supervising_tutor_id.sql` | toglie la colonna, sostituita da `assistant_tutors` |
| `2026_10_01_quiz_tipi_domanda.sql` | risposta multipla e domanda aperta |
| `2026_10_01_rilascio_moduli.sql` | data di apertura dei moduli e avvisi gia' inviati |
| `2026_10_04_agenda_calendario.sql` | indirizzo del calendario personale |
| `2026_10_04_agenda_calendario_date.sql` | da quando esiste e quando e' stato letto |
| `2026_10_05_benvenuto.sql` | video di benvenuto: chi l'ha gia' visto |
| `2026_10_05_importazione_utenti.sql` | la coda degli inviti per gli utenti importati |
| `2026_10_07_benvenuto_tutor.sql` | il benvenuto del tutor nei corsi, le visite che lo riducono, il permesso `course.welcome` |
| `2026_10_07_benvenuto_contatti.sql` | il permesso `course.welcome_own` al tutor, l'email per gli studenti, il link WhatsApp del gruppo |
| `2026_10_07_nome_cognome.sql` | nome e cognome separati, `full_name` calcolato, la scelta di come comparire agli altri studenti |
| `2026_10_07_domande.sql` | le domande degli studenti al tutor e l'archivio delle risposte; i permessi `question.answer` e `question.answer_own` |
| `2026_10_08_primo_accesso.sql` | `name_display` facoltativo: NULL vuol dire «non ancora scelto», e vale come «solo le iniziali» |
| `2026_10_09_esperto.sql` | risponde l'esperto (l'admin): tolto `question.answer_own` ai tutor, le domande in attesa senza tutor |
| `2026_10_09_foto_tutor.sql` | una foto sola per il tutor: la foto del suo benvenuto diventa quella del profilo, e la colonna `course_tutor_welcomes.photo_path` si toglie |
| `2026_10_10_richiesta_iscrizione.sql` | il messaggio della richiesta di iscrizione fino a 1.000 caratteri |
| `2026_10_11_obiettivi.sql` | l'obiettivo del corso e l'obiettivo del modulo (`courses.objective`, `modules.objective`), facoltativi, fino a 1.000 caratteri |
| `2026_10_11_obiettivi_html.sql` | le due colonne dell'obiettivo diventano TEXT: con i tag HTML il testo salvato può superare i 1.000 caratteri |
| `2026_10_11_obiettivo_visite.sql` | `course_objective_views`: le visite dello studente alla pagina di un corso con un obiettivo |
| `2026_10_12_promemoria_incontri.sql` | `live_sessions.invites_sent_at` e `live_session_reminders`: il promemoria degli incontri, sette ore prima, solo dopo gli inviti |
| `2026_10_12_giro_del_cerchio.sql` | `group_questions`, `group_answers` e `live_session_rsvps`: il giro del cerchio e «Ci sarò» nella pagina del gruppo |
| `2026_10_12_iscrizione_confermata.sql` | `enrollments.confirmation_pending`: l'«Iscrizione confermata» delle iscrizioni fatte dallo staff, in coda per `bin/avvisi`. Va impostato anche il comando, ogni quarto d'ora |
| `2026_10_13_tentativi_accesso.sql` | `login_failures`: le password sbagliate degli ultimi tentativi di accesso, per il limite ai tentativi |
| `2026_10_17_bacheca.sql` | la Bacheca: categorie, risorse, proposte, «Questa me la tengo», «Come l'ho utilizzata»; i permessi `board.manage` e `board.manage_own`; l'email «Nuova proposta per la bacheca» |
| `2026_10_17_bacheca_colori.sql` | il colore delle categorie diventa un `#RRGGBB` |
| `2026_10_20_studenti_fermi.sql` | `users.last_seen_at` ed `enrollments.last_visit_at`, per il report «Studenti fermi» |
| `2026_10_21_tre_parole.sql` | `courses.three_words_since` e la tabella `module_words`: le tre parole alla fine di ogni modulo |
| `2026_10_22_h5p.sql` | `quizzes.kind`, `h5p_dir`, `h5p_library`, `h5p_file`; `quiz_attempts.h5p_raw` e `h5p_max`: i questionari H5P |
| `2026_10_23_h5p_lezioni.sql` | la tabella `lesson_h5p`: gli esercizi H5P dentro le lezioni |
| `2026_10_25_bacheca_moduli.sql` | `board_resources.module_id` obbligatorio: ogni risorsa della Bacheca appartiene a un modulo (le esistenti prendono il primo modulo del loro corso) |
| `2026_10_26_date_moduli_gruppo.sql` | la tabella `group_module_dates`: le date dei moduli di un gruppo |
| `2026_10_28_verifica_finale.sql` | `modules.is_final`: la verifica finale, spenta per tutti i moduli esistenti |
| `2026_10_30_coda_email.sql` | la tabella `email_queue`: la coda delle email, ritentate per 24 ore |
| `2026_10_30_supervisore.sql` | il ruolo `supervisore` |
| `2026_11_06_corsi_a_pagamento.sql` | `courses.enrollment_mode` con `paid`, e `price_cents`, `payment_link_url`, `payment_link_id`: i corsi a pagamento |
| `2026_11_06_pagamenti_stripe.sql` | la tabella `payments`: i pagamenti ricevuti da Stripe, con l'esito |
| `2026_11_14_bozza_presso.sql` | `courses.presso`, `passato_il`, `passaggio`: presso chi è una bozza e quando è passata all'Amministratore |
| `2026_11_16_via_tabelle_morte.sql` | toglie `role_permissions` e `remember_tokens`, che il codice non usava |
| `2026_11_17_materiali_scaricati.sql` | la tabella `material_downloads`: chi ha scaricato quale materiale, e quando la prima volta |
| `2026_11_18_privacy.sql` | la tabella `privacy_versions`, e `users.privacy_version_id` e `deletion_requested_at`: l'informativa e le richieste di cancellazione |
| `2026_12_01_ordinamento.sql` | tutte le tabelle in `utf8mb4_unicode_ci`, come le crea `schema.sql` (su MySQL 8 quelle create senza `COLLATE` avevano `utf8mb4_0900_ai_ci`, che MariaDB non conosce) |
| `2026_12_01_privacy_chiave.sql` | la chiave esterna `users.privacy_version_id` → `privacy_versions.id`, `ON DELETE SET NULL` |
| `2026_12_01_testo_lezione.sql` | il testo della lezione in `MEDIUMTEXT`: `TEXT` tiene al massimo 64 KB |
| `2026_12_06_inviti_incontri.sql` | la tabella `live_session_invites`: chi ha ricevuto l'invito di un incontro (gli inviti partono da soli) |
| `2026_12_09_sessione_unica.sql` | `users.session_token`: lo studente collegato da un dispositivo alla volta |
| `2026_12_10_lezioni_senza_durata.sql` | toglie `lessons.duration_seconds`: la durata del video la dice il lettore |
| `2026_12_25_corso_completato.sql` | `courses.completato_con`: quando un corso è completato. I corsi che esistono già partono da «lezioni e tutti i questionari», la regola che l'attestato seguiva |
| `2026_12_26_codice_gruppo.sql` | il codice identificativo dei gruppi (`groups.code`) |
| `2026_12_27_incontri_previsti.sql` | il numero degli incontri previsti da un corso; dura un giorno, la trasforma la migrazione `2026_12_28_incontri_contano.sql` |
| `2026_12_28_incontri_contano.sql` | `courses.incontri_contano` al posto del numero: gli incontri dal vivo contano, sì o no |
| `2026_12_28_avvisi_al_gruppo.sql` | le tabelle `group_notices` e `group_notice_reads`: l'avviso al gruppo e chi l'ha letto |
| `2026_12_29_serie_di_incontri.sql` | `live_sessions.serie`: gli incontri nati da «Ripeti l'incontro»; riconosce anche le serie già create |
| `2026_12_31_corsi_senza_attestato.sql` | `courses.rilascia_attestato` ed `enrollments.avviso_completato`: se il corso rilascia l'attestato, e quale email «Corso completato» è già partita |

**Dopo `2026_10_01_rilascio_moduli.sql` va anche impostato il cron** del rilascio progressivo:
vedi più sotto, altrimenti i moduli si aprono lo stesso ma nessuno avvisa gli studenti.

**`2026_10_05_benvenuto.sql` decide un comportamento, non solo una colonna**: nello stesso
momento in cui la crea, segna come «già visto» tutti gli utenti che esistono in quel momento.
È il modo in cui chi è già iscritto non viene interrotto dalla pagina di benvenuto — e non si
torna indietro, se non svuotando la casella a mano.

## Struttura del progetto

```
/public              → document root
  /assets/css         → style.css (il sorgente) e style.min.css (la copia compatta servita
                        ai browser, rigenerata con bin/foglio-compatto)
  /assets/js          → course-order (riordino schede), lesson-video (copertina),
                        lesson-focus (senza distrazioni), lesson-tracking (tempi di
                        fruizione), dropdown, e dal 20/11 caratteri-scelta, email-predefinito,
                        sfondo-colore, suggerimento, utenti-selezione; dall'11/12
                        anteprima-immagine, copia, date-apertura, invio-in-corso,
                        modifiche-non-salvate, password-occhio, sessione-date,
                        sessione-gruppo, sessione-ripeti
  /assets/fonts       → Albert Sans per le pagine pubbliche (vedi LEGGIMI.md nella cartella)
                        i caratteri scelti dal catalogo NON stanno qui ma in storage/fonts
  /assets/vendor/tinymce → editor di testo ricco (vedi README-pistacchio.md nella cartella)
  /assets/h5p         → riproduttore h5p-standalone 3.8.0 (MIT, vedi LEGGIMI.txt nella cartella)
  /assets/img         → logo e icone della scheda del browser
  /install            → procedura di installazione guidata (da eliminare dopo l'uso)
  index.php           → front controller
  .htaccess           → rewrite verso index.php
/app
  /Controllers        → logica delle route: Auth, Registration, PasswordReset, Profile,
                        Course, Module, Lesson, Quiz, Certificate, Report, Catalog,
                        LiveSession, VideoProgress, Stripe (gli avvisi di Stripe)
    /Admin             → pannello di amministrazione: Admin, User, Group, Course,
                        Permission, Settings
  /Models             → accesso dati via PDO/query preparate (UserModel, CourseModel, ModuleModel, LessonModel, Quiz*, CertificateModel, GroupModel, ReportModel, PaymentModel...)
  /Auth               → login, sessione, permessi per ruolo (Auth.php, Ruoli.php); chi vede chi
                         (CourseRights, StudentScope, LiveScope, GroupPeers, BachecaScope)
  /Core               → Router minimale, Database (PDO), Env, View, Settings, Url
                         Upload, FileType, OrphanFiles          → file caricati
                         VideoEmbed, VideoPoster, BunnyToken, WatchIntervals → video
                         CourseAccess, Percorso, QuizScoring, CertificateService → regole didattiche
                         CourseCover, GroupLogo, AvatarImage, AuthLayout → immagini e aspetto
                         Csv, Xlsx, Ics                         → formati di scambio
                         ReportSections                         → i cinque tagli dei report
                         Csrf, HtmlSanitizer, PasswordPolicy, PasswordGenerator → sicurezza
                         H5P, H5PArchivio, LezioneH5P           → esercizi interattivi
                         Bacheca, TreParole, StudentiFermi, GrigliaCorso, Presenza
                         Icona, CorsoCorrente, Versione, Ambiente → interfaccia e informazioni
                         CorsiAPagamento, AvvisoStripe          → corsi a pagamento e avvisi di Stripe
                         Quando                                  → le date come si mostrano (vedi **Le date**)
                         Marchio, SfondoAccesso                  → logo, favicon, nome e sfondo dell'accesso
                         FoglioDiStile, Risorsa                  → style.min.css, e la data negli indirizzi degli asset
                         Errore, Etichetta                       → la pagina d'errore, le etichette con la maiuscola
                         StatoAccount, FiltroUtenti              → i tre stati degli account, il filtro di Utenti
                         Sorveglianza, Salute                    → la sorveglianza esterna e /salute
                         Donazioni                               → «Dona»
                         Sessione                                → il cookie, la cartella e la durata delle sessioni
                         Attestato                               → ente, dati fiscali e firma dell'attestato
                         Orientamento                            → le foto del telefono, girate dal dato EXIF
                         OcchioPassword, Copia                   → l'occhio nei campi della password, «Copia»
                         RiepilogoPercorso                       → «Scarica il tuo percorso», i PDF
                         Ricorrenza, SerieIncontri               → incontri che si ripetono, spostati o eliminati insieme
                         CalendarioIncontri, AvvisoIncontri      → gli incontri che contano: al tutor e allo studente
                         DataApertura                            → le date di apertura: due anni al massimo, l'avviso sull'ordine
                         FiltroGruppo, ColonneGruppo             → il menu «Gruppo» dei report, le due colonne nei file
    /Google            → client minimale per Calendar API (ServiceAccountClient, MeetCalendar, trasporto HTTP)
    /Mail              → client SMTP scritto in casa, trasporti e testi dei messaggi
  /Views
    /partials          → layout condiviso (shell.php)
  routes.php
/bin
  rilascio-moduli      → comando da cron: avvisa gli studenti dei moduli che si aprono
  invita-utenti        → comando da cron: gli inviti agli utenti importati, a scaglioni
  avvisi               → comando da cron, ogni quarto d'ora: le email che non partono dalla pagina (conferme di iscrizione, inviti e promemoria degli incontri, pagamenti da controllare, «Corso completato» dei corsi senza attestato), gli attestati dei corsi in cui contano gli incontri e la coda delle email
  sorveglia            → comando da cron, ogni 5 minuti, con la sorveglianza esterna: sito e spazio del piano di hosting
  foglio-compatto      → rigenera public/assets/css/style.min.css dopo ogni modifica a style.css
/config
  config.php           → bootstrap (env, error reporting, timezone)
/storage
  /videos
  /materials
  /lesson-images       → immagini inserite nel testo delle lezioni
  /avatars             → immagini del profilo
  /course-covers       → copertine dei corsi, in due misure
  /group-logos         → logo dei gruppi
  /certificates
  /bacheca             → file delle risorse della Bacheca, una cartella per corso
  /h5p                 → esercizi H5P aperti dai file .h5p, una cartella per contenuto
  /google              → chiave dell'account di servizio (permessi 0600)
  /mail                → messaggi .eml quando MAIL_TRANSPORT=log
  /logs                → uscita dei comandi da cron (arriva con il clone, dalla 0545)
  /fonts               → caratteri scaricati dal catalogo di Google Fonts
  /marchio             → logo, favicon e immagine di sfondo dell'organizzazione (dal 06/12), firma dell'attestato
  /sessions            → le sessioni (dal 09/12; esclusa da GitHub, chmod 700 sul server)
/database
  schema.sql
  google-fonts.json    → elenco delle famiglie del catalogo (solo nomi, 50 KB)
  /migrations         → migrazioni incrementali per installazioni gia' esistenti
/docs/immagini         → le immagini del README, con persone e dati inventati
/tests                 → vedi la sezione «Test» più sotto per l'elenco completo
VERSION                → la versione installata (vedi «Versione»)
```

## Questionari, attestati e report

### Questionari
Ogni modulo puo' avere **un questionario**. Il tutor imposta la soglia di superamento in percentuale;
i **tentativi sono illimitati** e allo studente vale sempre il punteggio migliore. Le risposte
corrette non vengono mai inviate al browser durante lo svolgimento, e la correzione avviene
lato server verificando che l'opzione scelta appartenga davvero alla domanda. Le domande si
riordinano con due frecce, come moduli e lezioni.

**Dove si modifica e si elimina.** Da due posti: il collegamento «Questionario» nell'intestazione del
riquadro del modulo, nella pagina del corso, e il pulsante «Modifica questionario» nella pagina del
questionario — come «Modifica lezione» nella lezione. L'eliminazione sta in fondo alla pagina di
modifica, con la conferma, perché cancella domande e tentativi già svolti e non si torna
indietro. Fino alla 0106 il secondo posto non esisteva: la funzione c'era ma dalla pagina del
questionario non ci si arrivava, che per chi la cerca è lo stesso. Da lì una regola e tre prove in
`permessi.js`: un permesso che dall'interfaccia non si raggiunge non è un permesso, quindi si
verifica anche la **via**, non solo il diritto.

Quattro tipi di domanda:

| Tipo | Come si corregge |
|---|---|
| Scelta singola | Una sola opzione giusta |
| Vero / falso | Idem, con due opzioni fisse |
| Risposta multipla | **Tutto o niente**: vale solo se lo studente segna esattamente le opzioni giuste. La domanda dice quante sono |
| Risposta aperta | **Non fa punteggio**: la risposta si raccoglie e basta |

Le domande aperte restano **fuori dal conteggio**, sia al numeratore sia al denominatore: un
questionario di sole domande aperte risulta consegnato e superato, senza percentuale. Le risposte si
leggono nel report del singolo studente. La logica sta tutta in `App\Core\QuizScoring`, con
53 test.

**Un questionario superato al 100% è concluso** (21/10, Alessandro): non c'è più niente da
migliorare. La pagina lo mostra **visibile ma spento** — risposte e «Invia risposte»
disattivati, e senza «Annulla»; in un questionario H5P l'esercizio non risponde né al mouse né
alla tastiera (`inert`) — con «Superato al 100%: il questionario è concluso.» al posto del
miglior risultato, e senza «tentativi illimitati» nel sottotitolo. I tentativi restano, con il
loro dettaglio. **Il blocco è anche sul server**: un invio o un punteggio H5P che arrivano a
questionario concluso non si salvano. Si ricava dai tentativi salvati (`QuizScoring::concluso()`):
vale anche per chi era già al 100%, e resta se il questionario viene cambiato dopo. Un
questionario di **sole domande aperte** vale 100 alla consegna, e dice «Consegnato: il
questionario è concluso.». Lo staff lo vede sempre in anteprima.

**Un questionario può essere un esercizio H5P** invece delle domande: vedi **Esercizi H5P**.
Non però il questionario obbligatorio di un modulo né la verifica finale (vedi sotto).

**Il questionario è il test d'uscita del modulo** (27/10, Alessandro): si apre quando lo
studente ha completato tutte le lezioni del modulo. Prima è nella pagina del corso in grigio e
senza collegamento, senza frase; chi lo apre dall'indirizzo torna al corso con «… si apre
quando hai fatto le lezioni del modulo.». La regola è una sola, `Percorso::questionarioChiuso`,
e la applicano la pagina del corso, la pagina del questionario, l'invio delle risposte e, per i
questionari H5P, i file e il punteggio. Lo staff non è mai bloccato.

**La verifica finale** (28/10, Alessandro) è un modulo che l'admin dichiara tale con la casella
«Verifica finale» in «Nuovo modulo» e «Modifica modulo» (`modules.is_final`):

- **solo il questionario**: niente «+ Lezione», una lezione mandata a mano si rifiuta, e la
  casella non si accende su un modulo che ha lezioni;
- **si apre quando lo studente ha completato tutti gli altri moduli** del corso («… si apre
  quando hai completato i moduli precedenti.»);
- **sempre in fondo**: un modulo nuovo va prima di lei, le frecce non la spostano e nessun
  modulo scende sotto di lei;
- **una sola per corso**: la seconda si rifiuta con il nome della prima;
- accesa, «Questionario obbligatorio» sparisce (`modulo-verifica.js`) e si salva spento: dopo di
  lei non c'è niente da bloccare. Spegnendola, un avviso dice che il suo questionario si
  aprirebbe subito a tutti;
- **non è un contenuto del corso**: non si sceglie per gli incontri, le risorse della Bacheca e
  le domande all'esperto, e non chiede le Tre parole; anche gli invii costruiti a mano si
  rifiutano (`ModuleModel::contenuti()`);
- nella pagina del corso l'etichetta «verifica finale» la vede solo lo staff.

**Un questionario H5P non può essere obbligatorio né la verifica finale** (29/10, Alessandro): il
suo punteggio lo manda il browser e si può falsificare, mentre quei due decidono il percorso.
Restano a domande, corrette da Pistacchio. In «Nuovo questionario» di un modulo obbligatorio o
della verifica finale «Contenuto H5P» è spento, con la frase che dice perché; in «Modifica
modulo» di un modulo con un questionario H5P le due caselle sono spente (se erano già accese
restano attive, per poterle spegnere). Il server rifiuta in tutti e due i versi
(`QuizModel::h5pAmmesso()`). L'attestato è di frequenza: un questionario H5P
ordinario conta per l'attestato come gli altri, ed è un rischio accettato.

**Quanto si può scrivere in una risposta aperta**: 3.000 caratteri
(`QuizController::MAX_OPEN_CHARS`), dichiarati in tre posti con tre mestieri diversi. Il
`maxlength` del campo è quello che il browser fa rispettare, e funziona **senza JavaScript**.
Il contatore sopra l'angolo in alto a destra del campo scala mentre si scrive, e sotto i 100
caratteri rimasti il numero si fa scuro e grassetto — non solo di un altro colore, perché il
colore da solo non è un'informazione. Senza JavaScript resta fermo su «3000 caratteri
rimasti», che a campo vuoto è vero. **Il limite che conta è il taglio in PHP**: il corpo di
una richiesta lo scrive chi vuole, e togliere `maxlength` dagli strumenti per sviluppatori è
un attimo. Il contatore non è una regione viva (niente `aria-live`): annunciarsi a ogni tasto
coprirebbe con la propria voce quello che la persona sta scrivendo; il collegamento è
`aria-describedby`, che lo fa leggere entrando nel campo. Sono caratteri e non byte:
`answer_text` è un TEXT da 65.535 byte e 3.000 caratteri accentati in utf8mb4 ne occupano al
massimo 12.000, quindi non serve nessuna migrazione.

**Ogni campo di testo libero ha un limite e questo contatore** (10/10). Con i limiti:

| Campo | Caratteri |
|---|---|
| Risposta aperta di un questionario | 3.000 |
| Presentazione del profilo | 1.000 |
| Obiettivo del corso; obiettivo del modulo | 1.000, solo testo visibile |
| Descrizione del corso | 3.000, solo testo visibile |
| Messaggio della richiesta di iscrizione | 1.000 |
| Domanda all'esperto; nella pagina «Domande», domanda e risposta | 1.000 e 5.000 |
| Testo del benvenuto del tutor | 4.000 |
| Descrizione del gruppo | 1.000 |
| Descrizione della sessione dal vivo | 1.000 |
| Testo della domanda di un questionario | 500 |
| Impostazioni › Aspetto: titolo e testo della pagina di accesso affiancata | 300 e 500 |
| Impostazioni › Messaggi email: testo di ciascuna email (con i segnaposto); chiusura comune | 1.000 e 500 |

Fuori resta solo il testo delle lezioni, che è testo formattato nell'editor. **Obiettivo e
descrizione del corso e obiettivo del modulo accettano qualche tag HTML** (11/10) e il loro
limite conta solo il testo visibile: quei campi non hanno `maxlength`, e oltre il limite il
server rifiuta invece di tagliare (vedi **Corsi e iscrizioni**). I campi più recenti
passano da `App\Core\CampoContato`, che tiene insieme le due metà del limite: `html()` scrive il
campo con il contatore e `taglia()` taglia sul server.

**Gli a capo valgono un carattere, in tutti i campi.** Il campo li conta uno, ma il browser li
invia come due (`\r\n`): ogni taglio sul server li converte prima di contare, o un testo pieno
con degli a capo perderebbe la fine, un carattere per a capo. Fino al 10/10 succedeva nella
presentazione del profilo e nelle risposte aperte; `permessi.js` ora salva in tutti e due un
testo lungo esattamente il limite, con molti a capo, e controlla che arrivi intero. `accessibilita.js` lo controlla su ogni pagina: un'area di testo con
`maxlength` senza contatore è un rilievo, e su ogni contatore verifica che stia sopra il campo a
destra, che ne sia la descrizione e che dichiari lo stesso limite del campo. Lo script
(`quiz-open-count.js`) si può caricare più volte nella stessa pagina: ogni campo si collega una
volta sola.

#### La prima domanda, e «+ Verifica finale» (30/10)

Un questionario nuovo **nasce con la sua prima domanda**: «Nuovo questionario» la chiede nella
stessa pagina, e senza non salva (`App\Core\PrimaDomanda`). Per un esercizio H5P il riquadro
della domanda sparisce. **La sola domanda di un questionario non si elimina**: l'avviso dice le
due strade, aggiungerne un'altra prima o eliminare il questionario.

La verifica finale si crea da **«+ Verifica finale»**, accanto a «Nuovo modulo», finché il corso
non ne ha una: una pagina sola con i titoli già scritti («Verifica finale», «Questionario»), la
soglia e la prima domanda. «Nuovo modulo» non ha più la casella «Verifica finale»; in «Modifica
modulo» si accende solo se il modulo ha già un questionario, e allora l'obiettivo del modulo
sparisce. Nel testo visibile «quiz» è diventato «questionario».

### Sblocco progressivo dei moduli
Due regole indipendenti possono chiudere un modulo, e ne basta una. **Lo staff non e' mai
soggetto al blocco**: un modulo chiuso va preparato prima che si apra.

**Per questionario obbligatorio.** Se un modulo ha il flag "questionario obbligatorio", tutti i moduli
successivi restano bloccati finche' lo studente non supera quel questionario. Un modulo marcato come
obbligatorio ma privo di questionario — o con un questionario senza domande, o H5P senza il suo
contenuto — non blocca nulla, per evitare vicoli ciechi. (Fino al 29/10 non bloccava nemmeno un
questionario H5P con il contenuto; dal 29/10 un questionario obbligatorio è sempre a domande.)

**Per data (rilascio progressivo).** Ogni modulo ha un campo **"Disponibile dal"**: vuoto vuol
dire aperto, con una data il modulo si apre in quel momento, uguale per tutti gli studenti.
Lo studente vede il titolo in grigio con la data e non puo' aprire **ne' le lezioni, ne' i
questionari, ne' i materiali scaricabili, ne' gli incontri dal vivo** di quel modulo: sono quattro
ingressi distinti nel codice, e il controllo e' in tutti e quattro, perche' nascondere un
collegamento non e' bloccarlo.

**Ogni gruppo può avere le sue date** (26/10, Alessandro). La data sul modulo resta quella di
tutto il corso; dalla pagina del gruppo, «Date dei moduli» (`/admin/groups/{id}/courses/{corso}/date`,
admin e tutor del gruppo, solo per i corsi assegnati al gruppo) dà una data per modulo a quella
classe. Campo vuoto: il modulo segue la data del corso. Per lo studente vale la data del suo
gruppo, se c'è (fra più gruppi dello stesso corso, la più vicina), altrimenti quella del corso
(`ModuleModel::dataPer`): per il blocco di lezioni, questionari, materiali, incontri e Bacheca,
per la pagina del corso, l'Agenda, il riepilogo dei corsi e l'email del giorno dell'apertura.
Tabella `group_module_dates`, migrazione `2026_10_26_date_moduli_gruppo.sql`.

Le due regole si incatenano nel verso giusto: un modulo chiuso per data che ha il questionario
obbligatorio chiude anche quelli dopo, perche' il suo questionario non si puo' fare.

Il confronto fra la data di apertura e l'ora corrente si fa **in SQL**, mai in PHP: il server
web e il database possono trovarsi su fusi diversi, e qui un'ora di differenza vuol dire un
modulo aperto quando non doveva.

**La percentuale di avanzamento non cambia**: continua a contare tutte le lezioni del corso,
aperte e chiuse (e gli incontri, nei corsi in cui contano: vedi **Quando un corso è completato**),
cosi' attestati e report restano confrontabili. Accanto, sulla scheda del
corso, lo studente legge una frase che risponde all'altra domanda — «Sei in pari — prossimo
modulo il 31/10/2026» — e che compare solo se c'e' davvero un modulo chiuso.

#### L'email di apertura, e il cron che la manda
Il giorno in cui un modulo si apre gli iscritti ricevono un'email: **gli studenti attivi,
iscritti prima dell'apertura**, e non chi ha il modulo ancora chiuso da un questionario non
superato (12/10). Chi si iscrive dopo trova il modulo già aperto e non riceve niente; per chi è
fermo al questionario l'avviso si segna come preso e non parte nemmeno dopo: il modulo lo
scopre superando il questionario. Chi è stato importato da un file e aspetta ancora «Il tuo
accesso» riceve l'avviso dopo, al primo giro del comando successivo (29/12, 0672): prima poteva
arrivargli «Nuovo modulo» senza la password per entrare. Non la manda una richiesta
web — non c'e' nessuna richiesta, e' passata una data — ma un comando da eseguire una volta al
giorno:

```
30 7 * * * cd /percorso/del/sito && php bin/rilascio-moduli >> storage/logs/rilascio.log 2>&1
```

`php bin/rilascio-moduli --prova` elenca che cosa manderebbe senza mandare niente.

In sviluppo, su Windows con Laragon, questo comando si pianifica con l'Utilità di
pianificazione: la ricetta sta più sotto, in «I lavori periodici su Windows».

Tre cose da sapere prima di affidarglisi:

- **Non manda due volte.** La riga in `module_unlock_notifications` si scrive **prima**
  dell'invio, e a decidere e' la chiave unica del database: due esecuzioni sovrapposte non
  mandano la stessa email due volte. Il rovescio e' voluto: se il server di posta rifiuta,
  quell'avviso e' perduto e lo studente trovera' comunque il modulo aperto rientrando. Fra
  perdere un avviso e mandarne dieci a tutti insieme, il primo e' il verso giusto in cui
  sbagliare.
- **Si rifiuta di partire senza `APP_URL`.** Da terminale non c'e' una richiesta da cui
  ricavare l'indirizzo del sito, e le email uscirebbero con collegamenti a `localhost`.
- **Lascia detto di aver girato**, in `settings.DRIP_LAST_RUN_AT`. Un cron fermo non si
  lamenta: senza quella traccia, il primo segnale sarebbe uno studente che non ha saputo di un
  modulo aperto da due settimane.

**Se il cron non c'e', i moduli si aprono lo stesso** — il blocco si calcola quando lo studente
apre la pagina — e a mancare sono solo le email.

#### Le date di apertura sbagliate (15/12, 0614)
Una data di apertura, del modulo o di un gruppo, **non si fissa oltre due anni da oggi**: l'errore
compare subito sotto il campo (`date-apertura.js`) e il server rifiuta con la stessa frase. Se le
aperture non seguono l'ordine dei moduli c'è solo un avviso giallo, «Le date di apertura non
seguono l'ordine dei moduli: controlla, oppure salva così se è voluto.», senza blocco. La regola
sta in `App\Core\DataApertura`, per la scheda del modulo e per «Date dei moduli» del gruppo.
`tests/date_apertura.js`.

### Quando un corso è completato (25/12, 0640)

Fino al 25/12 «completato» guardava solo le lezioni e l'attestato anche tutti i questionari: due
regole, uguali per ogni corso. Ora la regola è una (`EnrollmentModel::requisiti`) e **la sceglie
ogni corso**, in «Nuovo corso» e «Modifica corso», sotto «Il corso è completato quando lo studente
ha»:

- **«Completato tutte le lezioni»**: i questionari non servono, tranne quelli obbligatori;
- **«Completato tutte le lezioni e superato tutti i questionari»**, compresa la verifica finale;
- in più a una delle due, la casella **«E partecipato a tutti gli incontri dal vivo»** (0663).

Dalla scelta dipendono report, Studenti fermi, attestato, email e «Ti è stato utile questo corso?».
In un corso nuovo è obbligatoria, e **dal primo iscritto non si può più cambiare**, anche sul
server. Un corso senza lezioni non si completa. Chi risulta completato lo resta.
`tests/corso_completato_test.php`, `tests/corso_completato.js`.

**Se gli incontri contano** (`courses.incontri_contano`, `IncontriCorsoModel`), lo studente deve
essere presente a tutti quelli in calendario, **almeno uno**, ed entrano nella percentuale:

- **quali**: gli incontri su un modulo del corso, dei suoi gruppi o di tutto il corso. Un incontro
  del solo gruppo, senza modulo, non ha un corso e non conta;
- **quando valgono**: a incontro finito, se lo studente risulta presente. Quelli finiti prima che si
  iscrivesse, o entrasse nel gruppo, valgono come fatti;
- **quanti ne servono** lo dice il calendario: metterceli tutti all'inizio è compito del tutor.
  Pistacchio non sa se ne manca uno, ma dice quando è l'ultimo, perché dopo quello partono gli
  attestati: sotto il corso nella scheda del gruppo («3 incontri in calendario, l'ultimo il …»), e
  nel messaggio dopo aver creato, modificato o eliminato un incontro (`CalendarioIncontri`);
- **lo studente** che ha finito le lezioni legge nella pagina del corso che cosa gli manca: in
  azzurro gli incontri ancora da fare, in giallo quelli in cui risulta assente, con «parlane con il
  tuo tutor» (`AvvisoIncontri`);
- **gli attestati** li emette `bin/avvisi` a ogni giro dopo l'ultimo incontro, o la presenza segnata
  a mano.

Nel report del corso, nel dettaglio dello studente e nei loro file c'è la voce «Incontri».
`tests/incontri_corso_test.php`, `tests/incontri_corso.js`.

### Attestati
L'attestato viene emesso **automaticamente** quando lo studente completa il corso, secondo la
scelta del corso (vedi **Quando un corso è completato**), se il corso lo rilascia. Il PDF (A4 orizzontale, generato con
Dompdf) viene salvato in `storage/certificates/` e non e' mai raggiungibile direttamente da
`public/`: il download passa da un endpoint autenticato. Ogni attestato ha un codice di
verifica pubblico consultabile su `/verify/{codice}`, pagina che non richiede login e mostra
solo intestatario, corso e data. L'admin può emettere un attestato manualmente
(anche in deroga ai requisiti) o revocarlo: un attestato revocato non e' piu' scaricabile,
risulta "revocato" nella verifica pubblica e non viene rigenerato dall'emissione automatica.

**«Rilascia l'attestato alla fine del corso»** (31/12, 0682) è una casella della scheda del corso,
attiva per tutti, e si cambia sempre, anche con gli iscritti. Senza la spunta:

- non si emettono attestati, nemmeno a mano; quelli già rilasciati restano;
- lo studente legge «Hai completato il corso. Complimenti!» e riceve l'email «Corso completato»
  senza il link, con un testo suo in Messaggi email («Corso completato, senza attestato»). L'email
  di fine corso parte comunque, una volta sola (`enrollments.avviso_completato`);
- nel report del corso, e nel suo file, la colonna «Attestato» non c'è, se il corso non ne ha mai
  rilasciati.

Rimessa la spunta, chi ha finito nel frattempo riceve l'attestato al giro di `bin/avvisi`, se ha
ancora i requisiti. Nel modulo un campo nascosto con valore 0 precede la casella: distingue la
spunta tolta da una pagina aperta prima, che la casella non l'aveva.
`tests/corso_senza_attestato_test.php`, `tests/corso_senza_attestato.js`.

**Impostazioni › Attestati** (12/12, 0593, `App\Core\Attestato`) dice che cosa compare sul PDF oltre
allo studente e al corso:

- **l'ente** che rilascia l'attestato, sotto il logo; vuoto, vale il nome scelto in Aspetto;
- **il piede**, su una riga: indirizzo, partita IVA e codice fiscale. I campi vuoti non compaiono;
- **la firma**: un'immagine PNG, JPG o GIF fino a 1 MB, ridisegnata in PNG al massimo di 900 × 300
  pixel e salvata in `storage/marchio` senza un indirizzo pubblico, con ruolo e nome sotto.

Data, codice e verifica stanno in basso a sinistra, la firma a destra, e la cornice occupa tutto il
foglio. Vale per gli attestati rilasciati da quel momento: quelli già emessi non cambiano.
`tests/attestati_impostazioni.js`, `tests/attestato_modello_test.php`.

**Si legge sempre «attestato»** (11/12, 0584); gli indirizzi (`/certificates`, `/verify/{codice}`) e
i nomi interni del codice restano in inglese. Dopo l'emissione o la revoca si torna solo all'elenco
degli attestati o al report di un corso (27/12, 0658).

### Report
`/reports` è un **indice che sceglie**, non una pagina che stampa tutto: cinque riquadri, uno
per taglio, ciascuno con il proprio numero (quanti corsi, quanti studenti…). L'elenco completo
di un taglio sta in una pagina sua, `/reports/elenco/{sezione}`, con **ricerca** e
**paginazione a 50 righe**.

Prima le cinque tabelle erano stampate per intero una sotto l'altra: con 605 studenti la
pagina era alta **22.042 px** — ventidue schermi — e non c'era modo di cercare una riga se non
scorrendo. Adesso l'indice sta in uno schermo.

Nelle tabelle le colonne di conteggio sono **allineate a destra, in cifre a larghezza fissa e
della stessa larghezza in tutte e cinque le pagine**: passando da un elenco all'altro i numeri
cadono dove ci si aspetta. (Prima erano allineati a sinistra e cambiavano ascissa in ogni
tabella.) Sotto i 50 rem di spazio disponibile ogni riga diventa una scheda e l'allineamento
delle colonne decade da solo, perché lì colonne non ce ne sono più.

I cinque tagli sono descritti una volta sola in `App\Core\ReportSections` e le loro colonne in
`app/Views/reports/_colonne.php`: indice ed elenchi leggono di lì, così non possono divergere.
La ricerca filtra in memoria sui campi che la sezione dichiara — con seicento righe è
istantanea; è il punto da cambiare se un giorno le righe saranno decine di migliaia.

**Il campo di ricerca dice che cosa si può cercare lì**: il suggerimento elenca le colonne in
cui quel report cerca davvero (`studente, email…` fra gli studenti, `incontro, corso o
gruppo…` fra gli incontri), perché i cinque report hanno dati diversi e un suggerimento
uguale per tutti prometteva ricerche che non esistono. Le intestazioni citate sono quelle
della tabella sotto, e `tests/report_test.php` verifica che lo restino. Ogni sezione dichiara
anche il proprio articolo plurale, così la frase è «Cerca fra **gli** studenti» e non «fra i
studenti»: in italiano dipende da come comincia la parola, non dal genere.

**Ogni vista si scarica in XLSX e in CSV.** In cima a una pagina di dettaglio i due formati
stanno dietro a un pulsante "Scarica" con la tendina; **nelle righe degli elenchi no**: lì
sono due collegamenti scritti, `XLSX` e `CSV`, accanto a `Dettaglio`. Una tendina per riga
costa un clic in più cinquanta volte per pagina, e soprattutto un pannello che si apre
dentro a una tabella è un pannello che qualcosa può ritagliare — è successo, ed è il motivo
per cui ora un controllo automatico apre ogni tendina della piattaforma e verifica che il
suo pannello non esca da un contenitore che scorre.

Dal 20/10 i riquadri dell'indice si chiamano **Corsi, Gruppi, Studenti, Sessioni live, Video**,
con il numero accanto al nome («Corsi (4)»), e nelle pagine interne conteggio, tabella e pagine
stanno in un riquadro bianco; nei dettagli la tabella ha il suo titolo («Iscritti (n)», «Membri
(n)», «Studenti (n)»). Nel dettaglio dello studente, sotto il nome, c'è solo il ruolo (niente
email), con l'ultimo accesso.

| Report | Contenuto |
|---|---|
| **Studenti fermi** | Il primo riquadro. Vedi sotto |
| Per corso | Iscritti con progresso, lezioni completate, incontri (se nel corso contano), questionari superati, attestato (se il corso lo rilascia o ne ha rilasciati); da qui la **Griglia del corso** e **Questionari del corso** |
| Per gruppo | Membri del gruppo incrociati con i corsi assegnati al gruppo (con il simbolo del gruppo accanto al nome, come nel pannello) |
| Per studente | Tutti i corsi dello studente, con dettaglio tentativi, punteggi e risposte aperte |
| Per incontro dal vivo | Presenze, con l'origine del dato (piattaforma o segnata a mano) |
| Fruizione dei video | Tempo effettivamente guardato per studente e per lezione, in secondi, e la percentuale vista; le medie sono su tutti gli iscritti (vedi **Ripresa del video e tempi di fruizione**) |

L'XLSX non richiede dipendenze: il file lo scrive `App\Core\Xlsx`, che ha bisogno
dell'estensione `zip`. Dove manca, il pulsante XLSX non compare e resta il CSV.

I permessi vengono da `App\Auth\Ruoli`: `report.view` (admin, tutor) e, per l'assistente,
l'interruttore «Report» (`report.view_assigned`) e, solo con quello acceso, «Tentativi dei
questionari». **Chi vede quali studenti** lo decide `App\Auth\StudentScope`: l'admin tutti, il
tutor gli studenti dei suoi gruppi, l'assistente quelli dei gruppi dei tutor che affianca
(tabella `assistant_tutors`). **Dal 25/10 ragiona per coppie studente-corso**: di uno studente il
tutor (e il suo assistente) vede i corsi che lo studente fa in un gruppo di quel tutor, non gli
altri. Vale fuori dai report — la pagina di un tentativo, l'elenco e il download degli attestati,
la fruizione dei video, gli incontri, Studenti fermi, la Griglia — e gli elenchi dei report
(Corsi, Studenti, Incontri) contano solo gli studenti del perimetro, come le pagine che si aprono
da lì. In Report il tutor legge «Stai vedendo solo gli studenti dei gruppi che segui».

#### Il menu «Gruppo» e le edizioni (26/12, 0648, 0653)

Lo stesso corso si ripete con gruppi diversi, e i report sommavano tutte le edizioni. Report del
corso, «Questionari del corso», Griglia e Fruizione dei video hanno lo stesso menu «Gruppo»: tutti
gli iscritti, **un codice identificativo** (tutti i suoi gruppi, cioè un'edizione: vedi **Gruppi**),
un gruppo, e «Senza gruppo» per chi vede tutti, se c'è qualcuno. La scelta passa da un report
all'altro e vale nei file scaricati, che la dicono nel nome. Tutor e assistente scelgono solo fra i
gruppi che seguono (`App\Core\FiltroGruppo`).

**Nei file scaricati** il gruppo sta in due colonne, «Gruppo» e «Codice identificativo», in CSV e in
XLSX. Chi è in più gruppi li ha divisi da «; », con i codici nello stesso ordine e «—» per un gruppo
senza codice (`App\Core\ColonneGruppo`). `tests/filtro_gruppo_test.php`, `tests/filtro_gruppo.js`,
`tests/file_gruppo.js`.

#### Questionari del corso (26/12, 0642)

`/reports/courses/{id}/questionari`, dal report del corso: un riquadro per questionario, con quanti
l'hanno svolto e superato e **le domande dalla più sbagliata**, la risposta corretta e l'errore più
frequente. Conta solo **il primo tentativo** di ogni iscritto: dal secondo il questionario si conosce
già. Le domande aperte restano fuori; di un H5P si vedono solo svolti e superati. La vede chi vede il
report del corso, con i propri studenti; l'assistente solo con «Tentativi dei questionari»
(`ErroriQuestionariModel`). `tests/errori_questionari_test.php`, `tests/questionari_corso.js`.

#### Il tentativo di uno studente (26/12, 0641)

Aperto dal report di uno studente, allo staff dice quale tentativo è e quando, **che cosa ha risposto
a ogni domanda, con la risposta giusta dove ha sbagliato**, e tutti i suoi tentativi. Di un H5P
restano il punteggio e i tentativi: le singole risposte non si conservano. Lo studente vede la pagina
di sempre, e le risposte giuste non arrivano nemmeno nell'HTML. `tests/tentativo_staff.js`.

#### Le colonne delle tabelle (26/12, 0644, 0645)

Nel report dello studente e in «Questionari del corso» le colonne hanno larghezze fisse, uguali in
ogni corso. In ogni tabella ordinabile il nome di una colonna di numeri finisce sopra l'ultima cifra:
la freccia dell'ordine sta prima del nome. `tests/colonne_fisse.js`, `tests/report_colonne.js`.

#### La pagina «Dettaglio» di uno studente (06/11)

Report › Studenti › «Dettaglio» (`/reports/students/{id}`):

- **Due schede** (0345, variante C), «Corsi (N)» e «Incontri dal vivo (N)», se ci sono tutte e
  due le cose; una alla volta. La scheda è il parametro `scheda` dell'indirizzo: funziona senza
  JavaScript, e l'ordinamento delle colonne la conserva. I riquadri dei corsi hanno il filo verde
  e la barra dell'avanzamento; quello degli incontri il filo color terra, come in Agenda.
- **«Esito»** dei questionari si ordina in ordine alfabetico dell'etichetta, «non superato»,
  «non svolto», «superato» (0344): prima si ordinava sul dato `passed`, e i «non svolto», che non
  ce l'hanno, restavano in fondo in tutti e due i versi.
- **Completato con il contenuto di allora** (0346, strada b): se un corso risulta completato ma
  oggi ha più lezioni o questionari di quelli fatti — una lezione aggiunta dopo — sotto il titolo
  compare «Completato il 17/09/2026 15:04, prima che il corso cambiasse.». Il «completato» e
  l'attestato restano. (Dal 17/11 la percentuale invece si ricalcola quando si aggiunge o si toglie
  una lezione: vedi **Questionari con dei tentativi, e l'avanzamento**.)

#### Studenti fermi
`/reports/fermi`: chi non ha attività in un corso da almeno **7, 14 o 30 giorni** (di base 7, dal 25/11), o
non l'ha mai iniziato. Colonne: Studente (senza email), Corso, Gruppo, Iscritto da, **Ultima
attività** — l'ultima cosa fatta, senza verbo e senza «da N giorni» («18/09 · incontro «Tappa
1»») —, Ultima visita al corso, Stato e Progresso. I gruppi, solo quelli a cui è assegnato il corso
della riga, stanno uno per riga con il loro codice (30/12, 0681). Chi ha finito tutto e aspetta solo
un incontro ancora da fare non è fermo; chi ne ha perso uno sì (27/12). Lo stato è un **pallino**: nero «non ha mai iniziato»,
blu «entra ma non avanza», rosso «non entra più» (dal 29/11: il grigio e l'ocra di prima avevano
la stessa luminosità), con il testo per i lettori di schermo e la
legenda sotto la tabella. `tests/fermi_colori.js`. Tutte le colonne si ordinano (lo stato per gravità), e la pagina si
scarica in XLSX e CSV con la soglia, l'ordine e il perimetro di chi guarda. I dati vengono da
`users.last_seen_at` ed `enrollments.last_visit_at`, che `App\Core\Presenza` scrive al più ogni
cinque minuti; le regole stanno in `App\Core\StudentiFermi`.

#### Griglia del corso
`/reports/courses/{id}/griglia`, dal report del corso e dall'elenco dei corsi: una riga per
studente, una colonna per modulo («2/3», con la spunta se completo) o, aprendo un modulo, una per
ogni sua attività — lezioni e incontri fatti o no, «assente» agli incontri passati, **il
punteggio migliore** del questionario. In fondo, quanti hanno completato ogni modulo o fatto ogni
attività. Gli incontri futuri o di un altro gruppo non contano. Il menu «Gruppo» degli altri report
del corso (0648), ordine per studente e per progresso, scaricamento con tutte le attività. Il
tutor vede solo i suoi studenti. Dal 30/12 (0679, 0680) ha lo stile comune delle tabelle
(`.data-table`), e sul telefono la parte ferma a sinistra è larga quanto i nomi. Regole in
`App\Core\GrigliaCorso`. `tests/griglia_stile.js`. **Nei report si legge «Progresso»**, non più
«Avanzamento», anche nei file scaricati.

## Pannello di amministrazione

Raggiungibile dalla sezione **Amministrazione** della sidebar, che mostra solo le voci
consentite dai permessi dell'utente.

### Utenti (`/admin/users`)
Creazione utenti con ruolo, stato attivo/disattivo e password iniziale, modifica e
reimpostazione password. **La password iniziale la genera la piattaforma** e si consegna una
volta sola: è temporanea, e al primo accesso l'utente deve sceglierne una propria. Chiunque
può cambiarla in qualsiasi momento dal proprio **Profilo**; il cambio chiude tutte le altre
sessioni aperte e manda un avviso per email. La regola è almeno 8 caratteri con lettere e
cifre (`App\Core\PasswordPolicy`). Serve `user.manage`, cioè l'admin.

Alcune protezioni sono deliberatamente rigide, per non restare chiusi fuori:
un amministratore non può cambiare il proprio ruolo, disattivarsi o eliminarsi; deve sempre
restare almeno un admin attivo; un utente che risulta autore di corsi non è eliminabile
(`courses.created_by` è `ON DELETE RESTRICT`) e va semmai disattivato; lo stesso per chi ha creato
degli incontri dal vivo (29/10: prima la pagina dava errore, ora lo dice). L'eliminazione di un
utente rimuove a cascata iscrizioni, progressi, tentativi e attestati: per conservare lo
storico è preferibile disattivarlo.

**Un tutor ha sempre una foto del profilo** (09/10, `AvatarImage::obbligatoria()`): è la stessa
nella pagina del gruppo, nel benvenuto in cima ai corsi e ovunque compaia, così i suoi studenti
lo riconoscono. Nel modulo dell'utente c'è il campo «Foto del profilo (per i tutor)», solo con
`user.manage`: non si crea un tutor, e non si fa diventare tutor un utente, senza una foto, che
si può caricare nello stesso invio. Dal pannello la foto si carica **solo ai tutor**: per gli
altri ruoli è facoltativa e la sceglie la persona dal proprio profilo. Il tutor, dal profilo, la
sostituisce ma non la toglie. Il campo lo mostra uno script solo quando il ruolo scelto è
«Tutor»; senza JavaScript resta visibile, e le regole le fa rispettare il server.

La scheda dell'utente mostra anche **i gruppi a cui partecipa** (tutor e numero di corsi del
gruppo), e permette di aggiungerlo o toglierlo da lì: le stesse azioni della scheda del gruppo,
con gli stessi effetti sulle iscrizioni. Mostra anche, in sola lettura, «Registrato il» e
«Ultimo accesso» («Nessun accesso» per chi non è mai entrato, come nel report dello studente;
0406, 0506).

**L'elenco** (20–21/11, 0395, 0407): la colonna **Gruppi**, prima di «Tutor», con una riga per
gruppo e sulla stessa riga il suo tutor; una colonna di caselle per scegliere le righe, con i
comandi in una barra; **«Filtra»** per gruppo e per tutor (in AND), con «Filtra (1)», il
riepilogo sopra la tabella e «Togli filtro». Il filtro sta nell'indirizzo, resta ordinando, e
«Scarica dati» scarica solo gli utenti filtrati.

**Tre stati** (04/12, 0550, `App\Core\StatoAccount`), con la legenda sotto la tabella:
«Attivo» (verde, può entrare con la sua password), «In attesa» (grigio, gli manca ancora un
passo: confermare l'indirizzo, o entrare con la password ricevuta per email e sceglierne una
sua) e «Disattivato» (rosso, non può entrare). Prima un account appena creato risultava subito
«Attivo», perché «Attivo» voleva dire solo la casella spuntata. «Stato» si ordina attivo, in
attesa, disattivato. `tests/utenti_stato.js`.

**Telefono e città** (10/12, 0573), facoltativi, nella scheda dell'utente («Nuovo utente» e
«Modifica»), dopo l'email, per l'Amministratore e per il supervisore, che usa lo stesso modulo
per gli studenti. Non stanno nel modulo di registrazione (Alessandro): il numero
l'organizzazione lo raccoglie fuori da Pistacchio. Nel profilo dell'utente le etichette dicono
«(facoltativo)». Campo vuoto vuol dire nessun valore (`App\Core\CampoContato`).
`tests/contatti_scheda.js`.

**«Password temporanea»** (11/12, 0582) c'è nella scheda di ogni utente, staff compreso, tranne
quella dell'Amministratore, la cui password si cambia solo dal profilo: anche il server rifiuta, con
403. `tests/password_temporanea_staff.js`.

**Il cambio di ruolo di un tutor** (18/12, 0623): non è più il tutor dei suoi gruppi, e il messaggio
lo dice («Utente aggiornato. Era tutor di 1 gruppo: ora è senza tutor. …»). **Un tutor disattivato
resta tutor** dei suoi gruppi, perché può essere temporaneo: il messaggio avvisa che il gruppo non ha
un tutor attivo (0624).

Nell'elenco il codice identificativo sta accanto al nome del gruppo («Giallo · FC-1-3»), e i tutor di
un assistente uno per riga (30/12, 0679).

**L'amministratore è uno solo** (30/10, Alessandro). «Nuovo utente» non crea un admin se ce n'è
già uno attivo, e «Modifica utente» non ne promuove né ne riattiva un altro: l'avviso dice chi è
quello che c'è. Nel menu «Ruolo» «Amministratore» (fino al 05/11 «Admin») si offre solo nella scheda dell'admin attivo, che salva
come prima. Resta la regola di prima, che ce ne sia sempre almeno uno. **Il cambio di admin si fa
a mano nel database.** La regola sta nella piattaforma, non nel database: la ricetta dei test
crea l'admin di prova direttamente.

### Gruppi (`/admin/groups`)
Classi/coorti con tutor responsabile, membri e corsi assegnati. **Creare i gruppi e assegnare i
corsi è dell'admin e, dal 06/11, del supervisore** (`group.manage`); **eliminare un gruppo è solo
dell'admin** (`group.delete`, 0355). Il tutor (`group.manage_own`) cura i gruppi di
cui è tutor: nome, immagine, descrizione, link WhatsApp, **date dei moduli** (vedi **Sblocco
progressivo dei moduli**); i membri solo con l'interruttore «Membri dei gruppi» acceso (vedi
**Ruoli**).

**Assegnare un corso al gruppo iscrive i membri al corso**, e chi entra nel gruppo per mano
dell'admin viene iscritto ai corsi già assegnati. L'operazione è idempotente: riassegnare un corso
non azzera il progresso di chi era già iscritto. Le operazioni inverse — togliere un membro dal
gruppo o un corso dal gruppo — **non** cancellano le iscrizioni, perché con esse sparirebbero
progresso, tentativi dei questionari e attestati; per rimuoverle davvero si usa la scheda del corso.

**Un corso in bozza si assegna al gruppo senza iscrivere nessuno** (06/11, 0327): una bozza è un
corso non ancora finito, e nessuno vi è iscritto. Il tutor prepara intanto benvenuto, date dei
moduli e incontri del gruppo; **alla pubblicazione** vengono iscritti i membri dei gruppi a cui il
corso è assegnato, con l'«Iscrizione confermata» in coda. L'avviso dopo l'assegnazione lo dice
(«Corso assegnato. È in bozza: i membri saranno iscritti quando viene pubblicato.»), e anche la
scheda del gruppo («Un corso in bozza li iscrive quando viene pubblicato.»).

**Un corso a pagamento non si assegna a un gruppo** (06/11, 0323): chi entra nel gruppo verrebbe
iscritto senza pagare. Non compare fra i corsi da assegnare, con la riga «I corsi a pagamento non
si assegnano ai gruppi: non compaiono qui.» (solo se ne esiste almeno uno), e il server rifiuta
(«Un corso a pagamento non si assegna a un gruppo.»).

**Il tutor aggiunge al suo gruppo solo chi è già iscritto** a un corso del gruppo e non fa già
parte di un altro gruppo con un corso in comune, e **non iscrive** a nessun altro corso (29/10):
iscrivere è dell'admin. Sotto «Aggiungi al gruppo» la frase lo dice: «Puoi aggiungere gli
studenti già iscritti ai corsi del gruppo, purché non facciano già parte di un altro gruppo per lo
stesso corso.» (`GroupModel::candidati()`).

**Il codice identificativo** (26–27/12, 0647–0652) distingue i gruppi dello stesso corso che si
chiamano allo stesso modo, cioè le sue **edizioni**. È facoltativo: «Massimo 40 caratteri: lettere,
numeri e trattini, senza spazi.» Le lettere sono senza accento, e il controllo è nel browser e sul
server (`GroupModel::FORMATO_CODICE`); scrivendo, il campo suggerisce i codici già usati, al tutor
solo quelli dei suoi gruppi. **Unica è la coppia nome e codice** (`GroupModel::nomeUsato`), maiuscole
e spazi ai lati a parte: dal 30/10 al 26/12 lo era il solo nome. Lo staff legge «Giallo · FC-1-3» in
elenchi, menu, sessioni live, Agenda, report e file (`GroupModel::NOME_STAFF`); **allo studente il
codice non si mostra mai**. `tests/codice_gruppo.js`.

**Il tutor del gruppo deve avere il ruolo di tutor** (18/12, 0623): il server rifiuta chiunque altro
(«Il tutor del gruppo deve avere il ruolo di tutor.»), e nel menu un tutor disattivato ha
«(disattivato)» accanto al nome. Prima un tutor diventato supervisore restava registrato come tutor
del gruppo e poteva ancora porre le domande del giro del cerchio. `tests/tutor_del_gruppo.js`.

**La scheda del gruppo avvisa** quando un corso assegnato ha moduli già aperti per una data del corso
passata, senza una data del gruppo (26/12, 0646): succede ripetendo un corso con un gruppo nuovo. Solo
se la data era già passata quando il corso è stato assegnato.

**«avvisa il gruppo»** (28–31/12, 0668, 0686–0688), nella scheda del gruppo, apre una pagina per
scrivere un messaggio ai partecipanti:

- lo scrivono il tutor del gruppo e l'Amministratore, non il supervisore; fino a 300 caratteri, con
  una data di fine, proposta a una settimana. Niente email: «Lo vede solo chi entra in Pistacchio: per
  le cose urgenti avvisa anche in un altro modo.»;
- i partecipanti lo vedono **in cima a «I miei corsi»**, in giallo, finché non premono «Ho letto» o
  non passa la data;
- **uno solo per gruppo**. Si modifica e si toglie: cambiando il testo ricompare a tutti e le letture
  ripartono da zero, con la sola data restano. L'autore resta chi l'ha scritto;
- nella stessa pagina, una tabella dice chi l'ha letto e quando.

`GroupNoticeModel`, `tests/avviso_gruppo.js`.

Al telefono l'elenco dei gruppi è **una rubrica**: una riga per gruppo, in ordine alfabetico, con
il logo, il nome (porta ai dettagli) e «Tutor: … · N membri»; i comandi «Pagina del gruppo»,
«Report» ed «Elimina» stanno nel menu «⋯».

### Corsi e iscrizioni (`/admin/courses`)
Creazione, modifica, iscrizioni ed eliminazione sono dell'admin. Lo slug è generato dal titolo e
reso univoco in automatico. I contenuti (moduli, lezioni, questionari) restano nella scheda del
corso. La rimozione di un'iscrizione cancella progresso e attestato di quel corso: viene chiesta
conferma. **Il tutor** in Gestione corsi vede i corsi dei suoi gruppi; aprendone uno trova il suo
benvenuto da registrare e i suoi studenti, in sola lettura (vedi **Chi modifica cosa**).

**Le bozze non hanno iscritti** (06/11, 0327, Alessandro: «una bozza è il cantiere»; il corso «non
ancora aperto» lo fanno le date dei moduli). Prima uno studente iscritto a una bozza la vedeva in
«I miei corsi» e ne apriva pagina, lezioni, Bacheca ed «L'esperto risponde»: l'accesso guardava
solo l'iscrizione. Le regole:

1. **nessuna iscrizione a una bozza**: la regola sta nella funzione che iscrive
   (`EnrollmentModel::enrollMany`), quindi vale per ogni strada (a mano, gruppo, ingresso in un
   gruppo, importazione). L'iscrizione a mano si rifiuta («Il corso è in bozza: gli studenti si
   iscrivono quando viene pubblicato.»), e nella pagina della bozza, sotto «Iscritti», la stessa
   frase sta al posto di «Iscrivi». Una richiesta su un corso tornato in bozza non si approva
   («Il corso è in bozza: la richiesta si approva quando viene pubblicato.»);
2. **la bozza si assegna ai gruppi senza iscrivere nessuno** (vedi **Gruppi**);
3. **alla pubblicazione** vengono iscritti i membri dei gruppi assegnati, con la conferma in coda
   («Corso pubblicato: iscritti N membri dei gruppi a cui è assegnato.»,
   `EnrollmentModel::iscriviAllaPubblicazione`);
4. **un corso con iscritti non torna in bozza** («Il corso ha N iscritti: non può tornare in
   bozza.»).

Gli incontri di un corso in bozza seguono la stessa idea: vedi **Gli incontri di un corso in
bozza**. `tests/bozze.js` prova tutto, con la controprova del corso pubblicato.

**«A pagamento»** è la quarta modalità d'iscrizione (06/11): vedi **Corsi a pagamento (Stripe)**.
In «Gestione corsi» la colonna «Stato» dice «a pagamento»; a parità di stato si ordina
sull'etichetta mostrata, perché con `paid` il dato non cade più nell'ordine delle etichette.

**La descrizione è lunga al massimo 3.000 caratteri** (10/10), con il contatore sulla riga
dell'etichetta, allineato al bordo destro del campo: lo stesso della presentazione nel profilo e
della domanda all'esperto. `accessibilita.js` controlla il contatore in «Nuovo corso» e
«Modifica corso».

**L'obiettivo del corso e l'obiettivo del modulo** (11/10) sono due campi facoltativi, lunghi al
massimo **1.000 caratteri**, con lo stesso contatore. «Obiettivo del corso» sta in «Nuovo corso» e
«Modifica corso», subito prima della descrizione; «Obiettivo del modulo» in «Nuovo modulo» e
«Modifica modulo», subito prima di «Disponibile dal». Vuoti, restano NULL: i corsi e i moduli
creati prima restano senza finché qualcuno non lo scrive. Dove si vedono è più sotto, in
**L'obiettivo nella pagina del corso**. I limiti stanno in
`Admin\CourseController::MAX_OBJECTIVE_CHARS` e `ModuleController::MAX_OBJECTIVE_CHARS`; le
colonne arrivano con `2026_10_11_obiettivi.sql` e diventano TEXT con
`2026_10_11_obiettivi_html.sql`.

**Obiettivo e descrizione accettano qualche tag HTML scritto a mano** (11/10): `<p>`, `<br>`,
`<strong>`, `<b>`, `<em>`, `<i>`, `<u>`, `<ul>`, `<ol>`, `<li>` e `<a href="…">`. Gli altri
si tolgono tenendo il testo, e script, stili e gestori di eventi spariscono, come nelle lezioni.
Le regole stanno in `App\Core\TestoBreve`:

- **si salva quello che si scrive** e si ripulisce quando si mostra: riaprendo il campo il
  testo torna com'era, tag compresi;
- **gli a capo valgono come prima**: Invio va a capo, una riga vuota apre un paragrafo, e
  vicino a paragrafi ed elenchi non contano, così un elenco scritto su più righe non si riempie
  di righe vuote. Le descrizioni scritte prima, senza tag, si vedono come si vedevano;
- **il limite conta solo il testo visibile**, non i tag: i campi non hanno `maxlength`, che
  conterebbe anche quelli, e il contatore (`data-conta="testo"` in `quiz-open-count.js`) conta
  come il server. Oltre il limite dice «37 caratteri in più»;
- **oltre il limite il server rifiuta**, con una frase che dice di quanto («L'obiettivo del
  corso supera di 37 caratteri il limite di 1.000.»), e ripropone il modulo con quello che era
  stato scritto. Non taglia: un taglio porterebbe via la fine del testo senza avvisi. Un
  salvataggio rifiutato per un'altra ragione (il titolo mancante) il testo non lo ripropone,
  come prima;
- sotto ciascun campo c'è **«Tag HTML consentiti»**: un clic apre l'elenco dei tag sulla stessa
  riga, subito dopo («Tag HTML consentiti: <strong>, <em>, <u>, <ul>, <ol>, <li>, <a href="…">.»),
  e un secondo clic lo richiude. È un `details`, senza JavaScript; è un comando, quindi neutro
  come «Mostra». Dove il browser non conosce `::details-content` l'elenco si apre sulla riga sotto.
  Sta attaccato al suo campo, a 5 px come un'etichetta (0182), ed è scritto a 0,85 rem, più
  piccolo degli aiuti sotto i campi (13/10). `accessibilita.js` lo apre e lo
  richiude con il clic vero su ogni pagina che lo ha, e controlla che stia più vicino al suo campo
  che a quello dopo.

La descrizione si vede con i suoi tag nella pagina del corso e, intera, nel catalogo; gli
estratti di «I miei corsi» e del catalogo restano testo semplice (`CourseModel::estratto()`).
Il capolettera sta sul primo paragrafo, e solo se la descrizione comincia con un paragrafo.
`tests/testo_breve_test.php` prova tag, a capo, conto e frasi; `permessi.js` salva in tutti e
tre i campi un testo pieno con un grassetto e uno oltre il limite, e guarda la descrizione nella
pagina del corso; `accessibilita.js` controlla che il contatore conti il testo e non i tag.

**Nelle schede dei corsi la descrizione è un estratto** con i tre puntini, lo stesso in «I miei
corsi» e in «Esplora corsi» (`CourseModel::estratto()`). Nel catalogo lo studente non è ancora
iscritto e la pagina del corso non la può aprire, quindi sotto l'estratto c'è **«Leggi tutto»**,
che apre la descrizione intera dentro la scheda; «Chiudi», sotto il testo, la richiude (10/10).
I due comandi stanno attaccati al testo, e il numero delle lezioni con il pulsante sta staccato,
con lo spazio e senza linea.

**Il blocco finale sta in fondo alla scheda** (06/11, 0331, variante B): il numero di lezioni, o il
prezzo di un corso a pagamento, con il pulsante. Nelle schede della stessa riga i pulsanti
finiscono alla stessa altezza, qualunque sia la lunghezza di descrizioni ed etichette; lo spazio
libero va fra la descrizione e il blocco (`.catalogo-fondo`, con `margin-top: auto` in una scheda
a colonna). In una colonna flessibile i margini non si fondono, quindi quelli della descrizione
sono azzerati: le distanze dentro la scheda sono quelle di prima, al pixel (8 px dalla testata,
almeno 22 px fino al blocco, 18 px fra la riga e il pulsante). Al telefono non cambia niente.
`accessibilita.js` controlla i pulsanti allineati e la distanza minima. Nei corsi a pagamento il
blocco è il solo pulsante diviso, prezzo e «Iscriviti» (0336, 0341; vedi **Corsi a pagamento
(Stripe)**), a 22 px dal testo. L'etichetta della modalità «Aperta» è «iscrizione gratuita»
(0334; prima «iscrizione libera»).
È un `details`, senza JavaScript. `accessibilita.js` controlla nel catalogo che una descrizione
lunga non si veda intera da chiusa, che aperta si legga tutta, e che il comando stia più vicino al
testo che alle lezioni.

**Il messaggio della richiesta di iscrizione** — «Due righe su di te (facoltativo)», nel
catalogo sotto un corso con l'iscrizione su richiesta, che lo staff legge nella tabella delle
richieste in «Modifica corso» — è lungo al massimo **1.000 caratteri** (10/10, prima 500), con lo
stesso contatore. Il limite sta in `EnrollmentRequestModel::MAX_MESSAGE_CHARS`; la colonna è
larga altrettanto dalla migrazione `2026_10_10_richiesta_iscrizione.sql`. `accessibilita.js`
controlla il contatore nel catalogo quando c'è un corso su richiesta, e altrimenti lo dice e salta.

### Ruoli (`/admin/permissions`)
**Impostazioni › Ruoli** (26/10, Alessandro) dice che cosa fa ogni ruolo: per ciascuno, in
elenco, quello che fa sempre, e sotto i suoi interruttori con la casella. Ha preso il posto della
matrice dei permessi, che diceva che i permessi si cambiavano da lì: non era vero per circa metà
dei controlli, che guardavano il ruolo e ignoravano le caselle, e alcune caselle non le leggeva
nessuno. **Un interruttore deve fare davvero quello che dice**: per questo sono pochi, e ciascuno
è rispettato da tutte le pagine e le azioni che tocca.

Il **nucleo fisso** sta in `App\Auth\Ruoli::NUCLEO`. Gli **interruttori**:

| Ruolo | Interruttore | Acceso | Spento |
|---|---|---|---|
| Tutor | Membri dei gruppi | aggiunge al suo gruppo gli studenti già iscritti a un corso del gruppo che non sono in un altro gruppo con lo stesso corso, senza iscriverli ad altri corsi, e toglie i membri | i membri li gestisce solo l'admin, e il tutor li vede |
| Assistente | Report | report di corso, studente e gruppo, Griglia, Studenti fermi, fruizione, report degli incontri e attestati degli studenti dei suoi tutor | nessuno di questi, e il menu «Report» sparisce |
| Assistente | Tentativi dei questionari | apre i tentativi, con tutte le risposte; vale solo con «Report» acceso | nei report vede i punteggi, non il tentativo |
| Assistente | Incontri | vede in Sessioni live, Agenda e calendario gli incontri dei gruppi dei suoi tutor, ci entra senza risultare presente, ne legge le presenze se «Report» è acceso | non li vede |
| Studente | Proposte in Bacheca | propone risorse e racconta come le ha usate | legge e salva, non propone né racconta; quello che aveva proposto resta |

Gli interruttori stanno in `settings` (`ROLE_*`): spento vale solo `'0'`, e senza riga sono
accesi, com'era prima del 26/10. La pagina la apre solo il **ruolo** `admin`. La tabella
`role_permissions` non c'è più (tolta il 16/11, 0369). `tests/ruoli_test.php` prova la
regola, `permessi.js` ogni interruttore acceso, spento e nelle combinazioni.

#### «Amministratore» (06/11, 0325)

In tutti i testi che si leggono — pagine, avvisi, testi del pannello, descrizioni delle email,
installazione — «admin», «amministratore», «amministratori» e «amministrazione» sono diventati
**«Amministratore»**, con il singolare e l'articolo adattati: l'Amministratore è uno solo. Anche
l'etichetta del ruolo («Admin» → «Amministratore») in Utenti, elenchi, file scaricati e report.
Restano com'erano il titolo «Amministrazione» nella barra laterale (è la zona del menu, non la
persona) e tutto ciò che non si legge: il ruolo `admin`, gli indirizzi `/admin/…`, i nomi delle
classi, i commenti. Questo manuale usa ancora spesso «admin» per brevità.

#### Il supervisore (30/10)

Un ruolo che **aiuta l'admin a costruire i corsi**, e lavora **solo sui corsi in bozza**
(migrazione `2026_10_30_supervisore.sql`). Nel suo nucleo: `course.create`, `course.build` (apre
la scheda del corso) e `settings.welcome` («Video di benvenuto»). Non ha `course.edit`, che per il
tutor apre anche gli incontri, né `course.welcome`, che vale per tutti i corsi.

- `CourseRights::canEdit` risponde sì all'admin, e al supervisore se il corso è in bozza
  (`bozzaDelSupervisore`): tutte le pagine di moduli, lezioni, materiali, video, H5P,
  questionari, domande e verifica finale passano da lì. Nei corsi in bozza può anche eliminare.
- **I corsi pubblicati li legge, non li modifica** (dal 06/11, 0358; prima per lui non
  c'erano). «Corsi» gli mostra tutti i corsi; «Gestione corsi» solo le bozze, che modifica. Il
  catalogo gli è chiuso, perché da lì si iscriverebbe a un corso pubblicato.
- **Non pubblica**: la casella «Pubblicato» è spenta, con «Il corso lo pubblica l’Amministratore», e un
  corso creato o salvato da lui resta in bozza. Non elimina un corso, non iscrive studenti; nella
  scheda del corso non vede iscritti, richieste e report.
- Il suo menu: «Corsi», «Report», «Bacheca», «Gestione corsi», «Gruppi», «Impostazioni» (solo
  «Video di benvenuto» e «Informazioni»), «Profilo». I supervisori possono essere più d'uno.

**Subito sotto l'admin (06/11, 0354–0356).** Alessandro: il supervisore è di supporto
all'admin, e ha tre capacità in più, sempre accese e per tutti i corsi, anche pubblicati:

- **Report** (0354, `report.view`): tutti, come l'admin. `StudentScope::tutorIds()` gli dà il
  perimetro di tutti; da lì passano report, fruizione dei video, presenze agli incontri, file
  scaricati e l'apertura dei tentativi dal report di uno studente, in sola lettura.
- **Gruppi** (0355, `group.manage`): crea e gestisce tutti i gruppi — dati, tutor responsabile,
  membri (che vengono iscritti ai corsi del gruppo), corsi assegnati anche pubblicati, date dei
  moduli. **Eliminare un gruppo** ha un permesso suo, `group.delete`, solo dell'admin. La pagina
  del gruppo dei partecipanti (`/gruppi/…`) resta di membri, tutor del gruppo e admin, e i
  collegamenti «vai al gruppo» e «Pagina del gruppo» si vedono solo a chi la apre.
- **Bacheca** (0356, `board.manage`): risorse, proposte degli studenti e categorie di ogni
  corso. Ci arriva dalla voce «Bacheca» del menu, che apre la pagina **«Bacheca»**
  (`/bacheca/corsi`: tutti i corsi con stato, categorie, risorse e proposte da valutare); le
  categorie di un corso hanno una pagina loro, **«Categorie della bacheca»**
  (`/bacheca/corsi/{id}/categorie`), raggiungibile da «Gestione categorie» nella bacheca, dove
  le azioni tornano (campo `torna`). Con la 0356 il ritorno al corso e il nome del corso nella
  barra laterale erano nascosti dove non apriva il corso (`BachecaScope::apreIlCorso`); dalla
  0358 li apre tutti, e i collegamenti ci sono.

**Legge i corsi pubblicati (06/11, 0358).** Una regola sola decide chi apre i contenuti di un
corso senza esserne iscritto, `CourseRights::leggeIlCorso`: staff e supervisore, in tutti i
corsi (prima sei punti dicevano «staff, e il supervisore solo nelle bozze»: pagina del corso,
lezioni, materiali, video, file H5P, questionari). Modificare resta legato alla bozza
(`canEdit`). Le due azioni che scriverebbero a suo nome gli sono chiuse lato server, **in tutti i
corsi, anche nelle bozze**: l'**invio di un questionario** (le domande si vedono con le risposte
spente e «Sola lettura: le risposte non si inviano.» al posto di «Invia») e **«Segna come
fatta»**. Le altre non scrivono già per chi non è iscritto: fruizione dei video, benvenuto del
tutor, domande, tre parole, visita dell'obiettivo, «tieni da parte» della Bacheca, punteggi H5P
(gli esercizi H5P si provano, in anteprima).

**Dal 13 al 15/11.** Nella bacheca di un corso è accesa una sola voce del menu, quella del ramo
del corso (0363), e la pagina «Bacheca»/«Bacheche» di tutti i corsi è stata tolta (0365): il
supervisore arriva a ogni bacheca dal ramo del corso, e in «Corsi» la scheda dice «N da valutare
in bacheca». **La bozza è presso qualcuno** (0366, vedi **La bozza e il suo passaggio**). **Gestisce
gli studenti** (0367, permesso `student.manage`): «Utenti» nel suo menu mostra solo gli studenti;
li crea (il ruolo è fisso), li importa da file, ne modifica dati, stato e gruppi, manda la
password temporanea e li elimina. Lo staff non lo vede e non lo tocca («Puoi gestire soltanto
gli studenti.»); l'elenco da scaricare resta dell'Amministratore.

Non pubblica, non elimina corsi né gruppi, non gestisce lo staff, le iscrizioni dalla scheda del
corso, gli incontri, gli attestati e le domande.

`tests/supervisore.js` lo prova (vedi **Test**).

## Sicurezza dei form (CSRF)

Ogni richiesta POST deve includere il token di sessione (`App\Core\Csrf`), verificato dal
Router prima di invocare il controller; una richiesta senza token valido riceve **419** e non
produce alcun effetto. Nelle view il campo si inserisce con `<?= Csrf::field() ?>`. Il token
viene rigenerato a ogni login e logout, insieme all'id di sessione.

**L'eccezione: le POST da un servizio esterno** (06/11). Gli avvisi di Stripe arrivano da Stripe,
non da un modulo della piattaforma, e il token non lo hanno: la rotta si registra con
`Router::postEsterna()`, che salta il controllo del token e quello del corpo «non modulo» (gli
avvisi sono JSON). Chi la riceve ne verifica da sé la provenienza: per Stripe, la firma (vedi
**Corsi a pagamento (Stripe)**). È l'unica rotta così.

## Sicurezza: sessioni e file

Le correzioni della verifica di sicurezza del 13/10, ciascuna con la sua prova in `permessi.js`.

**Lo stato dell'account si legge a ogni richiesta.** Ruolo e stato si leggevano solo
all'accesso: un tutor passato a studente continuava a vedere i report, e un account disattivato
restava collegato finché non usciva da solo. Ora la query che `Auth::guardSession()` faceva già
(il controllo del cambio password) porta anche `is_active` e `role`: chi è stato disattivato
esce alla richiesta dopo, con l'avviso «Questo account è stato disattivato» nella pagina
d'accesso; chi ha cambiato ruolo resta dentro con i permessi nuovi.

**I file consegnati hanno il tipo deciso dal server, mai dal contenuto.** Il video caricato
sul server usciva con il tipo dedotto dal contenuto: un `.mp4` che dentro era una pagina HTML
veniva consegnato come pagina, con l'indirizzo della piattaforma, e il suo codice girava con la
sessione di chi lo apriva. Ora il tipo viene dall'estensione già controllata al caricamento
(`video/mp4`, `video/webm`, `video/quicktime`), `App\Core\FileStream` lo pretende da chi
chiama e manda sempre `X-Content-Type-Options: nosniff`. Allegati, immagini, foto, copertine,
loghi e audio del benvenuto erano già così. E il video, come gli allegati, non si scarica più
da un modulo ancora chiuso.

**I tentativi di accesso hanno un limite** (`App\Core\TentativiAccesso`, tabella
`login_failures`). Si potevano provare password a ripetizione sullo stesso account. Ora:

- **5 password sbagliate per lo stesso indirizzo, nell'arco di un'ora, bloccano l'account per
  un'ora** (13/10, Alessandro), da qualunque IP arrivino. L'avviso a schermo cambia con i
  tentativi: le prime due volte «Email o password non corretti.»; la terza e la quarta aggiunge
  «Ancora 2 tentativi, poi l'account si blocca per un'ora.» (poi «Ancora 1 tentativo»); alla
  quinta «Per sicurezza l'account è bloccato per un'ora: la password è stata sbagliata 5 volte.
  Riprova fra 60 minuti, oppure reimposta la password con «Password dimenticata?».». Durante il
  blocco nemmeno la password giusta apre, e i tentativi non si contano: il blocco finisce
  un'ora dopo la quinta, e si riparte da zero.
- **Si sblocca prima** reimpostando la password dal link dell'email, o quando l'admin manda una
  password temporanea dalla scheda dell'utente. Chi entra con la password giusta azzera i suoi
  errori.
- **50 password sbagliate dallo stesso IP in un quarto d'ora** fermano quell'IP, qualunque
  indirizzo provi: è il limite contro chi prova tanti account, più alto perché dietro lo stesso
  IP possono esserci più persone.

Contano solo le password sbagliate, e gli indirizzi che non esistono ricevono gli stessi avvisi,
per non dire quali sono registrati. Un rovescio da sapere: chi conosce l'indirizzo di qualcuno
può bloccargli l'account per un'ora sbagliando apposta; resta aperta la reimpostazione della
password. `tests/accesso_test.php` prova i conti e gli avvisi, `permessi.js` il giro vero dalla
pagina d'accesso fino allo sblocco con la reimpostazione.

**Il cookie di sessione è protetto** (`App\Core\Sessione`, anche nella procedura di
installazione): **HttpOnly**, così JavaScript non lo legge; **SameSite=Lax**, così un altro sito
non lo manda con le sue richieste nascoste (Lax e non Strict: con Strict chi apre un link da
un'email arriverebbe senza sessione); **Secure** quando la piattaforma è in https, cioè la
richiesta lo è o `APP_URL` comincia con `https://` — in locale, in http, resta spento. E la
modalità rigida di PHP: un identificativo di sessione che non ha creato lui non viene accettato.

**Una sessione dura due ore e mezza senza richieste** (09/12, 0572, `Sessione::DURATA`, 9000
secondi). Prima la durata la decideva il PHP del server: su SupportHost 24 minuti, e
l'Amministratore, tornato da un Meet di 75 minuti, si ritrovava alla pagina di accesso. Le sessioni
stanno in `storage/sessions` (esclusa da GitHub, con il suo `.gitkeep`), non nella cartella
comune del server: sul server la cartella va chiusa con `chmod 700 storage/sessions`, perché i
nomi dei file contengono gli identificativi delle sessioni. Se la cartella non è scrivibile
resta quella del server, dove la pulizia del server può chiudere le sessioni prima (su
SupportHost dopo 24 minuti): lo si vede perché `storage/sessions` resta senza file `sess_…`. Il cookie `PHPSESSID` non ha scadenza:
la sessione scade sul server, dall'ultima richiesta. `tests/sessione_durata_test.php`.

**Lo studente è collegato da un dispositivo alla volta** (09/12, 0570–0571, alla maniera di
Moodle con il limite a uno). Ogni accesso di uno studente scrive un segno nuovo in
`users.session_token` e ne tiene la copia nella sessione; quando le due non coincidono più
(`Auth::apertaAltrove()`), l'account è entrato da un altro dispositivo: alla pagina dopo la
sessione vecchia esce con «Sei uscito perché il tuo account è entrato da un altro dispositivo. Se
non sei stato tu, dopo l'accesso cambia la password.», e le richieste degli script ricevono 401.
Lo staff può restare collegato da più dispositivi. L'accesso alternato con le stesse credenziali
non si può impedire, e va bene così (Alessandro). `tests/sessione_unica.js`.

**Nessun altro sito incornicia la piattaforma** (`App\Core\Intestazioni`, anche nella
procedura di installazione). Prima un sito esterno poteva mostrare una pagina dell'admin dentro
la sua, trasparente sotto un suo pulsante, e il clic finiva sul comando vero (clickjacking).
Ogni pagina manda `Content-Security-Policy: frame-ancestors 'self'` e, per i browser vecchi,
`X-Frame-Options: SAMEORIGIN`. Se un giorno la piattaforma dovesse comparire dentro un altro
sito (per esempio il sito dell'organizzazione), quel sito va aggiunto qui. I video di YouTube,
Vimeo e Bunny non c'entrano: la regola dice chi può incorniciare noi, non chi incorniciamo noi.

**I CSV non contengono formule** (`Csv::cella()`). Un testo che comincia con `=`, `+`, `-` o `@`
è una formula per Excel e LibreOffice, che la eseguono aprendo il file: un nome come
`=HYPERLINK(...)` diventava un collegamento nel foglio dell'admin. Ora esce con un apostrofo
davanti, che lo fa leggere come testo (e resta visibile). Numeri, percentuali e telefoni —
cifre, spazi e punteggiatura, senza lettere — escono come prima. Il foglio di calcolo (.xlsx)
non ne aveva bisogno: scrive i testi come testo. `tests/csv_test.php` prova le celle,
`permessi.js` le intestazioni e il CSV vero degli utenti.

**Robustezza** (16–17/10), ciascuna con il suo test:

- **Il testo fisso di una rotta vale solo per se stesso** (`router_test.php`): il punto di
  `/calendario/{token}.ics` valeva un carattere qualunque, e il calendario rispondeva anche a
  indirizzi storpiati.
- **I file consegnati a pezzi** (`filestream_test.php`): `Range: bytes=-N` dà gli ultimi N byte;
  un file mancante risponde 404, uno illeggibile 500 con la causa nel log.
- **Il `.env` si legge anche con il BOM** che il Blocco note di Windows aggiunge (si perdeva la
  prima riga) e con una virgoletta sola nel valore (`env_test.php`).
- **L'installer è chiuso anche se c'è il `.env`** (`installer_test.php`).
- **Niente SVG**: nessun campo di caricamento accetta un SVG, nemmeno rinominato `.png`
  (`svg_test.php`).

**La revisione del codice del 29/10**, prima della produzione (quattro revisori separati, poi
ogni rilievo verificato sul codice). Le correzioni, ciascuna con la sua prova:

- **Gli indirizzi nelle email senza `APP_URL`** (`App\Core\Url::base`, `url_test.php`): usavano
  l'host dichiarato da chi faceva la richiesta, quindi un link di reimpostazione della password
  poteva puntare a un altro sito. Ora l'host della richiesta vale solo per uno di sviluppo sul
  proprio computer (`localhost`, `127.0.0.1`, `[::1]`, `*.test`, `*.localhost`); altrimenti
  `localhost` e una riga nel log. In produzione `APP_URL` va compilato.
- **Allegati di un corso altrui**: un tutor che indicava una lezione inesistente arrivava agli
  allegati di qualunque corso. Ora chi non è admin riceve 404 quando il corso non si trova, e il
  materiale deve essere della lezione dell'indirizzo.
- **La registrazione ripetuta** di un indirizzo mai confermato prende nome e password
  dell'ultima, il link di prima non vale più, e ha il limite del rinvio.
- **Recupero della password e rinvio della conferma** vanno all'indirizzo salvato, non a quello
  scritto (il database ignora gli accenti nei confronti).
- **Il fuso del database**: ogni connessione imposta `time_zone` sullo scarto orario di PHP
  (`fuso_orario_test.php`). Su un MySQL in UTC le aperture dei moduli e «Entra» arrivavano in
  ritardo.
- **Gli inviti un giro alla volta** (`GET_LOCK`, vedi **Importazione di utenti**).
- **Un utente che ha creato incontri** non si elimina, con la ragione.

**La scansione con Semgrep del 27/12** (0658): 73 segnalazioni, un solo punto da rafforzare. Dopo
l'emissione o la revoca di un attestato si torna solo a due pagine note, e il link Meet scritto a mano
accetta solo `https`. `tests/indirizzi_sicuri.js`.

## Sessioni live (Google Meet)

Una sessione live è un incontro collegato a un **modulo di corso** e/o a un **gruppo**. **Chi è
atteso lo dice una regola sola** (25/10, `LiveSessionModel::atteso()`), usata da elenco, ingresso,
pagina della lezione, inviti, promemoria, report e Griglia del corso:

- **con un gruppo**, con o senza modulo, i membri del gruppo. Il modulo è il tema, e decide da
  quando lo studente vede l'incontro. Prima, con modulo e gruppo, si sommavano gli iscritti al
  corso e il gruppo, e l'incontro di una classe arrivava a tutte le altre, link Meet compreso;
- **con il solo modulo**, cioè tutto il corso, gli iscritti al corso che si sono iscritti prima
  della fine dell'incontro e che, quando l'incontro è stato creato, non avevano ancora finito il
  corso. Per gli altri l'incontro è «non previsto»: non lo vedono e nella Griglia non risultano
  assenti.

Le sessioni si
gestiscono da `/live`; gli studenti vedono solo quelle che li riguardano. **L'admin** crea e
gestisce tutti gli incontri, compresi quelli di tutto il corso. **Il tutor** (25/10) vede, crea e
gestisce solo gli incontri dei suoi gruppi: il gruppo è obbligatorio, il modulo è il tema; il
tutor di un'altra classe dello stesso corso non li trova nell'elenco, nella pagina né nei report.
**L'assistente**, con l'interruttore «Incontri», vede quelli dei gruppi dei suoi tutor in sola
lettura e ci entra senza risultare presente. **Un incontro si apre solo se è nel proprio
elenco** (17/10, `LiveScope`): prima un tutor apriva l'incontro del gruppo di un collega
scrivendo l'indirizzo, e riceveva il link Meet.

**Chi partecipa vede i riquadri dell'Agenda** (20/10), non la tabella dello staff: «In programma»
dal più vicino e «Concluse» chiuse come lo Storico, dal più recente. Nel riquadro data e orario,
titolo, corso e modulo o gruppo, «Si entra da 15 minuti prima» sotto il titolo; a destra solo i
comandi: «Aggiungi al calendario» finché l'incontro non è cominciato e, per ultimo, «Entra» nella
finestra d'ingresso. Lo staff tiene la tabella.

### L'elenco delle sessioni (30/10)

Al computer è una tabella ordinabile con le colonne **Quando**, **Stato** (In programma, In
corso, Conclusa), **Titolo** (fino al 30/11 «Sessione»), **Corso**, **Gruppo** (dal 24/11 in due
colonne, ordinabili) e **Accesso**, e in fondo, su una riga, i comandi «Modifica» ed «Elimina»
(dal 06/12, 0557). Senza link l'accesso dice «Impossibile senza link»; da dove viene il link è
scritto nella pagina dell'incontro (la colonna «Link Meet» è stata tolta il 29/12, 0674). Se
l'incontro finisce in un altro giorno, «Quando» lo dice: «fine il …». **«Entra»** è un
pulsante verde della misura del testo. Delle concluse si vedono le ultime cinque, con «Mostra
tutte» (22/11).

Al telefono (sotto i 50 rem di spazio) l'elenco è diviso: prima le **Prossime**, dalla più
vicina, poi le **Concluse**, chiuse, dalle più recenti; nelle concluse «Accesso» non c'è. I
comandi per ordinare al telefono non ci sono: l'ordine fisso fa il loro lavoro.

### Gli incontri di un corso in bozza (06/11)

Un incontro su un modulo di un corso in bozza **non è ancora di nessuno studente** (0328): la
regola sola di chi è atteso (`LiveSessionModel::atteso()`) lo esclude finché il corso non è
pubblicato. Valgono elenco, ingresso e link Meet, Agenda e calendario, inviti, promemoria,
presenze e Griglia. Nella pagina del gruppo «Prossimo incontro del gruppo» e «Ci sarò» lo saltano
per i partecipanti; il tutor del gruppo e l'Amministratore lo vedono, perché lo preparano.

Finché il corso è in bozza nessun invito parte; nel riquadro «Inviti» si legge «Il corso è in
bozza: gli inviti vengono inviati automaticamente quando viene pubblicato.».

### Gli inviti partono da soli (06/12, 0555)

Il pulsante «Invia inviti» non c'è più. L'invito parte quando l'incontro viene creato o
modificato, e a ogni giro di `bin/avvisi` (ogni 15 minuti) a chi è diventato atteso dopo: entrato
nel gruppo o nel corso, o con il corso pubblicato. Chi l'ha ricevuto sta nella tabella
`live_session_invites` (migrazione `2026_12_06_inviti_incontri.sql`: gli attesi degli incontri
già invitati con il vecchio pulsante risultano invitati). Il riquadro «Inviti» dice quanti
l'hanno ricevuto. Promemoria, cambio di orario e annullamento vanno a chi ha ricevuto l'invito.

**Un invito solo** (25/12, 0633): se gli inviti da mandare a una persona sono più di uno, parte una
email sola con tutte le date e un file `.ics` che le contiene tutte («Invito a più incontri»). Vale
per gli incontri ripetuti e per chi entra in un gruppo o in un corso con più incontri in programma.
**Chi è stato importato da un file riceve l'invito dopo «Il tuo accesso»** (29/12, 0671), al giro
successivo: prima poteva arrivargli prima della password. Il promemoria segue l'invito.

**Il link Meet si vede solo dentro Pistacchio** (Alessandro): invito, promemoria, cambio di
orario e file del calendario portano alla pagina dell'incontro, dove lo studente entra con
«Entra», che segna la presenza. Il segnaposto `{link_meet}` esce dall'elenco dei segnaposto; nei
testi personalizzati vale la pagina dell'incontro.

### Gli incontri di un modulo non ancora aperto (06/12, 0554)

Un incontro su un modulo che per lo studente non è ancora aperto si vede in Agenda e in Sessioni
live, senza link, con «Si apre con il modulo *…* il … alle …»; nella vista a mese è una pillola a
righe con il bordo, non un collegamento, e la legenda dice «Si apre con il rispettivo modulo».
`tests/incontri_modulo_chiuso.js`.

### Per chi è l'incontro, e se conta (27/12, 0662)

In «Nuova sessione live» e in «Modifica sessione», sotto modulo e gruppo, **una frase sola** dice per
chi è l'incontro e se conta per completare il corso, e cambia con la scelta (`sessione-gruppo.js`):
per esempio «L'incontro è per il gruppo Giallo e conta per completare il corso.». Avvisa anche se
senza un gruppo l'incontro conterebbe per tutte le edizioni, e se il corso del modulo non è assegnato
al gruppo. Non blocca niente. Quali incontri contano è scritto in **Quando un corso è completato**.

### Le date sbagliate (15/12, 0612)

Una sessione **non può iniziare oltre due anni da oggi né durare più di 24 ore**: una fine scritta nel
2206 la lasciava «In corso» per 180 anni. L'errore compare subito sotto il campo, senza perdere quanto
scritto, e il server rifiuta comunque. Vale per chiunque crei o modifichi. `tests/sessione_date.js`.

### «Ripeti l'incontro» (25/12, 0633)

In «Nuova sessione live» la casella «Ripeti l'incontro» crea più incontri in una volta, alla stessa
ora, sul modello di Zoom:

- **ogni 1–12 giorni, settimane o mesi**; la settimanale in uno o più giorni, la mensile nello stesso
  giorno del mese o nella stessa settimana («il secondo giovedì»);
- **finisce** dopo un numero di incontri o entro una data: al massimo 60 date, non oltre due anni;
- prima di creare **si vedono le date**, e si toglie la spunta a quelle che non vanno. Senza
  JavaScript i campi sono tutti visibili e si creano tutte le date.

Ogni incontro ha il suo link Meet, e l'ora resta la stessa quando cambia l'ora legale. Gli eventi su
Google si creano uno dopo l'altro (`MeetCalendar::createEvents`), poi gli incontri si salvano tutti
insieme; se Google rifiuta restano senza link, e la pagina lo dice. Le date le calcola sempre il server
(`App\Core\Ricorrenza`), anche quelle mostrate nella pagina (`/live/ricorrenza`). Li creano
l'Amministratore e, per i suoi gruppi, il tutor.

**Spostare o eliminare anche i successivi** (29/12, 0673, `App\Core\SerieIncontri`). In «Modifica
sessione» c'è la casella «Sposta anche i N incontri successivi», sotto «Elimina sessione» «Elimina
anche i N incontri successivi», tutte e due spente all'inizio. Lo spostamento è lo stesso per tutti,
nella data e nell'ora, e un incontro già spostato da solo conserva la sua differenza. Agli invitati
parte **una email sola** a testa, con tutte le date. Gli incontri di una serie sono collegati da
`live_sessions.serie`.

`tests/ricorrenza_test.php`, `tests/sessioni_ripetute.js`, `tests/serie_incontri.js`.

### Come nasce il link Meet
Alla creazione della sessione l'applicazione crea un evento su Google Calendar chiedendo
contestualmente una conferenza Meet (`conferenceData.createRequest`, con
`conferenceDataVersion=1`) e salva `google_event_id` e `meet_link`. Modificando la sessione
l'evento viene allineato; eliminandola, l'evento viene rimosso dal calendario.

**Gli studenti non sono invitati all'evento di Google** (dal 06/12, 0555): gli eventi nuovi
nascono senza invitati, e gli inviti li manda Pistacchio. Perché gli studenti entrino nella
riunione senza essere fermati, nell'account Google l'accesso alle riunioni va impostato su
«Aperto». Gli eventi creati prima restano come sono. Restano anche, dal 25/10,
`guestsCanSeeOtherGuests` e `guestsCanInviteOthers` a `false`: con gli studenti invitati
all'evento, com'era fino al 06/12, ognuno vedeva le email degli altri.

**Se Google non è configurato o risponde con un errore, la sessione viene salvata lo stesso**:
l'utente riceve un avviso e può incollare un link Meet creato a mano, oppure riprovare la
sincronizzazione dalla scheda della sessione. Un link inserito manualmente ha la precedenza e
scollega la sessione da Google.

### Configurazione
1. Nel progetto Google Cloud, abilita la **Google Calendar API** e crea un **account di
   servizio**; scarica la chiave in formato JSON e mettila **fuori dal document root**.
2. Nella Admin console di Google Workspace, sezione *Sicurezza → Controllo delle API →
   Delega a livello di dominio*, autorizza il **Client ID** dell'account di servizio per lo
   scope `https://www.googleapis.com/auth/calendar`.
3. Compila le variabili in `.env`:
   ```
   GOOGLE_SERVICE_ACCOUNT_JSON=/percorso/protetto/credenziali.json
   GOOGLE_IMPERSONATE_EMAIL=corsi@tuodominio.it
   GOOGLE_CALENDAR_ID=primary
   GOOGLE_CALENDAR_TIMEZONE=Europe/Rome
   ```

`GOOGLE_IMPERSONATE_EMAIL` è l'utente Workspace per conto del quale l'account di servizio
crea gli eventi: **senza delega Google non genera il link Meet**, e l'evento verrebbe creato
"nudo". Se lo scope non è autorizzato, Google risponde `403 Insufficient Permission`: il
messaggio viene mostrato per intero nella scheda della sessione.

Il client è scritto in casa (`app/Core/Google/`), senza dipendenze: firma una JWT RS256 con
`openssl`, la scambia per un access token (flusso JWT bearer) e chiama le API REST con cURL.
Il token viene riusato per tutta la durata della richiesta.

### Presenze
L'ingresso passa da un link interno (`/live/{id}/join`): la piattaforma registra `joined_at`
e reindirizza al Meet. Il primo ingresso è quello che conta — riaprire il link non lo
sovrascrive — e lo staff che entra non compare fra i presenti. Il tutor può correggere il
registro dalla scheda della sessione, anche a sessione conclusa; l'origine del dato resta
distinguibile (`platform` o `manual`). Il numero di sessioni seguite compare nel report del
singolo studente.

Nota: l'ingresso tracciato certifica l'apertura del link dalla piattaforma, non l'effettiva
permanenza nella riunione. Per il dato reale di partecipazione servirebbe la Reports API di
Google Workspace, che richiede scope aggiuntivi ed è disponibile solo a sessione conclusa.

## Protezione dei video (Bunny Stream)

Un video caricato su Bunny si guarda con un **indirizzo firmato e a scadenza**: l'embed porta
un token calcolato dal server (`App\Core\BunnyToken`) a partire dalla chiave della libreria,
e senza quel token Bunny risponde **403**. Vale anche per il flusso `.m3u8` chiesto da fuori.

Gli interruttori da accendere su Bunny sono due e **non sono la stessa cosa**: la *Embed View
Token Authentication* sta nelle impostazioni della Video Library ed è quella che serve qui;
la *CDN Token Authentication* sta sulla Pull Zone ed è una cintura in più. La chiave non va
mai nel repository: si incolla in **Amministrazione → Bunny Stream**, che la salva in tabella.

## Ripresa del video e tempi di fruizione

Lo studente che rientra in una lezione già cominciata trova sulla copertina due pulsanti
della stessa larghezza — **Riprendi da hh:mm:ss** e **Guarda dall'inizio** — invece del solo
play. La soglia è 30 secondi: sotto, "riprendere" non avrebbe senso.

La piattaforma registra anche **quanto di ogni video è stato davvero guardato**, non solo il
punto più avanzato: il player manda gli intervalli visti, che vengono fusi in scrittura, così
rivedere due volte lo stesso minuto conta una volta sola. Il risultato sta nel report
*Fruizione dei video*, per studente e per lezione.

Due difese contro i tempi gonfiati: un **tetto di plausibilità** (nessuno può dichiarare più
di 2,5 volte il tempo realmente trascorso, più 30 secondi di tolleranza), e il fatto che il
tempo trascorso si calcola **in SQL** con `TIMESTAMPDIFF`, perché l'orologio di PHP e quello
di MySQL possono stare su fusi diversi.

**Resta un dato dichiarato dal client.** Nessun controllo lato server può renderlo
infalsificabile: serve a rendicontare lo studio di chi studia, non a inchiodare chi bara.

**La durata del video la dice il lettore** (10/12, 0575). Il lettore la manda a ogni salvataggio
(`lesson_video_progress.duration_seconds`), letta dal file: per un video caricato sul server
appena si apre, per Bunny e Cloudflare con ogni avanzamento. La lezione non ha più una durata
scritta a mano: il campo «Durata (secondi)» e la colonna `lessons.duration_seconds` sono stati
tolti (migrazione `2026_12_10_lezioni_senza_durata.sql`), perché nessuna lezione la usava e,
scritta sbagliata, avrebbe falsato le percentuali. La pagina «Fruizione del video» prende la
durata più lunga dichiarata dal lettore e la scrive nel sottotitolo («Il video dura 56:13.»).

**Le medie sono su tutti gli iscritti** (10/12, 0576, Alessandro: «meglio i dati veri anche se
più bassi»). Zero secondi guardati sono lo 0% di qualunque video (`WatchIntervals::percentage`):
chi non ha mai aperto il video ha 0% e viene calcolato nella media, nella pagina della lezione e
nel report del corso. Prima restava fuori, e la media diceva quanto guarda chi comincia. Le due
pagine lo scrivono: «La percentuale media è su tutti gli iscritti: chi non ha mai aperto il video
viene calcolato con 0%.» in «Come sono calcolati questi numeri», e «Chi non ha mai aperto un
video ha 0% in quella lezione, e viene calcolato nella media.» sotto la tabella del corso. Il
trattino resta solo se il lettore ha mandato dei secondi senza la durata.
`tests/lezione_senza_durata.js`, `tests/watch_intervals_test.php`.

## Mobile

**Ogni pagina deve essere utilizzabile da telefono**, e dove adattarla non è possibile deve
avere un ripiego dichiarato. Non è un auspicio: è un requisito di accettazione, verificato
automaticamente a ogni giro.

Il modo normale per una tabella larga è `.tabella-schede`, che sotto i 50 rem di spazio
disponibile la trasforma in un elenco di schede — con *container query*, quindi in base allo
spazio che la tabella ha davvero, non alla larghezza della finestra. Dove le schede non hanno
senso (fino al 26/10 la matrice dei permessi, che aveva una colonna per permesso) c'è il ripiego: scorrimento
orizzontale **dentro il proprio riquadro**, senza trascinarsi dietro la pagina.

### Le schede, corrette per tutte (30/10)

Sotto i 50 rem ogni `.tabella-schede` segue le stesse regole: le intestazioni ordinabili
diventano **una tendina «Ordina per»** (`schede-ordina.js`), che restano ai lettori di schermo
fuori dalla vista; **la prima colonna è il titolo della scheda**, in grassetto e senza etichetta
(tranne dove non lo è: `schede-senza-titolo`); le etichette sono più piccole; i bollini hanno la
loro misura; i comandi di riga stanno su una riga, quello pericoloso a destra. `dropdown.js`, che
chiude le tendine con Esc o un tocco fuori, lo carica ogni pagina.

### Ogni elenco in un riquadro bianco (30/10)

Ogni tabella o elenco sta in un riquadro bianco (`.card`), come i report; il titolo, la frase e
i pulsanti della pagina restano sullo sfondo. Fa eccezione l'agenda del mese, che ha già le sue
caselle bianche.

### Altri adattamenti al telefono (30/10)

- **Il saluto dopo l'accesso** compare nella barra in alto, accanto al menu, senza riquadro: sospeso
  sopra la pagina copriva il titolo e il primo corso. Con il menu aperto sparisce.
- **Le tre parole** dello studente: i tre campi uno sotto l'altro, «Invia» sotto, largo quanto loro.
- **L'ombra del menu laterale** c'è solo a menu aperto: da chiuso lasciava una striscia grigia
  lungo il bordo sinistro.
- **I pulsanti bianchi** (`.btn-secondary`) hanno bordo e testo nel colore principale, almeno 3:1
  sullo sfondo: il bordo grigio chiaro di prima non si vedeva.

### Altri ritocchi (31/10)

- In «Attestati» anche «Verifica» ha la sua icona, come «PDF» e «Revoca».
- In «Report › Video», la tabella di un corso ha colonne con una larghezza minima (12 rem lo
  studente, 8,5 rem le lezioni) e parole che non si spezzano: con molte lezioni scorre di lato
  dentro il suo riquadro, invece di stringere le colonne fino a far uscire i titoli.

### Android e schermi bassi (13/12, 0597–0599)

Su Chrome per Android `100vh` conta anche la barra dell'indirizzo, e in fondo alla pagina «Esci»
restava fuori: ogni altezza con `100vh` ha sotto la stessa con `100dvh`. Il menu del telefono scorre
quando è più alto dello schermo. `tests/altezza_schermo_test.php`, `tests/menu_schermo_basso.js`.

### Safari su iPhone (30/12, 0675–0678)

- **I campi data** uscivano dal riquadro: con l'aspetto di sistema Safari somma il margine interno alla
  larghezza. Una regola sola, con `appearance: none`, vale per tutti.
- **La pagina si ingrandiva da sola** toccando un campo con il testo sotto i 16 px. Su iPhone e iPad i
  campi non scendono mai sotto i 16 px veri, anche con la dimensione «Compatto» (`max(16px, …)`
  dentro `@supports (-webkit-touch-callout: none)`).

`tests/campi_data_iphone.js`, `tests/campi_zoom_iphone.js`. I test imitano le regole di Safari in
Chromium: non sostituiscono la prova su un iPhone.

## Comandi e collegamenti: come si riconoscono

Tre regole, decise il 06/10, uguali in ogni pagina e senza elementi in più:

| | Con il mouse | Senza mouse (telefono, tablet) |
|---|---|---|
| **Comandi** — nelle righe delle tabelle, fra i comandi di un modulo, nelle liste di assegnazione, nell'Agenda, e quelli isolati in una pagina | neutri, nel colore del testo; sottolineati al passaggio del mouse e con il fuoco della tastiera | sempre sottolineati |
| **Collegamenti dentro una frase** | verdi e sempre sottolineati | verdi e sempre sottolineati |

Fuori dalle tabelle i comandi stanno a **0,85 rem**, come stabilito con la 0107; dentro una
cella prendono la misura della cella. Anche «Aggiungi al calendario» dell'Agenda, che fino al
07/10 era alto quanto il testo e pesava quanto il titolo dell'incontro accanto.

I comandi che **fanno perdere qualcosa** sono rossi (`.link-btn-danger`), con le stesse regole
degli altri. Il criterio: **rosso se si perde qualcosa che ripetere il gesto contrario non
restituisce**. «Rimuovi» uno studente da un corso è rosso (cancella progresso, tentativi e
attestato); «Rimuovi» un membro da un gruppo no (le iscrizioni restano). Il pericolo non lo
dice il solo colore: lo dicono anche la parola e la conferma che compare prima.

Fino al 06/10 i comandi che inviano un modulo (`.link-btn`: «Elimina», «Revoca», «Rimuovi»…)
erano gli unici sottolineati, e in grigio e di mezzo pixel più piccoli dei collegamenti nella
stessa riga: una differenza tecnica, invisibile a chi usa la piattaforma, che si vedeva lo
stesso. E i collegamenti dentro le frasi avevano il colore del testo e nessuna sottolineatura,
cioè erano indistinguibili.

«Senza mouse» è il dispositivo, non la larghezza (`@media (hover: none)`): un portatile stretto
ha il mouse. **L'elenco dei comandi sta nel foglio di stile, sotto `.link-btn`, e uguale in
`tests/accessibilita.js`**: un comando nuovo in un posto nuovo va aggiunto in tutti e due, o
sul telefono resta senza segnale e i controlli non lo guardano.

`.link-btn` ha `font-family: inherit`: un pulsante non eredita il carattere della pagina, e
«Elimina» in Arial accanto a «Modifica» nel carattere di sistema, su Windows (Segoe UI),
stava più in alto.

**Il fuoco della tastiera** su ogni pulsante è un contorno di 2 px nel colore principale, staccato dal
pulsante (17/12, 0618), al posto di quello del browser, che su Chrome per Mac era un anello blu. Con il
mouse o il dito non compare. `tests/fuoco_pulsanti.js`.

`accessibilita.js` verifica su ogni pagina che i collegamenti nelle frasi siano sottolineati e
di un altro colore, che con il mouse i comandi siano neutri a riposo e che i comandi di una
stessa fila abbiano il testo sulla stessa riga e lo stesso carattere; poi rifà il giro con un telefono simulato
**senza mouse** e verifica che ogni comando sia sottolineato. Il giro «telefono» normale non
basta: cambia la larghezza, ma il browser ha ancora il mouse.

### Il collegamento «indietro»

In cima a molte pagine, sopra il titolo, il collegamento alla pagina da cui si arriva
(`.back-link`): grigio come il testo secondario e verde con il mouse, a **0,90 rem su desktop** e
0,85 sul telefono. Davanti al testo c'è un **triangolo pieno** (10/10, scelto su un mockup), al
posto della freccia «←», che era quasi invisibile. Il triangolo è una forma, non un carattere, ed è
**alto quanto le maiuscole** del carattere in uso (`1cap`, appoggiato sulla linea di base): così è
uguale su Windows e altrove, e quando il collegamento va a capo resta sulla prima riga. Si scrive
così, senza freccia:

```php
<a href="/admin/settings" class="back-link"><span class="back-link-testo">Impostazioni</span></a>
```

`accessibilita.js` controlla su ogni pagina che ci sia il triangolo, alto quanto le maiuscole, e
che non sia rimasta una freccia scritta.

## Tabelle ordinabili

**Ogni tabella in cui l'ordine è un dato si ordina cliccando sul nome della colonna.** Il
clic ricarica la pagina con `?ordina=colonna&verso=desc`: costa una ricarica, e in cambio dà
tre cose che il riordino in JavaScript non può dare.

1. **Ordina tutte le righe, non quelle a schermo.** Gli elenchi dei report sono paginati a
   cinquanta righe: riordinando nel browser, «il punteggio più alto» sarebbe il più alto di
   quella pagina, non del report — una risposta sbagliata che sembra giusta.
2. **L'ordine sta nell'indirizzo**, quindi si salva nei preferiti e si manda a un collega.
   Sopravvive alla paginazione e alla ricerca.
3. **Funziona senza JavaScript**, come il resto della piattaforma.

Il meccanismo è `App\Core\Ordinamento`, e una vista lo usa così:

```php
$ordine = Ordinamento::daRichiesta([
    'nome'  => ['full_name', Ordinamento::TESTO, 'email'],
    'stato' => ['is_active', Ordinamento::NUMERO],
]);
$utenti = $ordine->applica($utenti);
// nella testata:  <?= $ordine->th('Nome', 'nome') ?>
```

Cinque cose da sapere prima di aggiungerne una:

- **Le chiavi dell'indirizzo non sono i nomi dei campi** (`nome`, non `full_name`). Quello
  che si scrive nell'indirizzo è un'interfaccia pubblica: legarla ai nomi delle colonne del
  database vorrebbe dire raccontarli a chi guarda e non poterli più cambiare. Una chiave che
  non è stata dichiarata viene ignorata, quindi **niente di quello che arriva dall'indirizzo
  diventa mai un nome di campo**.
- **Si ordina sul dato, non su come è scritto.** «Quando» mostra `04/10/2026 18:30` e ordina
  su `starts_at`; «Presenti» mostra `3/12` e ordina sul numero dei presenti. Dove il valore
  mostrato è un'etichetta calcolata (presente/assente, valido/revocato) la vista calcola un
  campo apposta: ordinare su `revoked_at` manderebbe i validi sempre in fondo, perché non ce
  l'hanno.
- **I vuoti stanno in fondo in tutti e due i versi.** Un trattino che sale in cima
  invertendo l'ordine non è un'informazione: sono le righe a cui quel dato manca.
- **Senza parametri non si ordina niente.** Ogni elenco ha già il suo ordine naturale (gli
  incontri per data, le lezioni per posizione) e sostituirlo al primo caricamento sarebbe un
  peggioramento. L'ordinamento è stabile, così a parità di valore le righe non si rimescolano
  a ogni caricamento.
- **Le colonne delle persone dichiarano lo spareggio**: il terzo elemento, `'email'`, è il
  campo che decide quando il nome è uguale, nello stesso verso. Due omonimi senza spareggio
  restavano nell'ordine in cui li mandava il database, che nessuno aveva deciso, e con la
  paginazione a cinquanta righe potevano scambiarsi fra una pagina e l'altra: uno compariva
  due volte e l'altro mai. L'email è unica ed è scritta sotto il nome, quindi l'ordine è
  sempre lo stesso e si vede. Per la stessa ragione **le query che ordinano persone per nome
  finiscono con `, u.email`**: è l'ordine delle pagine aperte senza aver cliccato niente.
- **Una colonna che mostra due dati si ordina su tutti e due.** «Stato» in Gestione corsi
  dice se il corso è pubblicato e come ci si iscrive: si ordina per pubblicato e, a parità,
  per modalità di iscrizione (10/10), cioè chiusa, libera, su richiesta. Prima a parità di stato
  l'ordine sembrava casuale.

Sul telefono, dove la tabella diventa un elenco di schede, l'intestazione non sparisce: torna
come **una fila di comandi sopra alle schede**. Nasconderla del tutto avrebbe tolto
l'ordinamento proprio dove la tabella è più scomoda, e avrebbe lasciato dei collegamenti
raggiungibili con il tasto di tabulazione ma invisibili.

Restano **non ordinabili**, e per scelta: il questionario da svolgere, gli elenchi di moduli e lezioni dentro un corso — lì
l'ordine è deciso a mano dal tutor, cioè *è* il contenuto — e le singole colonne che mostrano
un campo **oppure** un altro («Corso o gruppo»): ordinarle su uno dei due manderebbe in fondo
tutte le righe dell'altro, con l'aria di un difetto.

## Importazione di utenti da file

Si carica un **CSV**, si guarda l'anteprima, si conferma. Finché non si preme «Importa» non
viene scritta una riga: con duecento persone vere la differenza fra vedere prima cosa
succederà e scoprirlo dopo è un pomeriggio di telefonate.

Il file ha una riga di intestazione, in qualunque ordine: `email`, `nome` e `cognome`
(obbligatorie) e `gruppo`, `codice identificativo`, `telefono` e `città`, facoltative (telefono e
città dal 10/12, 0574; valgono anche `tel`, `cellulare`, `cell`, `numero di telefono`, `citta`,
`comune`). Il **codice identificativo** è quello del gruppo (26/12, 0647) e serve quando più gruppi
hanno lo stesso nome: senza, quella riga si ferma e lo dice. **Nome e cognome stanno sempre in due colonne
separate** (deciso da Elena il 07/10): un file con il nome in una colonna sola si rifiuta per
intero, e il messaggio dice di separarla. Una riga senza cognome si scarta. Gli utenti nascono
come **studenti**. Massimo 1.000 righe per file.

`App\Core\UserImport` legge e giudica, **non scrive**: è per questo che tutta la parte che
sbaglia davvero si prova con delle stringhe (`php tests/importazione_test.php`). Le tre cose
che vanno storte, in ordine di frequenza vera:

- **La codifica.** Excel su Windows produce UTF-8 con il BOM oppure Windows-1252. Col BOM la
  prima intestazione si chiama davvero `\xEF\xBB\xBFemail` e il file sembra non avere la
  colonna email; col Windows-1252 «Nicolò» arriva rotto. Si riconoscono e si sistemano tutti
  e due.
- **Il separatore.** Excel in italiano scrive il punto e virgola, perché la virgola la usa
  per i decimali. Si conta quale compare di più nell'intestazione, non si chiede all'utente.
- **I duplicati dentro al file.** Due righe con la stessa email: la seconda si ferma qui,
  dicendo quale riga ripete. Lasciata passare, la fermerebbe il database con «esiste già»,
  che fa pensare a un utente vecchio invece che a un refuso.

Una riga con un'email già presente su Pistacchio **non crea niente e non manda nessuna
password**. Dal 10/12 (0574, Alessandro) a uno studente che esiste già si **aggiungono il
telefono e la città che gli mancano, senza sovrascrivere quelli che ha**; nome, cognome e gruppo
non si toccano. L'anteprima lo dice prima, riga per riga, con l'etichetta «Da aggiornare» e una
nota («Esiste già: aggiungo il telefono. La città c'è già e non la cambio.»), e il pulsante
diventa «Importa N e aggiorna M». Si saltano, con il motivo, chi esiste ed è dello staff, chi ha
chiesto la cancellazione dei dati e chi non ha niente da aggiungere. Alla fine: «N utenti
importati e M utenti aggiornati.» (`UserImport::confronta`, `UserModel::aggiungiContatti`, che
scrive solo i campi vuoti, solo agli studenti e solo senza una richiesta di cancellazione).
`tests/importazione_test.php`, `tests/importa_contatti.js`. I gruppi non si creano al volo —
un gruppo nominato e inesistente ferma quella riga, invece di far nascere un gruppo da un
refuso. Chi entra in un gruppo viene iscritto anche ai suoi corsi: è quello che i gruppi
hanno sempre fatto, ma con un file si fa duecento volte in un colpo.

### Le password, e perché a scaglioni

L'importazione **non manda niente**. Gli account nascono con un'impronta di byte casuali —
che non corrisponde a nessuna password scrivibile — e la password vera la genera
`bin/invita-utenti` nel momento in cui compone l'email. Così nessuna password resta in attesa
dentro al database, che sarebbe la cosa peggiore di tutta questa storia.

```
*/15 * * * *  cd /percorso/lms && php bin/invita-utenti >> storage/logs/inviti.log 2>&1
```

Venti per volta, ogni quarto d'ora: duecento persone in due ore e mezza, senza che duecento
email identiche in trenta secondi incontrino il limite di invii dell'hosting e i filtri
antispam. L'ordine delle operazioni è quello che conta: si genera la password, se ne scrive
l'impronta, si manda l'email, e **solo se l'email è partita** l'utente esce dalla coda. Se la
posta fallisce quell'utente resta in coda e al giro dopo riceve una password nuova: quella di
adesso non l'ha saputa nessuno. Il verso opposto lascerebbe un account con una password che
non conosce nemmeno il suo proprietario.

**Chi conosce una password esce dalla coda** (dal 07/10). Il ragionamento qui sopra regge solo
se chi è in coda non conosce nessuna password, e prima nessuno lo garantiva: una password
temporanea data dal pannello, un recupero via email, o un'email consegnata nonostante un errore
della posta lasciavano l'utente in coda con una password in mano, e il giro dopo gliela
sostituiva — credenziali giuste respinte, e con una posta instabile ogni quarto d'ora. Ora:

- **chi fa accesso esce dalla coda**: ha una password che funziona;
- **chi ottiene una password per un'altra strada esce dalla coda** — cambio dal profilo, cambio
  obbligato, recupero via email, password temporanea dal pannello (`UserModel::updatePassword()`);
- **il comando non scrive la password a chi non è più in coda**: la condizione sta nella
  scrittura stessa (`AND invite_pending = 1`), così un accesso avvenuto mentre il comando gira
  non viene annullato, e a quell'utente non parte nessuna email.

Resta un caso: un'email consegnata nonostante l'errore, a un utente che non ha ancora fatto
accesso. Al giro dopo ne riceve un'altra, e vale la password della seconda; appena entra con
quella, esce dalla coda.

**Un giro alla volta** (29/10): il comando e il pulsante della pagina Utenti prendono un blocco
del database (`GET_LOCK('pistacchio_inviti')`). Prima due giri insieme — il cron e un clic, o due
cron sovrapposti — potevano dare due password diverse alla stessa persona. Se un giro è già in
corso, il comando lo scrive nel log e il pulsante lo dice, e non parte niente.

**Se il cron non gira, nessuno entra.** È più grave del rilascio dei moduli, dove un cron
fermo fa mancare solo un avviso: qui chi è stato importato non ha una password finché
l'invito non parte. Per questo la pagina Utenti mostra quanti inviti restano, quando è
partito l'ultimo scaglione, e un pulsante per mandarne uno a mano. Se il numero non scende,
si vede.

L'email dell'invito è sua («Il tuo accesso») e non quella della password temporanea: quel
testo dice «la password precedente non funziona più» e «le sessioni aperte sono state
chiuse», due frasi vere per un account esistente e false per uno appena creato. Dal 12/10 la
riceve anche chi viene creato a mano da Utenti › Nuovo utente, che fino ad allora riceveva
quella della password temporanea.

## I lavori periodici su Windows (Laragon)

I tre comandi — `bin/rilascio-moduli`, `bin/invita-utenti` e `bin/avvisi` — in sviluppo
girano sul computer di Elena, che è Windows con Laragon, tramite l'Utilità di pianificazione.
La ricetta è la stessa per tutti e tre, cambia solo il nome e la frequenza.

**Il percorso del PHP.** Dal terminale di Laragon, `where php`: esce qualcosa come
`C:\laragon\bin\php\php-8.4.3-Win32-vs17-x64\php.exe`, con il numero di versione che è il
proprio. Serve quello completo: l'Utilità di pianificazione non conosce il `php` del
terminale di Laragon.

**L'operazione**, da un prompt dei comandi *come amministratore*, in una riga sola (inviti,
ogni quarto d'ora):

```
schtasks /create /tn "Pistacchio - inviti" /sc minute /mo 15 /ru "%USERNAME%" /tr "cmd /c cd /d C:\laragon\www\lms && \"C:\laragon\bin\php\php-8.4.3-Win32-vs17-x64\php.exe\" bin\invita-utenti >> storage\logs\inviti.log 2>&1"
```

Per `bin/avvisi` è identica, con il suo nome e il suo log.
Attenzione alle virgolette con la barra rovesciata intorno al percorso del PHP (`\"…php.exe\"`):
senza quella dopo `php.exe`, `schtasks` risponde «Opzione o argomento non valido - 'bin\avvisi'».

```
schtasks /create /tn "Pistacchio - avvisi" /sc minute /mo 15 /ru "%USERNAME%" /tr "cmd /c cd /d C:\laragon\www\lms && \"C:\laragon\bin\php\php-8.4.3-Win32-vs17-x64\php.exe\" bin\avvisi >> storage\logs\avvisi.log 2>&1"
```

Per il rilascio dei moduli è identica, con `/sc daily /st 07:30` al posto di `/sc minute /mo 15`.

**`cd /d` non è decorativo**: i comandi cercano `vendor/autoload.php` e il `.env` relativi
alla cartella corrente, e senza quello partono e non trovano niente. Se `storage\logs` non
esiste va creata prima, altrimenti il log non si scrive e non lo si sa.

**Provarla subito, senza aspettare:**

```
schtasks /run /tn "Pistacchio - inviti"
type C:\laragon\www\lms\storage\logs\inviti.log
```

Nel log compare `inviti mandati: 0 / in coda ne restano: 0`. Se il file non esiste
l'operazione non è partita: `schtasks /query /tn "Pistacchio - inviti" /v /fo list` mostra
«Ultimo risultato», dove `0` vuol dire andata bene.

Con l'interfaccia grafica: Crea attività di base, attivazione «Ogni giorno», poi proprietà →
Attivatori → Modifica → «Ripeti attività ogni» 15 minuti, durata «Indefinitamente».

**Finché il computer è spento gli inviti non partono**, ma non si perdono: restano in coda e
partono al primo giro utile, oppure a mano dalla pagina Utenti.

**Questa pianificazione vive dentro Windows e non si porta dietro niente**: non sta nel
repository, nessun deploy la copia. Sull'hosting Linux vanno rifatte da zero tutte e tre come
righe di cron, ed è nell'elenco delle cose da fare prima di aprire agli studenti.

## Il benvenuto del tutor nel corso

In cima alla pagina di un corso lo studente trova **il benvenuto del tutor del suo gruppo**: la
foto del tutor con un breve audio subito sotto, e accanto il nome, **l'email del tutor**,
**il link al gruppo WhatsApp** e il testo di quello che il tutor dice («Leggi il testo»). È diverso dal video di benvenuto qui sotto: quello è della
piattaforma e si vede al primo accesso, questo è del tutor e sta in ogni corso.

- **La foto è quella del profilo del tutor** (09/10), la stessa della pagina del gruppo e della
  riga ridotta: un tutor ha un volto solo in tutta la piattaforma. Fino alla 0167 il benvenuto
  aveva una foto sua, caricata apposta e una per corso, e lo stesso tutor poteva comparire con
  due facce diverse. Qui la foto si vede e non si carica: si cambia dal profilo del tutor o, per
  l'admin, da «Modifica utente». **Un tutor ha sempre una foto** (vedi Utenti).
- **Uno per tutor e per corso.** Un corso seguito da più gruppi con tutor diversi ha più
  benvenuti, e ogni studente sente quello del proprio tutor. **Chi non è in un gruppo con un
  tutor** (iscritto dal catalogo) **non vede niente**. Uno studente in due gruppi dello stesso
  corso, con due tutor che hanno entrambi un benvenuto, sente quello del tutor che viene prima
  per nome: un ordine fisso invece di uno che cambia fra le visite.
- **Completo, poi ridotto a una riga.** Completo nelle prime tre visite alla pagina del corso;
  dalla quarta, **o appena l'audio è stato ascoltato fino in fondo** (la prima delle due cose),
  diventa una riga con la miniatura, il nome e «Mostra», che riapre la scheda; da aperta il
  comando dice «Nascondi» e la richiude. Le due parole le scambia lo stile. La riga è un
  `details`, quindi si apre senza JavaScript; lo script (`benvenuto.js`) serve solo a dire al
  server che l'audio è finito. Senza, vale il conto delle visite.
- **Lo carica il tutor**, il proprio, dalla pagina di modifica dei corsi dei suoi gruppi
  (sezione «Il tuo benvenuto», permesso `course.welcome_own`). L'admin lo carica per qualunque
  tutor (sezione «Benvenuto dei tutor», un blocco per ogni tutor del corso, permesso
  `course.welcome`). È lo schema di `group.manage` e `group.manage_own`. **Ogni corso deve
  averne uno**: è una regola di chi organizza i corsi, e la sezione segnala quando manca.
- **I contatti stanno solo dentro il benvenuto**, e nella riga ridotta non si vedono: si vedono
  riaprendola con **«Mostra»**. Ciascuno compare solo se c'è:
  - **l'email per gli studenti** è un campo del profilo del tutor, «Email per gli studenti»,
    diverso dall'email con cui accede, che non viene mai mostrata;
  - **il link WhatsApp** è un campo della pagina del gruppo, «Link di invito in WhatsApp», che
    impostano l'admin e il tutor del gruppo. Si accettano solo inviti di WhatsApp
    (`https://chat.whatsapp.com/…`). Lo studente vede il link del proprio gruppo, quello con
    quel tutor in quel corso, e si apre in una scheda nuova. Il link è una chiave d'accesso al
    gruppo WhatsApp: non compare in nessun'altra pagina.
  Le icone sono disegni generici, una busta e un fumetto, non il logo di WhatsApp.
- **Il testo è obbligatorio**: senza, l'audio non è accessibile a chi non sente o non può
  ascoltare in quel momento (WCAG 1.2.1). Sotto il campo c'è un collegamento a **TurboScribe** (09/10, Elena),
  per trascrivere l'audio a mano e incollare qui il testo da rileggere: con 7-8 tutor e un minuto
  di audio ciascuno, costa meno di un collegamento automatico, e non chiede chiavi né codice. Si
  apre in una scheda nuova, con `noreferrer`.
- **L'audio sta in `storage/welcomes/`**, fuori dal repository, e si serve da
  `/benvenuti/{id}/audio` solo all'admin, al tutor del benvenuto e ai suoi studenti in quel
  corso; agli altri risponde 404, come un benvenuto che non c'è. La foto si serve da
  `/utenti/{id}/immagine`, con la regola di tutte le foto del profilo (`GroupPeers`), che la
  lascia vedere agli studenti dei gruppi del tutor. L'audio
  si consegna anche a pezzi (`Range`, `App\Core\FileStream`), che Safari pretende.
- **L'audio è breve**: MP3 o M4A fino a 5 MB. Servito da PHP occupa un processo mentre si
  scarica, e per pochi secondi va bene; un audio di mezz'ora no (lo stesso ragionamento dei
  video, che stanno su Bunny).
- **Sostituire l'audio cancella quello vecchio**, come per la copertina del corso; «Rimuovi
  benvenuto» toglie la riga e l'audio, e la foto del profilo resta.

**La testa della pagina del corso** è una colonna sola (scelta su due mockup il 07/10): titolo,
eventuali conferme, **copertina a fascia** (16:5, larga quanto i moduli: l'immagine caricata in
16:9 mostra la fascia centrale), descrizione, benvenuto, poi attestato e moduli. **Copertina,
benvenuto e moduli hanno gli stessi bordi**; prima erano 569, 900 e 1016 px allineati solo a
sinistra. La descrizione resta a 62 caratteri di riga, perché è un testo da leggere e non un
riquadro. `accessibilita.js` controlla che i tre blocchi abbiano gli stessi bordi.

**I nomi delle classi della scheda cominciano con `tutor-benvenuto`.** Nella prima versione la
scheda si chiamava `.benvenuto`, che era già la classe della pagina del video di benvenuto: le
due si prendevano lo stile a vicenda, e la pagina del video, che deve essere un blocco centrato,
diventava un riquadro con il bordo allineato a sinistra.

## L'obiettivo nella pagina del corso

Scelto da Alessandro l'11/10 su un mockup. Le regole stanno in `App\Core\Obiettivo`.

- **L'obiettivo del corso** ha un riquadro suo, subito dopo la descrizione e prima del benvenuto
  del tutor, largo quanto i moduli, bianco come i moduli e con l'icona `bullseye` nel colore
  principale dentro un cerchio di 2,4 rem con il filo verde, la stessa misura e la stessa forma
  della foto del tutor nella riga del benvenuto (23/10, Alessandro), perché non si legga come un
  modulo. Fra il suo riquadro e quello del benvenuto c'è la distanza fra due moduli, 16 px. Per lo studente è **completo nelle prime tre
  visite**, poi diventa una riga, «Obiettivo del corso … Mostra», come quella del benvenuto:
  «Mostra» lo riapre, «Nascondi» lo richiude; le due parole stanno attaccate al bordo destro,
  alla stessa distanza di quelle del benvenuto subito sotto (12/10). Le visite si contano in `course_objective_views`,
  e solo quando il corso ha un obiettivo: uno scritto dopo si vede completo anche a chi il corso
  l'aveva già aperto.
- **L'obiettivo del modulo** sta sotto il titolo del modulo, con un filetto verde a sinistra e
  «Obiettivo:» davanti. È **completo nel modulo in corso** e ridotto a una riga, «Obiettivo del
  modulo · Mostra», in tutti gli altri. Il modulo in corso è il primo, nell'ordine del corso, in
  cui resta una lezione da completare o un questionario da superare, **anche se è chiuso**: chi ha
  finito tutto ciò che è aperto legge in anticipo dove andrà. Quando non resta niente, sono tutti
  ridotti. Nei moduli chiusi l'obiettivo compare sopra la data di apertura.
- **Lo staff li vede sempre completi**, e lo studente non li può richiudere da sé prima del tempo.
- Un corso o un modulo senza obiettivo non mostra niente.

`tests/obiettivo_test.php` prova le regole; `accessibilita.js`, nel giro da studente, l'obiettivo
completo alla prima visita fra descrizione e benvenuto, il modulo in corso completo e quello chiuso
ridotto, e alla quarta visita la riga che si riapre; da staff, che siano tutti completi. La semina
dà un obiettivo al corso del mondo A e ai suoi due moduli.

## La gerarchia dei moduli

Scelta da Alessandro l'11/10 su un mockup. Per lo studente il modulo che sta seguendo conta più
degli altri, e quando lo finisce conta il successivo. **Una regola sola**, che si adatta da sé al
numero dei moduli (`App\Core\Percorso`):

- **In corso**: il primo modulo in cui resta una lezione da completare o un questionario da
  superare, anche se chiuso. Aperto, con il bordo verde e «In corso» accanto al titolo. Sopra
  l'elenco delle lezioni, piccolo e grigio, «1 di 3 lezioni fatte»; nell'elenco la lezione da cui
  riprendere ha il fondo verde chiaro e, a destra, **«Riprendi da qui»** («Inizia da qui» se nel
  modulo non ha fatto ancora niente). Con le lezioni tutte fatte lo stesso segno passa alla riga
  del questionario, con **«Fallo ora»** (13/10, Alessandro, variante C del mockup: prima c'era un
  riquadro «Riprendi da: …» con un pulsante, e il modulo in corso era troppo denso). Il conto è
  sulle lezioni, non sul questionario.
- **Prossimo**: il primo modulo non completato dopo quello in corso. Aperto, con «Prossimo»,
  anche se chiuso per data: si vede quando si apre.
- **Completato**: lezioni completate e questionario superato. Una riga con la spunta, «… completato
  · 3 lezioni», che si apre con «Mostra».
- **Gli altri**: una riga con il numero delle lezioni («nessuna lezione» per un modulo vuoto), la
  data di apertura («si apre il 15/11/2026») o «si sblocca con il questionario del modulo
  precedente».

Con due o tre moduli la pagina resta quasi com'era; con otto si vedono il presente, il passo
dopo e poche righe. **Sopra i moduli c'è solo «Mostra tutti i moduli»**, a destra (22/10,
Alessandro, variante B: il conto «8 moduli · 3 completati» e la riga dell'attestato, lì sopra,
erano due conti diversi prima ancora di cominciare; l'avanzamento lo dicono i moduli). Il comando
apre tutto per quella visita (`?moduli=tutti`, quindi anche senza JavaScript) e diventa
«Mostra solo il modulo in corso»; alla visita dopo si riparte dalla regola, e la scelta non si
ricorda. A corso finito non c'è un modulo in corso: sono tutte righe «completato». **Lo staff vede
tutto aperto**, senza etichette né «Riprendi».

**Niente riga dell'attestato** (23/10, Alessandro): quella in fondo ai moduli, che diceva che
cosa mancava per ottenerlo, è stata tolta; se e dove rimetterla si decide più
avanti. Ad attestato ottenuto resta il riquadro verde con «scarica il PDF». **La tinta tenue del
tema segna solo la prossima cosa da fare** («Riprendi da qui», «Inizia da qui», «Fallo ora»):
obiettivo del corso ed esperto sono bianchi come i moduli, e a distinguerli è la loro icona.

**Il questionario ancora chiuso** (le lezioni del modulo non sono tutte fatte, o, per la verifica
finale, i moduli prima) è in grigio e senza collegamento, senza frase; la verifica finale nella
sua riga dice «questionario» e, aperta, non mostra «Nessuna lezione». Vedi **Questionari**.

**Il passo dopo una lezione** (15/12, 0611). Completata una lezione, lo studente torna in fondo alla
pagina e trova, al posto di «Segna come completata», un pulsante per il passo successivo: «Vai alla
lezione successiva», «Vai al questionario», «Vai al modulo successivo», «Vai alla verifica finale» o
«Torna al corso». Se il passo dopo è ancora chiuso, una frase dice quando si apre, accanto a «Torna al
corso». **Mai un passaggio automatico**, e solo per lo studente (`Percorso::passoDopo`,
`CourseAccess::passoDopo`). `tests/passo_dopo_test.php`, `tests/passo_dopo.js`.

`tests/percorso_test.php` prova gli stati e da quale lezione riprendere; `accessibilita.js`, nel giro da
studente, il modulo in corso, il prossimo chiuso, la riga che si apre e «Mostra tutti i moduli»;
da staff, che non ci sia niente di tutto questo. La semina aggiunge al corso del mondo A un terzo
modulo, che per lo studente è una riga.

## Il primo accesso

Al primo accesso lo studente arriva sulla pagina **«Primo accesso»** (`/primo-accesso`, 08/10,
chiesto da Elena): una pagina sola, nell'aspetto delle pagine di accesso e senza menu, con
quello che serve davvero.

- **«Ciao, Marta»**, senza genere, come il saluto dopo l'accesso.
- **Chi ha ricevuto le credenziali per email** trova la password ricevuta, la nuova password e
  la sua conferma, e **«Come ti vedono gli altri studenti»**: «Due cose prima di cominciare».
  La password ricevuta si chiede, come in ogni cambio password, perché è ciò che impedisce a chi
  trova una sessione aperta di prendersi l'account.
- **Chi si è registrato da sé** trova solo la scelta: «Una cosa prima di cominciare».
- La scelta parte da **«Solo il nome»** (`PersonName::PRESELEZIONATA`, anche nel profilo). È la
  proposta di chi sceglie; finché non sceglie, gli altri lo vedono con le iniziali
  (`PersonName::PREDEFINITO`). Sono due costanti diverse apposta.
- **Il modulo è corto** (08/10): sotto la password «Minimo 8 caratteri: almeno una lettera e un
  numero.» (`PasswordPolicy::HINT_BREVE`, accanto alla frase lunga e alla regola, che il resto
  della piattaforma continua a usare), sotto la scelta «Tutor e Amministratore vedono sempre nome e cognome.
  Scelta modificabile dal profilo.», e le tre opzioni vicine: il pallino
  non prende più l'altezza di un campo (2,5 rem), e il modulo passa da 634 a 547 px.
- Un solo «Continua»: tutto si controlla prima di scrivere, e un errore sulla password non
  salva la scelta a metà. Poi il video di benvenuto, se c'è, e i corsi. «Esci» resta sempre.

**«Primo accesso» vuol dire «non ha ancora scelto»** (`name_display` NULL). È un cancello di
`Auth::guardSession`, nell'ordine: sessione valida → **primo accesso** (che comprende il
cambio password) → password temporanea da cambiare (per chi ha già scelto, per esempio dopo una
password data dall'admin) → video di benvenuto. Il cancello della password e quello del video
lasciano passare chi sta facendo il primo accesso: senza, si rimandavano a vicenda all'infinito
(il secondo caso con il video configurato, trovato da `permessi.js`). Il saluto «Che bello
rivederti» non compare al primo accesso.

## Dopo l'accesso, la pagina chiesta

Dal 06/11 (0353): chi apre una pagina senza essere collegato — per esempio il collegamento al
corso nell'«Iscrizione confermata» — passa dal login e poi **arriva a quella pagina**, non a «I
miei corsi». `Auth::requireLogin` la ricorda quando manda al login, solo per le pagine (GET) e
solo se è un indirizzo di questa piattaforma (`Auth::destinazioneValida`: una sola «/»
all'inizio, niente barre rovesciate o caratteri di controllo, che i browser leggono come un
altro sito; non l'accesso o l'uscita). L'accesso riuscito la usa una volta; senza, «I miei
corsi». Primo accesso, password da cambiare e video di benvenuto passano comunque prima. Chi è
già collegato apre il collegamento direttamente, come prima.

## Il saluto dopo l'accesso

A ogni accesso lo studente trova in alto **«Che bello rivederti, Marta! 🌸»**, con il suo nome
di battesimo, per 5 secondi (08/10, chiesto da Elena). Il fiore è decorativo (`aria-hidden`):
un lettore di schermo legge solo la frase. **Una frase senza genere**, scelta di Elena:
Pistacchio non sa se dire «bentornata» o «bentornato», e indovinarlo dal nome sbaglierebbe.

- **Solo agli studenti**, e non quando stanno per vedere il video di benvenuto né quando c'è una
  password temporanea da cambiare. «Stanno per vedere il video» si chiede come il cancello del
  video: non visto **e** configurato. Senza video configurato il saluto lo ricevono tutti. Lo decide `AuthController::login`, che annota
  il nome in sessione; lo mostra una volta sola la prima pagina (`partials/shell.php`).
- **Arriva dopo 2 secondi** (12/10, Alessandro): chi entra prima esplora la pagina con lo
  sguardo e poi si ferma sul saluto; comparendo subito, passava mentre guardava altrove. I 2
  secondi contano da quando la pagina è disegnata, non dalla fine del caricamento di immagini e
  video: è un'animazione di solo stile.
- **Entra con calma** (08/10, Elena: «appare un po' bruscamente»): scende dall'alto in 0,9
  secondi con un accenno di ingrandimento e una curva che rallenta all'arrivo.
- **Compare e sparisce con un'animazione di solo stile**, senza JavaScript; alla fine resta
  `visibility: hidden`, quindi sparisce anche per i lettori di schermo, che lo leggono una
  volta (`role="status"`). Con «riduci movimento» non scivola.
- **Si adatta al nome**: è largo quanto il testo, fino allo schermo meno i margini, e un nome
  lunghissimo va a capo. Sul telefono sta sotto la fascia del menu. Non si clicca e non
  impedisce di toccare quello che c'è sotto.

## Il capolettera

**Dal 20/11 (0399) il testo delle lezioni non ha più il capolettera automatico**: con la
formattazione libera dell'editor chi scrive decide come comincia il testo. **Dal 25/11 (0448)
nemmeno la descrizione del corso**: il capolettera lo mette chi scrive, sul paragrafo che vuole,
con `<p class="capolettera">…</p>` (`TestoBreve::CAPOLETTERA`, l'unica classe ammessa, solo sui
paragrafi e solo nella pagina del corso). L'aspetto resta quello descritto qui sotto. Quello che
segue è la storia della regola automatica, dal 09/10 al 25/11.

La **descrizione del corso** e il **testo di ogni lezione** cominciavano con un capolettera alto tre
righe, nel verde del progetto (09/10, Elena). Solo all'inizio del blocco intero, non di ogni
paragrafo, e solo se il blocco comincia con un paragrafo: su un titolo, un'immagine o un elenco
non va. È solo aspetto (`::first-letter`): il testo e quello che legge un lettore di schermo non
cambiano. Dove il browser ha `initial-letter` (Chrome, Edge, Safari) la lettera si allinea da sola
su tre righe; altrove (Firefox) scorre a sinistra con misure calcolate, e l'allineamento è
approssimato. La descrizione del corso è larga quanto gli altri blocchi della pagina.
**Il primo paragrafo contiene la sua lettera** (`display: flow-root`, 21/10): con un paragrafo
corto la lettera alta tre righe finiva sopra il blocco dopo, per esempio un esercizio H5P. Dal
06/11 (0326) vale anche per la descrizione del corso: con una descrizione di una riga la lettera
copriva il riquadro «Obiettivo del corso». `accessibilita.js` lo controlla sulla pagina del corso
A della semina, che ha proprio una descrizione di una riga e l'obiettivo.

**Non nell'editor della lezione** (14/10, Alessandro). L'editor carica il foglio di stile della
piattaforma e dà al testo la classe della lezione, così il capolettera compariva mentre si
scriveva o si incollava, come se fosse stato aggiunto al testo. Non lo era — il testo salvato è
pulito, verificato incollando — ma lo sembrava. Il corpo dell'editor ha la classe
`mce-content-body`, e lì la regola non vale; nella pagina della lezione resta com'è.
`accessibilita.js` scrive un testo nell'editor, senza salvarlo, e controlla che la prima lettera
sia normale.

Per la stessa ragione l'editor prendeva anche **la misura di riga della lezione**, 68 caratteri,
e il testo si fermava a due terzi del riquadro, attaccato al bordo sinistro. (Dal 22/11 anche
nella pagina della lezione il testo è largo quanto la colonna, al massimo 1080 px, e non più 68
caratteri: su uno schermo largo sembrava troncato. `tests/lezione_larghezza.js`.) Ora (14/10) nel
corpo dell'editor la misura non vale e il testo occupa tutto il riquadro, con 16 px di margine
ai lati: il margine lo scrive l'estensione che allunga l'editor, quindi si imposta con
`autoresize_overflow_padding` in `lessons/form.php`, non nel foglio di stile. Nella pagina della
lezione la riga resta di 68 caratteri. `accessibilita.js` controlla anche la larghezza.

**«Annulla» accanto a «Crea lezione» e «Crea modulo»** (14/10, Alessandro), e dallo stesso
giorno anche accanto a «Salva» nella loro modifica: non salva niente e riporta al corso — per la
lezione, alla scheda del suo modulo. La regola generale sta in «I moduli da compilare».
`permessi.js` scrive un titolo, preme «Annulla» e controlla che non sia stato salvato niente.

## L'esperto risponde (domande e risposte)

**Risponde l'esperto, cioè l'admin** (dal 09/10, Elena; prima il tutor del gruppo). Due posti:

- **La pagina «L'esperto risponde»** (`/domande-e-risposte`), una voce del menu prima di
  «Attestati», per gli studenti e per i tutor: l'archivio di **un corso alla volta**, con un
  menu per scegliere il corso (lo studente fra quelli a cui è iscritto, il tutor fra quelli dei
  suoi gruppi; con un corso solo il menu non c'è). Un corso non suo, scritto a mano
  nell'indirizzo, non si apre: si mostra il primo dei suoi. Il tutor la legge come uno studente,
  in sola lettura; l'assistente, nei corsi dei suoi tutor, senza i nomi di chi ha chiesto.
  L'admin ha «Domande».
- **In fondo a ogni corso, «Fai una domanda all'esperto»**, ripiegata in una riga con «Mostra»,
  che la apre e diventa «Nascondi» (un `details`, senza JavaScript). Dentro il modulo per
  chiedere («La legge l'esperto…»), il collegamento «Leggi le risposte dell'esperto per questo
  corso» e «Le tue domande». La riga è bianca come i moduli, con l'icona `question-circle` nel
  cerchio di 2,4 rem, ed è più alta di quella di un modulo e staccata di 24 px dall'ultimo
  (contro i 16 fra due moduli): non è un modulo del corso, ma un'occasione in più per chiarire
  i dubbi (23/10, Alessandro).
  **Si apre da sola** dopo l'invio di una domanda e dopo un invio respinto; alla visita
  successiva riparte chiusa. Il comando ha sempre lo spazio della parola più lunga, così la
  riga non cambia forma aprendola.

**Le misure sono quelle dei moduli** (0153): titoli 1,05 rem, domande, risposte e testi 0,9 rem
come le lezioni, i dettagli 0,8 rem; una domanda aperta passa in grassetto. Nell'archivio la
ricerca sta in fondo.

- **Lo studente fa una domanda all'esperto** su un modulo del corso o sul corso in generale, e
  vede le sue con lo stato: in attesa, pubblicata, non pubblicata. Se c'è un errore il testo
  resta nel campo. **La domanda è lunga al massimo 1.000 caratteri**, con il contatore sopra
  l'angolo in alto a destra del campo («1000 caratteri rimasti», a scalare): lo stesso della
  presentazione del profilo e delle risposte aperte, con lo stesso script. Il limite vale anche
  senza JavaScript (`maxlength`) e sul server.
- **La riceve l'esperto**, con **un'email per ogni domanda nuova** all'Amministratore (corso,
  modulo, nome, testo intero). Non c'è più un tutor assegnato.
  Lo studente non riceve avvisi: trova la risposta tornando al corso.
- **L'esperto** risponde dalla pagina **«Domande»**, una voce della sua barra laterale con il
  numero di quelle in attesa. Prima di pubblicare si possono correggere il testo,
  per esempio per togliere dettagli personali, e il modulo. **Ogni risposta si pubblica**:
  non ci sono risposte private. Una domanda doppia, fuori tema o troppo personale si
  **scarta**, e lo studente la vede «Non pubblicata».
- **L'archivio lo vedono tutti gli iscritti al corso, di ogni gruppo**, diviso per modulo
  nell'ordine del corso con «Il corso in generale» in fondo, ciascuna domanda in un `details`.
  **La risposta è di tutti, la persona è della classe** (25/10, la regola della Bacheca):
  - una domanda su un modulo si legge quando quel modulo è aperto per chi guarda; lo staff le
    legge tutte, e quelle sul corso in generale sono sempre visibili. Si chiede solo sui moduli
    aperti: il menu non offre i chiusi, e il server li rifiuta;
  - il nome di chi ha chiesto, **come l'ha scelto nel profilo** (`PersonName::shown()`), lo
    vedono lui, i compagni dei suoi gruppi del corso e il tutor di quei gruppi, che lo vede per
    intero; per tutti gli altri, tutor compresi, è «uno studente del corso». **La ricerca** cerca nelle domande e nelle risposte, senza JavaScript
  (`?corso=…&cerca=…` sulla pagina «L'esperto risponde»); `%` e `_` si cercano come testo.
- **Correggere e togliere** (08/10). Nella pagina «Domande», sotto quelle in attesa, la parte
  **«Pubblicate»**, divisa per corso: ogni domanda si apre per correggere domanda, modulo e
  risposta («Salva»), o per **toglierla dall'archivio**. Tolta, torna «Non pubblicata», con la
  risposta e chi l'aveva data, e lo studente la vede ancora fra le sue con quello stato.
  (Il collegamento «Modifica» che c'era nell'archivio del corso è sparito con lui, il 09/10:
  `/domande?apri=` apre comunque una pubblicata.) La regola di chi può è una sola,
  `QuestionController::puoGestire()`: chi ha `question.answer`, l'admin.
- **Niente risposte fra studenti, commenti o voti**: è la decisione di non fare messaggistica
  fra studenti, e in mezzo c'è sempre l'esperto.

Le regole stanno in `App\Models\QuestionModel`, il permesso nel controller: `question.answer`,
dell'admin. Il permesso `question.answer_own` del tutor è stato tolto il 09/10 (migrazione
`2026_10_09_esperto.sql`). «Scarta» è un modulo a sé, nella riga di «Pubblica» con l'attributo
`form`: dentro il modulo di pubblicazione diventerebbe il suo invio predefinito.
`tests/domande_test.php` prova attesa, pubblicazione e archivio; `permessi.js` chi può fare che
cosa, l'archivio e l'email all'esperto, e non al tutor.

## Video di benvenuto

Uno studente che accede per la **prima volta** vede una pagina con un video, un pulsante
«Vai ai miei corsi», e nient'altro. Una volta sola: il pulsante registra la visione in
`users.welcome_seen_at` e da lì in avanti si atterra su «I miei corsi» come sempre. Dal
profilo lo studente lo rivede dal riquadro «Video di benvenuto», con il pulsante «Rivedi il video di
benvenuto» (18/12, 0622; lo staff non ce l'ha), perché una pagina che si vede una
volta sola è una pagina che nessuno può rivedere, e chi la chiude per sbaglio avrebbe perso
quello che c'era dentro.

Il video lo imposta l'admin in **Impostazioni → Video di benvenuto**: provider (Bunny o
Cloudflare) e identificativo, come nelle lezioni. Niente `self_hosted`, che viene servito
passando dall'identificativo di una lezione e il benvenuto non è una lezione. **Senza video
configurato la pagina non esiste e nessuno viene dirottato**: il benvenuto si accende
mettendo il video, non con un interruttore a parte che si può dimenticare acceso a vuoto.

Quattro decisioni che non sono evidenti dal codice:

- **Chi era già iscritto non lo vede.** La migrazione riempie `welcome_seen_at` per tutti gli
  utenti esistenti al momento in cui viene applicata: chi è dentro da prima non viene
  interrotto da una schermata nuova. Lo vedranno solo gli account creati da lì in avanti. Per
  farlo rivedere a una persona bisogna svuotargli la casella a mano.
- **Dopo il cambio password, non prima.** Chi entra con una password temporanea deve prima
  sceglierne una sua: il controllo sta in `Auth::guardSession()` subito **sotto** a quello del
  cambio password, altrimenti due schermate obbligate si contendono la stessa persona.
- **Solo gli studenti.** Lo staff entra per lavorare, e un video di benvenuto davanti
  all'amministratore che deve sistemare un corso è un ostacolo, non un'accoglienza.
- **Il pulsante non dipende dall'aver guardato.** Se Bunny non risponde o il player non parte,
  si prosegue lo stesso: il peggio che può succedere dev'essere il comportamento di sempre.

Non costa una query in più: `welcome_seen_at` viaggia nella stessa query che
`guardSession()` fa già a ogni richiesta per lo stato della password.

**Le pagine esenti dal rimando sono un prefisso, non un indirizzo.** Sotto `/benvenuto` c'è
anche la POST che registra la visione: trattandola come «non esente» la si dirotta verso la
pagina del benvenuto, e il giro non si chiude mai. Trovato provando, non leggendo.

**Al primo accesso la pagina non ha il menu** (06/12, 0556, Alessandro, variante A). Prima ogni
voce del menu riportava al benvenuto, e il video ripartiva. Ora in cima ci sono solo logo e nome
a sinistra ed «Esci» a destra; titolo, video e pulsante sono centrati. Rivedendo il video dal
profilo il menu c'è. In Impostazioni › Video di benvenuto ci sono anche **«Titolo della
pagina» e «Sottotitolo della pagina»**, con il predefinito scritto nel campo in grigio chiaro
(«Benvenuto in Pistacchio» e «Due minuti per cominciare con il piede giusto.»).
`tests/benvenuto_senza_menu.js`.

## Agenda

`/agenda` risponde a una domanda sola: **che cosa mi aspetta**. Dentro ci sono due tipi di
evento — gli incontri dal vivo dei propri corsi e gruppi, e le date in cui si aprono i moduli
a rilascio programmato. Nell'elenco li distingue anche un'etichetta scritta; nella griglia del
mese solo il colore, per scelta (vedi più sotto, **I colori del mese**). Le due
etichette («Incontro dal vivo», «Apertura di un modulo») stanno in `Agenda::etichettaTipo()`
e non nella vista: compaiono in due punti — sotto al titolo nell'elenco e nel testo che un
lettore di schermo annuncia nella griglia del mese — e scritte due volte divergono.

**Due viste, un indirizzo** (`/agenda?vista=mese`), così il collegamento che si manda a
qualcuno porta la vista che si stava guardando.

**Dal 05/12 (0551) l'Agenda si apre sul mese**, per tutti i ruoli, anche senza appuntamenti
(la griglia vuota, senza legenda); l'elenco è a un clic (`?vista=elenco`), con i pulsanti
nell'ordine «Mese», «Elenco». `tests/agenda_mese.js`.
Sotto il titolo lo studente legge: «Qui puoi consultare gli appuntamenti dei tuoi corsi e dei tuoi
gruppi e scoprire quando saranno disponibili i nuovi moduli.» (16/12, 0615).

- **Elenco**: «Oggi», «Nei prossimi sette giorni», «Pianificato», e in
  fondo i passati, richiusi. Sette giorni e non «fino a domenica»: di domenica pomeriggio il
  secondo criterio lascerebbe vuoto proprio il gruppo che interessa. Un incontro cominciato
  ma non finito resta fra quelli di oggi — è il momento in cui serve di più — e lì compare il
  pulsante «Entra», che appare solo da un quarto d'ora prima dell'inizio fino alla fine.
- **Mese**: griglia che comincia di lunedì, con i giorni di orlo in grigio. **Il giorno
  corrente si riconosce dalla forma, non dal colore**: cornice nel colore principale e numero
  dentro una pastiglia tonda piena, senza riempire la cella. Prima la cella usava
  `--color-primary-soft`, cioè lo stesso valore dello sfondo delle pastiglie degli incontri:
  oggi si leggeva come un incontro largo quanto il giorno. Nessuna tinta tenue alternativa
  regge — misurate, distano 6-11 dai `soft` delle quattro tavolozze, contro i 28-32 che
  separano i `soft` dal bianco — e una quinta tinta andrebbe riverificata contro ogni
  tavolozza più il colore principale libero. `accessibilita.js` ora verifica, sui colori
  calcolati, che la cella di oggi non abbia lo sfondo di una pastiglia. Sotto alla
  griglia c'è la **legenda** dei colori, e passando il mouse su una pastiglia il tipo
  compare come suggerimento del browser (`title`). La legenda dice che cosa vuol dire ogni
  colore, ma non basta per il criterio 1.4.1 delle WCAG, che chiede un segno oltre al colore:
  nella griglia incontro e apertura si distinguono solo dal colore, per scelta di Alessandro
  (10/12, «l'Agenda deve potersi leggere comodamente solo con la differenza di colore degli
  slot»; niente icone). Il suggerimento del mouse non si vede da tastiera né col dito; un
  lettore di schermo annuncia il tipo dal testo nascosto dentro a ogni pastiglia. Sotto i 36 rem di
  spazio diventa l'elenco dei soli giorni che hanno qualcosa: sette colonne in 320 px fanno
  caselle da 40 px, dove un titolo non ci sta e un bersaglio da toccare nemmeno.

Settimana e giorno non ci sono, ed è una scelta: senza orari fitti mostrerebbero le stesse
due righe dell'elenco occupando uno schermo intero. Si aggiungono il giorno che gli incontri
saranno molti — la forma degli eventi in `App\Core\Agenda` è già quella giusta, e un terzo
tipo di evento (una scadenza dei questionari, che oggi non esiste) si aggiunge in un posto solo e
compare in tutte e due le viste e nel calendario esterno.

**Le aperture dei moduli anche per lo staff** (27/11, 0500–0503). Prima si leggevano dalle
iscrizioni, e lo staff non è iscritto: l'Amministratore non ne vedeva nessuna. Ora
l'Amministratore vede tutte le aperture di tutti i corsi, con per chi («Gruppo Giallo»,
«Gruppi Giallo, Verde», «iscritti senza gruppo»); il tutor quelle dei suoi gruppi; l'assistente
quelle dei gruppi dei suoi tutor, solo con l'interruttore «Incontri e aperture moduli» acceso
(spento, l'Agenda gli risponde «accesso negato» e sparisce dal suo menu). La data di ciascun
gruppo è la sua, se ne ha una, altrimenti quella del modulo (`AgendaModel::apertureTutte`,
`AgendaModel::perChi`). **Incontri e aperture di un corso in bozza** compaiono a chi li vede,
segnati: nell'elenco sbiaditi, con il bordo tratteggiato e l'etichetta «Bozza»; nel mese con la
pillola più chiara e tratteggiata e «In bozza» nella legenda; nel calendario del telefono
«(Bozza)» in coda al titolo. Delle bozze si mostra solo quello che deve ancora venire.
`tests/agenda_bozze.js`.

### I colori del mese (10/12, 0578)

Con «Terracotta» e «Ocra» incontro e apertura erano lo stesso beige (segnalato da Alessandro su
SupportHost): i due fondi avevano la stessa chiarezza in ogni tavolozza (contrasto fra loro da
1,00:1 a 1,04:1). Alessandro ha scelto di distinguerli solo dal colore, variante C:

- **l'incontro nel colore della tavolozza**, più pieno: `color-mix` del colore principale al 35%
  sul bianco (in bozza al 16%); **l'apertura in beige chiaro** `#F3EADA`. I due fondi
  differiscono almeno di 1,3:1 in ogni tavolozza (1,36:1 con «Ocra»);
- **il testo** di tutte le pillole è quello della pagina (`--color-text`), almeno 4,5:1 su ogni
  fondo; prima era un verde fisso, anche su rosa con «Bordeaux»;
- **l'incontro di un modulo chiuso**: righe del colore dell'incontro e bianche, e il bordo nel
  colore principale, che sul bianco fa almeno 4,5:1 con ogni tavolozza e con un colore scelto a
  mano (`Theme::perche` non ne accetta altri). Nella legenda il suo quadratino è a righe;
- **sul telefono** il puntino dell'apertura è `#B08A2E`: stacca dal fondo (3,2:1) e da ogni
  colore principale (almeno 1,68:1); `#9A6B1F` era quasi quello di «Terracotta» e «Ocra».

`tests/agenda_colori.js` misura tutto questo nelle otto tavolozze.

**Chi vede cosa** non si decide qui: la regola è una sola, in `App\Core\LiveScope`, e la usano
la pagina «Sessioni live», l'agenda e il calendario esterno. Prima stava dentro al controller
delle sessioni come metodi privati, e andava bene finché gli incontri si guardavano da una
pagina sola.

**Dal titolo alla prima voce c'è la stessa distanza** nei gruppi (Oggi, Nei prossimi sette giorni,
Pianificato) e nello Storico aperto: 0,8 rem sotto il titolo (10/10). Nello Storico il margine
c'è solo da aperto, perché il titolo sta in un `summary`: da chiuso allungherebbe la riga.
`accessibilita.js` confronta le due distanze, misurate dal fondo della riga di testo del titolo.

### Il mese al telefono (30/10)

Sotto i 36 rem di spazio la vista «Mese» è **un calendario piccolo**, con un puntino per impegno
nel colore del suo tipo e oggi nel cerchio verde, e **sotto il giorno scelto**, con la data
intera («Venerdì 16 ottobre») e «Oggi» in evidenza: all'apertura oggi, o il primo giorno con
impegni; toccando un giorno si passa al suo (`agenda-mese.js`). Il cambio di mese sta su una
riga, con le frecce ai lati. Senza JavaScript si vedono tutti i giorni con impegni.

### Il calendario nel proprio programma

Due modi, dalla stessa pagina:

- **un incontro alla volta**: `/agenda/evento/{id}.ics`, che chiede l'accesso come ogni altra
  pagina e risponde 404 per un incontro che non è fra i propri. Il collegamento «Aggiungi
  al calendario» compare **finché l'incontro non è finito**: nello Storico non c'è, perché
  mettere in agenda un appuntamento già passato non serve a niente;
- **tutta l'agenda, sempre aggiornata**: un indirizzo personale `/calendario/{token}.ics` da
  incollare in Google Calendar, Calendario di Apple o Outlook, con «Copia» accanto.

Accanto all'indirizzo la pagina mostra **da quando esiste e quando è stato letto l'ultima
volta**: è quello su cui si decide se tenerlo. Un calendario che non risulta letto da mesi
si disattiva, e una lettura che non si spiega è il motivo per cui il pulsante «Rigenera» sta
lì sotto — rigenerare è una revoca, il link vecchio smette di funzionare subito. Non si
registra **chi** ha letto (niente indirizzi IP, niente nomi di programmi): la data basta a
decidere, il resto sarebbe un registro di abitudini che nessuno ha chiesto.

Il secondo è **l'unico indirizzo interno che risponde senza accesso**, e lo fa perché deve: a
rileggerlo è un programma, ogni tanto, senza nessuno davanti che possa scrivere una password.
Al posto dell'accesso c'è il token, che quindi **è una credenziale**: 24 byte dal generatore
crittografico, colonna `users.calendar_token` con un indice unico, NULL finché non lo si
chiede — un segreto che non è mai stato creato non può essere rubato. Si rigenera e si
disattiva dall'agenda, e la pagina dice in chiaro che chi ha quel link vede gli impegni di
quella persona. Un utente disattivato non ha più calendario, anche se il link gli è rimasto
nel telefono.

Il file è un `METHOD:PUBLISH` con un `VEVENT` per evento, diverso dall'invito che parte per
email (`METHOD:REQUEST`, con organizzatore e invitato): un calendario sottoscritto elenca,
non invita, e mandare dei REQUEST in un feed vorrebbe dire chiedere a ogni rilettura di
rispondere a un invito già accettato.

### Data e ora su una riga, il mese (06/11)

Nei riquadri dell'Elenco dell'Agenda e di «Sessioni live» (sono gli stessi) data e orario stanno
su una riga sola: la colonna della data è larga 13 rem e non va a capo, uguale per tutte le voci,
così gli orari si incolonnano (0342, 0343, 0346: con l'anno). Al telefono la data sta sulla sua
riga. `accessibilita.js` controlla «data e ora di ogni voce su una riga sola».

Nella vista mensile i pulsanti del mese precedente e successivo hanno il triangolo pieno dei
collegamenti «indietro» (`.freccia-triangolo`, girato verso destra per il successivo) al posto
di «←» e «→», quasi invisibili (0351); il nome del mese mostrato è a 1,3 rem (0352).

## La barra laterale: il ramo del corso

Dal 17/10 (Alessandro, variante C del mockup) le voci che riguardano un corso compaiono solo
**dentro un corso**: un ramo subito sotto «I miei corsi» (per lo staff «Corsi») con il nome del
corso e, rientrate, **Bacheca**, **L'esperto risponde**, **Il mio gruppo** (lo studente, il suo
gruppo in quel corso) e **Tre parole** (il tutor del gruppo e l'admin, se il corso le chiede).
Il ramo è sempre uno solo, quello del corso aperto; si cambia corso da «I miei corsi». Ogni voce
la vede solo chi la può aprire; sulla Bacheca, per chi modera, il numero delle proposte da
valutare. L'admin, che è l'esperto, ha «Domande» come prima.

«Dentro un corso» vuol dire ogni pagina i cui dati lo dicono — la pagina del corso, lezioni,
questionari, Modifica corso, report e fruizione del corso, Bacheca, «L'esperto risponde», Tre
parole: lo legge `View::render()` dai dati `course`, `module` o `corso` (`App\Core\CorsoCorrente`),
così una pagina nuova di un corso ha il ramo da sola.

## Bacheca

Una per corso (17/10, Alessandro): le risorse condivise, per **categorie**. La leggono gli iscritti
di tutti i gruppi, i tutor dei gruppi del corso, l'assistente (in sola lettura) e l'admin. La
prima pagina è una griglia di riquadri, uno per categoria, con la tinta chiara, il filo e il
titolo nel colore della categoria, la descrizione e il numero delle risorse pubblicate.

- **Le categorie** le crea l'admin nel riquadro «Bacheca» di Modifica corso: nome, colore,
  descrizione fino a 200 caratteri, ordine. **Il colore è libero**, da una tavolozza continua
  (tinte in orizzontale, dal chiaro allo scuro, in OKLCH, più l'intensità e il selettore del
  browser, che senza JavaScript basta da solo): il filo e la tinta usano il colore scelto, il
  titolo la stessa tinta scurita solo quanto serve a leggersi (almeno 4,5:1). **Una categoria si
  elimina** quando non ha risorse pubblicate né proposte da valutare (29/12, 0670); altrimenti la
  frase dice di spostarle o toglierle. Se contiene risorse tolte o non pubblicate la conferma dice
  quante sono: si cancellano con la categoria, **e anche i loro file**.
  `tests/bacheca_elimina_categoria.js`.
- **Le risorse** hanno titolo, tipo («Scheda pratica», «Promemoria», video, podcast, articolo,
  altro), categoria, link facoltativo (solo http/https) e descrizione. **Video e podcast sono
  solo link**, mai incorporati. Pubblicano l'admin e i tutor del corso (permessi `board.manage` e
  `board.manage_own`), e possono allegare un file: **solo documenti** (PDF, Word, PowerPoint,
  Excel, testo), **al massimo 3 MB** o meno se il php.ini ne accetta meno. Il file si controlla
  anche nel browser appena lo si sceglie, e il server ricontrolla. **In una categoria le risorse
  sono divise per modulo**, nell'ordine del corso (26/12, 0646); dentro un modulo prima quelle in
  evidenza, poi dalla più recente. Prima, ripetendo il corso con un gruppo nuovo, in cima c'erano le
  risorse degli ultimi moduli. `tests/bacheca_edizioni.js`.
- **Gli studenti propongono** una risorsa, senza file. La proposta resta in attesa finché il tutor
  del loro gruppo, o l'admin, non la pubblica (scegliendo la categoria) o la scarta, con
  un'email al tutor per ogni proposta nuova. Lo studente vede lo stato in «Le tue proposte».
  Proporre e raccontare dipendono dall'interruttore «Proposte in Bacheca» (vedi **Ruoli**).
- **«Questa me la tengo»** è privato, con la scheda «Le mie risorse». **«Come l'ho utilizzata»**,
  fino a 500 caratteri, uno per persona, si pubblica subito con l'avvertenza sui dettagli
  privati; chi modera lo può nascondere, e resta visibile a chi l'ha scritto.
- **Ogni risorsa appartiene a un modulo** del suo corso (25/10, Alessandro), obbligatorio, e lo
  studente la vede solo quando quel modulo è aperto per lui: la stessa regola di lezioni,
  materiali e incontri (data di apertura, anche quella del suo gruppo, e questionario
  obbligatorio). Lo staff le vede tutte. Il campo «Modulo» sta prima della categoria: lo studente
  che propone sceglie fra i moduli aperti per lui, chi pubblica fra tutti, e il tutor lo può
  cambiare. Il blocco è anche sul server: una risorsa di
  un modulo chiuso non si tiene, non si racconta, non si scarica, e una proposta in un modulo
  chiuso non nasce. I conti dei riquadri contano solo le risorse che chi guarda vede. Eliminare
  un modulo elimina anche le sue risorse (i file restano sul server), e la conferma lo dice.
- **La risorsa è di tutti, le persone sono della classe**: i racconti «Come l'ho utilizzata» e
  il nome di chi ha proposto una risorsa li vedono la persona stessa, i compagni dei suoi gruppi
  del corso e chi la modera (il tutor del suo gruppo, l'admin). Per gli altri la risorsa proposta
  da uno studente è «Condivisa in bacheca». L'assistente non li vede, come foto e presentazioni.

Regole in `App\Auth\BachecaScope` (chi vede, pubblica e modera) e `App\Core\Bacheca` (campi,
link, ordine, colori). I file stanno in `storage/bacheca/`. Migrazioni
`2026_10_17_bacheca.sql`, `2026_10_17_bacheca_colori.sql` e `2026_10_25_bacheca_moduli.sql`.

### Le bacheche di tutti i corsi e le categorie in una pagina (06/11)

**La pagina «Bacheca» di tutti i corsi (`/bacheca/corsi`) è stata tolta il 13/11 (0365)**: il
supervisore arriva a ogni bacheca dal ramo del corso, e l'indirizzo risponde 404. Resta la pagina
delle categorie di un corso. Il testo che segue racconta com'era.

Per chi gestisce la Bacheca di tutti i corsi (`board.manage`: l'admin e il supervisore):

- **«Bacheca»** (`/bacheca/corsi`): una riga per corso, con stato, categorie, risorse
  pubblicate, proposte da valutare e «Apri la bacheca». Ci porta la voce «Bacheca» del menu del
  supervisore (che dalla 0358 la apre anche dal ramo del corso); l'admin dal ramo del corso,
  come prima.
- **«Categorie della bacheca»** (`/bacheca/corsi/{id}/categorie`): lo stesso riquadro della
  scheda del corso, in una pagina sua. «Gestione categorie» nella bacheca porta qui, per tutti;
  le azioni sulle categorie tornano qui (campo `torna`), mentre dalla scheda del corso tornano
  alla scheda.

## Tre parole

Idea di Alessandro (20/10) per gli incontri su Meet che seguono ogni modulo: lo studente,
completato un modulo, scrive **le prime tre parole che gli vengono** — sensazioni, emozioni,
stati d'animo, pensieri, immagini —, fino a 30 caratteri ciascuna. Il riquadro sta nella pagina
del corso, sopra i moduli.

- **Facoltative**: il riquadro resta finché non risponde, ma non blocca niente.
- **A corso completato non si chiedono più** (31/12, 0685): superata la verifica finale il riquadro
  sparisce. In un corso senza verifica finale restano solo quelle dell'ultimo modulo completato,
  perché il corso finisce con lui. `tests/tre_parole_fine_corso.js`.
- **Corso per corso**: si attivano in Modifica corso, spente di partenza, e **si chiedono solo
  per i moduli completati da quel momento** (`courses.three_words_since`), non per quelli finiti
  prima.
- **Con il nome, e non si cambiano**: lo studente legge «Il tuo tutor e l'amministratore possono
  leggerle. Una volta inviate non si cambiano.»
- **Le leggono il tutor del gruppo e l'admin** in «Tre parole», nel ramo del corso, **sempre per
  gruppo** (30/10): servono all'incontro di quel gruppo. Gruppo e modulo si scelgono da due menu
  (il modulo per titolo); all'apertura il primo gruppo in ordine alfabetico, e il modulo più
  recente con delle parole. Non c'è «Tutti»: le parole di chi non ha un gruppo non si leggono qui.
- **«1 studente su 7 ha risposto»**: 7 sono i membri del gruppo.
- **«Anonime»**, di partenza: **la nuvola delle parole**, la più scritta nel mezzo, le altre ai
  lati ad altezze sfalsate, con il numero accanto a ognuna (anche ×1). Ogni quantità ha una
  misura e un colore fissi (×1 … ×5, poi «da ×6»), spiegati dalla riga «Quante volte». Niente
  nomi: in un Meet con lo schermo condiviso non compaiono per sbaglio.
- **«Nominative»**, a richiesta: chi ha scritto che cosa e, in grigio, chi ha completato il modulo ma
  non ha ancora scritto le parole, con il trattino al loro posto e una nota sotto la tabella (24/12,
  0629). `tests/tre_parole_in_grigio.js`.

Regole in `App\Core\TreParole`. Migrazione `2026_10_21_tre_parole.sql`.

## Esercizi H5P

Esercizi interattivi creati con **Lumi** (l'editor H5P per computer) ed esportati come file
`.h5p`, mostrati con il riproduttore **h5p-standalone 3.8.0** (MIT, in `public/assets/h5p/`)
**dentro un iframe**: lo studente li vede come in Lumi e gli stili della piattaforma non entrano
nell'esercizio. **Carattere e colori del tema** sì, da `/h5p/tema.css`: i pulsanti degli esercizi
a domande nel colore principale, i riquadri e le parole di «Drag the Words» nella tinta del tema;
il verde e il rosso di giusto e sbagliato restano quelli di H5P, perché hanno un significato.

**Sicurezza, livello base** (21/10, Alessandro). Un `.h5p` è un archivio zip con dentro anche
codice JavaScript: lo carica solo chi può modificare il corso (l'Amministratore, e il supervisore
nelle sue bozze); si apre **voce per voce** in una
cartella di `storage/h5p/` scelta da Pistacchio (niente «..», niente percorsi assoluti, niente
php, html, `.htaccess`, solo le estensioni di H5P più js e css nelle librerie, al massimo 3.000
file e 300 MB) e **deve contenere il codice della sua libreria principale**. I file li serve PHP
a chi può aprire il questionario o la lezione, con il tipo deciso dal server e `nosniff`. Il
livello rafforzato — i file da un sottodominio a parte — si potrà aggiungere cambiando solo
l'indirizzo dei file.

### Come questionario del modulo
Creando un questionario si sceglie «Domande» o «Contenuto H5P» e si carica il file. **Solo tipi
che danno un punteggio**: Accordion, Timeline, Dialog Cards, Image Hotspots e gli altri da
guardare o esplorare si rifiutano con il loro nome, perché come questionario non verrebbero mai
superati. **Ogni verifica è un tentativo**, vale il migliore, e griglia, report, completamento
del modulo, sblocco e attestato funzionano come per i questionari a domande; accanto alla
percentuale «5 su 5». Il punteggio arriva dagli eventi xAPI dell'esercizio principale (non delle
singole domande di un Question Set) e il server controlla che abbia senso (numeri, fra zero e il
massimo). Si sostituisce il file in Modifica questionario. Schermo intero spento: copriva il
titolo sul telefono.

**Il punteggio lo manda il browser**, e chi sa usare gli strumenti per sviluppatori lo può
falsificare: il server controlla che abbia senso, non che sia vero. Per questo un questionario
H5P **non può essere il questionario obbligatorio né la verifica finale** (29/10, vedi
**Questionari**).

### Dentro le lezioni
In Modifica lezione, «Contenuti interattivi H5P»: **uno o più contenuti**, oltre al questionario
del modulo, di **qualunque tipo**. Aggiungi e Sostituisci si fanno al «Salva», insieme al testo,
così caricare un esercizio non fa perdere niente; «Rimuovi dalla lezione» ricarica la pagina, e
se il testo ha modifiche non salvate lo dice prima.

**Dove compare lo decide chi scrive**: il pulsante **«Esercizio H5P»** della barra dell'editor
elenca i contenuti della lezione e mette quello scelto nel punto del cursore, come segnaposto
tratteggiato («Esercizio interattivo: stop.h5p (Drag the Words)») che si sposta, si copia e si
cancella intero. Nel testo salvato è `<div data-h5p="12">…</div>`: il sanificatore lascia
l'attributo solo su un `div` e solo con un numero. Nella lezione, al suo posto, c'è l'esercizio,
con sotto «Esercizio interattivo · non dà una valutazione». Un contenuto non messo nel testo
compare dopo il testo; messo due volte, compare una volta; il segnaposto di un contenuto
eliminato non mostra niente, e nell'editor diventa rosso. Sostituire un contenuto tiene il suo
posto nel testo e cambia l'indirizzo dei file, così il browser non usa la copia vecchia.
Le cartelle dei contenuti restano sul server come gli altri file caricati (vedi **File
caricati**).

**Nessun punteggio si salva**, ma **«Segna come completata» si sblocca quando lo studente ha
usato tutti gli esercizi** della lezione — una risposta, un clic o un Invio dentro l'esercizio,
una voce aperta: guardarlo non basta —, con il conto nella frase sotto il pulsante («Fai i due
esercizi per poter segnare la lezione come completata (1 su 2).»; con un video da guardare,
«Guarda il video e fai i due esercizi…», vedi **Copertina di avvio e completamento delle
lezioni**). Gli esercizi usati si ricordano per la
scheda, ricaricando la pagina non si ricomincia. Come per il video, la regola sta nel browser:
senza JavaScript, o se un esercizio non si carica, il pulsante resta usabile. Gli esercizi si
avviano uno dopo l'altro, perché il riproduttore li prepara in una variabile globale della pagina.

Regole in `App\Core\H5P` (voci dell'archivio, `h5p.json`, punteggi, nomi dei tipi),
`App\Core\H5PArchivio` (apertura e file) e `App\Core\LezioneH5P` (segnaposto); lo script
`h5p-questionario.js` per i questionari, `h5p-lezione.js` e `h5p-editor.js` per le lezioni.
Migrazioni `2026_10_22_h5p.sql` e `2026_10_23_h5p_lezioni.sql`.

## Le date

**Nelle pagine** (06/11, 0346): «16/09/2026 18:00» dove c'è anche l'ora, «16/09/2026» dove c'è
solo il giorno; mai come stanno nel database («2026-09-16 18:00:42»), mai senza zeri
(«3/11/2026»), senza anno («16/09») o con «alle». `App\Core\Quando` le scrive
(`dataOra()`, `data()`). Dal 25/11 (0461) anche i due modi di dire relativi che restavano
(«ieri (24/11/2026 11:52)» nel report dello studente e «Ultimo giro: oggi alle 10:15» nella coda
delle email) sono scritti allo stesso modo. `tests/date_e_ore.js`. `accessibilita.js` controlla su ogni pagina «nessuna data nel formato del
database».

**Nei file scaricati** (06/11, 0347) le date servono a lavorare in Excel: le colonne di date
partono sempre dal valore del database e le converte il generatore del file. Nell'**XLSX** sono
date vere — un numero che Excel ordina e con cui calcola — mostrate come «16/09/2026 18:00»
(tipo `data`) o «16/09/2026» (tipo `giorno`); un valore non data ma numerico resta un numero (il
file dello studente ha due tabelle una sotto l'altra). Nel **CSV**, solo testo, escono come
«2026-09-16 18:00», che Excel riconosce con qualunque lingua e che si ordina anche da testo
(`Csv::send` riceve gli stessi tipi). `tests/scaricati.js` scarica i nove file nei due formati e
guarda ogni colonna di date.

## La gerarchia dei riquadri

Tre livelli che si distinguono a colpo d'occhio (06/11, 0348–0350): il titolo della pagina
(24 px), il **titolo del riquadro** (`.card h2`, 1,2 rem, peso 600, 1 rem sotto) e
l'**etichetta del campo** (0,92 rem, peso 500, in tutte le famiglie di moduli). Prima titolo del
riquadro ed etichetta erano 16 e 15,2 px, tutti e due a 600. Il titolo «Amministrazione» della
barra laterale (`.nav-section`) è a 0,8 rem (0340).

«Il mio profilo» al telefono: la scelta del file e «Sostituisci» (o «Carica») stanno a destra
della foto (0348). `accessibilita.js` controlla, nel profilo, la gerarchia e il pulsante.

### La scala dei testi (18/11, 0383–0389)

Alessandro: «Pistacchio deve essere visivamente coerente, non un miscuglio di font e gerarchie a
caso». Ogni testo è a una di **sette misure**, scritte come variabili in cima al foglio di stile:

| Variabile | Misura | Per |
|---|---|---|
| `--fs-pagina` | 1,5 rem | il titolo della pagina |
| `--fs-gruppo` | 1,4 rem | il titolo di un gruppo di riquadri |
| `--fs-riquadro` | 1,2 rem | il titolo di un riquadro |
| `--fs-sottotitolo` | 1,05 rem | un sottotitolo dentro un riquadro |
| `--fs-testo` | 1 rem | il testo |
| `--fs-secondario` | 0,92 rem | etichette, note, comandi |
| `--fs-piccolo` | 0,8 rem | i dettagli |

I titoli sono a peso 600, le etichette a 500, e c'è un solo grigio (`--color-text-muted`). Fuori
scala resta solo il testo dentro un disegno: iniziali dei gruppi senza logo, icone, frecce di
ordinamento, parole della nuvola delle Tre parole, punteggi e numeri in evidenza, il motto delle
pagine pubbliche, la copertina segnaposto, il codice. Pulsanti e campi file usano il carattere
della pagina.

**Il piede della barra laterale** (0386, 0388, 0389): nome ed «Esci» stanno su una riga quando ci
stanno; se il nome è lungo, «Esci» va sotto, rientrato sotto il nome. Tutte e due le forme stanno
a 18 px dal fondo dello schermo. Lo decide `piede-barra.js` (classe `una-riga`).

`tests/scala_testi.js` visita tutte le pagine di ogni ruolo e controlla misure, carattere e pesi.

## Icone

Dal 18/10 accanto ai comandi ci sono le icone di **Bootstrap Icons 1.11.3** (MIT), scritte come
SVG nella pagina da `App\Core\Icona`, **sempre accanto alla parola** e nascoste ai lettori di
schermo.

- **Il vocabolario**: una parola ha sempre la stessa icona, e l'icona segue quello che il comando
  fa — più per creare, matita per modificare, **cestino solo dove si perde qualcosa**, cerchio con
  la X per «tolgo, ma non cancello», frecce per riordinare, spunta piena per «fatto» e
  «completato».
- **I principi** (Nielsen Group, scritti nella classe): un'icona solo se si riconosce a colpo
  d'occhio; sì ad azioni standard, comandi ripetuti nelle righe, stati e tipi; **no alla
  navigazione**, ai concetti astratti, alle metafore inventate e alla decorazione; poche icone
  diverse per schermata.
- **Niente segni scritti a mano** (✓, ↑, ↓) nelle viste.

`tests/icona_test.php` controlla il vocabolario, le pagine che lo seguono, l'assenza di icone sui
collegamenti di navigazione e di segni scritti a mano.

## Versione e «Informazioni su Pistacchio LMS»

La versione sta nel file **`VERSION`**, nella cartella principale, nel formato
`maggiore.minore.patch`: le prime due cifre le decide chi guida il progetto, la terza è il numero
della patch che l'ha portata, e ogni patch la aggiorna. La legge `App\Core\Versione` dal file e
non da git, perché sul server la cartella `.git` di solito non c'è.

In **Impostazioni**, in fondo, la tessera «Informazioni su Pistacchio LMS» porta a una pagina con
il logo, il nome, la versione, il collegamento al repository (in una scheda nuova) e **i dati per
l'assistenza**: la versione di PHP, il database («MySQL 8.0.30», «MariaDB 10.11.14») e la data
d'installazione, presa da `storage/installed.lock` o, senza, dal `.env` (`App\Core\Ambiente`), e dal
06/11 (0337) **OPcache**: «attivo», «non attivo» o «non installato» (`Ambiente::opcache()`, che lo
chiede a OPcache o, se il server non lo permette, guarda `opcache.enable`). In produzione deve
essere attivo.
La vede solo chi apre le impostazioni: la versione esatta, mostrata a tutti, aiuterebbe chi cerca
un'installazione con un difetto noto.

**La data di modifica negli indirizzi di foglio di stile e script** (08/12, 0569). Il server non
dice al browser per quanto tenere foglio e script, e il browser per un po' riusa la copia che ha:
dopo un aggiornamento serviva Ctrl+F5. Ora ogni indirizzo di `public/assets` porta la data di
modifica del file (`?v=…`, `App\Core\Risorsa::url()`, `FoglioDiStile::href()`): cambia il file,
cambia l'indirizzo, e il browser lo riscarica da solo. Proprio per questo dal 12/12 (0590) il browser
può tenere foglio e script **per un anno** (`public/assets/css/.htaccess` e `js/.htaccess`, non
`public/.htaccess`, che sugli hosting con cPanel contiene anche le righe del pannello); lo stesso per
logo, favicon e sfondo. `tests/risorse_test.php` controlla che nessuno
script scritto a mano nelle viste resti senza la data.

## Le novità dal 13 al 19/11 (0360–0393)

### Solo gli studenti partecipano (0360, 0362)

**Solo lo studente invia un questionario e segna una lezione come fatta**: per tutti gli altri
ruoli il questionario si vede con le risposte spente e «Sola lettura: le risposte non si
inviano.», e il server rifiuta l'invio e «Segna come fatta» (`!Auth::hasRole('studente')`).
**Ai corsi si iscrivono e nei gruppi entrano solo gli studenti**, per qualunque strada
(`EnrollmentModel::enrollMany`, `GroupModel::addMember`); «Esplora corsi» è solo degli
studenti. Uno studente che diventa staff esce dai suoi gruppi e tiene le iscrizioni, con «Ora è
tutor: iscrizione di quando era studente.» fra gli iscritti; non gli si emettono più attestati.

### La bozza e il suo passaggio (0366)

Una bozza è sempre **presso qualcuno**: quella del supervisore presso di lui, quella
dell'Amministratore presso l'Amministratore. La modifica solo chi la ha; l'altro la legge
(`CourseRights::canEdit`). «**Invia all'Amministratore**» (il supervisore) e «**Riprendi il
corso**» (l'Amministratore) la passano all'Amministratore, una volta sola e senza ritorno, con la
conferma del browser e un'email («Corso inviato all'Amministratore», «Corso ripreso
dall'Amministratore»). In «Gestione corsi» lo stato dice «Bozza presso supervisore», «Bozza
presso Amministratore» o «Pubblicato».

### La tabella delle rotte (0368)

`tests/rotte_tabella.js` scrive, per ogni rotta di `app/routes.php`, che cosa risponde a chi non
è entrato e a ciascun ruolo; `tests/rotte.js` lo confronta con il sito ed è rosso anche quando
una rotta non ha la sua riga. Una pagina nuova non nasce senza che qualcuno abbia deciso chi la
apre.

### Questionari con dei tentativi, e l'avanzamento (0371, 0372)

Quando un questionario ha dei tentativi, le domande **non si aggiungono né si tolgono**, il loro
tipo non cambia e le opzioni restano quelle; si correggono i testi, le risposte giuste e la
soglia. Se cambia almeno un voto, prima la pagina **«Ricalcolo dei voti»** dice che cosa cambia
(chi non supera più, chi supera ora, i moduli che si richiudono), poi «Salva e ricalcola» scrive
modifica e voti nuovi insieme (`App\Core\Ricalcolo`). Gli attestati già emessi restano.
**L'avanzamento si ricalcola** quando si crea o si elimina una lezione o un modulo; il
«completato» resta a chi l'aveva.

### Report: il contesto dello studente e i materiali scaricati (0373, 0374)

Il report di uno studente aperto da un corso o da un gruppo mostra solo quel corso o i corsi di
quel gruppo, e torna alla pagina di partenza. **Chi ha scaricato i materiali**: lo scaricamento
di un materiale da parte di uno studente si registra (`material_downloads`, la prima volta); il
report del corso ha il riquadro «Materiali» con «Scaricato da» e i nomi, quello dello studente
la data per ogni materiale.

### Comandi pianificati (0375, 0377, 0378)

Impostazioni › **«Comandi pianificati»** (solo l'Amministratore): per avvisi, inviti e rilascio
dei moduli, che cosa fanno, ogni quanto, l'ultima esecuzione e lo stato — «regolare», «fermo»
(avvisi e inviti oltre 30 minuti, rilascio dei moduli oltre 2 giorni) o «mai partito». Se uno
non è regolare, sul riquadro nelle Impostazioni c'è un punto esclamativo rosso (#9b1717 su
#fce9e9) e accanto a «Impostazioni» nel menu il numero, insieme alle richieste di cancellazione
dei dati.

### La chiave di Google (0376)

Caricando la chiave dal pannello si salva **solo il nome del file**, cercato sempre in
`storage/google` di questo sito: per spostare il sito basta copiare il database e la cartella
`storage`. Un valore di prima, con il percorso completo, vale per il suo nome. Il percorso nel
`.env` resta com'è scritto.

### I ritorni alla pagina di partenza (0379, 0380)

Ogni collegamento «indietro» torna alla pagina da cui si è partiti, com'era (filtri, ricerca,
ordinamento, scheda), anche dopo un salvataggio. Il collegamento verso una pagina dice da dove
parte (`?da=`, `da_id=`, `torna=`), il percorso lo scrive il server e ogni pagina accetta solo le
sue partenze (`App\Core\Ritorno`). Il testo dell'«indietro» è il titolo della pagina a cui
porta.

### Privacy (0381, 0382, 0390)

L'informativa è **una comunicazione, non un consenso**: nessuna casella da spuntare, nessuna
pagina che blocca.

- **La scrive l'Amministratore** in Impostazioni › Privacy, con l'editor delle lezioni senza
  immagini, video ed H5P. «Pubblica una nuova versione» mette la data e fa comparire l'avviso;
  «Salva la correzione» cambia la versione in vigore senza avvisare. Le versioni passate restano,
  e le apre solo l'Amministratore.
- **`/privacy`**, pubblica, senza accesso: una barra in cima con un solo pulsante che riporta da
  dove si è arrivati (registrazione, accesso, email, profilo, avviso).
- **Dove si comunica**: sotto «Registrati» (andando all'informativa e tornando, nome, cognome ed
  email restano; la password mai); nell'email «Il tuo accesso» agli studenti, una riga fissa in
  fondo; «Privacy» piccolo e grigio in fondo alla pagina di accesso; il riquadro Privacy del
  profilo. Finché non c'è una versione pubblicata, nessuno di questi la nomina.
- **L'avviso** «Abbiamo aggiornato l'informativa sulla privacy» solo sulla pagina dei corsi,
  finché lo studente non lo chiude.
- **«Chiedi la cancellazione dei tuoi dati»** (profilo, solo studenti): una pagina spiega e
  chiede conferma; confermando, l'accesso si chiude subito. L'Amministratore vede le richieste in
  Impostazioni › Privacy, con la data entro cui cancellare (un mese), e «Cancella l'account».
  Riattivare l'account annulla la richiesta.
- **«Scarica i tuoi dati»** (profilo, solo studenti; 0390): un file Excel con sei fogli —
  Profilo (con i gruppi), Corsi (richiesta, pagamento, iscrizione, attestato, email di
  apertura), Lezioni e video, Questionari (una riga per risposta), Incontri dal vivo, Quello che
  hai scritto (giro del cerchio, Tre parole, domande all'esperto, Bacheca). Solo i dati dello
  studente; mai password, token, tentativi di accesso né foto. Il file si crea al momento e non
  resta sul server (`DatiPersonaliModel`, `Xlsx::buildFogli`). **Serve l'estensione zip di PHP**:
  senza, il pulsante non c'è.
- **«Scarica il tuo percorso»** (profilo, solo studenti; 18/12, 0620): un PDF per corso, da leggere,
  che **non è un attestato** e lo dice in cima. Scheda anagrafica, riepilogo del corso, stato di
  completamento, risultati e attestati, con le percentuali per difetto: il 100% solo a corso finito.
  Un corso, un PDF; più corsi, `Il tuo percorso.zip`. Senza corsi, senza Dompdf o, con più corsi, senza
  l'estensione zip il pulsante non c'è (`RiepilogoPercorso`, `RiepilogoPercorsoModel`).
  `tests/il_tuo_percorso_test.php`, `tests/il_tuo_percorso.js`.

Il riquadro Privacy è l'ultimo del profilo: Immagine, Dati personali, Come ti vedono gli altri
studenti, I miei gruppi, Video di benvenuto (se c'è, solo studenti), Password, Privacy (0391, 0622).
Nel riquadro ogni comando ha sotto la frase che lo spiega. In stampa, di `/privacy` esce solo
l'informativa (13/12, 0600; `tests/privacy_stampa.js`), e dal 18/12 (0628) la barra in cima è allineata
al testo (`tests/privacy_allineamento.js`).

### I collegamenti (0392)

Nessun collegamento porta a una pagina che chi lo vede non può aprire. `tests/collegamenti.js`
visita le pagine di ogni ruolo e prova ogni collegamento interno con la sessione di quel ruolo:
è un errore una risposta 400 o più, o un rimando all'accesso. Restano fuori «Entra» negli
incontri e lo scaricamento dei materiali, che registrano qualcosa, e i file caricati che nel
contenitore di prova mancano. Il primo giro ha trovato due collegamenti sbagliati: nel report di
un incontro la frase sulla pagina dell'incontro (ora solo a chi la apre) e, nella fruizione di un
video, «Modifica lezione» (ora solo all'Amministratore).

## Le novità dal 20/11 al 10/12 (0394–0578)

Le parti più grandi stanno nei loro capitoli: Utenti, Importazione, Sessioni live, Agenda,
Ripresa del video e tempi di fruizione, Sicurezza (sessioni), Colori e Aspetto, Messaggi email,
Donazioni, Versione. Qui il resto, in ordine di tema. Ogni patch descrive sé stessa nel messaggio
del commit.

### La sorveglianza esterna (23/11, 0419, 0420)

Facoltativa, con Healthchecks.io (`App\Core\Sorveglianza`). A giro finito `bin/avvisi`,
`bin/invita-utenti` e `bin/rilascio-moduli` mandano un segnale ai loro check; `bin/avvisi` manda
anche lo stato della posta («qualcosa non va» se c'è un'email già tentata, ancora in coda e nata
da più di un'ora). **`/salute`**, pubblica, risponde «ok» con 200 se il database risponde, 503
altrimenti (`App\Core\Salute`, una connessione sua di al più 3 secondi). **`bin/sorveglia`**, ogni
5 minuti dal cron, apre `APP_URL/salute` come un visitatore e lo segnala (il secondo controllo
fallito di seguito dice «qualcosa non va»), e una volta all'ora somma `storage/` e il database:
oltre l'80% dello spazio del piano, «qualcosa non va». È Healthchecks.io ad avvisare, per SMS o
email, quando un segnale manca o dice che qualcosa non va.

In Impostazioni › Comandi pianificati, il riquadro «Sorveglianza esterna»: lo stato, la chiave
dei segnali (che non torna mai al browser), lo spazio del piano in GB, la riga di cron di
`bin/sorveglia`, «Manda un segnale di prova». La chiave si salva con l'`APP_URL` del sito in cui
la si scrive, e i segnali partono solo da lì: un database di produzione copiato in locale resta
spento. Senza chiave non fa niente. `tests/sorveglianza_test.php`, `tests/sorveglianza_pannello.js`.

### La pagina d'errore (23/11, 0426)

Un indirizzo sbagliato, un accesso negato, una sessione scaduta o un corso che non c'è
stampavano una riga di testo su una pagina bianca, in circa 120 punti del codice. Ora mostrano
la stessa pagina (`App\Core\Errore::pagina()`): un titolo che dice che cosa è successo («Pagina
non trovata», «Accesso negato», «Sessione scaduta», «File troppo grande», «Non più
disponibile», «Qualcosa non ha funzionato»), la frase di quel caso e, dopo l'accesso, «Torna alla
pagina iniziale»; senza, la cornice delle pagine pubbliche con «Vai all'accesso». Solo a chi apre
una pagina: immagini, chiamate da JavaScript e comandi da terminale ricevono la frase sola.
`tests/pagine_errore.js`.

### Le pagine pubbliche e la password (24/11)

Nella registrazione tutti gli errori insieme, ciascuno sotto il suo campo e collegato a lui per i
lettori di schermo (0432); la regola della password è una frase sola, sotto il suo campo, anche
nel profilo e nel primo accesso; l'email resta dopo un accesso sbagliato; «Nuova password» dice
«Salva la password»; la verifica dell'attestato sta nella cornice delle pagine pubbliche. Dal
08/12 (0566) sotto «Accedi» si legge «Inserisci le tue credenziali per continuare».
`tests/registrazione_errori.js`, `tests/moduli_pubblici_lettori.js`, `tests/nuova_password.js`,
`tests/verifica_certificato.js`, `tests/accesso_sottotitolo.js`.

### Gruppi (20–28/11)

**Eliminare un gruppo** (0400): accanto a «Elimina gruppo» la scheda dice che cosa sparisce
(incontri conclusi con le presenze, domande del giro del cerchio) e che gli studenti restano
iscritti ai corsi. Con incontri non ancora conclusi il comando è spento, con l'elenco di quelli
da annullare; anche il server rifiuta. **La pagina del gruppo da 21 a 50 partecipanti** (0504):
due o tre anelli compatti attorno al tutor (`GroupCircle::anelli`). I conteggi al singolare («1
corso assegnato», «1 membro»). `tests/elimina_gruppo.js`, `tests/gruppo_anelli.js`,
`tests/gruppo_conteggi.js`.

### Il foglio di stile e le scale (23/11–01/12)

- **Etichette** (0421, 0427): una forma e tre colori (verde, rosso, grigio), con la maiuscola
  (`App\Core\Etichetta`), mai dentro un titolo.
- **Un'interlinea sola** (26/11, 0484, il riferimento della 1.4.12 delle WCAG): 1,5 per il testo
  che si legge, 1,3 nelle celle delle tabelle, 1,2 per titoli e comandi, 1 per i componenti a
  misura esatta. Prima erano quindici valori in cinquanta punti. `tests/interlinea.js`.
- **Il testo che spiega** (0516): una regola, a 0,92 rem, grigio, senza grassetti; la nota piccola
  (0,8 rem) solo per i dati brevi accanto a un titolo.
- **La scala degli spazi** (01/12, 0523 e seguenti): gap, margini e riempimenti prendono i valori
  di `--spazio-minimo` (0,25 rem), `-piccolo` (0,5), `-medio` (0,75), `-normale` (1), `-largo`
  (1,25), `-grande` (1,5), `-ampio` (2). `tests/scala_spazi.js`.
- **Il foglio compatto** (01/12, 0525): le pagine servono `style.min.css`, la copia di `style.css`
  senza commenti e spazi superflui, generata da `bin/foglio-compatto` (da 216,8 a 135,0 KB).
  `FoglioDiStile::href()` sceglie la copia solo se non è più vecchia del sorgente: una modifica
  senza rigenerare non resta mai invisibile. `tests/foglio_compatto_test.php`.
- **Sul telefono, nelle schede delle tabelle** un'etichetta lunga va a capo invece di uscire dalla
  scheda (0447), e dal 10/12 (0575) l'etichetta va a capo nella sua colonna anche nelle celle di
  numeri, che le passavano il loro `nowrap`.
- Ogni sottolineatura è spessa 1 px (0442); al passaggio del mouse i collegamenti nelle frasi
  cambiano colore, non spessore (0415).

### Il database (01/12, 0526–0537)

L'ordinamento del testo è scritto in ogni tabella (`COLLATE=utf8mb4_unicode_ci`) e la
connessione fissa la modalità rigorosa: un valore troppo lungo è un errore su ogni server, mai un
taglio silenzioso (0526); il codice controlla le lunghezze prima di scrivere (0527); la chiave
esterna della versione dell'informativa e il testo della lezione in `MEDIUMTEXT` (migrazioni nella
tabella di **Aggiornare un'installazione esistente**). Poi nessuna query ripetuta nei cicli
(0530–0536) e report veloci con molti dati (0537): le prove contano le query
(`tests/*_query_test.php`). `tests/database_struttura_test.php` controlla che una installazione
nuova da `schema.sql` sia uguale al database migrato.

### Frasi, nomi e testi (25/11–01/12)

Il ripasso di ogni ruolo ha riscritto molte frasi, ciascuna decisa da Alessandro e fissata in un
test (`tests/frasi_*.js`, `tests/sottotitoli_impostazioni.js` e un test per pagina). I nomi
vecchi del progetto non compaiono più in nessun file (0464, `tests/nome_vecchio_test.php`). «Domande › Pubblicate» dice «Non pubblicare più» (0486); «Tre
parole», vista «Nominative», ha le colonne Studente, Tre parole e Data (0490); «Pagamenti
ricevuti» si ordina per studente ed email (0479).

### Comandi periodici e test di carico (03/12)

`storage/logs` arriva con il clone, e `bin/avvisi` gira **ogni quarto d'ora** ovunque (0545). Il
test di carico è uscito dal repository (0544): è una verifica dell'installazione di chi la
gestisce, non una funzione di Pistacchio, e i suoi strumenti stanno in un pacchetto a parte.

### «Powered by Pistacchio LMS © anno» (07/12, 0558–0564)

Una riga piccola in fondo a ogni pagina: «Pistacchio LMS» porta al repository, l'anno è quello di
oggi. In fondo allo schermo quando la pagina è corta, dopo il contenuto quando è lunga. Nelle
pagine interne, sul computer, sta sul bordo destro del contenuto; sul telefono, nelle pagine di
accesso e nella privacy è centrata. `tests/piede_piattaforma.js`.

## Le novità dall'11 al 31/12 (0581–0689)

Le parti più grandi stanno nei loro capitoli: Quando un corso è completato, Attestati, Report, Utenti,
Gruppi, Sessioni live, Mobile, La gerarchia dei moduli, Bacheca, Tre parole, Privacy, Messaggi email,
Profilo. Qui i comportamenti comuni a tutta la piattaforma e il resto.

### Uscire con modifiche non salvate (14/12, 0603)

Nelle pagine interne, se un modulo che salva è stato modificato e non salvato, uscire chiede conferma:
un collegamento o «Esci» con «Hai modifiche non salvate. Uscire comunque?»; chiudere la scheda,
ricaricare o «Indietro» con la domanda del browser. Il confronto è campo per campo con i valori
all'arrivo, quindi scrivere e cancellare non conta; l'editor delle lezioni risponde da sé. Non chiede
salvando, né con «Annulla». Limite noto: Safari su iPhone può non mostrare la domanda del browser.
`modifiche-non-salvate.js`, `tests/modifiche_non_salvate.js`.

### Il pulsante premuto aspetta (14/12, 0605)

Inviato un modulo che salva, il pulsante mostra un cerchio che gira e non manda un secondo invio, né
con un clic né con Invio. Un lettore di schermo sente «Attendi». Il pulsante non si disabilita, così
manda ancora il suo valore; `data-senza-attesa` esclude un modulo. `invio-in-corso.js`,
`tests/invio_in_corso.js`.

### «Copia» (14/12, 0606)

Accanto ai valori da incollare altrove: l'indirizzo degli avvisi e quello dopo il pagamento in
Impostazioni › Pagamenti, l'indirizzo del calendario in Agenda. Per due secondi diventa «Copiato».
Senza JavaScript non c'è. `App\Core\Copia`, `copia.js`, `tests/copia.js`.

### Le immagini: anteprima, peso e verso (11–15/12)

- **L'anteprima prima di salvare** (0607, 0609, 0610), negli otto punti in cui si carica un'immagine:
  profilo, scheda utente, gruppo, copertina del corso, logo, favicon e sfondo in Aspetto, firma
  dell'attestato. Compare nel posto e nella forma dell'immagine finale, con una frase verde sotto il
  campo che ricorda di salvare; peso e formato si controllano subito. «Annulla» rimette quella di
  prima. `anteprima-immagine.js`, `tests/anteprima_immagine.js`.
- **Le foto del telefono si salvano dritte** (0583): molti telefoni salvano la foto di lato e scrivono
  nel file come girarla (il dato EXIF «Orientation»). `App\Core\Orientamento` lo legge, nei JPG e con
  l'estensione `exif` di PHP, e gira l'immagine. Quelle già caricate storte vanno ricaricate.
  `tests/orientamento_test.php`, `tests/orientamento_foto.js`.
- **I formati nello stesso ordine ovunque**, «PNG, JPG, GIF o WebP, fino a 4 MB.» (0595,
  `tests/aiuti_immagini_test.php`).

### Le pagine pubbliche (11–30/12)

- **L'occhio nei campi della password** (0587): un pulsante dentro il campo mostra la password in
  chiaro, in accesso, Registrati, nuova password, primo accesso, Profilo e installazione. Senza
  JavaScript non c'è; inviando il modulo il campo torna nascosto. `App\Core\OcchioPassword`,
  `tests/password_occhio.js`.
- **«Password dimenticata»** ha sotto il titolo una frase che spiega che cosa fare (0626). Le righe
  sotto il titolo delle pagine di accesso non hanno il punto finale (0627); le frasi sotto un campo sì.
- **Il modulo di accesso** è al centro dello spazio sopra la riga «Powered by» (0677,
  `tests/accesso_centrato.js`).

### Impostazioni (12/12, 0593, 0594)

I riquadri sono in ordine di affinità: Aspetto, Attestati, Messaggi email, Server di posta elettronica,
Google Meet, Bunny Stream, Video di benvenuto, Pagamenti, Ruoli, Comandi pianificati, Privacy,
Informazioni su Pistacchio LMS.

### Moduli e titoli (11–31/12)

- **I gruppi di caselle** si dispongono come gli altri campi, con 12 px fra una casella e l'altra (0581,
  `tests/caselle_gruppo.js`), e sopra ogni campo c'è lo stesso spazio, 16 px, anche con il contatore
  (0669, `tests/coerenza_moduli.js`).
- **Le caselle all'altezza del testo** (0683, 0684): `.form label` rimetteva a blocco
  `.checkbox-label`, e la casella restava alta. Ora poggia sulla linea delle lettere
  (`align-items: baseline`, `--casella`), che segue qualunque carattere.
  `tests/caselle_allineate.js` prova tre caratteri e le quattro dimensioni del testo.
- **Un titolo è sempre più forte delle voci che introduce**, per misura e per peso (0664, 0665), e
  nessun campo ha il bordo del browser (0667). Lo controlla `tests/scala_testi.js` su tutte le pagine.
- **L'esito positivo è verde** anche nel riquadro del questionario superato e nelle spunte della
  Griglia, con ogni tavolozza (0643, `tests/esito_verde.js`).

### Gli esercizi H5P nel registro degli errori (25/12, 0636)

Consegnato un file, PHP dava un errore fatale: la funzione era dichiarata `never` e invece ritornava.
Lo studente non se ne accorgeva, perché il file era già arrivato, e il registro del server si riempiva.
`tests/h5p_consegna_test.php`.

### PHPStan a zero (25/12, 0634–0638)

Prima di consegnare una patch che tocca del PHP si lancia PHPStan, livello 8, nella versione di
`composer.lock`, su tutto il progetto, test compresi: deve dire «No errors». Un'eccezione nuova si
mette solo quando PHPStan sbaglia, con il motivo scritto accanto.

```bash
vendor/bin/phpstan analyse --memory-limit=3G
```

## Test

Due famiglie. I test PHP girano da soli; i file `.js` usano Playwright e hanno bisogno del
server di sviluppo attivo.

```bash
# logica pura, nessun database
php tests/google_meet_test.php      # client Google: JWT firmata, richieste, errori 403/404
php tests/html_sanitizer_test.php   # l'HTML dell'editor non può contenere codice eseguibile
php tests/testo_breve_test.php      # obiettivo e descrizione con i tag: quali restano, a capo, testo visibile, rifiuto
php tests/obiettivo_test.php        # obiettivo nella pagina del corso: completo o ridotto, il modulo in corso, «Obiettivo:»
php tests/percorso_test.php         # gerarchia dei moduli: in corso, prossimo, completati, «Riprendi da»
php tests/course_cover_test.php     # ritaglio 16:9, due misure, testo alternativo (serve GD)
php tests/bunny_token_test.php      # firma e scadenza degli indirizzi Bunny
php tests/watch_intervals_test.php  # fusione degli intervalli guardati, tetto di plausibilità
php tests/quiz_scoring_test.php     # punteggio dei quattro tipi di domanda
php tests/importazione_test.php     # 27 prove: codifiche, separatori e righe del file utenti
php tests/inviti_test.php          # coda degli inviti: chi conosce una password non viene sovrascritto
php tests/benvenuto_tutor_test.php # benvenuto del tutor: chi sente quale, completo o ridotto, le visite
php tests/nome_test.php            # nome e cognome: divisione, iniziali, chi vede cosa, importazione
php tests/domande_test.php         # domande: a chi vanno, chi le vede, pubblicare e scartare, archivio e ricerca
php tests/password_test.php         # regola della password e generatore
php tests/lesson_video_test.php     # scelta del provider e dei riferimenti video
php tests/live_session_mail_test.php   # testi delle email degli incontri
php tests/email_modelli_test.php    # le email: elenco, segnaposto, chiusura, nome della piattaforma, Rispondi a
php tests/xlsx_test.php             # il file XLSX scritto in casa
php tests/router_test.php           # rotte: il testo fisso vale solo per se stesso, ogni rotta trova il suo indirizzo
php tests/filestream_test.php       # file a pezzi: richieste a suffisso, file mancante o illeggibile
php tests/env_test.php              # .env con il BOM e con le virgolette spaiate
php tests/installer_test.php        # installer aperto o chiuso
php tests/comandi_periodici_test.php # storage/logs arriva con il clone, bin/avvisi ogni quarto d'ora in tutti i testi
php tests/svg_test.php              # nessun campo di caricamento accetta un SVG
php tests/bacheca_test.php          # bacheca: campi, link, tipi e limite dei file, colori e titolo leggibile
php tests/corso_corrente_test.php   # di quale corso è una pagina (il ramo della barra laterale)
php tests/versione_test.php         # il file VERSION
php tests/ambiente_test.php         # i dati per l'assistenza: PHP, database, data d'installazione
php tests/icona_test.php            # le icone: vocabolario, niente segni scritti a mano, niente icone sulla navigazione
php tests/studenti_fermi_test.php   # studenti fermi: soglie, stati, ultima attività, ordine
php tests/griglia_corso_test.php    # griglia del corso: stati delle attività, conteggi, punteggio migliore
php tests/tre_parole_test.php       # tre parole: normalizzazione, a chi si chiedono, parole che tornano, ordine anonimo
php tests/h5p_test.php              # H5P: voci ammesse dell'archivio, h5p.json, punteggi, apertura dei pacchetti
php tests/lezione_h5p_test.php      # H5P nelle lezioni: segnaposto, sanificatore, composizione, apertura per lezione
php tests/url_test.php              # l'indirizzo dei collegamenti senza APP_URL: solo un host di sviluppo

# richiedono il database di sviluppo (ci scrivono, e puliscono da soli)
php tests/settings_test.php         # impostazioni in tabella, con il .env come ripiego
php tests/rilascio_test.php         # rilascio progressivo: catena, conti, niente email doppie, chi riceve l'avviso
php tests/avvisi_test.php           # conferme dello staff in coda, richiesta a chi può decidere, promemoria degli incontri, corso completato
php tests/tema_test.php             # tavolozze, arrotondamento, misure del testo, colore del testo
php tests/caratteri_test.php        # catalogo dei caratteri, nome dei file, ripiego manuale, i tre messaggi d'errore
php tests/report_test.php           # tagli dei report: suggerimenti, ricerca, paginazione
php tests/ordinamento_test.php      # ordinamento: confronti, vuoti in fondo, spareggio, indirizzi
php tests/agenda_test.php           # agenda: raggruppamento, griglia del mese, data estesa, file .ics
php tests/coda_email_test.php       # la coda delle email: tentativi, finestra di 24 ore, riprova, doppioni, allegati
php tests/cerchio_test.php          # pagina del gruppo: posizioni nel cerchio, nomi verso l'esterno, soglia dei 20
php tests/giro_test.php             # pagina del gruppo: chi pone, risponde e modera; domanda aperta e archivio; «Ci sarò»
php tests/accesso_test.php          # limite ai tentativi di accesso (5 per account, avvisi, blocco di un'ora; IP) e cookie di sessione protetto
php tests/csv_test.php              # CSV: i testi-formula escono con l'apostrofo, numeri e telefoni come sono
php tests/ruoli_test.php            # ruoli: nucleo fisso e cinque interruttori, «Tentativi» solo con «Report»
php tests/fuso_orario_test.php      # la connessione al database usa lo scarto orario di PHP
php tests/corsi_a_pagamento_test.php # corsi a pagamento: prezzo scritto, link, identificativo, impedimenti, interruttore, prezzo breve
php tests/dopo_accesso_test.php     # dopo l'accesso: quali pagine chieste si accettano (solo di questa piattaforma)

# richiedono il server attivo:  php -S 127.0.0.1:8123 -t public router-dev.php
#   (`router-dev.php` sta nella radice del repo: il server integrato di PHP non ha
#    `.htaccess`, e senza di lui gli indirizzi dell'applicazione rispondono 404)
node tests/accessibilita.js         # circa 5.300 controlli su più di 65 pagine, a tre larghezze, un giro senza mouse e uno da studente e da tutor (il numero dipende dai dati)
node tests/supervisore.js           # 99 prove: il supervisore costruisce i corsi in bozza e legge i pubblicati senza scrivere niente; report, gruppi (senza eliminarli) e Bacheca di tutti; non tocca il resto (circa 35 secondi)
node tests/permessi.js              # circa 700 prove: ogni ruolo prova a raggiungere le cose di un altro, più il perimetro di tutor e assistenti, gli interruttori dei ruoli, la bacheca, il ramo del corso, le tre parole, i file H5P, il percorso e la verifica finale e molto altro
node tests/coerenza_moduli.js       # i tre sistemi di moduli disegnano la stessa cosa allo stesso modo
node tests/ordinamento_pagine.js    # ogni colonna ordinabile di ogni pagina, cliccata davvero (crea e toglie da sé 55 studenti per la seconda pagina)
node tests/pagamenti.js             # 97 prove: «A pagamento», vie gratuite chiuse, avvisi di Stripe firmati, catalogo, ritorno da Stripe, Impostazioni › Pagamenti, il collegamento dell'email dopo l'accesso (circa 25 secondi)
node tests/scaricati.js             # i file scaricati: nel CSV date «AAAA-MM-GG HH:MM», nell'XLSX date vere (circa 10 secondi)
node tests/bozze.js                 # 35 prove: le bozze non hanno iscritti, la pubblicazione iscrive i gruppi, incontri e inviti di una bozza (circa 10 secondi)
node tests/rotte.js                 # ogni rotta, per ogni ruolo, confrontata con tests/rotte_tabella.js
node tests/collegamenti.js          # ogni collegamento interno di ogni pagina, per sei ruoli (circa un minuto)
node tests/scala_testi.js           # le sette misure dei testi, un solo carattere, i pesi, su tutte le pagine
node tests/privacy.js               # informativa, avviso, cancellazione, «Scarica i tuoi dati»
node tests/solo_studenti.js         # solo lo studente invia questionari e segna lezioni
node tests/staff_studenti.js        # lo staff non si iscrive e non entra nei gruppi
node tests/passaggio_bozza.js       # la bozza presso qualcuno e il suo passaggio
node tests/studenti_supervisore.js  # il supervisore gestisce gli studenti, non lo staff
node tests/ricalcolo.js             # il ricalcolo dei voti
node tests/contesto_studente.js     # il report dello studente nel contesto di un corso o di un gruppo
node tests/materiali_scaricati.js   # chi ha scaricato i materiali
node tests/comandi_pianificati.js   # la pagina dei comandi pianificati
node tests/ritorni.js               # gli «indietro» che tornano alla partenza
node tests/chiave_google.js         # la chiave di Google con il solo nome del file
node tests/installer_spazi.js       # il passo «Impostazioni» dell'installazione: spazio sopra i titoli dei gruppi, la frase in cima
```

### Le suite aggiunte dal 20/11 al 10/12 (0394–0578)

Ogni file dice in testa che cosa prova, con la data e la decisione. Per tema:

- **Database e query**: `database_struttura_test.php` (schema e database uguali, collazione,
  chiavi esterne), `limiti_campi.js`, `corso_query_test.php`, `elenchi_query_test.php`,
  `incontri_query_test.php`, `memoria_richiesta_test.php`, `report_query_test.php`,
  `report_volume_test.php`, `ripetizioni_query_test.php` (nessuna query ripetuta nei cicli).
- **Foglio di stile e scale**: `foglio_compatto_test.php`, `interlinea.js`, `scala_spazi.js`,
  `riquadro.js`, `riquadro_intro.js`, `sottotitolo.js`, `testo_che_spiega.js`, `testo_piccolo.js`,
  `nota_piccola.js`, `campo.js`, `comando_bersaglio.js`, `comandi_a_destra.js`,
  `sottolineature_test.php`, `collegamenti_passaggio.js`, `etichette_maiuscole.js`,
  `facoltativo.js`, `esito_verde.js`, `risorse_test.php` (la data negli indirizzi degli script).
- **Aspetto**: `tavolozze_pannello.js`, `caratteri_anteprima_test.php`, `caratteri_cartella.js`,
  `caratteri_scelta.js`, `editor_formattazione.js`, `marchio.js`, `sfondo_accesso.js`,
  `piede_piattaforma.js`, `accesso_sottotitolo.js`.
- **Testi decisi da Alessandro**: `frasi_amministratore.js`, `frasi_supervisore.js`,
  `frasi_tutor.js`, `frasi_assistente.js`, `sottotitoli_impostazioni.js`, `benvenuto_testi.js`,
  `importa_utenti_testi.js`, `utente_nuovo_testi.js`, `gruppo_modifica_testi.js`,
  `tre_parole_testi.js`, `file_scollegati_testi.js`, `elimina_testo.js`, `profilo_email.js`,
  `profilo_nota.js`, `domande_non_pubblicare.js`, `nome_vecchio_test.php`.
- **Utenti**: `utenti_selezione.js`, `utenti_filtro.js`, `filtro_utenti_test.php`,
  `utente_registrato.js`, `utenti_stato.js`, `contatti_scheda.js`, `importa_contatti.js`.
- **Accesso e sessioni**: `registrazione_errori.js`, `moduli_pubblici_lettori.js`,
  `nuova_password.js`, `pagine_errore.js`, `verifica_certificato.js`, `sessione_unica.js`,
  `sessione_durata_test.php`.
- **Gruppi, corsi e lezioni**: `gruppo_anelli.js`, `gruppo_conteggi.js`, `elimina_gruppo.js`,
  `gestione_corsi_colonne.js`, `lezione_materiali.js`, `lezione_larghezza.js`,
  `lezione_video_telefono.js`, `lezione_senza_durata.js`, `benvenuto_senza_menu.js`.
- **Incontri e Agenda**: `sessioni_live_tabella.js`, `live_concluse.js`, `sessioni_elimina.js`,
  `incontri_modulo_chiuso.js`, `agenda_bozze.js`, `agenda_mese.js`, `agenda_ultima_lettura.js`,
  `agenda_colori.js`, `date_e_ore.js`.
- **Report, pagamenti e sorveglianza**: `report_colonne.js`, `report_perimetro.js`,
  `fermi_colori.js`, `pagamenti_ordine.js`, `donazioni.js`, `sorveglianza_test.php`,
  `sorveglianza_pannello.js`, `email_predefinito.js`.

### Le suite aggiunte dall'11 al 31/12 (0581–0689)

- **Comportamenti comuni**: `modifiche_non_salvate.js`, `invio_in_corso.js`, `copia.js`,
  `anteprima_immagine.js`, `fuoco_pulsanti.js`, `pagespeed.js` (cache, descrizione per i motori di
  ricerca).
- **Immagini**: `orientamento_test.php`, `orientamento_foto.js`, `aiuti_immagini_test.php`.
- **Aspetto e telefoni**: `caselle_gruppo.js`, `caselle_allineate.js`, `colonne_fisse.js`,
  `griglia_stile.js`, `altezza_schermo_test.php`, `menu_schermo_basso.js`, `campi_data_iphone.js`,
  `campi_zoom_iphone.js`, `accesso_centrato.js`.
- **Password e accesso**: `password_occhio.js`, `password_temporanea_staff.js`.
- **Attestati e completamento**: `attestato_test.php` (la parola), `attestato_modello_test.php`,
  `attestati_impostazioni.js`, `corso_completato_test.php`, `corso_completato.js`,
  `corso_senza_attestato_test.php`, `corso_senza_attestato.js`, `incontri_corso_test.php`,
  `incontri_corso.js`, `passo_dopo_test.php`, `passo_dopo.js`, `tre_parole_fine_corso.js`,
  `tre_parole_in_grigio.js`.
- **Incontri e date**: `sessione_date.js`, `date_apertura.js`, `ricorrenza_test.php`,
  `sessioni_ripetute.js`, `serie_incontri.js`.
- **Gruppi e Bacheca**: `codice_gruppo.js`, `avviso_gruppo.js`, `tutor_del_gruppo.js`,
  `nome_nel_gruppo.js`, `foto_amministratore.js`, `bacheca_edizioni.js`,
  `bacheca_elimina_categoria.js`.
- **Report**: `tentativo_staff.js`, `errori_questionari_test.php`, `questionari_corso.js`,
  `filtro_gruppo_test.php`, `filtro_gruppo.js`, `file_gruppo.js`, `fermi_gruppi.js`.
- **Profilo e privacy**: `il_tuo_percorso_test.php`, `il_tuo_percorso.js`, `profilo_benvenuto.js`,
  `privacy_stampa.js`, `privacy_allineamento.js`.
- **Sicurezza e H5P**: `indirizzi_sicuri.js`, `h5p_consegna_test.php`.
- **Di novembre, che mancavano da questo elenco**: `avanzamento_test.php`, `chiave_google_test.php`,
  `comandi_pianificati_test.php`, `contesto_studente_test.php`, `ricalcolo_test.php`,
  `ritorno_test.php`.

Al 31/12 i file sono 90 in PHP (`tests/*_test.php`) e 145 in Node (`tests/*.js`, compreso l'elenco
`rotte_tabella.js`).

I file in `tests/aiuti/` e quelli che finiscono in `_semina.php` servono alle suite, non si
lanciano da soli. Il test di carico è uscito dal repository il 03/12 (0544).

**Una prova sul codice di prima si fa nella copia principale** (10/12) o in un clone separato con un
`vendor` **suo, copiato**: con `vendor` collegato alla copia principale il clone carica le classi di
quella, e un test nuovo sembra verde «sul codice vecchio». Nella copia principale si copia il test
fuori, `git stash`, si rimette il test, si lancia, `git stash pop`.

**Dal 13/11 si lanciano le suite che riguardano la patch, non tutte ogni volta.** `rotte.js`,
`collegamenti.js`, `permessi.js` e `accessibilita.js` rifanno la semina: mai due insieme. Il 19/11,
alla 1.0.392: `rotte.js` 1.209 risposte, `collegamenti.js` 573 pagine e 3.038 collegamenti per sei
ruoli, `privacy.js` 62, `privacy_test.php` 46, tutte verdi; `tema_test.php` aveva un rosso che
dipendeva dai dati, corretto il 25/12 (0638).

Il 06/11, sul database di sviluppo, alla 1.0.358: 52 file PHP con 1.870 controlli,
`accessibilita.js` 5.763, `permessi.js` 698, `ordinamento_pagine.js` 287, `coerenza_moduli.js` 16,
`supervisore.js` 99, `pagamenti.js` 97, `bozze.js` 35, `scaricati.js` 18. Un controllo rosso
dipende dai dati di quel database e non dal codice: `tema_test.php` («con la tavolozza
predefinita non si stampa niente»: il raggio «morbido» scelto il 04/11 stampa il suo blocco).
Il rosso di «Esito» nel report per studente è corretto dalla 0344. Alla 1.0.331: 51 file PHP con
1.845 controlli, `accessibilita.js` 5.340, `ordinamento_pagine.js` 286. Il 29/10, con i dati di allora:
49 file PHP con 1.761 controlli, `accessibilita.js` 5.025, `permessi.js` 656,
`ordinamento_pagine.js` 307, `coerenza_moduli.js` 16, tutti superati, anche con MySQL in UTC. `permessi.js` e `accessibilita.js` rifanno la semina all'inizio (`permessi.js` con
`--lezioni-fatte`, che segna come fatta la lezione del mondo A, così le prove possono svolgere
il questionario, che si apre a lezioni fatte): vanno lanciati uno dopo l'altro, mai insieme.

### I tre controlli automatici che vale la pena conoscere

**Accessibilità** (`accessibilita.js`). Su **tutte** le pagine HTML della piattaforma verifica
lingua e titolo, un solo titolo principale, contrasto del testo, campi con etichetta, immagini
con testo alternativo, comandi con un nome, identificativi non ripetuti, titoli senza salti di
livello, bersagli di almeno 24 px, fuoco visibile e **nessuno scorrimento orizzontale**.
C'è anche **«i pannelli che si aprono non vengono ritagliati»**: apre ogni tendina della
pagina e verifica che il pannello non esca dal primo antenato che scorre. Un contenitore con
`overflow` ritaglia quello che esce, e il difetto compare solo dopo un clic — a pagina chiusa
non lo vedeva nessun controllo.
Il controllo sullo scorrimento orizzontale gira a 390 px, a **320** (il minimo che chiede la 1.4.10 delle WCAG) e a 844×390,
cioè il telefono girato di lato; quando fallisce dice **quale elemento** sfora. È scritto in
Node e non in PHP perché contrasto, fuoco e dimensioni esistono solo dopo che il browser ha
applicato il CSS.

**Sei pagine si aprono sui dati della semina**, non su un id fisso: una lezione con un
materiale, la pagina di fruizione di un video senza durata, una domanda vero/falso, un gruppo
con un corso assegnato e il suo report con un attestato, e la pagina di un gruppo da otto. Le pagine con l'id scritto nel
test (`/lessons/1`, `/questions/1/edit`…) mostrano quello che l'id 1 è nel database su cui si
gira, e con i dati di prova quei casi non c'erano: sette difetti veri sono rimasti invisibili
finché il controllo non è stato fatto girare sul database di sviluppo vero. Per questo
`accessibilita.js` **esegue da sé `semina_permessi.php`**, come `permessi.js`, e ne legge gli
id — quindi anche lui scrive nel database: non va lanciato in produzione.

**Non è un test di usabilità**, ed è scritto per non essere scambiato per tale: dice se una
pagina rispetta delle regole misurabili, non se una persona capisce cosa deve fare.

**Ordinamento** (`ordinamento_pagine.js`). Apre ogni pagina con una tabella ordinabile,
segue **ogni** collegamento di intestazione e verifica quattro cose: che si apra, che sia
quella colonna — e nessun'altra — a dichiararsi ordinata, che le righe restino le stesse
(ordinare rimette in fila: non aggiunge, non toglie, non duplica) e che su una colonna di
testo l'ordine alfabetico ci sia davvero. Quest'ultima è la sola che vede l'errore più
insidioso: un'intestazione legata per sbaglio al campo di un'altra colonna ordina
benissimo, e la pagina resta piena di valori plausibili nell'ordine sbagliato. Provato che
sa diventare rosso legando «Email» al campo del nome.

**Permessi** (`permessi.js`). `semina_permessi.php` crea **due mondi paralleli e simmetrici**,
A e B, con proprietari diversi — un controllo sui permessi ha senso solo se c'è qualcosa che
non si deve poter toccare. Poi, per ogni ruolo, si prova a raggiungere le cose dell'altro
mondo **scrivendo l'indirizzo a mano**, dichiarando in anticipo che cosa ci si aspetta. Si
provano anche le POST distruttive, perché metà del danno possibile sta lì.

Guarda la porta, non che cosa c'è nella stanza: una pagina può rispondere 200
legittimamente e mostrare dentro righe che non dovrebbe. Per l'elenco degli studenti —
l'unica pagina dei report che si apre per tutti e tre i ruoli dello staff mostrando righe
**diverse** a ciascuno — il controllo guarda anche dentro: l'assistente non deve trovarci lo
studente di un altro tutor, nemmeno cercandolo per email, e l'amministratore invece sì
(senza la controprova, "non lo trova" non dimostrerebbe niente).

> **Un verde è sospetto finché non lo si è visto diventare rosso.** Rompendo di proposito
> una regola, i controlli che la riguardano devono fallire. È così che è saltato fuori che
> una prova sul download di un materiale passava per il motivo sbagliato — il file non
> esisteva sul disco, e il 404 del file mancante veniva scambiato per un rifiuto del permesso.

`tests/semina_permessi.php` **scrive nel database dell'installazione su cui gira**: è per lo
sviluppo, non per la produzione. Lo eseguono da sé anche `permessi.js` e `accessibilita.js`.
Oltre ai due mondi semina, nel mondo A, i casi che servono ai controlli di accessibilità:
una domanda vero/falso, un materiale su una lezione aperta e un attestato emesso. Mette
anche una foto vera sul disco allo studente di A, a quello di B e al tutor di A, e un gruppo
«cerchio» con il tutor di A e otto partecipanti, sette dei quali sono utenti
`compagno1@test.it`…`compagno7@test.it` che restano fra una semina e l'altra.

## File caricati: la piattaforma non cancella mai da sola

**Nessun file caricato viene eliminato automaticamente.** Né sostituendo un video, né cambiando
provider, né eliminando una lezione: restano tutti sul server, e si tolgono solo con un comando
esplicito. La scelta è voluta — un file cancellato non si recupera — e il prezzo è che i file
scollegati vanno tenuti d'occhio.

Sotto il pulsante Salva, quando la lezione ha un video caricato, ci sono due comandi:

- **Rimuovi dalla lezione**: toglie il riferimento, il file resta sul server;
- **Rimuovi dalla lezione e dal server**: toglie il riferimento e cancella il file, con conferma.

Sono moduli a sé e non pulsanti dentro quello principale: lì sarebbero stati il primo pulsante
di invio, e premere Invio in un campo di testo avrebbe tolto il video invece di salvare.

Quando un video smette di essere collegato per altra via — sostituendone uno, o cambiando
provider — compare un avviso che dice dov'è rimasto il file. Eliminando una lezione, la
conferma avverte che i file restano, e il messaggio finale dice quanti sono e quanto occupano.

Il file video viene preso in considerazione **solo** se la tendina del provider è su
"Self-hosted": sceglierlo con la tendina su altro non caricava niente e non diceva niente, ora
compare un avviso. I campi dei provider non scelti ora spariscono davvero: la regola CSS
`display: flex` vinceva sull'attributo `hidden`, così il campo "carica file video" si vedeva
anche con la tendina su "Nessuno".

**Vale anche per gli esercizi H5P** (29/10, Alessandro; dal 21/10 c'era un'eccezione): le
cartelle in `storage/h5p/` non si cancellano mai da sole, né togliendo il contenuto dalla lezione
(«Rimuovi dalla lezione»), né sostituendolo, né eliminando lezione, questionario, modulo o corso.
I messaggi dicono che restano e dove, e si contano fra i file scollegati, nella riga
`storage/h5p`.

### Dove si vedono i file scollegati

- **In fondo a Gestione corsi**: riepilogo di tutta la piattaforma, per cartella, con numero di
  file e spazio occupato (`App\Core\OrphanFiles::summary()`).
- **Nella pagina di modifica della lezione**: una riga con i soli file di quella lezione, che
  costa una lettura di tre cartelle invece di tutte.

Si contano confrontando il disco con i riferimenti nel database: `lessons.video_ref`,
`lesson_materials.file_path`, le cartelle H5P di questionari e lezioni e — per le immagini, che
non hanno una tabella — i nomi citati dentro `content_html`. Vanno cancellati a mano: nessuna pagina può sapere se servono ancora.

## Limiti di caricamento (video e materiali)

La piattaforma accetta video fino a 500 MB, ma **il limite vero lo impone PHP**: valgono
`upload_max_filesize` e `post_max_size` nel `php.ini`, e basta superarne uno. Su Laragon i
valori predefiniti sono bassi, quindi per caricare video vanno alzati entrambi (più
`max_execution_time` e `max_input_time`, se la connessione è lenta) e Apache va riavviato.

Due modi diversi di fallire, ora distinti:

- file oltre `upload_max_filesize` ma richiesta sotto `post_max_size`: PHP consegna la
  richiesta con un codice d'errore, e il messaggio dice qual è il limite attuale;
- richiesta oltre `post_max_size`: PHP **scarta l'intero corpo** prima che il codice parta,
  quindi spariscono anche `$_POST` e il token CSRF. Senza un controllo apposta il router
  risponderebbe «Sessione scaduta o richiesta non valida», mandando a cercare un problema di
  login dove c'è solo un file troppo grande. Il Router riconosce il caso (corpo vuoto ma
  `CONTENT_LENGTH` maggiore di zero) e risponde 413 dicendo il limite.

Il modulo della lezione annuncia il limite effettivo, cioè il più basso fra quello della
piattaforma e quello del `php.ini`.

## Incontri dal vivo nella pagina della lezione

Sotto il video, la lezione mostra gli incontri **del proprio modulo** ancora da fare o in
corso; quelli passati non compaiono. Il pulsante "Entra nella riunione" si attiva da un quarto
d'ora prima dell'inizio fino alla fine, e prima di allora resta la sola data. Chi non ha ancora
il link Meet vede scritto che non è disponibile.

**La finestra d'ingresso è una sola per tutta la piattaforma.** Le quattro pagine che mostrano
«Entra» — la lezione, l'agenda, l'elenco degli incontri e il dettaglio della sessione — leggono
`joinable` e `started` da `LiveSessionModel::FINESTRA_SELECT`, cioè dalla query. Prima erano
tre regole diverse: la lezione la calcolava in SQL, l'agenda la rifaceva in PHP, e le altre due
mostravano il comando per qualunque incontro non ancora concluso — anche fra tre settimane.
Fuori dalla finestra non compare un comando spento ma la frase che spiega quando: un
collegamento senza `href` non prende il fuoco col tabulatore e un lettore di schermo non lo
annuncia, e il grigio da solo non dice perché. Il calcolo sta in SQL perché server e database
possono trovarsi su fusi diversi.

Nell'elenco «Sessioni live» questo sta in una colonna sua, **Accesso**, che dice sempre come
si entra e cambia contenuto invece di apparire e sparire: «Da 15 minuti prima» finché è
presto, poi il collegamento «Entra», niente a incontro concluso. Nella pagina della lezione e
nel dettaglio della sessione, dove non c'è una tabella, resta la frase «Si entra da 15 minuti
prima».

Le finestre temporali sono calcolate in SQL (`LiveSessionModel::upcomingForModule`), non in
PHP: server web e database possono trovarsi su fusi diversi.

La riunione si apre **in una seconda scheda** (`target="_blank"`, senza JavaScript): chiudendo Meet
la lezione è ancora lì dov'era. Nella stessa scheda il ritorno dipenderebbe dal tasto Indietro, che
passa di nuovo dal reindirizzo di `/live/{id}/join` e riporta nella riunione. Fa eccezione «Entra»
nell'elenco dell'Agenda, che si apre nella stessa scheda.

Google Meet **non si può incorporare** in un iframe dentro la piattaforma: `meet.google.com`
vieta di essere incorniciato da altri siti e il browser rifiuta di disegnarlo. Per avere la
videoconferenza dentro la pagina servirebbe un provider nato per essere incorporato (Jitsi,
Whereby, Daily), cioè lasciare Meet.

## Colori: le tavolozze

**Impostazioni › Aspetto → Colori.** Otto tavolozze pronte (dal 21/11, 0411), in ordine di
tinta: Verde (predefinita), Petrolio, Ardesia, Indaco, Prugna, Bordeaux, Terracotta, Ocra —
più un campo facoltativo per il solo colore principale. `tema_test.php` controlla che siano
otto, che nessuna sia a meno di 20 gradi di tinta da un'altra e che almeno tre siano calde e tre
fredde. **I colori valgono su tutta la piattaforma**, dentro e fuori; struttura e testi
delle pagine pubbliche, nella stessa pagina, riguardano invece solo quelle cinque pagine.

**`style.css` non viene mai riscritto.** I colori sono già variabili CSS, e la tavolozza
scelta diventa un blocco `:root { … }` stampato **dopo** il foglio di stile: l'ultima
dichiarazione vince. Così una patch futura non trova conflitti su `style.css` e `git am` non
si blocca — era la condizione posta in §8.5 del promemoria. Con la tavolozza predefinita e
nessun colore personalizzato non si stampa niente: sarebbe un blocco identico a quello che
sovrascrive.

**Perché tavolozze pronte e non un campo per colore.** Una tavolozza sono sette valori che
devono reggersi fra loro: il colore principale deve staccare sul bianco *e* sul fondo delle
pagine pubbliche, il bianco deve leggersi sopra di esso, la variante scura sopra la propria
tinta chiara. Sette campi liberi vogliono dire combinazioni illeggibili. Ogni tavolozza è
verificata su **dieci coppie** prima di essere offerta, e `tests/tema_test.php` rifà quel
conto a ogni esecuzione.

L'eccezione è il **colore principale**, che è quello che si vuole cambiare più spesso, di
solito per avvicinarlo a un marchio. Lì il controllo è al salvataggio: un colore sotto 4,5:1
viene rifiutato dicendo di quanto manca, invece di essere salvato e scoperto dopo. Le varianti
(stato premuto, tinta chiara) si ricavano da quello scelto, e anche loro sono verificate.

> **Un colore arriva dal database e finisce dentro un tag `<style>`.** Senza controllo, un
> valore come `#fff; } body { display:none` sarebbe CSS eseguito. Per questo ogni valore passa
> da `Theme::coloreValido()`, che accetta solo `#rgb` e `#rrggbb` e rifiuta tutto il resto —
> nomi di colore, `rgb()`, `url()`. Stesso principio del sanificatore dell'HTML dell'editor.

La pagina dell'installer è l'unica che non riceve il blocco: gira prima che esistano le
impostazioni.

### Colore del testo

Campo facoltativo, accanto a quello del colore principale. **Il grigio dei testi secondari
non si imposta**: viene ricavato dal primo, schiarito per gradi verso lo sfondo e fermato
all'ultimo passo che resta leggibile. Due campi che devono stare in rapporto fra loro sono
due modi di sbagliare invece di uno.

Il controllo al salvataggio guarda tutti i fondi su cui il testo finisce: il bianco dei
riquadri, lo sfondo delle pagine, e la tinta tenue di **tutte e otto** le tavolozze —
anche quelle non attive, perché l'admin può cambiare tavolozza dopo aver scelto il colore, e
un colore valido solo con quella di oggi diventerebbe illeggibile domani senza che nessuno
glielo dica.

### Misura del titolo della presentazione

Nel riquadro *Testi della presentazione*, perché riguarda quelle due righe e non altro:
quattro livelli (piccola, normale, grande, molto grande) per il titolo e il testo della
sezione di sinistra dell'aspetto affiancato. Titolo e testo crescono insieme, per non
rompere il rapporto fra i due, e su schermo stretto si riducono **in proporzione alla misura
scelta** invece che a un valore fisso — altrimenti da telefono la scelta non conterebbe
niente.

È separata dalla «Dimensione del testo» qui sotto: lì il titolo è un elemento grafico, e
ingrandirlo è una scelta di presentazione, non di leggibilità. Senza questa misura, per avere
un titolo più grande bisognava ingrandire anche i menu e i report.

> Attenzione al verso opposto: i valori sono in `rem`, quindi alzando **anche** la dimensione
> generale del testo la presentazione cresce insieme al resto. È voluto — un titolo rimasto
> indietro dentro un'interfaccia cresciuta sarebbe sbagliato — ma vuol dire che le due scelte
> si sommano.

### Arrotondamento degli angoli

Quattro livelli: squadrato (0/0), leggero (3/5), normale (6/10, quello di fabbrica), morbido
(10/16). **Due valori per livello**, non uno: nel foglio di stile il raggio piccolo veste
campi e pulsanti, quello grande i riquadri, e il rapporto fra i due è ciò che fa sembrare la
pagina disegnata invece che assemblata. Un campo numerico libero lascerebbe scegliere 2 e 40.

### Dimensione del testo

Quattro misure: compatto 15 px, normale 16, comodo 17, grande 18. **Scala tutta
l'interfaccia, non solo le lettere**: nel foglio di stile quasi ogni misura è in `rem`,
quindi crescono insieme testo, riempimenti e spazi e le proporzioni restano quelle. È il
motivo per cui non esiste un "ingrandisci solo il testo", che lascerebbe lettere grandi
dentro riquadri rimasti piccoli. Sotto i 15 px non si scende.

Resta indipendente dall'ingrandimento del browser: chi alza il testo dalle impostazioni del
proprio browser continua a vederlo crescere, qualunque misura sia scelta qui.

> Offrire le due misure più grandi ha fatto emergere un difetto vero: a 17 e 18 px la riga
> dei comandi di un modulo non entrava più in 320 px e spingeva fuori la pagina di 30 px.
> Ora va a capo — il che è la cosa giusta anche a 16 px, dove semplicemente non capitava.
> È il genere di cosa che si vede solo misurando: l'accessibilità è stata eseguita una volta
> per ogni misura e una per ogni livello di arrotondamento.


### Un colore scritto a mano copre la tavolozza (31/10)

Sotto le tavolozze ci sono due campi facoltativi, «Colore principale» e «Colore del
testo». Compilati, **sostituiscono** il colore principale (e le sue sfumature) o quello del
testo **di qualunque tavolozza**: la tavolozza scelta si salva, ma di lei si vede poco. Per
questo, quando uno dei due campi è compilato, sopra le tavolozze compare un avviso: «Il campo
«Colore principale» più sotto (`#…`), decide il colore di pulsanti, collegamenti e voci
evidenziate, qualunque tavolozza tu scelga. Per usare il colore della tavolozza, svuota il campo
e salva.» Se il colore viene dal file `.env` (riga `THEME_PRIMARY` o `THEME_TEXT_COLOR`), il
campo nel pannello è vuoto ma il colore vale lo stesso: l'avviso indica la riga da togliere.

I testi di «Aspetto» non si rivolgono a nessuno (31/10): niente «vostro», «Lascia vuoto»,
«ne scegli uno».

**Al telefono** le sezioni di «Aspetto» si aprono e si chiudono dal loro titolo, e la pagina
parte chiusa (`aspetto.js`); «Salva» resta in fondo allo schermo. Al computer è tutto aperto,
come prima.

### I colori dell'esito non cambiano con la tavolozza (04/12, 0549)

Le etichette verdi e i messaggi di esito positivo prendevano la tinta della tavolozza: con
«Bordeaux» «Attivo» diventava bordeaux, quasi il rosso di «Disattivato». Ora `--color-success`
(`#47694f`) e `--color-success-soft` (`#eaf1ec`), i valori della tavolozza «Verde», sono fissi
come `--color-danger`: verde per l'esito positivo, rosso per il negativo, grigio per il neutro,
in ogni tavolozza e con qualunque colore principale. `tests/esito_verde.js`. Resta di colore
della tavolozza un collegamento dentro un messaggio verde (non deciso).

### La pagina Aspetto, con un solo «Salva» (07/12, 0562)

La pagina è ordinata così: **«Tutta la piattaforma»** (Logo, favicon e nome; Colori; Caratteri;
Forma e misura), **«Solo le pagine pubbliche»** (Struttura, Sfondo, Testi della presentazione, Motori
di ricerca), e in fondo **«Ritocchi ai singoli elementi»**. **Un solo modulo e un solo «Salva»**, con una regola sola
scritta in calce: se qualcosa non va non si salva niente. Colori, ritocchi, caratteri (scaricati
prima) e immagini (controllate e ridisegnate prima, `Marchio::prepara`,
`SfondoAccesso::preparaImmagine`) si verificano prima di scrivere la prima impostazione; i file
già ridisegnati si buttano se qualcosa non va. Restano a parte solo i comandi «Rimuovi». I
titoletti delle sezioni sono senza grassetto (0563).

**«Motori di ricerca»** (12/12, 0591, 0592): la «Descrizione», al massimo 160 caratteri con il
contatore (`AUTH_DESCRIPTION`), è quella che Google può mostrare sotto il nome del sito. Va nelle
pagine di accesso, registrazione e password; vuota, non c'è. `tests/pagespeed.js`.

### Logo, favicon e nome dell'organizzazione (06/12, 0553)

Il nome del programma e l'organizzazione che lo usa sono due cose diverse (Alessandro): nella
barra laterale, nelle pagine di accesso, nel titolo della scheda del browser, nell'informativa e
nell'attestato vanno logo e nome dell'organizzazione. «Pistacchio LMS» resta scritto solo dove
si parla del programma: «Informazioni su Pistacchio LMS», il repository, Pagamenti, l'avviso di
Stripe, Healthchecks.io, la prova di invio, l'installer, e la riga «Powered by Pistacchio LMS ©
anno» in fondo a ogni pagina (0558).

- **Logo**: quadrato, PNG, JPG o WebP, fino a 1 MB. Senza logo, il fiore di Pistacchio.
- **Favicon**: le stesse regole; senza favicon si usa il logo, senza logo il fiore.
- **Nome**: il predefinito «Pistacchio LMS» scritto nel campo in grigio chiaro; svuotato, o
  salvato com'è, non si salva. Senza un nome, in cima alla barra resta «LMS» accanto al fiore.

`App\Core\Marchio`: le immagini si controllano (tipo vero, quadrato con l'1% di tolleranza,
1 MB) e si salvano ridisegnate in PNG in `storage/marchio`, con un nome nuovo a ogni
caricamento; quella sostituita o rimossa si cancella. `/marchio/logo` e `/marchio/favicon` le
servono senza accesso, perché le mostrano le pagine di accesso. L'attestato porta il logo come
`data:` (Dompdf non apre indirizzi). Nelle email il segnaposto `{piattaforma}` vale il nome
mostrato, ma nessun testo predefinito lo usa più: le frasi nominano l'organizzazione.
`tests/marchio.js`.

### Lo sfondo della pagina di accesso (07–08/12, 0559, 0567, 0568)

Nella sezione «Sfondo», per tutte le pagine pubbliche (nel guscio dietro il riquadro;
nell'affiancato, nella parte di sinistra):

- **Immagine**: PNG, JPG o WebP, fino a 2 MB, larga almeno 1600 pixel; salvata ridisegnata in JPG
  (al massimo 2400 di larghezza, senza metadati) in `storage/marchio`, servita da
  `/marchio/sfondo`. Copre lo sfondo e vince sul colore. «Rimuovi l'immagine» chiede conferma.
- **«Velo dietro i testi»**: acceso finché non lo si spegne (`AUTH_BG_VELO`), mette uno sfondo
  bianco semitrasparente dietro marchio, titolo e testo della presentazione e riga in fondo;
  spento, stanno tutti e tre direttamente sull'immagine. Compare solo con un'immagine, insieme a
  «Rimuovi l'immagine».
- **Colore**: scritto (`#rrggbb`) o scelto nel quadratino, prende il posto di quello della
  tavolozza. È rifiutato se titolo, testo, riga in fondo o nome non arrivano a 4,5:1.

`App\Core\SfondoAccesso`. `tests/sfondo_accesso.js`.

## I moduli da compilare: una misura sola

Nel progetto convivono **tre famiglie di moduli**, nate in momenti diversi: `.form` nel
pannello, `.stacked-form` nei moduli brevi, `.auth-form` nelle pagine pubbliche. Ognuna si
era portata dietro la propria misura, e al 04/10 la deriva era questa: etichette a 15,2 px in
due sistemi e **13,1 nel terzo**, campi alti 40 px in due e **34 nel terzo**, e lo stesso
pulsante alto **35 px da solo e 37 accanto a un altro comando**, perché `.form-actions` è una
riga flessibile che lo stirava. Nessuna di queste era una decisione: erano copie invecchiate
in modo diverso.

Ora le dichiarazioni comuni — dimensione e peso delle etichette, aspetto e altezza dei campi
— stanno **in un blocco solo** che elenca i tre sistemi, e nei blocchi dei singoli restano le
differenze vere: la larghezza massima di `.form`, i margini, la disposizione. Chi aggiunge un
quarto sistema lo aggiunge a quei selettori invece di ricopiare i valori: è ricopiandoli che
sono diventati diversi.

I pulsanti hanno un'altezza minima pari a quella dei campi, così uno stesso comando è alto
uguale ovunque e non dipende da chi gli sta accanto. `.btn` è `inline-flex` e non
`inline-block` proprio per questo: con un'altezza minima il testo va centrato nello spazio
che avanza. `.btn-small` conserva la propria altezza, che è la misura minima di un bersaglio
toccabile.

`node tests/coerenza_moduli.js` misura le tre famiglie su sette pagine e fallisce quando una
si discosta. Non è un doppione del controllo di accessibilità: **una pagina con le etichette
piccole è accessibile lo stesso**, e infatti quella deriva è passata sotto i suoi 1225
controlli per giorni. Questo guarda un'altra cosa — che la stessa cosa sia disegnata allo
stesso modo — e non vede se le misure sono *giuste*: tre moduli sbagliati allo stesso modo
passano.

> La tolleranza è di 1,5 px, e non è indulgenza: le pagine pubbliche usano Albert Sans e
> quelle interne il carattere di sistema, e due caratteri diversi alla stessa dimensione
> danno righe alte 17 e 18 px. È una differenza del carattere, non del foglio di stile.

### Larghezza dei campi: 520 e 780

**Le aree di testo arrivano a 780 px, i campi di una riga e le scelte a 520** (13/10). A 520
un obiettivo, una descrizione o il testo di un'email si scrivevano in una colonna stretta; a
tutta larghezza su un computer sarebbero quasi 1000 px, e una riga così lunga si rilegge male.
Vale in tutta la piattaforma: corso (obiettivo, descrizione, benvenuto), modulo (obiettivo),
gruppo e incontro (descrizione), profilo (presentazione), Messaggi email (chiusura e testi),
Aspetto, domande all'esperto, giro del cerchio, risposte aperte nei questionari. Sul telefono,
e dove il riquadro è più stretto (la scheda del catalogo), l'area prende tutto lo spazio che
c'è, come prima. Il contatore resta sul bordo destro del campo.

Il form del modulo (`.stacked-form`) arriva a 780 per l'obiettivo, ma tutto il resto — titolo,
casella del questionario, data, pulsanti — si ferma a 520 come prima. Il form della lezione ha
la misura dell'editor e non cambia. `accessibilita.js` controlla su ogni pagina che ogni area
di testo sia larga 780 px, o quanto il suo form se è più stretto, e che nessun campo di una riga
superi 520.

### «Annulla» accanto a ogni «Crea», «Salva», «Invia»...

**Ovunque ci sia un pulsante «Crea», «Salva» o «Modifica» c'è accanto «Annulla»** (14/10,
Alessandro), e lo stesso giorno anche accanto a **«Pubblica», «Condividi», «Poni la domanda» e
«Invia»**. Che cosa fa dipende dalla pagina:

- **una pagina con un modulo solo** (nuovo e modifica di modulo, lezione, utente, gruppo,
  incontro e questionario; nuovo corso; le impostazioni del questionario; lo svolgimento del
  questionario, che torna al corso senza inviare; le impostazioni di Aspetto, Video di benvenuto, Bunny, Google Meet,
  Server di posta; la reimpostazione della password): **esce senza salvare** e torna
  alla pagina da cui si arriva — la stessa del collegamento «indietro» in cima, per la password
  la pagina d'accesso. È un collegamento con l'aspetto di un pulsante;
- **una pagina con più moduli da salvare** (Messaggi email, il Profilo, Modifica corso con la
  copertina e i benvenuti): **rimette i valori salvati in quel riquadro e lascia dove si è**, così
  su una pagina lunga non si perde il punto né il lavoro negli altri riquadri. È un
  `<button type="reset">`: funziona anche senza JavaScript;
- **un pannello dentro una pagina** («Modifica la tua risposta», la risposta nuova e «Fai una
  nuova domanda» nel giro del cerchio; una domanda pubblicata in «Domande»; «Fai una domanda
  all'esperto» nella pagina del corso): **rimette i valori — o svuota il campo — e chiude il
  pannello**. Una domanda in attesa in «Domande» sta in un riquadro sempre aperto: «Annulla»
  accanto a «Pubblica» rimette la domanda com'era arrivata e svuota la risposta.

Restano fuori le azioni senza campi da compilare — «Crea l'indirizzo del calendario» in Agenda,
«Crea l'evento su Google Calendar» nella pagina dell'incontro, «Invia messaggio di prova» nel
Server di posta —, perché
non c'è niente da annullare. E «Invia il link» in «Password dimenticata» e «Rinvia il link di
conferma»: sotto il modulo c'è già «Torna all'accesso», che fa la stessa cosa (14/10). `public/assets/js/annulla.js`, caricato in ogni pagina, fa le tre cose che il
reset del browser da solo non fa: aggiorna i contatori dei caratteri, rimette il testo
nell'editor della lezione e chiude il pannello. `accessibilita.js` controlla su ogni pagina che
accanto a ogni «Crea», «Salva» e «Modifica» ci sia «Annulla»; `permessi.js` che in Messaggi email
e in Domande rimetta testo e contatore, e che il pannello si chiuda.

## Ritocchi ai singoli elementi

**Amministrazione → Aspetto → Solo le pagine pubbliche → Ritocchi ai singoli elementi.** Sei
elementi — titolo e testo della presentazione, nome della piattaforma, titolo del modulo,
riga sotto al titolo, pulsante principale — ognuno con le stesse sette possibilità: peso,
stile, lettere, spaziatura, allineamento, colore, e la misura dove già esisteva.

**Perché un meccanismo e non altri comandi.** Fino alla 0084 ogni richiesta diventava un
comando suo. Funziona per quattro, non per quaranta: la pagina cresce finché non si legge
più. Qui c'è un elenco di elementi e un elenco di proprietà, e ogni elemento si regola con le
stesse. **Aggiungere domani «il titolo della lezione» costa una riga in `ElementStyle::ELEMENTI`,
non un riquadro nuovo.**

Cosa lo rende diverso dal «CSS libero», che §8.5 ha escluso:

- **i selettori li scriviamo noi** e stanno nel codice: dal pannello non si sceglie *dove*
  applicare qualcosa, solo *che cosa* applicare a un elemento già nominato;
- **i valori vengono da elenchi chiusi**: non si scrive `font-weight`, si sceglie «Normale».
  Un valore fuori elenco viene ignorato, non stampato — e la pulizia si applica **sia in
  scrittura sia in lettura**, perché il valore passa dal database;
- **nessuna proprietà può nascondere niente.** Niente `display`, `visibility`, `position`: è
  la trappola di §5 — ciò che si nasconde resta inviato — e non deve poter rientrare da una
  tendina. Un test lo verifica sull'elenco delle proprietà, non sulle intenzioni.

Il prezzo è quello che §8.5 chiamava **un impegno**: questi selettori diventano un contratto.
Chi rinomina `.scene-claim h2` deve aggiornare anche quella tabella, o un ritocco salvato
smetterà di avere effetto restando salvato — il difetto peggiore, perché non si vede.

Nel pannello i sei elementi stanno in un riquadro solo, ciascuno in un `<details>`: sei righe
chiuse invece di quarantadue comandi in fila. Si apre da sé quello che è già stato modificato,
e porta l'etichetta «modificato», così chi torna sulla pagina vede dove ha messo le mani senza
aprire sei cassetti. `<details>` è un elemento del browser: funziona senza JavaScript, con la
tastiera e con un lettore di schermo senza che dobbiamo costruirne il comportamento.

> **Una differenza voluta non è una deriva.** Da qui in avanti l'admin può dare di proposito
> al pulsante delle pagine pubbliche un peso diverso da quello interno, e
> `tests/coerenza_moduli.js` fallirebbe su una sua scelta. Il controllo legge ora le regole
> che Pistacchio stampa nella pagina: se per quel selettore c'è una regola, il confronto si
> salta dicendolo.

## Caratteri dal catalogo

**Amministrazione → Aspetto → Caratteri.** L'elenco completo di Google Fonts —
**1941 famiglie** — con due scelte separate: una per l'applicazione (corsi, report, pannello:
le pagine dove si legge per ore) e una per le pagine pubbliche (che si vedono per pochi
secondi, e dove un carattere caratterizzato ha senso). Campo vuoto = carattere di partenza.
Dal 20–21/11 la sezione dice che cosa c'è in `storage/fonts/`, il carattere scelto si cambia e si
torna a quello di partenza, e un'anteprima mostra il carattere mentre lo si sceglie
(`tests/caratteri_cartella.js`, `tests/caratteri_scelta.js`,
`tests/caratteri_anteprima_test.php`).

**Nessun visitatore contatta mai Google.** L'elenco viaggia con il progetto
(`database/google-fonts.json`, 50 KB) e serve solo a riempire il campo. Quando l'admin
sceglie una famiglia, **il server** scarica quel singolo file una volta sola in
`storage/fonts/` e da lì in poi lo serve Pistacchio, da `/assets/fonts/catalogo/{file}`. È la
stessa ragione per cui Albert Sans sta nel repository: un `<link>` a `fonts.googleapis.com`
farebbe arrivare a Google l'indirizzo IP di chi apre la pagina di accesso.

Si passa dal foglio di stile `css2` di Google e non dal file grezzo su GitHub perché il primo
restituisce un **woff2** già compresso e ridotto al latino — una trentina di KB — mentre il
`.ttf` è lo stesso carattere a 130 KB, e convertirlo in PHP non si può. Lo `User-Agent` nella
richiesta non è un vezzo: senza, Google risponde con indirizzi `.ttf`, credendo di parlare con
un browser vecchio.

### Se il server non può uscire su internet

Su molti hosting condivisi le connessioni in uscita sono chiuse. In quel caso **lo
scaricamento fallisce e l'impostazione non viene salvata** — di proposito: salvare il nome di
un carattere il cui file non esiste vorrebbe dire pagine che chiedono un file inesistente a
ogni caricamento.

Il messaggio dice sempre qual è il server e **che cosa fare**, e distingue tre casi
(`FontLibrary::messaggioErrore()`):

- **nessuna connessione**: l'hosting chiude le uscite, si carica il file a mano;
- **una risposta di rifiuto** — in pratica 401, 403 o 407, cioè un firewall o un proxy
  dell'hosting che risponde al posto di Google: si chiede al fornitore di aprire le uscite,
  oppure si carica il file a mano;
- **Google che non risponde adesso** (429 o un errore 5xx): di solito passa da solo, si
  riprova fra qualche minuto oppure si carica il file a mano.

Fino al 06/10 il secondo caso diceva solo «ha risposto 403 invece di 200», senza una strada.

**Il test non dipende dalla rete.** `caratteri_test.php` prova i tre messaggi senza
collegarsi a niente. Poi tenta uno scaricamento vero, ma solo per informazione: dove Google
risponde verifica che il file arrivato sia un woff2, dove non risponde stampa il messaggio che
il pannello mostrerebbe. Prima verificava il messaggio ottenuto dalla rete, e quindi il suo
esito dipendeva da dove lo si eseguiva.

Il ripiego funziona ovunque: si mette il file woff2 in `storage/fonts/` col nome della
famiglia in minuscolo e trattini — `playfair-display.woff2`. `FontLibrary::accettaCaricato()`
riconosce un woff2 dalla **firma del file** (`wOF2` nei primi quattro byte), non
dall'estensione, che la decide chi carica.

### Due dettagli di sicurezza

- **Il nome del file non arriva mai dall'indirizzo.** La rotta prende la famiglia dal
  catalogo e ricalcola il nome: un indirizzo come
  `/assets/fonts/catalogo/..%2f..%2fconfig.php` cerca una famiglia che non esiste e finisce in
  404, invece di diventare un percorso.
- **Dal CSS di Google si accetta solo un `fonts.gstatic.com/….woff2`.** Una risposta
  intercettata che indicasse un altro host farebbe scaricare qualunque cosa.

La rotta del carattere è **l'unica rotta di file che non chiede l'accesso**, e deve esserlo:
il carattere serve anche alla pagina di accesso, cioè a chi l'accesso non l'ha ancora fatto.
Un file di carattere non contiene dati di nessuno.

## Carattere delle pagine pubbliche (Albert Sans)

Accesso, registrazione, recupero e nuova password e cambio password obbligato usano
**Albert Sans**, in entrambi gli aspetti (guscio e affiancato). Dentro l'applicazione il
carattere resta quello di sistema: la scelta riguarda le pagine che si vedono **prima** di
entrare.

**Il file sta nel progetto e non si carica da Google.** Oltre alla coerenza con TinyMCE,
copiato qui per la stessa ragione, c'è un motivo preciso: un `<link>` a
`fonts.googleapis.com` farebbe contattare un server di Google al browser di chi apre la
pagina di accesso, mandandogli il proprio indirizzo IP prima ancora che abbia fatto accesso.
Nel 2022 il Landgericht di Monaco ha stabilito che farlo senza consenso viola il GDPR. Con il
file in casa non parte **nessuna richiesta a terzi**, e lo si può verificare: aprendo la
pagina di accesso, l'unico host contattato è il proprio.

`public/assets/fonts/albert-sans-latin.woff2` — **31 KB, un file solo**. È il font
**variabile**: contiene l'intero asse dei pesi da 100 a 900, quindi il grassetto non costa un
secondo scaricamento. È ridotto all'alfabeto latino più la punteggiatura usata dalle pagine;
l'originale completo pesa 129 KB. Il corsivo non è incluso, perché in quelle pagine non ce
n'è. Licenza **SIL Open Font License 1.1**: il file `albert-sans-OFL.txt` va tenuto accanto al
font, è la condizione che la licenza pone. Dettagli e procedura in
`public/assets/fonts/LEGGIMI.md`.

Due dettagli che è facile sbagliare, entrambi commentati nel codice:

- **I controlli dei form non ereditano il carattere**: il browser impone a `button`, `input`,
  `select` e `textarea` il proprio, quindi l'etichetta dentro il pulsante "Accedi" resterebbe
  nel carattere di sistema accanto a un modulo tutto in Albert Sans. Serve un
  `font-family: inherit` esplicito su quei quattro.
- **`font-display: swap`**: il testo compare subito con il carattere di sistema e viene
  sostituito appena il font è pronto. Il comportamento predefinito del browser è invece
  lasciarlo **invisibile** fino a tre secondi — su una pagina di accesso, un modulo senza
  etichette.

Il `<link rel="preload">` nella `<head>` chiede il font in parallelo al foglio di stile invece
che dopo. Porta `crossorigin` anche se il file è nostro: i font si scaricano sempre in
modalità CORS, e senza quell'attributo il browser lo scaricherebbe due volte.

## Icona nella scheda del browser

Dal 06/12 (0553) l'icona si sceglie in Aspetto, con il favicon dell'organizzazione (vedi
**Logo, favicon e nome dell'organizzazione**); senza favicon si usa il logo, senza logo l'icona
di Pistacchio descritta qui sotto.

`public/favicon.ico` contiene l'icona di Pistacchio in quattro misure (16, 32, 48 e 64 px), più
`assets/img/pistacchio-32.png` per i browser moderni e `pistacchio-180.png` per la schermata
iniziale su telefono. I tag stanno in tutte le pagine che hanno una `<head>` propria: il layout
principale, le pagine di accesso, la verifica pubblica dell'attestato e l'installer.

Le immagini sono ricavate da `pistacchio_icon.png` **ritagliando sul contenuto**: l'originale ha
margini trasparenti che, ridotti a 16 px, lasciavano la forma minuscola in mezzo al nulla.

**Il logo nuovo** (17/10): un fiore, un petalo arancio fra due foglie verdi. Sta in tutte le misure:
`pistacchio_icon.png` (1200 px, in cima a questo file), `assets/img/pistacchio.png` (96 px: la
barra laterale e la pagina di accesso affiancata), le due icone della scheda e del telefono e
`favicon.ico`. Il disegno è più largo che alto: ogni file è un quadrato con il logo al centro,
così tag e dimensioni nelle pagine restano quelli di prima.

## Logo del gruppo

Nel modulo di creazione e in quello di modifica di un gruppo si può caricare un logo o simbolo.
Compare accanto al nome nell'elenco dei gruppi; senza immagine il gruppo mostra le proprie
iniziali su una tinta derivata dall'identificativo.

Il file viene ritagliato al centro in quadrato e ridotto a 256 px, e — a differenza delle
copertine dei corsi, che diventano JPEG — **salvato in PNG**, per conservare la trasparenza: un
logo appiattito su fondo bianco si vedrebbe come una toppa sopra lo sfondo caldo delle pagine.
Compare anche in **I miei gruppi**, nel profilo dello studente. I file stanno in
`storage/group-logos/`, fuori dal document root, serviti da `/gruppi/{id}/immagine` a chi ha
fatto accesso: l'indirizzo non sta sotto `/admin` proprio perché lo carica anche lo studente.

Creando un gruppo l'immagine viene salvata **dopo** la riga, perché il percorso contiene
l'identificativo, che prima non esiste. Sostituendo o rimuovendo l'immagine il file precedente
viene eliminato: qui la cancellazione automatica ha senso, perché un logo sostituito non serve
più a nessuno, a differenza di un video di lezione.

Migrazione `2026_09_17_logo_gruppo.sql` (colonna `logo_path`).

## Righe collegate che mancano: 404, non una pagina rotta

Quando una pagina si apre partendo da una riga — una lezione, un materiale, un questionario, un
tentativo — e la riga a cui è collegata non esiste più, la risposta è un **404** con la stessa
frase che il controller usa già per il proprio 404 ("Lezione non trovata.", "Questionario non
trovato."...). Prima la pagina si apriva lo stesso, con gli avvisi di PHP stampati sopra e un 403
fuorviante, o addirittura a 200 e sgangherata. Succede con dati importati male o cancellati a
mano, perché le chiavi esterne del database lo impedirebbero.

PHPStan è al **livello 8**, che è quello che segnala proprio le righe lette senza controllare
che esistano. Tre famiglie di rilievi restano escluse in `phpstan.neon`, ciascuna con il motivo
scritto accanto: i tipi del contenuto degli array, gli argomenti di tipo largo, e le chiamate a
`query()` che "potrebbero" restituire `false` — non può succedere, perché la connessione è
aperta con `PDO::ERRMODE_EXCEPTION`.

## Chi modifica cosa: tutor e assistenti

**Il corso è dell'admin, il tutor lavora sulla sua classe** (25/10, Alessandro; fino al 25/10 il
tutor modificava i corsi assegnati ai suoi gruppi). In `App\Auth\CourseRights`:

- l'**admin** crea, modifica, riordina ed elimina i corsi e i loro contenuti — moduli, lezioni,
  questionari, materiali, date del corso, dati e copertina —, iscrive, toglie iscritti, decide le
  richieste di iscrizione e assegna tutor e assistenti;
- il **tutor** legge il corso. In Gestione corsi vede i corsi dei suoi gruppi; aprendone uno
  trova il suo benvenuto da registrare e i suoi studenti, in sola lettura. Le date della sua
  classe le dà da «Date dei moduli», nella pagina del gruppo; gli incontri sono quelli dei suoi
  gruppi; report, tentativi e attestati quelli dei suoi studenti, nei corsi che fanno nei suoi
  gruppi (`StudentScope`, a coppie studente-corso);
- l'**assistente** affianca **più tutor** (tabella `assistant_tutors`) in sola lettura, secondo
  gli interruttori di **Ruoli**.

Ogni azione su moduli, lezioni e questionari passa da `CourseRights::requireEdit*()`, che ferma
anche chi scrive a mano l'indirizzo; quando il corso non si trova, chi non è admin riceve 404
(29/10). Il tutor non gestisce assistenti: `assistant.manage` non è nel suo nucleo.

Due migrazioni, in quest'ordine. `2026_09_29_tutor_assistenti.sql` crea `assistant_tutors`,
vi trasferisce i legami esistenti di `users.supervising_tutor_id` e toglie il permesso al
tutor; `2026_09_30_rimozione_supervising_tutor_id.sql` **elimina la colonna**, che nel
frattempo non la leggeva più nessuno. Entrambe si possono rieseguire senza danni.

**La colonna Tutor dell'elenco utenti** — e la colonna «Tutor di riferimento» dello
scaricamento CSV/XLSX — mostra il tutor di riferimento **secondo il ruolo**: per uno studente
i tutor dei gruppi di cui fa parte, per un assistente i tutor che affianca, per tutor e admin
nessuno («—»). Più tutor si elencano in ordine alfabetico, ciascuno una volta sola.
L'espressione sta in `UserModel::TUTOR_DI_RIFERIMENTO` e la usano tutti e tre gli elenchi
(admin, tutor, scaricamento). Fino al 06/10, dopo la rimozione del tutor supervisore, la
colonna guardava solo gli assistenti e restava vuota sulle righe degli studenti.

## Ordine dei corsi

Nella pagina **Corsi**, chi può modificarli riordina le schede **trascinandole**, e l'ordine si
salva da solo, in silenzio, senza ricaricare la pagina.

Durante il trascinamento la scheda **segue il puntatore**: lo spostamento si ricava ogni volta
da dove la scheda si trova adesso, meno lo spostamento che le è già stato dato, invece di
tenere il conto di un'origine — tenendolo, dopo ogni scambio il conto si perdeva e la scheda
rimbalzava avanti e indietro. Sta sopra le altre ed è trasparente al puntatore — altrimenti, seguendo il cursore, sarebbe lei stessa
l'elemento puntato e non si saprebbe mai su quale scheda si sta passando. Finché una scheda sta scivolando non si scambia niente: a metà volo la sua posizione misurata è
quella dell'animazione e non quella vera, e il confronto con il confine darebbe scambi
incoerenti, annullati subito dopo — è il residuo di irregolarità che restava dopo la prima
correzione. Le altre **scorrono** verso la nuova posizione in 160 ms invece di saltarci: si misura dove sono prima, si cambia
l'ordine, si misura dove sono finite, e ognuna viene riportata otticamente indietro e lasciata
scivolare. Chi ha chiesto meno animazioni nelle impostazioni del sistema non ne vede nessuna.

Il trascinamento non usa quello nativo dell'HTML: le schede sono collegamenti, e il browser
avvia il proprio trascinamento del link invece del nostro. `course-order.js` segue gli eventi
del puntatore, con una soglia di 6 px perché un clic non perfettamente fermo non diventi un
trascinamento, e la cattura del puntatore si prende **solo quando il trascinamento comincia
davvero**: presa prima, il clic finisce alla griglia e un clic semplice non apre più il corso.
Vale solo con il mouse: su un touch screen bloccare lo scorrimento della pagina per permettere
il trascinamento renderebbe la pagina difficile da leggere.

L'ordine vale ovunque: elenco dei corsi, Gestione corsi e **catalogo degli studenti**.

Migrazione `2026_09_18_ordine_corsi.sql` (colonna `position`, inizializzata con l'ordine che le
righe avevano finora, dal più recente: altrimenti sarebbero tutte a zero e il primo
caricamento sembrerebbe casuale).

`CourseModel::reorder()` ignora gli id sconosciuti e lascia in coda i corsi non nominati: la
pagina di chi trascina potrebbe essere vecchia di qualche minuto, e un corso creato nel
frattempo non deve sparire né bloccare il salvataggio.

## Ordine di moduli e lezioni

Nella pagina del corso, chi può modificarlo trova accanto a ogni modulo e a ogni lezione due
frecce che le spostano di un posto su o giù. Le frecce agli estremi sono disabilitate, e dopo
lo spostamento la pagina torna al modulo su cui si stava lavorando, invece che in cima: in un
corso lungo, altrimenti, dopo ogni clic si perde il segno.

Funziona senza JavaScript: sono moduli POST, come il riordino dei materiali della lezione, di
cui `ModuleModel::move()` e `LessonModel::move()` ricalcano il meccanismo. Il vicino con cui si
scambia la posizione è la riga **adiacente nell'ordine di visualizzazione**, non quella con
`position ± 1`: dopo un'eliminazione le posizioni hanno dei buchi, e righe importate potrebbero
condividere lo zero — in quel caso si rinumera prima di scambiare.

## Copertina di avvio e completamento delle lezioni

Sono due cose distinte, tenute separate di proposito: la copertina è **presentazione** e vale
per ogni video; lo sblocco del pulsante è una **regola didattica**. Legarle significherebbe che
cambiare idea sull'una tocca l'altra.

### La copertina, per ogni video

Davanti a ogni video, qualunque sia il provider, c'è una copertina con il pulsante "Guarda la
lezione". Prima era solo sui video Bunny e Cloudflare, per una ragione tecnica, e due lezioni
affiancate avevano un aspetto diverso senza che lo studente potesse capire perché.

Finché la copertina è lì il player non viene caricato: l'iframe non ha indirizzo e il video
sul nostro server ha `preload="none"`. La pagina quindi non contatta Bunny o Cloudflare, e non
scarica nulla dal nostro server, finché nessuno guarda.

La copertina è nascosta nell'HTML e la scopre `public/assets/js/lesson-video.js`: senza
JavaScript resta invisibile e il player si comporta come ha sempre fatto. Per i soli provider
esterni c'è in più un `<noscript>` con il player già caricato, altrimenti lì l'iframe
resterebbe senza indirizzo.

Il pulsante "Senza distrazioni" compare **solo dopo l'avvio del video**: finché c'è la
copertina il player è nascosto, e allargarlo darebbe una pagina nera attorno a un riquadro
vuoto. `lesson-video.js` annuncia l'avvio con un evento e `lesson-focus.js` lo ascolta, per cui
il primo va caricato prima del secondo.

### Lo sblocco, per ogni lezione con il video

**Dal 27/10 (Alessandro) in ogni lezione con un video**, anche con testo o allegati, il pulsante
"Segna come completata" resta disabilitato finché lo studente non avvia il video; prima valeva
solo per le lezioni di solo video. Con gli esercizi H5P ci vogliono tutte e due le cose. Sotto il
pulsante una frase sola dice quello che manca, composta da `lesson-completa.js`: «Guarda il video
per poter segnare la lezione come completata.», «Fai l'esercizio…», o «Guarda il video e fai
l'esercizio…». Il clic sulla copertina è il segnale, e per i video sul nostro server vale anche
l'evento `play` del player.

Il pulsante è **abilitato nell'HTML** e lo disabilita `public/assets/js/lesson-video.js`, lo
stesso script della copertina: senza JavaScript, o se qualcosa va storto, lo studente può
comunque concludere la lezione. Sempre per questo, un `<noscript>` contiene lo stesso player
caricato subito, altrimenti senza JavaScript l'iframe resterebbe senza indirizzo e il video
non si vedrebbe. Il riquadro dichiara con `data-attende-avvio` se la regola lo riguarda.

Il ricordo dell'avvio sta in `sessionStorage`, quindi ricaricando la pagina il pulsante resta
sbloccato. Non segue lo studente su un altro dispositivo, e non è un controllo: chi vuole può
premere play e segnare subito. Serve a evitare la distrazione, non la furbizia.

La copertina del riquadro di avvio è disegnata da `App\Core\VideoPoster`: un SVG in toni
pastello con tinte e composizione derivate dall'identificativo della lezione, così ogni video ha
la sua senza che nessuno debba preparare un'immagine.

## Modalità senza distrazioni

Nella lezione, sotto il video, un pulsante **Senza distrazioni** allarga il player a tutto lo
schermo scurendo il resto della pagina. La sceglie lo studente: non si attiva mai da sola.

Il pulsante **Torna alla lezione** resta fisso in alto a destra per tutto il tempo — niente
comparsa al passaggio del mouse, che su uno schermo tattile non esiste — e anche Esc riporta
indietro.

Il riquadro del video non viene mai spostato nell'albero del documento: cambiano solo le
classi (`public/assets/js/lesson-focus.js`). Un iframe spostato si ricarica e il video
ripartirebbe da capo; così invece la riproduzione prosegue senza interruzione, sia con i
player Bunny e Cloudflare sia con i video self-hosted.

I due pulsanti stanno nell'HTML con l'attributo `hidden` e li scopre il JavaScript: senza
JavaScript la pagina resta esattamente quella di prima.

## Configurazione dal pannello

**Impostazioni → Server di posta elettronica** e **Amministrazione → Google Meet** permettono di
cambiare la configurazione senza aprire il `.env`. Le due pagine richiedono il permesso
`settings.manage`, che fa parte del nucleo fisso dell'admin (vedi **Ruoli**).

I valori finiscono nella tabella `settings`, con chiavi che hanno gli stessi nomi delle
variabili d'ambiente, e **hanno la precedenza sul `.env`**. Svuotare un campo cancella la riga
e restituisce il comando al file. Il `.env` non viene mai riscritto da una pagina web: contiene
anche le credenziali del database.

La password SMTP non torna mai al browser: la pagina dice solo se è impostata, e salvando con
il campo vuoto resta quella di prima. La chiave dell'account di servizio Google non va in
tabella ma in `storage/google/`, fuori dal document root e con permessi 0600; in tabella resta
il percorso. Sostituendo o rimuovendo la chiave, il file precedente viene eliminato — ma solo
se l'avevamo caricato noi, non se il percorso arriva dal `.env`.

**Impostazioni › Pagamenti** (06/11) tiene l'interruttore dei corsi a pagamento, la chiave degli
avvisi di Stripe, che come la password SMTP non torna mai al browser, e la modalità di prova; vedi
**Corsi a pagamento (Stripe)**.

Ogni pagina ha una prova: l'invio di un messaggio al proprio indirizzo, e una lettura del
calendario configurato che verifica in un colpo solo credenziali, delega a livello di dominio
e visibilità del calendario, senza creare né modificare eventi.

## Copertina del corso

Ogni corso puo' avere una copertina, caricata da **Gestione corsi → il corso → Copertina**.
Compare nell'elenco dei corsi, nel catalogo e in cima alla pagina del corso.

L'immagine viene **ritagliata al centro in 16:9** e salvata in due misure (1280 px per la
testata, 640 px per le card), convertita in JPEG. I file stanno in `storage/course-covers/`,
fuori dal document root, e sono serviti da `/corsi/{id}/copertina` (misura grande) e
`/corsi/{id}/copertina/piccola`: serve aver fatto accesso, ma **non** essere iscritti, perche'
la copertina compare anche nel catalogo. Sostituendo o rimuovendo l'immagine i file precedenti
vengono eliminati.

Il **testo alternativo** e' un campo a parte: lo leggono i lettori di schermo e compare se
l'immagine non si carica. Se resta vuoto, la vista usa il titolo del corso. Si puo' correggere
senza ricaricare l'immagine.

Un corso senza copertina non mostra un riquadro vuoto ma le sue iniziali, su una tinta
derivata dall'identificativo.

La colonna `cover_image` esisteva gia' nello schema, pensata per un URL esterno: un valore che
comincia per `http://` o `https://` continua a essere usato come indirizzo, senza passare da
`/storage`.

## Contenuto delle lezioni

Il campo **Contenuto della lezione** usa **TinyMCE**, incluso nel progetto sotto
`public/assets/vendor/tinymce` (nessuna chiamata al cloud di TinyMCE, nessuna chiave API;
licenza GPL, vedi il `README-pistacchio.md` in quella cartella).

- **Immagini**: si caricano dalla finestra *Inserisci immagine → Carica*, oppure trascinandole
  o incollandole nell'editor. Il file finisce in `storage/lesson-images/{lezione}/`, quindi
  **fuori dal document root**: viene servito da `/lessons/{id}/images/{file}` solo a chi è
  iscritto al corso, come già avviene per i video. Formati: jpg, png, gif, webp — max 8 MB.
  Le immagini si caricano solo dopo aver creato la lezione (prima non esiste una cartella).
- **Video incorporati**: *Inserisci → Media* con un link YouTube o Vimeo. Gli iframe di altri
  host vengono scartati al salvataggio.
- **PDF e altri documenti** non vanno dentro al testo: si caricano tra i **materiali
  scaricabili**, in fondo alla pagina di modifica. Ogni materiale mostra icona del formato,
  tipo e dimensione, e si può spostare su e giù: l'ordine dell'elenco è quello che vedono
  gli studenti. Dal 20/11 (0396) si caricano anche da «Nuova lezione», nel riquadro «Materiali
  scaricabili», e partono con «Crea lezione»: se un file non va la lezione non si crea, e la
  pagina torna con i campi come li aveva lasciati chi scrive. `tests/lezione_materiali.js`.
- **Formattazione libera** (20/11, 0397): carattere, dimensione, colore del testo e dello
  sfondo, allineamento e altezza della riga si salvano (`HtmlSanitizer::STILE`, solo quelle sei
  proprietà, con valori della forma attesa; con `url(`, `expression`, `javascript:` e simili si
  toglie l'intero `style`). Il testo non formattato segue Aspetto, anche dentro l'editor
  (`Theme::stileEditor()`); Formato › Caratteri offre i caratteri scaricati sul server e tre
  generici. Vale anche per l'informativa sulla privacy. `tests/editor_formattazione.js`.
- **La lezione non ha un campo «Durata»** dal 10/12 (0575): vedi **Ripresa del video e tempi di
  fruizione**.

L'HTML dell'editor viene stampato nella pagina della lezione **senza escape** — è l'unico modo
di rendere la formattazione — quindi passa da `HtmlSanitizer` **in scrittura**: sopravvive solo
ciò che è in lista consentita (testo formattato, titoli, elenchi, tabelle, link, immagini e
iframe YouTube/Vimeo). Tutto il resto, gestori di eventi compresi, viene rimosso.

## Profilo dell'utente

Da **Profilo** (`/profilo`), voce sempre presente nella barra laterale, chiunque abbia fatto
accesso compila i propri dati — nome, città, telefono, una breve presentazione — e carica
un'immagine. Città e telefono sono facoltativi e lo dicono nell'etichetta (dal 10/12); li
possono scrivere anche l'Amministratore e il supervisore nella scheda dell'utente, e arrivano
con l'importazione (vedi **Utenti** e **Importazione di utenti da file**). L'email non si cambia da qui: è la credenziale di accesso e cambiarla richiederebbe
una nuova verifica, quindi resta al pannello utenti.

L'immagine viene **ritagliata quadrata al centro e ridotta a 512 pixel** (GD, qualità 85): chi
carica la foto della fotocamera non deve prepararla, e il server non si ritrova a spedire 4 MB
a ogni pagina. Senza l'estensione GD il file viene salvato così com'è. Come le altre immagini
del progetto sta in `storage/avatars/`, fuori dal document root, e passa da
`/utenti/{id}/immagine`. Il nome del file cambia a ogni caricamento,
quindi la cache del browser non mostra mai quella vecchia, e il file precedente viene eliminato.

La miniatura tonda compare accanto al nome in fondo alla barra laterale, in ogni pagina, e
porta al profilo; chi non ha ancora caricato nulla vede una sagoma (17/12, 0616).

**Chi vede la foto** lo decide `App\Auth\GroupPeers`: la persona stessa, l'amministratore, i
compagni di gruppo e il tutor del gruppo. L'assistente no. **La foto dell'Amministratore la vedono
tutti** quelli che hanno fatto accesso (17/12, 0617). Nella pagina del gruppo una foto si mostra solo a
chi la può vedere, altrimenti c'è la sagoma (18/12, 0623). Per tutti gli altri l'indirizzo
risponde 404 come per una foto che non c'è, così non si può scoprire chi l'ha caricata. Fino al
06/10 bastava aver fatto accesso, e con un numero a caso nell'indirizzo si vedeva la foto di
chiunque. Sotto il caricamento, nel profilo, un avviso dice che foto e presentazione sono
facoltative e dove compariranno: la frase e la regola vanno cambiate insieme.

### Nome e cognome, e come compaiono gli studenti agli altri

Dal 07/10 **nome e cognome sono due campi** (`first_name`, `last_name`), obbligatori tutti e
due in registrazione, nel profilo, nel pannello e nell'importazione. Nella registrazione stanno
affiancati, e vanno uno sotto l'altro da soli quando lo spazio non basta (`.campi-affiancati`). **`full_name` resta**, ma è una colonna
**calcolata dal database** (nome + cognome): le pagine e i report che lo leggono non sono
cambiati, e nessuno lo scrive più. Una scrittura dimenticata su `full_name` dà errore subito.

**Lo studente sceglie come lo vedono gli altri studenti**: nome e cognome, solo il nome, o solo
le iniziali. In quest'ordine, da «Nome e cognome» in alto a «Solo le iniziali» in basso, in ogni
pagina che le mostra: l'ordine è quello di `PersonName::SCELTE`, e le pagine lo leggono da lì
(09/10). **Finché non sceglie, gli altri lo vedono con le sole iniziali** (protezione
predefinita, dal 08/10): nessuno è esposto con nome e cognome senza averlo deciso, nemmeno chi
non ha ancora fatto accesso. La prima scelta si fa nella pagina «Primo accesso» (qui sotto),
le successive nel profilo («M. R.»: una per parola, il trattino separa,
l'apostrofo no). La scelta ha un riquadro suo, «Come ti vedono gli altri studenti», separato
dai dati anagrafici e con il suo salvataggio (`POST /profilo/come-ti-vedono`, solo per gli
studenti); il titolo è quello di ogni riquadro, sopra le scelte per misura e per peso. Ogni
scelta mostra l'anteprima del proprio nome. **Tutor e Amministratore vedono
sempre nome e cognome**, ognuno vede se stesso per intero fuori dalla pagina del gruppo, e
l'attestato e i report li riportano per intero. Oggi la pagina del gruppo è l'unico posto in cui uno studente vede gli
altri studenti: lì il nome mostrato prende il posto di quello vero anche per la scheda della
presentazione, e l'ordine segue il nome mostrato. **La foto è una scelta a parte**: chi non la
carica compare con una sagoma, nel gruppo, nel menu e nel profilo (17/12).

La regola sta in `App\Core\PersonName` (`shown()`), provata da `tests/nome_test.php`. La
migrazione divide i nomi che c'erano già con la prima parola come nome, e alla fine **stampa
chi ha più di due parole**, da controllare a mano.

**Nella pagina del gruppo lo studente si vede come lo vedono gli altri**, con «(tu)» accanto al
nome (17/12, Alessandro): nel cerchio, fra chi ha detto «Ci sarò» e nel giro del cerchio. Così
verifica la propria scelta. Fuori dal gruppo (menu, profilo, Bacheca) si vede per intero.
L'Amministratore e il tutor del gruppo vedono tutti per intero. I nomi del gruppo sono a 16 px.
La foto del tutor è di 104 px, quella degli studenti di 64 (09/10): una misura sola,
`--foto-tutor`, per la griglia e per il cerchio.

**Una pagina nuova che mostri a uno studente il nome di un altro studente deve passare da
`PersonName::shown()`.**

### La presentazione

Il campo **Presentazione** del profilo è facoltativo e lungo al massimo **1.000 caratteri**
(`ProfileController::MAX_BIO_CHARS`; erano 2.000 fino al 06/10). Il limite è doppio, come per
le risposte aperte dei questionari: `maxlength` nel campo e il taglio sul server. Sopra il
campo, sulla stessa riga dell'etichetta e allineato a destra, c'è lo stesso contatore che
scala delle risposte aperte, con lo stesso script
(`quiz-open-count.js`): il numero di partenza lo scrive il server contando il testo già
salvato, così senza JavaScript il contatore resta fermo ma dice il vero. La presentazione la
vedono le stesse persone che vedono la foto: i compagni di gruppo, il tutor e l'admin.

### La pagina del gruppo

In **I miei gruppi**, nel profilo, il nome di ogni gruppo porta a `/gruppi/{id}`: chi ne fa
parte, con la foto o una sagoma, **senza email**. Ci si arriva anche dal corso (12/10,
Alessandro): nel benvenuto del tutor, in «Tutor del **tuo gruppo** in questo corso», le parole
«tuo gruppo» portano alla pagina del gruppo da cui viene il benvenuto. Un collegamento in una
frase, quindi verde e sottolineato; c'è solo dove c'è il benvenuto del tutor. E **sotto il
titolo del corso** (14/10, Alessandro: il gruppo è parte della didattica e deve vedersi) c'è
**«Vai al tuo gruppo»**: un collegamento solo, verde e sottolineato come «Riprendi da qui»,
alto quanto un tocco comodo. Niente nome del gruppo né del tutor: il tutor sta già nel
benvenuto, e «Gruppo Giallo» sotto il titolo di un corso non si capisce a prima vista. «Tuo» e
non «del corso», perché un corso può avere più gruppi e ognuno vede solo il suo. Lo vede solo
lo studente che nel corso ha un gruppo (`GroupModel::delloStudenteNelCorso()`, lo stesso del
benvenuto quando c'è); `permessi.js` prova che porta al gruppo giusto e che lo staff non lo
vede. **Il tutor e
l'admin** non sono membri dei gruppi che guidano, e il profilo non glieli elenca: ci arrivano
dall'elenco **Gruppi**, con «Vai al gruppo» in ogni riga, e da **Modifica gruppo**, con «vai al
gruppo» sotto il titolo (12/10). Il titolo è «Gruppo» seguito dal nome
(«Gruppo Verde»), perché un nome di una parola da solo non dice di che pagina si tratta; se il
nome comincia già con «Gruppo», la parola non si ripete. A sinistra del nome, a 44 px,
l'immagine del gruppo (o le sue iniziali, come nell'elenco dei gruppi). Dal 18/10 lo studente la
trova anche nel **ramo del corso** della barra laterale, «Il mio gruppo» (vedi **La barra
laterale**); aperta da lì, la pagina tiene il ramo anche dopo una risposta o un «Ci sarò».

- **Su computer** i partecipanti stanno **in cerchio**, con il tutor al centro e i nomi verso
  l'esterno: di fianco sui due lati, sopra in cima e sotto in fondo. Dal 16/10 foto e fumetto
  sono più grandi del 10% (studenti 70 px, tutor 114, cerchio di 33 rem); la soglia a cui
  compare il cerchio resta 52 rem.
- **Tutte le foto hanno un bordo sottile**, tutor compreso: 1 px del colore principale
  della tavolozza. È un'ombra (`box-shadow`) e non un bordo, così non cambia la
  misura della foto né sposta il cerchio.
- **Sul telefono**, e su computer **oltre 20 partecipanti**, una griglia di foto con il nome
  sotto, con il tutor da solo nella prima riga.

Il cerchio si accende con una query di contenitore (52 rem di spazio), come le schede delle
tabelle: dove non è supportata resta la griglia. La geometria sta in `App\Core\GroupCircle`,
senza database, ed è provata da `tests/cerchio_test.php`.

La pagina la aprono i partecipanti, il tutor del gruppo e l'amministratore — la stessa regola
delle foto, nella stessa classe. **I nomi interi li vedono solo l'admin e il tutor di quel
gruppo** (17/10): un tutor che in un altro gruppo è solo membro vede i compagni come ciascuno ha
scelto, nel cerchio, nel giro del cerchio, in «Ci sarò» e nelle domande passate.

**La pagina del gruppo si scalda** (12/10, Alessandro, variante B del mockup: chiara e leggibile
prima che calda, e regge gruppi di qualunque misura):

- **In cima, il prossimo incontro del gruppo** (il primo non concluso fra quelli legati al
  gruppo), con il titolo che porta alla sua pagina, il giorno e l'ora, i volti di chi ha detto
  **«Ci sarò»** e quanti sono. I partecipanti lo dicono con un pulsante, e lo ritirano con
  «Non posso più» (`live_session_rsvps`).
- **Sotto il cerchio, «Il giro del cerchio»**: la domanda posta al gruppo, le risposte intere una
  sotto l'altra, la propria per prima, con la foto e il nome come ciascuno ha scelto di comparire.
  **Pongono la domanda il tutor del gruppo, finché ha il ruolo di tutor, e l'admin** (300 caratteri); **rispondono i
  partecipanti**, una volta per domanda (200 caratteri, con il contatore), e possono cambiare o
  togliere la risposta. **La domanda resta aperta finché non ne arriva una nuova**: la precedente,
  con le sue risposte, va fra le **domande passate** (`/gruppi/{id}/domande-passate`), che il gruppo
  legge e basta.
- **Il tutor e l'admin moderano**: «Nascondi» toglie una risposta alla vista del gruppo senza
  cancellarla. Chi l'ha scritta la vede ancora, con la nota che è nascosta, e non la può più
  cambiare; «Rimetti» la rende di nuovo visibile.
- Nel cerchio resta un gesto solo, la presentazione: la conversazione sta sotto.
- **I riquadri dell'incontro e del giro ci sono sempre** (17/10): senza un incontro in programma
  «Nessun incontro in programma, per ora.»; senza una domanda, a chi non la può fare «Il tutor non
  ha ancora fatto una domanda al gruppo. Quando la farà, la trovi qui.». **«Prossimo incontro del
  gruppo» e «Il giro del cerchio» sono titoli** (h2, a 1,2 rem come gli altri riquadri dal 28/12, 0665), e il titolo dell'incontro e la
  domanda diventano h3.
- **Tre riquadri bianchi uguali** (13/10, Alessandro, variante A del mockup): anche il cerchio
  (o la griglia) sta in un riquadro come l'incontro e il giro del cerchio, senza un titolo suo —
  «Gruppo Giallo» in cima dice già chi sono. Fra un riquadro e l'altro 20 px. Nel cerchio i nomi
  sono posizionati e il riquadro non cresce per loro: sopra e sotto c'è lo spazio per un nome
  lungo che va a capo, e i nomi in cima e in fondo sono larghi
  10 rem come quelli dei fianchi (prima 7), così un nome lungo va a capo meno volte. Il fumetto, bianco come il fondo, ha il
  bordo del colore principale come le foto. Dentro il riquadro lo spazio per il cerchio è 42 px
  più stretto: su computer il cerchio si accende con la finestra larga almeno 1.175 px circa
  (prima circa 1.135), sotto resta la griglia. `accessibilita.js` controlla il riquadro, che
  nessun nome ne esca e che il bordo del fumetto abbia almeno 3:1 sul fondo.

Le regole stanno in `App\Core\GiroDelCerchio`, senza database (`tests/giro_test.php`);
`permessi.js` prova che nessuno scrive nel gruppo di un altro, che lo studente non pone domande
né modera, e che il tutor di un altro gruppo non modera. Le risposte le leggono i compagni di gruppo e
il tutor, come le presentazioni.

**La presentazione si apre sopra la pagina.** Chi ne ha scritta una è un pulsante — foto e
nome insieme — con un piccolo fumetto verde sull'angolo della foto, bianco con il bordo del
colore principale (è la forma a dirlo; il colore principale la accompagna e cambia con la
tavolozza).
Toccandolo si apre una scheda con foto, nome e il testo **in corsivo** fra due **virgolette
giganti** — un racconto detto a voce più che un testo da consultare —, che si chiude con la ✕,
con Esc o toccando fuori; il cerchio non si sposta.

Le virgolette sono **forme, non caratteri**: due maschere CSS ricavate dalle virgolette di
Noto Serif (SIL Open Font License 1.1), del colore principale. La prima versione usava “ e ”
in Georgia, e la loro posizione dipendeva dal carattere installato: ogni carattere disegna la
virgoletta in un punto diverso della propria riga, e su Windows la chiusura finiva a metà del
testo. Una forma ha la scatola uguale al segno: quella che apre sta accanto alla prima riga,
quella che chiude accanto all'ultima, per quante righe abbia il testo, e non fanno scorrere la
scheda. `accessibilita.js` controlla tutte e due le posizioni, che una scheda che non ha
raggiunto la sua altezza massima non scorra in verticale e che il fumetto sia del colore
principale. Su computer la scheda è centrata, sul telefono sale
dal fondo e occupa tutta la larghezza; un testo lungo scorre dentro la scheda.

- **Niente JavaScript**: la scheda è un `popover` aperto dall'attributo `popovertarget`, e il
  browser gestisce da sé Esc, il clic fuori e il ritorno del fuoco.
- **Il ripiego è naturale**: le schede stanno nell'HTML dopo il cerchio, non dentro. Un browser
  che non conosce i popover le mostra come un elenco di presentazioni sotto i partecipanti.
- **Nessun `display` sulla scheda chiusa**: batterebbe la regola con cui il browser la tiene
  nascosta (la trappola di `hidden` e dei `details`), e le schede chiuse coprirebbero la
  pagina. Il `display` si dà solo a `:popover-open`. `accessibilita.js` apre ogni scheda della
  pagina seminata e controlla che da chiusa non occupi spazio, da aperta stia dentro lo
  schermo senza scorrere in orizzontale, che la ✕ sia un bersaglio da 24 px e che Esc la chiuda
  riportando il fuoco sulla persona.

## Registrazione e iscrizione degli studenti

### Registrazione
Chiunque può creare un account dalla pagina `/register`: il ruolo assegnato è sempre
`studente`, gli altri restano appannaggio del pannello. L'account nasce **non verificato** e il
login viene rifiutato finché l'indirizzo non è confermato con il link ricevuto per email, valido
24 ore e utilizzabile una sola volta.

Se l'indirizzo è già registrato, la pagina di esito è identica a quella di una registrazione
riuscita e non viene inviata alcuna email: la registrazione non deve diventare un modo per
scoprire chi è iscritto alla piattaforma. Stesso criterio per il recupero password, che risponde
sempre allo stesso modo. Entrambi i flussi accettano al massimo 5 richieste all'ora per account.

**Un indirizzo registrato e mai confermato si può registrare di nuovo** (29/10): valgono nome e
password dell'ultima registrazione, il link di prima non vale più, e la richiesta ha lo stesso
limite del rinvio della conferma. Recupero della password e rinvio della conferma scrivono
**all'indirizzo salvato**, non a quello scritto nel campo: il database confronta gli indirizzi
senza badare agli accenti.

Gli account creati dallo staff e quello dell'amministratore creato dall'installer nascono già
verificati: l'indirizzo lo ha scelto chi li ha creati.

### Modalità di iscrizione di un corso
Ogni corso ha un campo `enrollment_mode`, impostabile dalla sua scheda in *Gestione corsi*:

| Modalità | Cosa comporta |
|---|---|
| `closed` (predefinita) | Iscrive solo lo staff, oppure l'assegnazione del corso a un gruppo. Il corso non compare nel catalogo |
| `request` | Lo studente chiede di iscriversi, con un messaggio facoltativo; l'Amministratore riceve un'email con il messaggio e decide dalla scheda del corso (dal 26/10 solo lui). Nel modulo del corso: «Su richiesta — lo studente chiede, l'Amministratore approva»; nel catalogo, a richiesta inviata: «Richiesta inviata: sarà valutata dall'Amministratore.» (0322, 0324) |
| `open` | Lo studente si iscrive da solo dal catalogo, senza attese |
| `paid` | Lo studente paga su Stripe ed è iscritto quando arriva l'avviso del pagamento. La sceglie solo l'Amministratore, a pagamenti accesi (vedi **Corsi a pagamento (Stripe)**) |

Il catalogo (`/catalogo`, voce *Esplora corsi*) elenca solo corsi **pubblicati** in modalità
`open` o `request`, e `paid` a pagamenti accesi e con il link, escludendo quelli a cui lo studente
è già iscritto. Una richiesta in attesa
**non** dà accesso al corso: le richieste vivono in una tabella separata e l'iscrizione vera
nasce solo con l'approvazione.

### Email inviate
Conferma dell'indirizzo, recupero password, conferma di iscrizione allo studente, avviso a
chi può decidere per le richieste da valutare, esito negativo di una richiesta. Tutte in testo
semplice, e tutte modificabili da **Impostazioni › Messaggi email** (vedi sotto).

**L'«Iscrizione confermata»** parte subito per chi si iscrive dal catalogo o vede approvata la
sua richiesta. Per le iscrizioni fatte dallo staff (a mano dalla scheda del corso, entrando in
un gruppo, con un corso assegnato a un gruppo intero) resta in coda e la spedisce `bin/avvisi`,
ogni quarto d'ora, venti per giro come gli inviti: un corso dato a un gruppo di cento persone
non manda cento email da una pagina sola. Non la riceve chi aspetta ancora l'invito (gli
arriva «Il tuo accesso»), né un account disattivato o dello staff. Dal 06/11 una bozza non ha
iscritti: la conferma dei membri dei gruppi parte dalla pubblicazione. Anche l'iscrizione da un
pagamento di Stripe la mette in coda (la ricevuta del pagamento la manda Stripe).

```
*/15 * * * * cd /percorso/del/sito && php bin/avvisi >> storage/logs/avvisi.log 2>&1
```

`php bin/avvisi --prova` elenca che cosa manderebbe senza mandare niente.

Lo stesso comando manda **il promemoria degli incontri dal vivo**: il giorno dell'incontro,
**sette ore prima dell'inizio** (girando ogni quarto d'ora, arriva fra sette ore e sei ore e
tre quarti prima), **solo se gli inviti sono già partiti** (`live_sessions.invites_sent_at`,
che dal 06/12 scrive l'invio automatico) e se c'è il collegamento Meet, e dal 06/12 a chi ha
ricevuto l'invito (`live_session_invites`). Un incontro prima
delle 7 del mattino lo riceve dalla mezzanotte, perché arrivi lo stesso giorno. Senza
allegato: il file per il calendario è arrivato con l'invito. Una volta sola per persona
(`live_session_reminders`, la riga prima dell'invio). Gli incontri invitati prima della
migrazione non hanno la data degli inviti: il promemoria parte se si rimandano.

Due email nuove partono invece dalla pagina, subito:

- **«Corso completato»**, a ogni emissione dell'attestato, automatica o a mano, con il
  collegamento per scaricarlo. In un corso che non rilascia l'attestato arriva lo stesso, una volta
  sola e senza il collegamento (31/12, 0682); se non è partita prima la manda `bin/avvisi`;
- **«La tua domanda ha una risposta»**, allo studente che l'ha fatta, quando l'esperto la
  pubblica: con la domanda, la risposta e il collegamento alle domande e risposte del corso.
  Una correzione successiva non manda niente;
- **«Nuova proposta per la bacheca»** (17/10), al tutor del gruppo dello studente che propone una
  risorsa, o all'Amministratore se lo studente non ha un tutor.

E una dalla coda, al giro di `bin/avvisi`:

- **«Pagamento da controllare»** (06/11), all'Amministratore, quando arriva da Stripe un pagamento
  che non iscrive nessuno: corso, chi ha pagato, importo, motivo e il collegamento a Impostazioni ›
  Pagamenti. Parte dalla coda per non rallentare la risposta a Stripe, che aspetta pochi secondi.

## Corsi a pagamento (Stripe)

Il disegno del 31/10 e le decisioni del 06/11 (Alessandro), in due patch: la 0323 («A pagamento»
con tutte le vie gratuite chiuse) e la 0330 (Stripe, gli avvisi e i pagamenti ricevuti). Le
regole stanno in `App\Core\CorsiAPagamento` e `App\Core\AvvisoStripe`; gli avvisi li riceve
`StripeController`.

### Come funziona

Lo studente apre «Esplora corsi» e vede la scheda del corso con il **pulsante diviso**: il prezzo
su verde chiaro a sinistra («100 €», con i centesimi solo se ci sono: `CorsiAPagamento::
prezzoBreve`) e **«Iscriviti»** a destra, come per i corsi gratuiti (0334, 0336, 0341: alto 40
px come gli altri pulsanti, il prezzo con lo stesso carattere di «Iscriviti», un filo verde
disegnato all'interno). Niente etichetta, niente numero di lezioni. Il pulsante porta al **link
di pagamento di Stripe** del corso con due parametri: il numero dello studente
(`client_reference_id`), da cui Pistacchio lo riconoscerà, e la sua email già scritta
(`prefilled_email`). La ricevuta del pagamento la manda Stripe, se nell'account è attivo l'invio
delle ricevute.

**Dopo il pagamento si torna a Pistacchio** (0333, 0335). Ogni link di pagamento, su Stripe,
rimanda all'«Indirizzo dopo il pagamento» di Impostazioni › Pagamenti
(`/pagamento-ricevuto?sessione={CHECKOUT_SESSION_ID}`, lo stesso per tutti i corsi; il
segnaposto lo sostituisce Stripe). La pagina **«Pagamento ricevuto»** («Un momento: stiamo
preparando il tuo corso.», tre punti che si accendono a turno, fermi con il movimento ridotto,
«Tra pochi secondi tornerai a «I miei corsi».») compare **sempre**, per 5 secondi
(`CorsiAPagamento::ATTESA_SECONDI`, intestazione `Refresh`, anche senza JavaScript), poi porta a
«I miei corsi» con il codice del pagamento. Lì, finché il pagamento non risulta registrato per
quello studente (`PaymentModel::registratoPer`), un riquadro informativo dice «Il pagamento non
è ancora confermato da Stripe: il corso comparirà qui appena arriva la conferma. Se non lo
vedi, ricarica la pagina tra poco.»; ricaricando dopo la conferma sparisce. La sola
differenza fra confermato e non confermato è quell'avviso. Un pagamento in rosso non lo
mostra: lo gestisce l'Amministratore, con l'email.

Il collegamento dell'«Iscrizione confermata» porta al corso anche passando dall'accesso: vedi
**Dopo l'accesso, la pagina chiesta**.

Stripe manda allora un **avviso firmato** a `POST /stripe/avvisi`. Pistacchio:

1. **controlla la firma** (`Stripe-Signature`, HMAC-SHA256 con la chiave degli avvisi `whsec_…`) e
   rifiuta con 400 un avviso senza firma giusta o più vecchio di cinque minuti;
2. **conta** solo il pagamento completato (`checkout.session.completed` con il pagamento arrivato)
   e, per i metodi che si confermano dopo come il bonifico SEPA,
   `checkout.session.async_payment_succeeded`; gli altri avvisi li ignora con 200;
3. **conta ogni pagamento una volta**: lo stesso avviso ripetuto, o due avvisi dello stesso
   pagamento, non fanno una seconda riga (una lettura prima, e le chiavi uniche della tabella
   `payments`, che bastano da sole);
4. **riconosce il corso** dall'identificativo del link di pagamento (`payment_link`, `plink_…`),
   fra i corsi a pagamento, e **lo studente** dal numero;
5. **controlla l'importo prima degli sconti** (`amount_subtotal`) contro il prezzo del corso, in
   euro;
6. se tutto torna, **iscrive** con la stessa funzione dell'iscrizione a mano, con l'«Iscrizione
   confermata» in coda per `bin/avvisi`. Anche a pagamenti spenti: chi ha pagato, magari da un
   link copiato prima, viene iscritto.

Se qualcosa non torna, **il pagamento resta in rosso** con il motivo e l'Amministratore riceve
**«Pagamento da controllare»**. I motivi, nell'ordine in cui si controllano: pagamento vero con
la modalità di prova accesa, o di prova con la modalità di prova spenta; corso non riconosciuto;
studente non riconosciuto («il pagamento non è partito da Pistacchio LMS», per esempio il link
aperto a mano); importo diverso dal prezzo; corso in bozza; iscrizione che c'era già (da
rimborsare su Stripe). La risposta a Stripe è 200 anche in questi casi: ripetere l'avviso non
cambierebbe niente. Un errore vero risponde 500, e Stripe ritenta.

Se l'avviso tarda, lo studente vede ancora «Iscriviti» con il prezzo e potrebbe pagare due volte: il
secondo pagamento compare in rosso, «L'iscrizione c'era già», e va rimborsato su Stripe.

### Le vie gratuite chiuse (0323)

- **La modalità «A pagamento» la sceglie solo l'Amministratore**, a pagamenti accesi. Il
  supervisore non la vede, e su una bozza già a pagamento la vede spenta («La modalità «A
  pagamento», con prezzo e link, la cambia solo l'Amministratore.»), senza prezzo e link. A
  pagamenti spenti un corso già a pagamento la tiene, perché salvarlo non la cambi senza che
  nessuno l'abbia scelta.
- **Prezzo, link e identificativo sono obbligatori**. Il prezzo si scrive in euro: «49», «49,00»,
  «49.00» e «1.250,50» si leggono, e si salva in centesimi; il link deve cominciare con `https://`;
  l'identificativo con `plink_`, e non può essere quello di un altro corso a pagamento. Dopo un
  rifiuto il modulo torna con quello che era stato scritto.
- **Un corso assegnato a un gruppo, o con richieste in attesa, non diventa a pagamento**: «Il
  corso è assegnato al gruppo Giallo: va rimosso dal gruppo prima di renderlo a pagamento.», «C'è
  1 richiesta di iscrizione in attesa: va decisa prima di rendere il corso a pagamento.».
- **Un corso a pagamento non si assegna a un gruppo** (vedi **Gruppi**).
- **Dal catalogo non ci si iscrive senza pagare**: la scheda non ha il modulo «Iscriviti», e una
  POST all'iscrizione si rifiuta.
- **L'Amministratore iscrive a mano** a un corso a pagamento, per chi paga per altre vie o per un
  omaggio: chi è iscritto così non vede pulsanti di acquisto.

### Impostazioni › Pagamenti

Variante A: tutto in una pagina.

- **«Corsi a pagamento»**, l'interruttore generale, spento all'inizio (`PAYMENTS_ENABLED`). Acceso,
  fra le modalità compare «A pagamento» e i corsi a pagamento pubblicati compaiono nel catalogo con
  il prezzo; spento, non compaiono e non si comprano da Pistacchio, ma un pagamento che arriva lo
  stesso iscrive comunque chi ha pagato.
- **Il riquadro «Stripe»**: la **chiave degli avvisi** (`STRIPE_WEBHOOK_SECRET`, comincia con
  `whsec_`; non torna mai al browser, e a campo vuoto resta quella di prima), l'**indirizzo degli
  avvisi** da copiare su Stripe, l'**indirizzo dopo il pagamento** da incollare in ogni link di
  pagamento (0333), e la **modalità di prova** (`PAYMENTS_TEST_MODE`, accesa di partenza):
  accesa, si accettano solo i pagamenti di prova; spenta, solo quelli veri.
- **«Pagamenti ricevuti»**, dal più recente, filtrabili per corso: data, studente (o l'email
  scritta su Stripe), corso, importo («con sconto, su 49,00 €», «di prova») ed esito,
  «iscrizione completata» o «iscrizione non riuscita» con il motivo.

### Configurazione di Stripe

**Prova in locale.** Stripe non raggiunge un PC con Laragon, quindi gli avvisi li inoltra la
Stripe CLI:

1. su Stripe, **in modalità di prova**, si crea il link di pagamento del corso (l'indirizzo
   comincia con `https://buy.stripe.com/test_`) e se ne legge l'identificativo `plink_…`, che con
   il link e lo stesso prezzo va nel modulo del corso;
2. nel terminale, se `stripe login` resta fermo su «Waiting for confirmation», si usa la chiave
   segreta di prova (`sk_test_…`, solo nel terminale, mai altrove), con `stripe login
   --interactive` o con `--api-key` nel comando;
3. si lancia
   `stripe listen --events checkout.session.completed,checkout.session.async_payment_succeeded --forward-to http://INDIRIZZO-LOCALE/stripe/avvisi`
   (le versioni recenti della CLI vogliono l'elenco degli eventi), e la chiave `whsec_…` che
   stampa va in Impostazioni › Pagamenti;
4. si paga con la carta di prova `4242 4242 4242 4242`. Nel terminale l'avviso deve avere
   `[200]`; se ha `[400]`, la chiave nella pagina non è quella della CLI. `stripe events resend
   evt_…` rimanda lo stesso avviso: la riga in tabella resta una. Se la CLI scrive «websocket:
   close sent», il collegamento si è interrotto: si ferma e si rilancia.

Una carta di prova su un link vero dà «La tua carta è stata rifiutata. La richiesta era in
modalità live…»: il link nel corso non è quello di prova.

**Il ritorno, in ogni link di pagamento** (anche quelli di prova): su Stripe si apre il link,
**Modifica**, scheda **«After the payment»**, alla voce **«Confirmation page»** si sceglie di
rimandare al proprio sito e si incolla l'«Indirizzo dopo il pagamento» così com'è, con le
graffe. Senza, lo studente resta sulla pagina di conferma di Stripe.

**Online.** Su Stripe si crea un endpoint con l'indirizzo che la pagina mostra in «Indirizzo
degli avvisi» e gli eventi `checkout.session.completed` e
`checkout.session.async_payment_succeeded`; la sua chiave `whsec_…` va nella pagina. Per i
pagamenti veri servono i link veri di ogni corso con i loro `plink_…`, l'endpoint e la chiave
veri, e la modalità di prova spenta: prova e pagamenti veri hanno chiavi diverse.

### La tabella e le prove

`payments` (`2026_11_06_pagamenti_stripe.sql`): un pagamento per riga, con l'avviso e il
pagamento di Stripe (unici), modalità, corso e studente riconosciuti (NULL se no), email, importo
pagato e prima degli sconti, valuta, esito e motivo. Le colonne del corso arrivano con
`2026_11_06_corsi_a_pagamento.sql`.

`tests/corsi_a_pagamento_test.php` prova le regole senza pagine; `tests/pagamenti.js` le pagine e
gli avvisi, firmati nella prova con una chiave di prova: firme sbagliate e vecchie, ripetizioni,
ogni motivo in rosso con l'email all'Amministratore, il bonifico che si conferma dopo,
l'interruttore, la scheda del catalogo e la pagina con il filtro.

## Donazioni («Dona», 07/12, 0565)

In **Impostazioni › Pagamenti**, in fondo, «Donazioni»: l'interruttore, il link di pagamento di
Stripe (obbligatorio per accendere, comincia con «https://»; un Payment Link con l'importo scelto
da chi dona), titolo e testo del riquadro con il predefinito nel campo. `{organizzazione}`
diventa il nome scritto in Messaggi email. Un errore non salva niente della pagina.

**Solo per gli studenti** (Alessandro): il pulsante «Dona» con un piccolo cuore rosso subito
dopo, con il bordo in fondo al menu, sopra il nome; e pieno, con il cuore bianco (25/12, 0639: il rosso
lì non si vedeva), nel riquadro in fondo al corso completato, dopo l'ultimo modulo. Il link si apre in una nuova scheda. **Pistacchio mostra solo
il link**: pagamento, importo, ricevute e rimborsi sono di Stripe. Nessuna chiave, nessun
avviso, nessuna migrazione. `App\Core\Donazioni`, `tests/donazioni.js`.

## Le email e la pagina Impostazioni › Messaggi email

(12/10: in Impostazioni le due pagine si chiamano **Server di posta elettronica** — come partono
le email — e **Messaggi email** — che cosa dicono —, per non confonderle.)

Pistacchio LMS può essere usato da organizzazioni diverse, una per installazione: **nessun
testo delle email è scritto nel codice delle pagine**, e il nome dell'organizzazione non
compare in nessun file del progetto (`tests/email_modelli_test.php` lo controlla). Il nome che
la piattaforma mostra si sceglie dal 06/12 in Aspetto (vedi **Logo, favicon e nome
dell'organizzazione**); senza, è «Pistacchio LMS».

Tutte le email stanno in un elenco solo, `app/Core/Mail/Modelli.php`: per ognuna il gruppo, il
titolo, quando parte, il testo predefinito, i segnaposto che può usare e quelli che non possono
mancare. Da lì escono sia i messaggi sia la pagina **Impostazioni › Messaggi email**
(`/admin/settings/email`, permesso `settings.manage`), che si costruisce da sola: un'email
nuova è una voce in più nell'elenco.

La pagina ha due parti:

- **Organizzazione e mittente**, una volta per tutte le email: il nome dell'organizzazione
  (`{organizzazione}`; finché è vuoto vale «Pistacchio LMS»), nome e indirizzo del mittente
  (il nome, vuoto, vale quello dell'organizzazione), l'indirizzo **Rispondi a** (intestazione
  `Reply-To` e segnaposto `{contatto}`; vuoto, vale il mittente) e la **chiusura**, aggiunta in
  fondo a ogni email (500 caratteri). Il mittente si è spostato qui dalla pagina Server di
  posta elettronica, che ora dice solo *come* partono le email;
- **le email, per gruppo** (Account e accesso, Iscrizioni, Corso, Incontri dal vivo): per
  ognuna oggetto e testo (1.000 caratteri). **Dal 05/12 (0552) il predefinito è scritto nei
  campi**, in grigio chiaro (classe `campo-predefinito`, `email-predefinito.js`): cliccandoci
  diventa scuro e si modifica, e il contatore conta il testo vero. Salvato un testo cambiato,
  resta scuro e compare **«Torna al testo predefinito»** (rosso, con la conferma). Salvato
  senza cambiare niente, o svuotato, vale il predefinito e il server non ne salva una copia
  (`SettingsController::modelloDalModulo`), così un predefinito migliorato da una patch arriva da
  solo. `tests/email_predefinito.js`. Ogni email si salva da sola, e **«Manda una prova a me»** la spedisce al
  proprio indirizzo con quello che è scritto nei campi, anche non salvato, e valori di esempio
  al posto dei segnaposto.

I **segnaposto comuni** valgono in ogni email: `{nome}` (il solo nome di battesimo di chi
riceve, letto dal suo account), `{organizzazione}`, `{piattaforma}` (il nome mostrato,
scelto in Aspetto; dal 06/12 nessun testo predefinito lo usa) e `{contatto}`. Nelle email degli
incontri `{link_meet}` non c'è più (dal 06/12, 0555): portano alla pagina dell'incontro. Un testo senza un segnaposto **obbligatorio** (il `{link}` della conferma,
la `{password}` dell'accesso…) non si salva e torna nei campi com'era; un segnaposto che non
esiste si salva, con un avviso, e resta scritto com'è nell'email, così un errore di battitura
si vede nella prova. I testi sono senza genere: la piattaforma non sa chi legge.

Le tre email degli incontri dal vivo di prima (invito, cambio di orario, annullamento) sono
nello stesso elenco e tengono le chiavi di prima (`LIVE_*`): i testi già salvati restano. Il
promemoria, nuovo, ha le sue (`EMAIL_PROMEMORIA_*`). Dal 25 al 31/12 si sono aggiunte «Invito a più
incontri», «Cambio di orario di più incontri», «Più incontri annullati» e «Corso completato, senza
attestato». La vecchia pagina `/admin/settings/inviti` porta al
gruppo «Incontri dal vivo».

### Com'è fatta la pagina (31/10)

**Al computer** la pagina ha due colonne: a sinistra l'elenco di tutte le voci (prima
«Organizzazione e mittente» e «Segnaposto comuni», poi le email per gruppi), a destra la voce
aperta, con il suo titolo e il suo modulo. La pagina principale apre «Organizzazione e mittente».
L'elenco resta in vista mentre si scorre, alto al massimo lo spazio dello schermo, con la voce
aperta evidenziata; aprendo una voce fuori vista l'elenco scorre fino a lei
(`email-elenco.js`), senza muovere la pagina. La barra di scorrimento dell'elenco è sottile e
chiara.

**Al telefono** la pagina principale è l'elenco, e ogni voce si apre nella sua pagina, con il
suo titolo e il ritorno a «Messaggi email».

Ogni voce ha il suo indirizzo, `/admin/settings/email/voce/{voce}` (per esempio `verifica`,
`incontro_invito`, `mittente`, `segnaposto`); una voce che non esiste dà 404. Dopo «Salva» e
«Manda una prova a me» si torna sulla pagina di quella voce (campo `pagina`).

### La coda delle email (30/10)

Le email **a più persone** (inviti, cambi di orario e annullamenti degli incontri, domanda
nuova, proposta in Bacheca, richiesta d'iscrizione) vanno sempre in **coda**; quelle **a una
persona** partono subito, con 5 secondi di attesa, e se non partono vanno in coda. Anche quelle
dei comandi periodici passano dalla coda, e risultano mandate solo a invio riuscito. Restano
fuori gli inviti agli utenti importati, che hanno il loro meccanismo.

Una riga della coda (`email_queue`, migrazione `2026_10_30_coda_email.sql`) si cancella solo
quando l'email parte; se no conta il tentativo, tiene l'errore e **si ritenta a ogni giro di
`bin/avvisi` per 24 ore**, poi resta «non partita». Gli inviti a un incontro hanno una chiave per
persona e incontro, e dal 06/12 chi l'ha ricevuto sta in `live_session_invites`: non si
raddoppiano.

**Impostazioni › Posta › Email in coda e non partite** mostra le due tabelle, con «Riprova» (altre
24 ore), «Riprova tutte» e «Rimuovi», con conferma (`App\Core\Mail\CodaEmail`). Per questo
**`bin/avvisi` va pianificato**, ogni quarto d'ora: senza, le email in coda non
partono, e restano in coda finché qualcuno non lancia il comando a mano.

## Configurazione dell'invio email

`MAIL_TRANSPORT` sceglie come vengono recapitate:

- **`log`** (predefinito) — i messaggi vengono salvati come file `.eml` in `storage/mail` e non
  spediti. È il modo di lavorare in locale: il link di verifica si legge aprendo il file.
- **`smtp`** — server SMTP esterno, con `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`,
  `MAIL_PASSWORD` e `MAIL_ENCRYPTION` (`tls` per la porta 587, `ssl` per la 465, `none`).
- **`mail`** — la funzione `mail()` di PHP, che richiede un MTA configurato sul server.

Il client SMTP è scritto in casa (`app/Core/Mail`), senza dipendenze: apre la connessione, fa
EHLO, eventualmente STARTTLS, si autentica con AUTH LOGIN e invia il messaggio.

Un invio che fallisce non blocca mai l'operazione che lo ha generato, con un'eccezione: se non
parte l'email di verifica in fase di registrazione, l'utente resterebbe con un account
inaccessibile, quindi il problema gli viene detto (e con `APP_DEBUG=1` viene mostrato anche il
link, utile in sviluppo).
