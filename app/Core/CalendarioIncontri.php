<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Gli incontri che un gruppo ha in calendario per un corso in cui contano
 * (27/12, testi di Alessandro). Pistacchio non sa quanti ne servono: dice al
 * tutor quando e' l'ultimo, perche' dopo quello partono gli attestati. Se la
 * data non gli torna, si accorge che ne manca uno. I dati vengono da
 * `IncontriCorsoModel::delGruppo`.
 */
final class CalendarioIncontri
{
    /** «3 incontri in calendario, l'ultimo il 15/02/2027. Dopo l'ultimo, …», nella pagina del gruppo. */
    public static function riga(int $quanti, string $ultimo, bool $ancheQuestionari, ?int $adesso = null, bool $attestato = true): string
    {
        $quando = ($quanti === 1 ? '1 incontro in calendario, il ' : $quanti . ' incontri in calendario, l’ultimo il ') . Quando::data($ultimo);
        $resto = $ancheQuestionari ? 'le lezioni e i questionari' : 'le lezioni';

        if (strtotime($ultimo) <= ($adesso ?? time())) {
            return $quando . ', già concluso: chi finisce ' . $resto . ($attestato ? ' riceve subito l’attestato.' : ' completa subito il corso.');
        }

        return $quando . '. Dopo ' . ($quanti === 1 ? 'l’incontro' : 'l’ultimo') . ', chi ha finito ' . $resto
            . ($attestato ? ' riceve l’attestato' : ' completa il corso') . ': se ne manca qualcuno, programmalo prima di quella data.';
    }

    /** Nell'esito, dopo aver creato, modificato o eliminato un incontro. */
    public static function esito(?string $ultimo): string
    {
        return $ultimo === null ? 'Nessun incontro in calendario.' : 'Ultimo incontro in calendario: ' . Quando::data($ultimo) . '.';
    }
}
