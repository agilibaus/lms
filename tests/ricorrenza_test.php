<?php

declare(strict_types=1);

/**
 * Gli incontri che si ripetono (25/12, Alessandro), senza browser:
 *   - le date di ogni ricorrenza, i limiti e la frase (`App\Core\Ricorrenza`);
 *   - l'invito a piu' incontri: testo, date, file per il calendario;
 *   - gli eventi su Google uno dopo l'altro, e che cosa succede se rifiuta
 *     (trasporto finto: qui Google non si raggiunge).
 *
 * Esecuzione:  php tests/ricorrenza_test.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/config.php';

use App\Core\Google\GoogleException;
use App\Core\Google\HttpTransport;
use App\Core\Google\MeetCalendar;
use App\Core\Google\ServiceAccountClient;
use App\Core\Mail\LiveSessionMail;
use App\Core\Ricorrenza;

$superati = 0;
$falliti = 0;

function check(string $nome, bool $condizione, string $dettaglio = ''): void
{
    global $superati, $falliti;
    $condizione ? $superati++ : $falliti++;
    echo ($condizione ? '  OK   ' : '  FAIL ') . $nome . ($condizione || $dettaglio === '' ? '' : "\n         · " . $dettaglio) . PHP_EOL;
}

if (!class_exists(Ricorrenza::class)) {
    check('la regola delle date c\'e\' (App\\Core\\Ricorrenza)', false);
    exit(1);
}

// L'anno prossimo: una data fissa oltrepasserebbe prima o poi i due anni.
$anno = (int) date('Y') + 1;
$primoGiovedi = new DateTimeImmutable("first thursday of january $anno 20:30");
$secondo = $primoGiovedi->modify('+7 days');
$campi = static fn (array $c): array => $c + ['ricorrenza' => 'settimanale', 'ogni' => '1', 'fine_ripetizione' => 'numero', 'quanti' => '4'];
$date = static function (DateTimeImmutable $i, array $c) use ($campi): array|string {
    $r = Ricorrenza::daModulo($i, $campi($c));

    return is_string($r) ? $r : $r->date();
};
$piu = static fn (DateTimeImmutable $d, int ...$giorni): array => array_map(static fn (int $g): string => $d->modify("+$g days")->format('Y-m-d'), $giorni);
$err = static fn (array|string $d, string $pezzo): bool => is_string($d) && str_contains($d, $pezzo);
$j = static fn (mixed $v): string => (string) json_encode($v, JSON_UNESCAPED_UNICODE);

echo 'Le date' . PHP_EOL;
check('ogni settimana: sette giorni dopo', ($d = $date($secondo, [])) === $piu($secondo, 0, 7, 14, 21), $j($d));
check('ogni due settimane, giovedì e martedì: la settimana comincia di lunedì',
    ($d = $date($secondo, ['ogni' => '2', 'giorni' => ['2']])) === $piu($secondo, 0, 12, 14, 26), $j($d));
check('ogni giorno e ogni tre giorni', $date($secondo, ['ricorrenza' => 'giornaliera']) === $piu($secondo, 0, 1, 2, 3)
    && $date($secondo, ['ricorrenza' => 'giornaliera', 'ogni' => '3']) === $piu($secondo, 0, 3, 6, 9));
$d = $date($secondo, ['ricorrenza' => 'mensile', 'mensile' => 'settimana']);
check('ogni mese il secondo giovedì', $d === array_map(static fn (string $m): string
    => (new DateTimeImmutable("second thursday of $m $anno"))->format('Y-m-d'), ['january', 'february', 'march', 'april']), $j($d));
$trentuno = new DateTimeImmutable("$anno-01-31 18:00");
$d = $date($trentuno, ['ricorrenza' => 'mensile', 'mensile' => 'giorno']);
check('il 31 di ogni mese: i mesi senza il 31 si saltano', $d === ["$anno-01-31", "$anno-03-31", "$anno-05-31", "$anno-07-31"], $j($d));
$ultimo = strtolower($trentuno->format('l'));
$d = $date($trentuno, ['ricorrenza' => 'mensile', 'mensile' => 'ultimo']);
check('l\'ultima volta di quel giorno nel mese', $d === array_map(static fn (string $m): string
    => (new DateTimeImmutable("last $ultimo of $m $anno"))->format('Y-m-d'), ['january', 'february', 'march', 'april']), $j($d));
check('«entro il»: la data stessa vale', $date($secondo, ['fine_ripetizione' => 'data', 'entro' => $piu($secondo, 14)[0]]) === $piu($secondo, 0, 7, 14)
    && $date($secondo, ['fine_ripetizione' => 'data', 'entro' => $piu($secondo, 13)[0]]) === $piu($secondo, 0, 7));

echo PHP_EOL . 'I limiti' . PHP_EOL;
check('sessanta date sì, sessantuno no', count((array) $date($secondo, ['ricorrenza' => 'giornaliera', 'quanti' => '60'])) === 60
    && $err($date($secondo, ['ricorrenza' => 'giornaliera', 'quanti' => '61']), 'da 2 a 60')
    && $err($date($secondo, ['ricorrenza' => 'giornaliera', 'fine_ripetizione' => 'data', 'entro' => $piu($secondo, 60)[0]]), 'più di 60'));
check('non oltre due anni da oggi', $err($date($secondo, ['ricorrenza' => 'mensile', 'quanti' => '40']), 'due anni'));
check('la fine prima dell\'inizio, o un incontro solo: si dice', $err($date($secondo, ['fine_ripetizione' => 'data', 'entro' => "$anno-01-01"]), 'prima dell’inizio')
    && $err($date($secondo, ['fine_ripetizione' => 'data', 'entro' => $secondo->format('Y-m-d')]), 'un solo incontro'));
check('valori inventati: un errore, non un\'eccezione', $err($date($secondo, ['ricorrenza' => 'annuale']), 'Scegli')
    && $err($date($secondo, ['ogni' => '0']), 'da 1 a 12') && $err($date($secondo, ['ogni' => '-3']), 'da 1 a 12')
    && $err($date($secondo, ['fine_ripetizione' => 'data', 'entro' => '2027-02-31']), 'Scegli la data')
    && $err($date($secondo, ['quanti' => ['x']]), 'da 2 a 60') && is_array($date($secondo, ['giorni' => ['9', ['x'], 'a']])));

echo PHP_EOL . 'La frase' . PHP_EOL;
$frase = static function (DateTimeImmutable $i, array $c) use ($campi): string {
    $r = Ricorrenza::daModulo($i, $campi($c));

    return is_string($r) ? $r : (string) preg_replace('/, fino .*/', '', $r->riassunto((array) $r->date()));
};
check('settimanale, giornaliera, mensile', $frase($secondo, []) === 'Ogni settimana il giovedì'
    && $frase($secondo, ['ogni' => '2', 'giorni' => ['1', '7']]) === 'Ogni 2 settimane il lunedì, il giovedì e la domenica'
    && $frase($secondo, ['ricorrenza' => 'giornaliera']) === 'Ogni giorno'
    && $frase($secondo, ['ricorrenza' => 'mensile', 'mensile' => 'settimana']) === 'Ogni mese il secondo giovedì');
