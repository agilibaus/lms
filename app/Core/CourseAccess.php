<?php

declare(strict_types=1);

namespace App\Core;

use App\Auth\Auth;
use App\Models\LessonModel;
use App\Models\LessonProgressModel;
use App\Models\ModuleModel;
use App\Models\QuizAttemptModel;
use App\Models\QuizModel;

/**
 * Che cosa, di un corso, uno studente puo' aprire oggi.
 *
 * Due regole indipendenti chiudono un modulo, e una basta:
 *
 *   per data   il modulo ha `available_from` nel futuro. E' il rilascio
 *              progressivo (§8.7): la data del corso, o quella del gruppo
 *              dello studente se ne ha una (26/10, `ModuleModel::dataPer`).
 *              Campo vuoto = sempre aperto.
 *   per quiz   un modulo precedente ha `quiz_required` e il suo quiz non e'
 *              ancora stato superato. Questa regola **incatena**: blocca
 *              tutti i moduli che vengono dopo, non solo il primo.
 *
 * Le due si combinano da sole nel verso giusto. Se il modulo 2 e' chiuso per
 * data e ha il quiz obbligatorio, il suo quiz non e' raggiungibile, quindi il
 * modulo 3 resta chiuso per quiz: lo studente non scavalca aspettando.
 *
 * **Lo staff non e' mai bloccato.** Admin, tutor e assistente devono poter
 * aprire un modulo chiuso per prepararlo: la data riguarda chi segue il
 * corso, non chi lo fa.
 */
class CourseAccess
{
    public const MOTIVO_DATA = 'data';
    public const MOTIVO_QUIZ = 'quiz';

    /**
     * I moduli chiusi del corso, con il motivo.
     *
     * @return array<int, array{motivo: string, available_from: ?string}>
     *         chiave: id del modulo
     */
    public static function locks(int $userId, int $courseId): array
    {
        if (Auth::hasRole('admin', 'supervisore', 'tutor', 'assistente')) {
            return [];
        }

        return self::locksDi($userId, $courseId);
    }

    /**
     * Gli stessi moduli chiusi, per uno studente guardato da un altro
     * (01/01/2027, `DateDelGruppo`): `locks()` risponde per chi e' entrato, e
     * allo staff dice sempre che e' tutto aperto.
     *
     * @return array<int, array{motivo: string, available_from: ?string}>
     */
    public static function locksDi(int $userId, int $courseId): array
    {
        $locks = [];
        $catena = false;

        // Con la data dello studente: quella del suo gruppo, se ne ha una
        // (26/10, `ModuleModel::dataPer`).
        foreach (ModuleModel::forCourse($courseId, $userId) as $module) {
            $moduleId = (int) $module['id'];

            // La data per prima: e' il motivo piu' preciso da mostrare, e
            // quello a cui si puo' associare un «torna il giorno tale».
            if (!(bool) $module['is_available']) {
                $locks[$moduleId] = [
                    'motivo' => self::MOTIVO_DATA,
                    'available_from' => $module['available_from'],
                ];
            } elseif ($catena) {
                $locks[$moduleId] = ['motivo' => self::MOTIVO_QUIZ, 'available_from' => null];
            }

            if ($catena) {
                continue;
            }

            // Un modulo chiuso per data chiude anche quelli dopo, se ha il
            // quiz obbligatorio: il suo quiz non si puo' fare, quindi la
            // condizione per proseguire non si puo' soddisfare.
            if (!(bool) ($module['quiz_required'] ?? false)) {
                continue;
            }

            $quiz = QuizModel::forModule($moduleId);

            // Un modulo marcato come obbligatorio ma senza quiz (o con quiz vuoto)
            // non blocca nulla: sarebbe un vicolo cieco per lo studente. Un
            // questionario H5P non ha righe in `quiz_questions`: e' vuoto solo
            // senza il suo contenuto (29/10, revisione del codice: prima un
            // H5P obbligatorio non bloccava mai i moduli dopo).
            if ($quiz === null || self::vuoto($quiz)) {
                continue;
            }

            if (!(bool) $module['is_available'] || !QuizAttemptModel::hasPassed($userId, (int) $quiz['id'])) {
                $catena = true;
            }
        }

        return $locks;
    }

