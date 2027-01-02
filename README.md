<p align="center"><img src="pistacchio_icon.png" alt="Logo di Pistacchio LMS" width="160" height="160"></p>

# Pistacchio LMS

**Una piattaforma per la formazione a distanza, leggera e moderna, in PHP puro e MySQL.**

Pistacchio LMS serve a chi organizza corsi seguiti da gruppi di persone, con un tutor che le
accompagna: lezioni da studiare con calma, questionari, incontri dal vivo su Google Meet e uno
spazio per condividere risorse.

> **Pistacchio LMS non ha una licenza d'uso.** Il codice si può leggere, ma nessuno può usarlo,
> per scopi commerciali o no, senza l'espressa autorizzazione dell'autore. Vedi
> [Licenza](#licenza).

<p align="center">
  <a href="docs/immagini/lezione.jpg"><img src="docs/immagini/lezione.jpg" alt="Una lezione vista da uno studente: un libretto interattivo a due pagine, con il menu del corso a sinistra" width="75.6%"></a>
  <a href="docs/immagini/corso-telefono.png"><img src="docs/immagini/corso-telefono.png" alt="La pagina di un corso sul telefono: i moduli e la lezione da cui riprendere" width="21%"></a>
</p>

[In breve](#in-breve) · [Che cosa fa](#che-cosa-fa) · [Requisiti](#requisiti) ·
[Installazione](#installazione) · [Aggiornamento](#aggiornare-uninstallazione) ·
[Segnalazioni](#segnalazioni-e-proposte) · [Licenza](#licenza) · [Manuale completo](manuale.md)

## In breve

- **Pensata per i gruppi**: ogni gruppo ha il suo tutor, le sue date e i suoi incontri, e lo
  stesso corso si ripete con edizioni diverse.
- **Un percorso chiaro**: lo studente vede sempre a che punto è e da dove riprendere, fino alla
  fine del corso.
- **Facile da ospitare**: PHP e MySQL, nessun framework, installazione guidata dal browser.
- **Si adatta a chi la usa**: logo, colori, caratteri e testi delle email si cambiano dal
  pannello.
- **Accessibile e usabile dal telefono**: progettata secondo le WCAG 2.2, livello AA, e
  verificata con controlli automatici.

## Che cosa fa

### Per chi studia

- **Lezioni** con testo, video, materiali da scaricare ed esercizi interattivi H5P. Finita una
  lezione, un pulsante porta al passo successivo.
- **Questionari** con quattro tipi di domanda, o con un esercizio H5P, verifica finale e, nei
  corsi che lo rilasciano, **attestato** in PDF con un codice di verifica pubblico.
- **Incontri dal vivo** su Google Meet, con inviti e promemoria per email, e un'**Agenda** da
  aggiungere a Google, Apple o Outlook.
- **Bacheca** delle risorse, divisa per modulo, **L'esperto risponde**, **Tre parole** alla fine
  di ogni modulo e una pagina dove il gruppo si vede in cerchio.
- **Privacy**: lo studente sceglie come comparire agli altri, scarica i suoi dati e può
  chiederne la cancellazione.

### Per chi insegna e organizza

- **Corsi** di moduli e lezioni, con moduli che si aprono in una data. Per ogni corso si sceglie
  quando è completato (con le lezioni o anche con tutti i questionari), se conta la presenza agli
  incontri dal vivo e se alla fine si rilascia l'attestato.
- **Gruppi** con un codice identificativo facoltativo, che distingue le edizioni dello stesso
  corso. Lo vede solo chi lavora sulla piattaforma, non lo studente.
- **Avviso al gruppo**: un messaggio breve in cima a «I miei corsi», finché lo studente non preme
  «Ho letto» o non passa la data scelta. Chi lo scrive vede chi l'ha letto e quando.
- **Incontri che si ripetono** ogni giorno, settimana o mese, con un invito solo che contiene
  tutte le date. Si spostano o si eliminano uno alla volta o insieme ai successivi.
- **Report** per corso, gruppo, studente, incontro e video, scaricabili in CSV e XLSX. «Studenti
  fermi» dice chi si è fermato, «Questionari del corso» quali domande si sbagliano di più, e nei
  report di un corso si sceglie un gruppo o un'edizione.
- **Cinque ruoli**: Amministratore, supervisore, tutor, assistente e studente. Gli utenti si
  importano da un file e ricevono l'invito per email.
- **Corsi a pagamento** e **donazioni** con Stripe, facoltativi.
- **Email** che arrivano anche se il server di posta per un momento non risponde, e sorveglianza
  esterna facoltativa con Healthchecks.io.

<p align="center">
  <a href="docs/immagini/griglia.png"><img src="docs/immagini/griglia.png" alt="La griglia di un corso vista dal tutor: una riga per studente, con il gruppo, i moduli completati e il progresso" width="760"></a>
</p>

<p align="center"><em>La griglia di un corso, come la vede il tutor. Persone e dati sono inventati.</em></p>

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

L'installazione si completa dal browser, con una procedura guidata. Per installare e usare
Pistacchio LMS serve l'[autorizzazione dell'autore](#licenza).

1. **Metti i file sul server e installa le dipendenze**
   ```bash
   git clone https://github.com/agilibaus/lms.git
   cd lms
   composer install --no-dev
   chmod -R 775 storage/
   chmod 700 storage/sessions
   ```
   `storage/sessions` contiene le sessioni e va chiusa agli altri utenti del server.

2. **Imposta la cartella `public/` come radice del sito**, così il resto del codice non è
   raggiungibile dal browser. Con Apache servono `mod_rewrite` e `AllowOverride All`.
   Per una prova in locale basta:
   ```bash
   php -S localhost:8000 -t public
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
   Con la sorveglianza esterna (Impostazioni › «Comandi pianificati») si aggiunge anche:
   ```cron
   */5 * * * *   cd /percorso/lms && php bin/sorveglia >> storage/logs/sorveglia.log 2>&1
   ```

Google Meet, Bunny Stream, la posta, i pagamenti con Stripe e la sorveglianza esterna si
completano poi dal pannello, in «Impostazioni». I dettagli sono nel manuale, per esempio in
[Sessioni live](manuale.md#sessioni-live-google-meet) e in
[Corsi a pagamento](manuale.md#corsi-a-pagamento-stripe).

<details>
<summary><strong>Se il server è su cPanel, o manca Composer</strong></summary>

**Manca Composer.** Si scarica nella cartella del progetto:

```bash
curl -sS https://getcomposer.org/installer | php
php composer.phar install --no-dev
```

**La radice del sito non si può cambiare.** Succede spesso con il dominio principale: in quel
caso `public_html` diventa un collegamento a `public/`, e le righe che cPanel aveva scritto nel
`.htaccess` di `public_html` (la versione di PHP) vanno in cima a `public/.htaccess`.

```bash
mv ~/public_html ~/public_html_vecchia
ln -s /percorso/lms/public ~/public_html
```

**Il sito risponde «403 Forbidden».** Il server web non riesce ad attraversare la cartella del
progetto:

```bash
chmod 711 /percorso/lms
chmod 755 /percorso/lms/public
```

**Il registro di un comando periodico dice «Questo comando si esegue dal terminale».** Al posto
di `php` va scritto il percorso completo, per esempio `/opt/alt/php83/usr/bin/php`.

</details>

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

## Segnalazioni e proposte

Hai trovato un problema o hai un'idea? Apri una
[segnalazione su GitHub](https://github.com/agilibaus/lms/issues). Per un problema aiuta sapere
che cosa stavi facendo, che cosa è successo e la versione, che si legge in «Informazioni su
Pistacchio LMS».

## Per saperne di più

Il [manuale](manuale.md) spiega come funziona ogni parte e perché è fatta così. Alcuni punti da
cui cominciare:

- [Ruoli](manuale.md#ruoli-adminpermissions) e [Gruppi](manuale.md#gruppi-admingroups)
- [Questionari, attestati e report](manuale.md#questionari-attestati-e-report)
- [Importazione di utenti da file](manuale.md#importazione-di-utenti-da-file)
- [Esercizi H5P](manuale.md#esercizi-h5p)
- [Colori: le tavolozze](manuale.md#colori-le-tavolozze)

## Per chi modifica il codice

La [struttura del progetto](manuale.md#struttura-del-progetto) e i
[test automatici](manuale.md#test) sono descritti nel manuale. Il server integrato di PHP non
legge `.htaccess`: in sviluppo lo sostituisce `router-dev.php`.

```bash
composer install
php -S localhost:8000 -t public router-dev.php
vendor/bin/phpstan analyse --memory-limit=3G
```

Il foglio di stile si modifica in `public/assets/css/style.css`. Poi si rigenera la copia
compatta che arriva ai browser, `style.min.css`, con `php bin/foglio-compatto`.

## Licenza

Al momento Pistacchio LMS non ha una licenza: tutti i diritti sono riservati. Che il codice sia
pubblico su GitHub non autorizza a usarlo. Senza l'espressa autorizzazione dell'autore nessuno
può installarlo, usarlo, modificarlo o distribuirlo, in tutto o in parte, per nessuno scopo,
commerciale o no.

Per chiedere l'autorizzazione, [scrivi all'autore](mailto:riprendereisensi@gmail.com).

Le librerie di terzi incluse o richieste dal progetto restano soggette alle loro licenze.
