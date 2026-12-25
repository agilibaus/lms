<?php

declare(strict_types=1);

namespace App\Core;

/**
 * La gerarchia dei moduli nella pagina del corso, per lo studente (11/10,
 * scelta da Alessandro su un mockup): il modulo che sta seguendo conta piu'
 * degli altri, e quando lo finisce conta il successivo.
 *
 * UNA REGOLA SOLA, che si adatta da se' al numero dei moduli:
 *
 *   - **in corso**: il primo modulo in cui resta una lezione da completare o
 *     un questionario da superare (`Obiettivo::moduloInCorso()`, anche se
 *     chiuso). Aperto, in evidenza, con «In corso» e «Riprendi da…»;
 *   - **prossimo**: il primo modulo non completato dopo quello in corso.
 *     Aperto, con «Prossimo», anche se chiuso per data: si vede quando si
 *     apre;
 *   - **completato**: tutte le lezioni completate e il questionario, se c'e',
 *     superato. Una riga, «✓ … completato · 3 lezioni», che si apre;
 *   - **da fare**: tutti gli altri. Una riga, con il numero delle lezioni o
 *     la data di apertura, che si apre.
 *
 * Con due o tre moduli la pagina resta quasi com'era; con dieci si vedono il
 * presente e il passo dopo. «Mostra tutti i moduli» apre tutto per quella
 * visita (`?moduli=tutti`), e alla visita dopo si riparte dalla regola. Lo
 * staff vede sempre tutto aperto, senza etichette. A corso finito non c'e'
 * un modulo in corso: sono tutti righe «completato».
 *
 * Qui stanno le regole, senza database.
 */
final class Percorso
{
    public const IN_CORSO = 'in_corso';
    public const PROSSIMO = 'prossimo';
    public const COMPLETATO = 'completato';
    public const DA_FARE = 'da_fare';

    /** Il parametro dell'indirizzo che apre tutti i moduli per una visita. */
    public const TUTTI = 'tutti';

    /**
     * Lo stato di ogni modulo, per id.
     *
     * @param list<array<string, mixed>> $modules
     * @param array<int, array<int, array<string, mixed>>> $lessonsByModule
     * @param list<int> $completedLessonIds
     * @param array<int, array<string, mixed>|null> $quizByModule
     * @param array<int, bool> $quizPassedByModule
     * @return array<int, string>
     */
    public static function stati(
        array $modules,
        array $lessonsByModule,
        array $completedLessonIds,
        array $quizByModule,
        array $quizPassedByModule
    ): array {
        $inCorso = Obiettivo::moduloInCorso($modules, $lessonsByModule, $completedLessonIds, $quizByModule, $quizPassedByModule);
        $stati = [];
        $dopoInCorso = false;
        $prossimoAssegnato = false;

        foreach ($modules as $module) {
            $id = (int) $module['id'];

            if ($id === $inCorso) {
                $stati[$id] = self::IN_CORSO;
                $dopoInCorso = true;

                continue;
            }

            if (self::completato($id, $lessonsByModule, $completedLessonIds, $quizByModule, $quizPassedByModule)) {
                $stati[$id] = self::COMPLETATO;

                continue;
            }

            if ($dopoInCorso && !$prossimoAssegnato) {
                $stati[$id] = self::PROSSIMO;
                $prossimoAssegnato = true;

                continue;
            }

            $stati[$id] = self::DA_FARE;
        }

        return $stati;
    }

    /**
     * Da dove riprendere nel modulo in corso: la prima lezione non
     * completata, con quante lezioni del modulo sono fatte. Il questionario
     * non entra nel conto (Alessandro, 11/10). Null se le lezioni sono tutte
     * fatte: allora resta solo il questionario.
     *
     * @param list<array<string, mixed>> $lessons
     * @param list<int> $completedLessonIds
     * @return array{lezione: array<string, mixed>, fatte: int, totale: int}|null
     */
    public static function riprendi(array $lessons, array $completedLessonIds): ?array
    {
        $fatte = 0;
        $prossima = null;

        foreach ($lessons as $lesson) {
            if (in_array((int) $lesson['id'], $completedLessonIds, true)) {
                $fatte++;
            } elseif ($prossima === null) {
                $prossima = $lesson;
            }
        }

        return $prossima === null ? null : ['lezione' => $prossima, 'fatte' => $fatte, 'totale' => count($lessons)];
    }

    /** Il questionario aspetta le lezioni del suo modulo. */
    public const CHIUSO_LEZIONI = 'lezioni';

    /** Il questionario della verifica finale aspetta gli altri moduli. */
    public const CHIUSO_MODULI = 'moduli';

