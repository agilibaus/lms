<p align="center"><img src="https://github.com/agilibaus/lms/blob/main/pistacchio_icon.png" title="Logo Pistacchio LMS" width="200" height="200"></p>

# Pistacchio LMS

Una piattaforma per la formazione a distanza, leggera e moderna, in PHP puro e MySQL.

Pistacchio LMS serve a chi organizza corsi seguiti da gruppi di persone, con un tutor che le
accompagna: lezioni da studiare con calma, questionari, incontri dal vivo su Google Meet e uno
spazio per condividere risorse. È pensata per essere usata bene anche dal telefono.

Il manuale completo, con il funzionamento di ogni parte e le scelte fatte, è in
[manuale.md](manuale.md).

## Caratteristiche principali

- **Corsi** fatti di moduli e lezioni, con testo ricco, video (Bunny Stream, Cloudflare Stream o
  sul proprio server), materiali da scaricare ed esercizi interattivi H5P creati con Lumi.
- **Un percorso guidato**: ogni modulo può aprirsi in una data, il suo questionario si apre a
  lezioni fatte, e la verifica finale a moduli completati.
- **Questionari** con scelta singola, vero/falso, risposta multipla e risposta aperta, o con un
  esercizio H5P; tentativi illimitati, conta il punteggio migliore. Con dei tentativi già svolti
  le domande si correggono, e se cambiano i voti si ricalcolano dopo un riepilogo.
- **Certificati** in PDF, emessi a corso completato, con un codice di verifica pubblico.
- **Gruppi** di studenti con il loro tutor, i loro incontri e le loro date, e una pagina dove i
  partecipanti si vedono in cerchio attorno al tutor, su più anelli fino a 50 persone.
- **Incontri dal vivo** su Google Meet, con promemoria e presenze; si possono usare anche con un
  link Meet inserito a mano. Gli inviti partono da soli, quando l'incontro si crea o cambia e a
  chi entra nel gruppo o nel corso dopo; il link Meet si vede solo dentro Pistacchio, dietro
  «Entra», che segna la presenza. Gli incontri di un modulo non ancora aperto si vedono, senza
  link, con il giorno in cui il modulo si apre.
