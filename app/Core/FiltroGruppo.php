<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Il menu «Gruppo» nei report di un corso (26/12, Alessandro).
 *
 * Lo stesso corso si ripete con gruppi diversi, e i report sommavano tutte
 * le edizioni. Si sceglie fra tutti gli iscritti, **un codice identificativo**
 * — tutti i gruppi che lo hanno, cioe' un'edizione intera anche se divisa in
 * piu' gruppi —, un gruppo solo, e chi non e' in nessun gruppo del corso.
 *
 * L'INDIRIZZO. `?gruppo=12` un gruppo (come la Griglia ha sempre fatto),
 * `?gruppo=codice-12` i gruppi con lo stesso codice del 12, `?gruppo=nessuno`
 * chi non ha un gruppo. Non il testo del codice: `Ritorno` tiene solo i
 * valori corti, e tornando da uno studente la scelta si perdeva.
 *
 * I gruppi arrivano da chi chiama, gia' ristretti a quelli che chi guarda
 * segue: una scelta fuori da quelli vale come nessuna scelta. Qui niente
 * database; gli studenti della scelta li da' `GroupModel::studentiDelFiltro`.
 */
final class FiltroGruppo
{
    public const PARAMETRO = 'gruppo';
    private const NESSUNO = 'nessuno';
    private const CODICE = 'codice-';

    /** @var array<int, array{nome: string, codice: string}> per id, nell'ordine del menu */
    private array $gruppi = [];

    private ?string $scelta = null;

    /**
     * @param array<int, array<string, mixed>> $gruppi righe con `id`, `code`, `nome_staff`
     * @param bool $senzaGruppo se fra gli iscritti c'e' chi non ha un gruppo, e chi guarda lo vede
     * @param array<string, mixed> $parametri di solito `$_GET`
     */
    public function __construct(array $gruppi, private bool $senzaGruppo, array $parametri)
    {
        foreach ($gruppi as $g) {
            $this->gruppi[(int) $g['id']] = ['nome' => (string) $g['nome_staff'], 'codice' => trim((string) ($g['code'] ?? ''))];
        }

        $chiesta = $parametri[self::PARAMETRO] ?? null;

        if (!$this->disponibile() || !is_string($chiesta)) {
            return;
        }

        if ($chiesta === self::NESSUNO) {
            $this->scelta = $senzaGruppo ? self::NESSUNO : null;
        } elseif (preg_match('/^(codice-)?(\d{1,10})$/', $chiesta, $m) === 1 && isset($this->gruppi[(int) $m[2]])) {
            $fratelli = $this->conLoStessoCodice((int) $m[2]);
            $this->scelta = $m[1] === '' || count($fratelli) < 2 ? (string) (int) $m[2] : self::CODICE . min($fratelli);
        }
    }

    /** Il menu serve solo se c'e' qualcosa da scegliere. */
    public function disponibile(): bool
    {
        return count($this->gruppi) + ($this->senzaGruppo ? 1 : 0) > 1;
    }

    /** Il valore di `?gruppo=`, o null con tutti gli iscritti. */
    public function scelta(): ?string
    {
        return $this->scelta;
    }

    public function senzaGruppo(): bool
    {
        return $this->scelta === self::NESSUNO;
    }

    /** @return list<int> i gruppi scelti; vuoto con «Tutti gli iscritti» e con «Senza gruppo» */
    public function gruppiScelti(): array
    {
        if ($this->scelta === null || $this->senzaGruppo()) {
            return [];
        }

        return str_starts_with($this->scelta, self::CODICE)
            ? $this->conLoStessoCodice((int) substr($this->scelta, strlen(self::CODICE)))
            : [(int) $this->scelta];
    }

    /** Il nome della scelta, per il nome del file scaricato; null con tutti. */
    public function etichetta(): ?string
    {
        if ($this->scelta === null) {
            return null;
        }

        if ($this->senzaGruppo()) {
            return 'Senza gruppo';
        }

        $id = $this->gruppiScelti()[0];

        return str_starts_with($this->scelta, self::CODICE) ? $this->gruppi[$id]['codice'] : $this->gruppi[$id]['nome'];
    }

    /** L'indirizzo con la scelta, per passare da un report all'altro dello stesso corso. */
    public function indirizzo(string $url): string
    {
        return $this->scelta === null ? $url
            : $url . (str_contains($url, '?') ? '&' : '?') . http_build_query([self::PARAMETRO => $this->scelta]);
    }

    /**
     * Le voci sotto «Per codice»: i codici che hanno almeno due gruppi (con
     * uno solo sarebbe la stessa voce che c'e' sotto «Per gruppo»).
     *
     * @return array<string, string> valore => testo
     */
    public function codici(): array
    {
        $voci = [];

        foreach (array_keys($this->gruppi) as $id) {
            $fratelli = $this->conLoStessoCodice($id);

            if (count($fratelli) > 1) {
                $voci[self::CODICE . min($fratelli)] ??= $this->gruppi[$id]['codice'] . ' (' . count($fratelli) . ' gruppi)';
            }
        }

        uasort($voci, static fn (string $a, string $b): int => strnatcasecmp($a, $b));

        return $voci;
    }

    /** @return array<int, string> id => nome per lo staff */
    public function gruppi(): array
    {
        return array_map(static fn (array $g): string => $g['nome'], $this->gruppi);
    }

    public function offreSenzaGruppo(): bool
    {
        return $this->senzaGruppo;
    }

    public function valoreSenzaGruppo(): string
    {
        return self::NESSUNO;
    }

    /**
     * I gruppi con lo stesso codice, maiuscole a parte. Senza codice il
     * gruppo e' solo: due gruppi senza codice non sono un'edizione.
     *
     * @return list<int>
     */
    private function conLoStessoCodice(int $id): array
    {
        $codice = mb_strtolower($this->gruppi[$id]['codice']);

        if ($codice === '') {
            return [$id];
        }

        return array_keys(array_filter($this->gruppi, static fn (array $g): bool => mb_strtolower($g['codice']) === $codice));
    }
}