    /**
     * Se il questionario del modulo e' ancora chiuso per lo studente, e
     * perche'. Null se e' aperto.
     *
     *   - un modulo qualunque (27/10, Alessandro): il questionario e' il
     *     test d'uscita, e si apre con le lezioni del modulo tutte
     *     completate. Senza lezioni e' aperto da subito;
     *   - la verifica finale (28/10, `is_final`, la dichiara l'admin): si
     *     apre quando lo studente ha completato tutti gli altri moduli del
     *     corso (lezioni fatte e questionario superato, `completato()`).
     *     Fino al 27/10 la verifica si riconosceva dalla forma (nessuna
     *     lezione, il questionario): da qui solo dalla casella.
     *
     * Gli altri moduli senza lezioni e senza questionario non contano: non
     * c'e' niente da completare, e terrebbero chiusa la verifica per
     * sempre. La chiusura per data o per questionario obbligatorio e'
     * un'altra regola (`CourseAccess::locks`), e vale in piu'.
     *
     * @param list<array<string, mixed>> $modules nell'ordine del corso, con `is_final`
     * @param array<int, array<int, array<string, mixed>>> $lessonsByModule
     * @param list<int> $completedLessonIds
     * @param array<int, array<string, mixed>|null> $quizByModule
     * @param array<int, bool> $quizPassedByModule
     */
    public static function questionarioChiuso(
        int $moduleId,
        array $modules,
        array $lessonsByModule,
        array $completedLessonIds,
        array $quizByModule,
        array $quizPassedByModule
    ): ?string {
        $lessons = $lessonsByModule[$moduleId] ?? [];

        if ($lessons !== [] && self::riprendi($lessons, $completedLessonIds) !== null) {
            return self::CHIUSO_LEZIONI;
        }

        $verifica = false;

        foreach ($modules as $module) {
            if ((int) $module['id'] === $moduleId) {
                $verifica = !empty($module['is_final']);
            }
        }

        if (!$verifica) {
            return null;
        }

        foreach ($modules as $module) {
            $id = (int) $module['id'];

            if ($id === $moduleId) {
                continue;
            }

            if (($lessonsByModule[$id] ?? []) === [] && ($quizByModule[$id] ?? null) === null) {
                continue;
            }

            if (!self::completato($id, $lessonsByModule, $completedLessonIds, $quizByModule, $quizPassedByModule)) {
                return self::CHIUSO_MODULI;
            }
        }

        return null;
    }