$r = Ricorrenza::daModulo($secondo, $campi([]));
check('«fino al 14», «fino all’11», «fino all’8»', $r instanceof Ricorrenza && str_ends_with($r->riassunto(['2027-01-14']), 'fino al 14/01/2027')
    && str_ends_with($r->riassunto(['2027-02-11']), 'fino all’11/02/2027') && str_ends_with($r->riassunto(['2027-04-08']), 'fino all’08/04/2027'));
$domenica = new DateTimeImmutable("second sunday of january $anno");
check('la domenica al femminile', (Ricorrenza::vociMensili($domenica)['settimana'] ?? '') === 'La seconda domenica del mese');

echo PHP_EOL . 'L\'invito a più incontri' . PHP_EOL;
$incontro = static fn (int $id, DateTimeImmutable $i, string $titolo = 'Incontro del giovedì', ?string $descrizione = 'Portate un quaderno.'): array => [
    'id' => $id, 'title' => $titolo, 'description' => $descrizione,
    'starts_at' => $i->format('Y-m-d H:i:s'), 'ends_at' => $i->modify('+90 minutes')->format('Y-m-d H:i:s'),
];
$anna = ['email' => 'anna@prova.invalid', 'full_name' => 'Anna Rossi', 'first_name' => 'Anna'];
$m = LiveSessionMail::invites([$incontro(901, $secondo), $incontro(902, $secondo->modify('+7 days'))], $anna);
$riga = '- giovedì ' . $secondo->format('d/m/Y') . ', dalle 20:30 alle 22:00';
check('oggetto con il titolo e quanti sono', $m->subject === 'Invito: Incontro del giovedì — 2 incontri dal ' . $secondo->format('d/m/Y'), $m->subject);
check('nel testo ogni data, la descrizione, il promemoria e Sessioni live', str_contains($m->body, $riga . "\n- giovedì ")
    && str_contains($m->body, 'Portate un quaderno.') && str_contains($m->body, 'ricevi un promemoria') && preg_match('#/live\n#', $m->body) === 1, $m->body);
check('nessun segnaposto rimasto', !str_contains($m->body . $m->subject, '{'));
$ics = $m->attachments[0]['content'] ?? '';
check('un file solo con tutti gli incontri, ognuno con l\'identificativo di sempre', substr_count($ics, 'BEGIN:VEVENT') === 2
    && str_contains($ics, 'UID:sessione-live-901@') && str_contains($ics, 'UID:sessione-live-902@')
    && str_contains($ics, 'METHOD:PUBLISH') && !str_contains($ics, 'X-WR-CALNAME') && !str_contains($ics, 'meet.google.com'));