- **Agenda** a elenco e a mese, con gli incontri dal vivo e le aperture dei moduli (per
  l'Amministratore, i tutor e gli assistenti anche per quali gruppi), e un calendario da aggiungere a Google, Apple o Outlook.
  Nel mese incontri e aperture hanno colori che si distinguono in ogni tavolozza.
- **Bacheca** delle risorse di ogni corso, **L'esperto risponde** per le domande degli studenti e
  **Tre parole** alla fine di ogni modulo, che il tutor rilegge per gruppo in una nuvola di parole.
- **Report** per corso, gruppo, studente, incontro e video, «Studenti fermi» e «Griglia del
  corso», con chi ha scaricato i materiali, scaricabili in CSV e XLSX. La fruizione dei video
  conta le parti guardate davvero, con la durata dichiarata dal lettore video; le medie sono su
  tutti gli iscritti, e chi non ha aperto un video conta 0%.
- **Utenti** creati dal pannello o importati da un file CSV, con gli inviti mandati a
  scaglioni; l'elenco mostra i gruppi di ciascuno e se l'account è attivo, in attesa o
  disattivato, si filtra per gruppo e per tutor e si scarica, e la scheda di ogni utente dice
  quando ha fatto l'ultimo accesso. Telefono e città, facoltativi, si scrivono nella scheda o
  arrivano con l'importazione: a chi esiste già si aggiungono i dati che mancano, senza
  sovrascrivere quelli che ci sono.
- **Accesso**: lo studente è collegato da un dispositivo alla volta, e un nuovo accesso chiude
  quello aperto altrove; lo staff può usarne più di uno. Una sessione dura due ore e mezza senza
  richieste.
- **Cinque ruoli**: l'Amministratore (uno solo), il supervisore che costruisce i corsi in bozza
  e li passa all'Amministratore, legge i pubblicati, gestisce gli studenti e report, gruppi e
  Bacheca di tutti i corsi, il tutor, l'assistente e lo studente. Ai corsi e ai gruppi
  partecipano solo gli studenti. Alcuni permessi si accendono e spengono dal pannello.
- **Corsi a pagamento** con Stripe: lo studente paga con il link di pagamento del corso, torna a
  Pistacchio con la pagina «Pagamento ricevuto» e viene
  iscritto quando arriva l'avviso firmato di Stripe; i pagamenti ricevuti si vedono dal pannello.
- **Donazioni**, facoltative: un pulsante «Dona», solo per gli studenti, in fondo al menu e alla
  fine del corso completato, che apre un link di pagamento di Stripe.
- **Bozze senza iscritti**: un corso in costruzione non lo vede nessuno studente; pubblicandolo,
  vengono iscritti i membri dei gruppi a cui è assegnato.
- **Email** con testi modificabili dal pannello, e una coda che ritenta quelle non partite.
  Una pagina mostra se i comandi pianificati girano, con un avviso quando uno è fermo.
- **Sorveglianza esterna**, facoltativa, con Healthchecks.io: comandi pianificati, posta, sito
  (`/salute`) e spazio del piano di hosting mandano un segnale, e quando qualcosa si ferma arriva
  un avviso per SMS o email.
- **Aspetto** dal pannello, con un solo «Salva»: il logo, il favicon e il nome
  dell'organizzazione, otto tavolozze, il colore principale, la dimensione del testo e i
  caratteri del catalogo Google, scaricati una volta sul server e provati in un'anteprima, e lo
  sfondo della pagina di accesso (un'immagine o un colore). Il testo delle lezioni si formatta
  liberamente e, dove non lo si formatta, segue l'aspetto scelto. Il video di benvenuto ha
  titolo e sottotitolo modificabili.
- **Privacy**: l'informativa scritta dal pannello, con le sue versioni e un avviso quando cambia;
  dal profilo lo studente scarica i suoi dati in un file Excel e può chiederne la cancellazione.
- **Accessibile e responsive**: progettato secondo le WCAG 2.2, livello AA, e verificato con
  controlli automatici. Ogni pagina è controllata a tre larghezze, per contrasto, etichette, uso
  da tastiera e permessi di ogni ruolo; nelle pagine di accesso e registrazione gli errori sono
  collegati ai loro campi; i testi seguono una sola scala di sette misure e un'interlinea sola
  (1,5 per il testo che si legge), e gli spazi una scala di sette valori; nessun collegamento porta a una pagina che chi lo vede non
  può aprire, e gli errori (pagina inesistente, accesso negato…) hanno una pagina vera, con la
  strada per tornare. Un'eccezione voluta: nella vista a mese dell'Agenda incontri e aperture
  dei moduli si distinguono solo dal colore (criterio 1.4.1).

## Requisiti

- PHP **8.1 o superiore**, con le estensioni `pdo_mysql`, `mbstring`, `dom`, `gd`, `openssl`,
  `curl` (e `zip`, facoltativa ma consigliata: per i report in XLSX, gli esercizi H5P e lo
  scaricamento dei propri dati da parte degli studenti)
- MySQL 8+ o MariaDB 10.6+
- Un server web con la riscrittura degli indirizzi (Apache con `mod_rewrite`, o Nginx)
- Composer
- L'accesso al cron (o all'Utilità di pianificazione di Windows) per le email periodiche
- Facoltativi: un progetto Google Cloud con Calendar API per creare gli incontri su Meet, un
  account Bunny Stream per i video protetti, e un account Stripe per i corsi a pagamento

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
   Le sessioni stanno in `storage/sessions`, e i nomi dei file contengono gli identificativi
   delle sessioni: la cartella va chiusa agli altri utenti del server.
   Se sul server Composer non c'è, lo si scarica nella cartella del progetto e lo si usa da lì:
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

Chi modifica il foglio di stile lavora su `public/assets/css/style.css` e poi rigenera la copia
compatta che le pagine servono ai browser, `style.min.css`, con `php bin/foglio-compatto`.