    /**
     * Un questionario che non si puo' svolgere: a domande senza domande, H5P
     * senza contenuto.
     *
     * @param array<string, mixed> $quiz
     */
    public static function vuoto(array $quiz): bool
    {
        if (($quiz['kind'] ?? '') === 'h5p') {
            return empty($quiz['h5p_dir']);
        }

        return QuizModel::countQuestions((int) $quiz['id']) === 0;
    }

    /**
     * @return int[] id dei moduli non ancora accessibili all'utente
     */
    public static function lockedModuleIds(int $userId, int $courseId): array
    {
        return array_keys(self::locks($userId, $courseId));
    }

    public static function isModuleLocked(int $userId, int $moduleId): bool
    {
        $module = ModuleModel::find($moduleId);

        if ($module === null) {
            return false;
        }

        return isset(self::locks($userId, (int) $module['course_id'])[$moduleId]);
    }

    /**
     * Il passo dopo questa lezione, per lo studente che l'ha completata
     * (15/12): la regola e' `Percorso::passoDopo`, qui con i dati del
     * database e le chiusure dello studente (`locks`).
     *
     * @return array{comando: string, indirizzo: string, frase: ?string}
     */
    public static function passoDopo(int $userId, int $lessonId, int $courseId): array
    {
        $modules = ModuleModel::forCourse($courseId, $userId);
        $lessonsByModule = [];
        $quizByModule = [];
        $quizPassedByModule = [];

        foreach ($modules as $m) {
            $id = (int) $m['id'];
            $lessonsByModule[$id] = LessonModel::forModule($id);
            $quizByModule[$id] = QuizModel::forModule($id);
            $quizPassedByModule[$id] = $quizByModule[$id] !== null
                && QuizAttemptModel::hasPassed($userId, (int) $quizByModule[$id]['id']);
        }

        return Percorso::passoDopo(
            $lessonId,
            $courseId,
            $modules,
            $lessonsByModule,
            array_map('intval', LessonProgressModel::completedLessonIdsForCourse($userId, $courseId)),
            $quizByModule,
            $quizPassedByModule,
            self::locks($userId, $courseId)
        );
    }

    /**
     * Se il questionario di questo modulo e' ancora chiuso per lo studente
     * (27/10): la regola e' `Percorso::questionarioChiuso`, qui con i dati
     * del database. Null se e' aperto; per lo staff sempre aperto. Vale in
     * piu' delle chiusure del modulo (`locks`), che si controllano prima.
     *
     * @param array<string, mixed> $module
     */
    public static function questionarioChiuso(int $userId, array $module): ?string
    {
        if (Auth::hasRole('admin', 'supervisore', 'tutor', 'assistente')) {
            return null;
        }

        $courseId = (int) $module['course_id'];
        $modules = ModuleModel::forCourse($courseId);
        $lessonsByModule = [];
        $quizByModule = [];
        $quizPassedByModule = [];

        foreach ($modules as $m) {
            $id = (int) $m['id'];
            $lessonsByModule[$id] = LessonModel::forModule($id);
            $quizByModule[$id] = QuizModel::forModule($id);
            $quizPassedByModule[$id] = $quizByModule[$id] !== null
                && QuizAttemptModel::hasPassed($userId, (int) $quizByModule[$id]['id']);
        }

        return Percorso::questionarioChiuso(
            (int) $module['id'],
            $modules,
            $lessonsByModule,
            array_map('intval', LessonProgressModel::completedLessonIdsForCourse($userId, $courseId)),
            $quizByModule,
            $quizPassedByModule
        );
    }
}
