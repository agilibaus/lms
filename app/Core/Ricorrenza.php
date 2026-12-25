<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Le date di un incontro che si ripete (25/12, Alessandro, sul modello di
 * Zoom): ogni giorno, ogni settimana in uno o piu' giorni, ogni mese nello
 * stesso giorno del mese o nella stessa settimana («il secondo giovedi'»).
 *
 * La regola sta solo qui: la pagina chiede le date a `/live/ricorrenza` per
 * mostrarle, e la creazione le ricalcola con lo stesso codice. Le date sono
 * giorni («2027-01-14»); l'ora e la durata sono quelle del primo incontro, e
 * restano le stesse anche quando cambia l'ora legale.
 *
 * Il primo incontro c'e' sempre. Un mese senza quel giorno (il 31) si salta.
 */
final class Ricorrenza
{
    /** Quante date al massimo, come Zoom: ogni incontro e' una richiesta a Google. */
    public const MAX_DATE = 60;

    /** «Ripeti ogni»: al massimo 12 giorni, settimane o mesi. */
    public const MAX_OGNI = 12;

    /** @var array<string, string> */
    public const TIPI = ['giornaliera' => 'Giornaliera', 'settimanale' => 'Settimanale', 'mensile' => 'Mensile'];

    private const ORDINALI = [1 => 'primo', 2 => 'secondo', 3 => 'terzo', 4 => 'quarto'];

    /**
     * @param list<int> $giorni 1 lunedi' … 7 domenica, solo per la settimanale
     */
    private function __construct(
        private \DateTimeImmutable $inizio,
        private string $tipo,
        private int $ogni,
        private array $giorni,
        private string $mensile,
        private ?string $entro,
        private int $quanti,
    ) {
    }

    /**
     * Dai campi del modulo. Restituisce la ricorrenza, o la frase
     * dell'errore da mostrare.
     *
     * @param array<string, mixed> $campi
     */
    public static function daModulo(\DateTimeImmutable $inizio, array $campi): self|string
    {
        $testo = static fn (string $nome): string => is_string($campi[$nome] ?? null) ? trim($campi[$nome]) : '';

        $tipo = $testo('ricorrenza');

        if (!isset(self::TIPI[$tipo])) {
            return 'Scegli la ricorrenza.';
        }

        $ogni = ctype_digit($testo('ogni')) ? (int) $testo('ogni') : 0;

        if ($ogni < 1 || $ogni > self::MAX_OGNI) {
            return 'In «Ripeti ogni» scrivi un numero da 1 a ' . self::MAX_OGNI . '.';
        }

        // Il giorno del primo incontro c'e' sempre: nella pagina e' spento.
        $giorni = [(int) $inizio->format('N')];

        foreach (is_array($campi['giorni'] ?? null) ? $campi['giorni'] : [] as $giorno) {
            if (is_string($giorno) && preg_match('/^[1-7]$/', $giorno) === 1) {
                $giorni[] = (int) $giorno;
            }
        }

        $giorni = array_values(array_unique($giorni));
        sort($giorni);

        $entro = null;
        $quanti = self::MAX_DATE + 1;

        if ($testo('fine_ripetizione') === 'data') {
            $entro = $testo('entro');
            $data = \DateTimeImmutable::createFromFormat('!Y-m-d', $entro);

            if ($data === false || $data->format('Y-m-d') !== $entro) {
                return 'Scegli la data entro cui finire la ripetizione.';
            }

            if ($entro < $inizio->format('Y-m-d')) {
                return 'La ripetizione finisce prima dell’inizio: controlla la data.';
            }
        } else {
            $quanti = ctype_digit($testo('quanti')) ? (int) $testo('quanti') : 0;

            if ($quanti < 2 || $quanti > self::MAX_DATE) {
                return 'Gli incontri della ripetizione possono essere da 2 a ' . self::MAX_DATE . '.';
            }
        }

        $mensile = $testo('mensile');
        $voci = self::vociMensili($inizio);

        if (!isset($voci[$mensile])) {
            $mensile = 'giorno';
        }

        return new self($inizio, $tipo, $ogni, $giorni, $mensile, $entro, $quanti);
    }

    /**
     * Le scelte della mensile per quel primo giorno: «Il giorno 14 del mese»,
     * «Il secondo giovedì del mese», «L’ultimo giovedì del mese» quando lo e'.
     *
     * @return array<string, string>
     */
    public static function vociMensili(\DateTimeImmutable $inizio): array
    {
        $giorno = (int) $inizio->format('j');
        $nome = self::nomeGiorno((int) $inizio->format('N'));
        $femminile = (int) $inizio->format('N') === 7;
        $voci = ['giorno' => 'Il giorno ' . $giorno . ' del mese'];
        $settimana = intdiv($giorno - 1, 7) + 1;

        if (isset(self::ORDINALI[$settimana])) {
            $ordinale = self::ORDINALI[$settimana];
            $voci['settimana'] = $femminile
                ? 'La ' . substr($ordinale, 0, -1) . 'a ' . $nome . ' del mese'
                : 'Il ' . $ordinale . ' ' . $nome . ' del mese';
        }

        if ($giorno + 7 > (int) $inizio->format('t')) {
            $voci['ultimo'] = ($femminile ? 'L’ultima ' : 'L’ultimo ') . $nome . ' del mese';
        }

        return $voci;
    }

    /** «giovedì» da 1 (lunedi') a 7 (domenica). */
    public static function nomeGiorno(int $giorno): string
    {
        return Agenda::nomiGiorni()[$giorno - 1];
    }

    /**
     * Le date («2027-01-14»), in ordine, o la frase dell'errore.
     *
     * @return list<string>|string
     */
    public function date(): array|string
    {
        $limite = (new \DateTimeImmutable('+' . DataApertura::MAX_ANNI_AVANTI . ' years'))->format('Y-m-d');
        $date = [];

        foreach ($this->genera($limite) as $data) {
            if ($this->entro !== null && $data > $this->entro) {
                break;
            }

            if ($data > $limite) {
                return 'La ripetizione va oltre due anni da oggi: falla finire prima.';
            }

            $date[] = $data;

            if ($this->entro === null && count($date) === $this->quanti) {
                break;
            }

            if (count($date) > self::MAX_DATE) {
                return 'Le date sono più di ' . self::MAX_DATE . ', il massimo per una ripetizione: falla finire prima.';
            }
        }

        if (count($date) < 2) {
            return 'Con questa ripetizione c’è un solo incontro: falla finire più tardi.';
        }

        return $date;
    }

    /**
     * Le date della regola, senza fine; si ferma alla prima oltre il limite.
     *
     * @return \Generator<int, string>
     */
    private function genera(string $limite): \Generator
    {
        $primo = $this->inizio->setTime(0, 0);
        $da = $primo->format('Y-m-d');
        $lunedi = $primo->modify('-' . ((int) $primo->format('N') - 1) . ' days');
        $mese = $primo->modify('first day of this month');

        for ($giro = 0; ; $giro++) {
            $passo = $giro * $this->ogni;

            if ($this->tipo === 'giornaliera') {
                $date = [$primo->modify('+' . $passo . ' days')->format('Y-m-d')];
            } elseif ($this->tipo === 'settimanale') {
                $date = array_map(
                    static fn (int $g): string => $lunedi->modify('+' . ($passo * 7 + $g - 1) . ' days')->format('Y-m-d'),
                    $this->giorni
                );
            } else {
                $delMese = $mese->modify('+' . $passo . ' months');
                $data = $this->nelMese($delMese);
                // Un mese senza quel giorno si salta, ma il giro finisce lo stesso.
                $date = $data !== null ? [$data] : [];

                if ($data === null && $delMese->format('Y-m-d') > $limite) {
                    return;
                }
            }

            foreach ($date as $data) {
                if ($data >= $da) {
                    yield $data;

                    if ($data > $limite) {
                        return;
                    }
                }
            }
        }
    }

    /** La data della mensile in un mese (il suo primo giorno), o null se non c'e'. */
    private function nelMese(\DateTimeImmutable $mese): ?string
    {
        $giorno = (int) $this->inizio->format('j');

        if ($this->mensile === 'giorno') {
            return $giorno <= (int) $mese->format('t') ? $mese->modify('+' . ($giorno - 1) . ' days')->format('Y-m-d') : null;
        }

        $primoUguale = ((int) $this->inizio->format('N') - (int) $mese->format('N') + 7) % 7;
        $settimana = intdiv($giorno - 1, 7);

        if ($this->mensile === 'ultimo') {
            $settimana = intdiv((int) $mese->format('t') - 1 - $primoUguale, 7);
        }

        return $mese->modify('+' . ($primoUguale + 7 * $settimana) . ' days')->format('Y-m-d');
    }

    /**
     * La ripetizione in una frase, come in Zoom: «Ogni settimana il giovedì,
     * fino al 04/03/2027».
     *
     * @param list<string> $date quelle di `date()`
     */
    public function riassunto(array $date): string
    {
        $unita = [
            'giornaliera' => ['Ogni giorno', 'giorni'],
            'settimanale' => ['Ogni settimana', 'settimane'],
            'mensile' => ['Ogni mese', 'mesi'],
        ][$this->tipo];
        $frase = $this->ogni === 1 ? $unita[0] : 'Ogni ' . $this->ogni . ' ' . $unita[1];

        if ($this->tipo === 'settimanale') {
            $nomi = array_map(static fn (int $g): string => ($g === 7 ? 'la ' : 'il ') . self::nomeGiorno($g), $this->giorni);
            $ultimo = array_pop($nomi);
            $frase .= ' ' . ($nomi === [] ? $ultimo : implode(', ', $nomi) . ' e ' . $ultimo);
        } elseif ($this->tipo === 'mensile') {
            $voce = str_replace(' del mese', '', self::vociMensili($this->inizio)[$this->mensile]);
            $frase .= ' ' . mb_strtolower(mb_substr($voce, 0, 1)) . mb_substr($voce, 1);
        }

        $ultima = Quando::data((string) end($date));

        // «fino all'8», «fino all'11».
        return $frase . ', fino ' . (preg_match('/^(08|11)/', $ultima) === 1 ? 'all’' : 'al ') . $ultima;
    }
}