$m = LiveSessionMail::invites([$incontro(901, $secondo, 'Tappa 1', null), $incontro(902, $secondo->modify('+7 days'), 'Tappa 2')], $anna);
check('con titoli diversi il titolo sta accanto a ogni data', str_contains($m->body, $riga . ': Tappa 1') && str_contains($m->subject, 'Tappa 1, Tappa 2')
    && !str_contains($m->body, 'quaderno'), $m->body);

echo "\nSpostare un incontro insieme ai successivi (29/12)\n";
$o = static fn (string $a, string $b): array => ['starts_at' => $a, 'ends_at' => $b];
$r = App\Core\SerieIncontri::sposta($o('2027-03-18 20:30:00', '2027-03-18 22:00:00'), $o('2027-03-19 21:00:00', '2027-03-19 23:00:00'),
    $o('2027-04-01 20:30:00', '2027-04-01 22:00:00'));
check('con l\'ora legale in mezzo l\'orario resta quello scelto', $r === $o('2027-04-02 21:00:00', '2027-04-02 23:00:00'), $j($r));
$r = App\Core\SerieIncontri::sposta($o('2027-03-27 20:30:00', '2027-03-27 22:00:00'), $o('2027-03-28 20:30:00', '2027-03-28 22:00:00'),
    $o('2027-04-03 18:00:00', '2027-04-03 19:00:00'));
check('un incontro gia\' spostato da solo conserva la sua differenza', $r === $o('2027-04-04 18:00:00', '2027-04-04 19:00:00'), $j($r));

echo PHP_EOL . 'Google' . PHP_EOL;
$chiave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
openssl_pkey_export($chiave, $pem);
$finto = new class () implements HttpTransport {
    /** @var array<int> gli stati da rispondere, uno per evento; poi 200 */
    public array $stati = [];
    public int $eventi = 0;
    public int $gettoni = 0;
    public bool $muto = false;

    public function send(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        if (str_contains($url, 'oauth2')) {
            $this->gettoni++;

            return ['status' => 200, 'body' => '{"access_token":"x","expires_in":3600}'];
        }

        $this->eventi++;

        if ($this->muto && $this->eventi === 2) {
            throw new GoogleException('Richiesta a Google fallita: tempo scaduto');
        }

        $stato = array_shift($this->stati) ?? 200;

        return ['status' => $stato, 'body' => $stato === 200
            ? (string) json_encode(['id' => 'ev' . $this->eventi, 'hangoutLink' => 'https://meet.google.com/' . $this->eventi])
            : '{"error":{"message":"limite"}}'];
    }
};
$costruttore = new ReflectionClass(ServiceAccountClient::class);
$parametri = [];
foreach ($costruttore->getConstructor()?->getParameters() ?? [] as $p) {
    $parametri[] = match (true) {
        $p->getName() === 'clientEmail' => 'prova@prova.invalid',
        $p->getName() === 'privateKey' => $pem,
        str_contains((string) $p->getType(), 'HttpTransport') => $finto,
        default => $p->isDefaultValueAvailable() ? $p->getDefaultValue() : null,
    };
}
$orari = array_map(static fn (int $s): array => [$secondo->modify("+$s weeks"), $secondo->modify("+$s weeks +90 minutes")], [0, 1, 2]);
$calendario = new MeetCalendar($costruttore->newInstanceArgs($parametri));
$prova = static function (array $stati, bool $muto = false) use ($calendario, $finto, $orari): array {
    $finto->stati = $stati;
    $finto->eventi = 0;
    $finto->muto = $muto;

    return $calendario->createEvents('Prova', null, $orari);
};
$e = $prova([]);
check('tre incontri, tre eventi con il loro link, un accesso solo', count($e['eventi']) === 3 && $e['errore'] === null && $finto->gettoni === 1
    && count(array_unique(array_column($e['eventi'], 'meet_link'))) === 3, $j($e));
$e = $prova([200, 403]);
check('un rifiuto passeggero si riprova', count($e['eventi']) === 3 && $e['errore'] === null && $finto->eventi === 4, $j($e));
$e = $prova([200, 403, 403]);
check('due rifiuti di fila: ci si ferma, e quelli creati restano', count($e['eventi']) === 1 && $e['errore'] !== null && $finto->eventi === 3, $j($e));
$e = $prova([], true);
check('senza risposta non si riprova: l\'evento potrebbe esserci', count($e['eventi']) === 1 && $finto->eventi === 2, $j($e));

echo PHP_EOL . "Totale: $superati superati, $falliti falliti" . PHP_EOL;
exit($falliti > 0 ? 1 : 0);
