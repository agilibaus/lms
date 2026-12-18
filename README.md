<p align="center"><img src="https://github.com/agilibaus/lms/blob/main/pistacchio_icon.png" title="Logo Pistacchio LMS" width="200" height="200"></p>

# Pistacchio LMS

Una piattaforma per la formazione a distanza, leggera e moderna, in PHP puro e MySQL.

Pistacchio LMS serve a chi organizza corsi seguiti da gruppi di persone, con un tutor che le
accompagna: lezioni da studiare con calma, questionari, incontri dal vivo su Google Meet e uno
spazio per condividere risorse. È pensata per essere usata bene anche dal telefono.

Il manuale completo, con il funzionamento di ogni parte e le scelte fatte, è in
[manuale.md](manuale.md).

## Caratteristiche principali

- **Corsi** di moduli e lezioni: testo, video, materiali da scaricare ed esercizi interattivi.
- **Un percorso guidato**: moduli che si aprono in una data, questionari a quattro tipi di
  domanda (o con un esercizio H5P), verifica finale e **attestato** in PDF con i dati e la firma
  dell'ente e un codice di verifica pubblico. Finita una lezione, un pulsante porta al passo
  successivo del corso.
- **Gruppi** di studenti con il loro tutor e le loro date, e una pagina dove si vedono in cerchio.
- **Incontri dal vivo** su Google Meet, con inviti automatici, promemoria e presenze, e
  un'**Agenda** con il calendario da aggiungere a Google, Apple o Outlook.
- **Bacheca** delle risorse, **L'esperto risponde** e **Tre parole** alla fine di ogni modulo.
- **Report** per corso, gruppo, studente, incontro e video, con «Studenti fermi» e «Griglia del
  corso», scaricabili in CSV e XLSX.
- **Cinque ruoli** (Amministratore, supervisore, tutor, assistente, studente), e gli utenti
  importati da un file ricevono l'invito per email.
- **Corsi a pagamento** e **donazioni** con Stripe, facoltativi.
- **Email** con testi modificabili dal pannello, che arrivano anche se il server di posta per un
  momento non risponde; sorveglianza esterna facoltativa con Healthchecks.io.
- **Aspetto** dal pannello: logo e nome dell'organizzazione, otto tavolozze, caratteri, sfondo
  della pagina di accesso e descrizione per i motori di ricerca.
- **Prevenzione degli errori**: un avviso prima di uscire da una pagina con modifiche non
  salvate, l'anteprima dell'immagine scelta prima di salvarla, nessun doppio invio dello stesso
  modulo e un controllo sulle date di incontri e aperture dei moduli.
- **Privacy**: l'informativa con le sue versioni; lo studente scarica i suoi dati in un foglio
  di calcolo e il riepilogo dei suoi corsi in PDF, e può chiedere la cancellazione dei dati.
- **Accessibile e usabile dal telefono**: progettato secondo le WCAG 2.2, livello AA, e
  verificato con controlli automatici.

## Requisiti