    /**
     * Il passo dopo una lezione completata (15/12, Alessandro): il pulsante
     * in fondo alla lezione, solo per lo studente e solo a lezione
     * completata. Mai un passaggio automatico, e mai una porta chiusa:
     *
     *   - un'altra lezione dopo, nello stesso modulo: «Vai alla lezione
     *     successiva», anche se gia' completata (la successiva e' quella che
     *     viene dopo nell'ordine del corso);
     *   - l'ultima lezione di un modulo con il questionario non ancora
     *     superato: «Vai al questionario»; se il questionario e' ancora
     *     chiuso (manca una lezione del modulo), la frase e «Torna al corso»;
     *   - altrimenti il primo modulo dopo con qualcosa dentro (quelli vuoti,
     *     un corso costruito strada facendo, si saltano):
     *       · chiuso per data: «Il prossimo modulo si apre il …» (o «La
     *         verifica finale si apre il …») e «Torna al corso»;
     *       · la verifica finale: «Vai alla verifica finale», o, se aspetta
     *         ancora altri moduli, la frase e «Torna al corso»; se e' gia'
     *         superata, «Torna al corso»;
     *       · un altro modulo: «Vai al modulo successivo», alla sua prima
     *         lezione (o al questionario, se ha solo quello);
     *   - nient'altro dopo: «Torna al corso».
     *
     * Una chiusura per questionario del modulo dopo non puo' capitare qui:
     * se il questionario di questo modulo non e' superato il passo e' lui,
     * e uno di un modulo prima chiuderebbe gia' questo. Per sicurezza: «Torna
     * al corso».
     *
     * @param list<array<string, mixed>> $modules nell'ordine del corso, con `is_final`
     * @param array<int, array<int, array<string, mixed>>> $lessonsByModule
     * @param list<int> $completedLessonIds
     * @param array<int, array<string, mixed>|null> $quizByModule
     * @param array<int, bool> $quizPassedByModule
     * @param array<int, array{motivo: string, available_from: ?string}> $locks `CourseAccess::locks`
     * @return array{comando: string, indirizzo: string, frase: ?string}
     */
    public static function passoDopo(
        int $lessonId,
        int $courseId,
        array $modules,
        array $lessonsByModule,
        array $completedLessonIds,
        array $quizByModule,
        array $quizPassedByModule,
        array $locks
    ): array {
        $alCorso = static fn (?string $frase = null): array => [
            'comando' => 'Torna al corso',
            'indirizzo' => '/courses/' . $courseId,
            'frase' => $frase,
        ];
        $verso = static fn (string $comando, string $indirizzo): array => [
            'comando' => $comando,
            'indirizzo' => $indirizzo,
            'frase' => null,
        ];

        // Il modulo della lezione, e dove sta nel corso.
        $qui = null;

        foreach ($modules as $i => $module) {
            foreach ($lessonsByModule[(int) $module['id']] ?? [] as $j => $lesson) {
                if ((int) $lesson['id'] === $lessonId) {
                    $qui = [$i, $j];
                }
            }
        }

        if ($qui === null) {
            return $alCorso();
        }

        [$i, $j] = $qui;
        $moduleId = (int) $modules[$i]['id'];
        $lessons = array_values($lessonsByModule[$moduleId]);

        if (isset($lessons[$j + 1])) {
            return $verso('Vai alla lezione successiva', '/lessons/' . (int) $lessons[$j + 1]['id']);
        }

        $quiz = $quizByModule[$moduleId] ?? null;

        if ($quiz !== null && empty($quizPassedByModule[$moduleId])) {
            $chiuso = self::questionarioChiuso($moduleId, $modules, $lessonsByModule, $completedLessonIds, $quizByModule, $quizPassedByModule);

            return $chiuso === null
                ? $verso('Vai al questionario', '/quizzes/' . (int) $quiz['id'])
                : $alCorso('Il questionario si apre quando hai completato tutte le lezioni del modulo.');
        }

        foreach (array_slice($modules, $i + 1) as $module) {
            $id = (int) $module['id'];
            $dopoLezioni = array_values($lessonsByModule[$id] ?? []);
            $dopoQuiz = $quizByModule[$id] ?? null;
            $finale = !empty($module['is_final']);

            if ($dopoLezioni === [] && $dopoQuiz === null) {
                continue;
            }

            if (isset($locks[$id])) {
                $da = $locks[$id]['available_from'];

                if ($locks[$id]['motivo'] !== CourseAccess::MOTIVO_DATA || $da === null) {
                    return $alCorso();
                }

                return $alCorso(($finale ? 'La verifica finale si apre il ' : 'Il prossimo modulo si apre il ')
                    . self::quando((string) $da) . '.');
            }

            if ($finale) {
                if ($dopoQuiz === null || !empty($quizPassedByModule[$id])) {
                    return $alCorso();
                }

                return self::questionarioChiuso($id, $modules, $lessonsByModule, $completedLessonIds, $quizByModule, $quizPassedByModule) === null
                    ? $verso('Vai alla verifica finale', '/quizzes/' . (int) $dopoQuiz['id'])
                    : $alCorso('La verifica finale si apre quando hai completato i moduli precedenti.');
            }

            return $verso('Vai al modulo successivo', $dopoLezioni !== []
                ? '/lessons/' . (int) $dopoLezioni[0]['id']
                : '/quizzes/' . (int) $dopoQuiz['id']);
        }

        return $alCorso();
    }

    /** «20/12/2026», o «20/12/2026 alle 18:00» se l'ora non e' la mezzanotte. */
    private static function quando(string $data): string
    {
        $t = (int) strtotime($data);

        return date('d/m/Y', $t) . (date('H:i', $t) !== '00:00' ? ' alle ' . date('H:i', $t) : '');
    }

    /**
     * Che cosa contiene un modulo, nella sua riga: «3 lezioni», o
     * «questionario» per la verifica finale (nessuna lezione, il
     * questionario).
     */
    public static function contenuto(int $nLezioni, bool $conQuestionario): string
    {
        return $nLezioni === 0 && $conQuestionario ? 'questionario' : self::lezioni($nLezioni);
    }

    /** «3 lezioni», «1 lezione», «nessuna lezione». */
    public static function lezioni(int $n): string
    {
        return match ($n) {
            0 => 'nessuna lezione',
            1 => '1 lezione',
            default => $n . ' lezioni',
        };
    }

    /**
     * @param array<int, array<int, array<string, mixed>>> $lessonsByModule
     * @param list<int> $completedLessonIds
     * @param array<int, array<string, mixed>|null> $quizByModule
     * @param array<int, bool> $quizPassedByModule
     */
    private static function completato(
        int $id,
        array $lessonsByModule,
        array $completedLessonIds,
        array $quizByModule,
        array $quizPassedByModule
    ): bool {
        $lessons = $lessonsByModule[$id] ?? [];
        $quiz = $quizByModule[$id] ?? null;

        // Un modulo vuoto non e' completato: non c'e' niente da aver fatto.
        if ($lessons === [] && $quiz === null) {
            return false;
        }

        foreach ($lessons as $lesson) {
            if (!in_array((int) $lesson['id'], $completedLessonIds, true)) {
                return false;
            }
        }

        return $quiz === null || !empty($quizPassedByModule[$id]);
    }
}