- PHP **8.1 o superiore**, con le estensioni `pdo_mysql`, `mbstring`, `dom`, `gd`, `openssl` e
  `curl`; facoltative `zip` (report in XLSX, esercizi H5P, dati personali e riepilogo di più
  corsi da scaricare), `exif` (le foto scattate con il telefono salvate dritte) e `intl`
  (l'ordine alfabetico con le lettere accentate)
- MySQL 8+ o MariaDB 10.6+
- Un server web con la riscrittura degli indirizzi (Apache con `mod_rewrite`, o Nginx)
- Composer, e il cron (o l'Utilità di pianificazione di Windows) per i comandi periodici
- Facoltativi: Google Calendar API per gli incontri su Meet, Bunny Stream per i video protetti,
  Stripe per i pagamenti

## Installazione

L'installazione si completa dal browser, con una procedura guidata.

1. **Metti i file sul server e installa le dipendenze**
   ```bash
   git clone https://github.com/agilibaus/lms.git
   cd lms
   composer install --no-dev
   chmod -R 775 storage/
   chmod 700 storage/sessions
   ```
   `storage/sessions` contiene le sessioni e va chiusa agli altri utenti del server.
   Se sul server Composer non c'è, lo si scarica nella cartella del progetto:
   ```bash
   curl -sS https://getcomposer.org/installer | php
   php composer.phar install --no-dev
   ```

2. **Imposta la cartella `public/` come radice del sito**, così il resto del codice non è
   raggiungibile dal browser. Con Apache servono `mod_rewrite` e `AllowOverride All`.
   Per una prova in locale basta:
   ```bash
   php -S localhost:8000 -t public
   ```
   Su cPanel la radice del dominio principale spesso non si può cambiare: in quel caso
   `public_html` diventa un collegamento a `public/`, e le righe che cPanel aveva scritto nel
   `.htaccess` di `public_html` (la versione di PHP) vanno in cima a `public/.htaccess`.
   ```bash
   mv ~/public_html ~/public_html_vecchia
   ln -s /percorso/lms/public ~/public_html
   ```
   Se poi il sito risponde «403 Forbidden», il server web non riesce ad attraversare la cartella
   del progetto: `chmod 711 /percorso/lms` e `chmod 755 /percorso/lms/public`.

3. **Apri il sito nel browser.** Finché manca il file `.env` si apre la procedura guidata, in
   quattro passi: requisiti, database (tieni pronti host, nome, utente e password), il tuo
   account di Amministratore, e le impostazioni facoltative, che si possono completare anche
   dopo.

4. **Al termine elimina la cartella `public/install`**, e controlla che in `.env` ci sia
   `APP_DEBUG=0`.

5. **Pianifica i tre comandi periodici**, che mandano le email:
   ```cron
   30 7 * * *    cd /percorso/lms && php bin/rilascio-moduli >> storage/logs/rilascio.log 2>&1
   */15 * * * *  cd /percorso/lms && php bin/invita-utenti >> storage/logs/inviti.log 2>&1
   */15 * * * *  cd /percorso/lms && php bin/avvisi >> storage/logs/avvisi.log 2>&1
   ```
   `bin/avvisi` manda anche le email in coda: senza, molte email non partono. Su Windows con
   Laragon vedi [I lavori periodici su Windows](manuale.md#i-lavori-periodici-su-windows-laragon).
   Su cPanel, se il registro dice «Questo comando si esegue dal terminale», al posto di `php`
   va scritto il percorso completo, per esempio `/opt/alt/php83/usr/bin/php`.
   Con la sorveglianza esterna (Impostazioni › «Comandi pianificati») si aggiunge anche:
   ```cron
   */5 * * * *   cd /percorso/lms && php bin/sorveglia >> storage/logs/sorveglia.log 2>&1
   ```

Le impostazioni di Google Meet, Bunny Stream, della posta, dei pagamenti con Stripe e della
sorveglianza esterna si completano poi dal pannello, in «Impostazioni». I dettagli sono nel
manuale, per esempio in [Sessioni live](manuale.md#sessioni-live-google-meet) e in
[Corsi a pagamento](manuale.md#corsi-a-pagamento-stripe).

## Aggiornare un'installazione

Scarica le modifiche, aggiorna le dipendenze e applica le migrazioni nuove della cartella
`database/migrations/`, in ordine di data, subito dopo il `git pull`. Ogni migrazione si può
rieseguire senza danni. Foglio di stile e script hanno nell'indirizzo la data di modifica: dopo
un aggiornamento i browser li riscaricano da soli.

```bash
git pull
composer install --no-dev
mysql -u utente -p lms < database/migrations/AAAA_MM_GG_nome.sql
```

## Per saperne di più

Il [manuale](manuale.md) descrive ogni parte della piattaforma: la struttura del progetto, i
ruoli e i permessi, la sicurezza, i report, l'agenda, la Bacheca, gli esercizi H5P, i corsi a
pagamento, i colori e i caratteri, i test automatici e molto altro.

Per segnalare un problema o proporre una modifica, apri una segnalazione (*issue*) su GitHub.

Chi modifica il foglio di stile lavora su `public/assets/css/style.css` e poi rigenera la copia
compatta che le pagine servono ai browser, `style.min.css`, con `php bin/foglio-compatto`.
