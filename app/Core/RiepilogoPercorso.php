<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\LiveSessionModel;
use App\Models\QuizAttemptModel;
use App\Models\ReportModel;
use App\Models\RiepilogoPercorsoModel;

/**
 * «Scarica il tuo percorso» (18/12, Alessandro): il riepilogo da leggere dei
 * corsi dello studente, un PDF per corso. Accanto a «Scarica i tuoi dati»,
 * che resta la risposta al GDPR in XLSX; questo e' un rendiconto, non un
 * attestato, e lo dice in cima.
 *
 * Un corso: arriva il PDF, con il nome del corso. Piu' corsi: uno zip,
 * «Il tuo percorso.zip», con un PDF per corso (dal telefono uno zip con un
 * file solo non avrebbe senso). Creati al momento, non conservati sul
 * server.
 *
 * Il PDF non somiglia all'attestato: verticale, senza cornice, firma,
 * codice in evidenza o dati fiscali. In cima il logo e il nome di Aspetto.
 */
final class RiepilogoPercorso
{
    public const NOME_ZIP = 'Il tuo percorso.zip';

    /** I caratteri che Windows non accetta nel nome di un file. */
    private const VIETATI = '/[\\\\\/:*?"<>|\x00-\x1F\x7F]+/u';

    /**
     * Se lo studente puo' scaricarlo: serve Dompdf, almeno un corso, e con
     * piu' corsi l'estensione zip.
     */
    public static function disponibile(int $userId): bool
    {
        if (!CertificateService::dompdfAvailable()) {
            return false;
        }

        $corsi = RiepilogoPercorsoModel::quantiCorsi($userId);

        return $corsi === 1 || ($corsi > 1 && extension_loaded('zip'));
    }

    /**
     * Manda il file: il PDF del corso o lo zip. Chi chiama ha gia'
     * controllato `disponibile()`.
     */
    public static function invia(int $userId): void
    {
        $scheda = RiepilogoPercorsoModel::scheda($userId);
        $corsi = ReportModel::studentDetail($userId);

        if ($scheda === null || $corsi === []) {
            Errore::pagina(404, 'Pagina non trovata.');
            exit;
        }

        $file = [];
        $usati = [];

        foreach ($corsi as $corso) {
            $file[self::nomeFile((string) $corso['course_title'], $usati)] = self::pdf($userId, $scheda, $corso);
        }

        if (count($file) === 1) {
            self::manda((string) array_key_first($file), 'application/pdf', (string) reset($file));
            return;
        }

        $percorso = (string) tempnam(sys_get_temp_dir(), 'percorso');
        $zip = new \ZipArchive();

        if ($zip->open($percorso, \ZipArchive::OVERWRITE) !== true) {
            Errore::pagina(500, 'Non è stato possibile preparare il file.');
            exit;
        }

        foreach ($file as $nome => $contenuto) {
            $zip->addFromString($nome, $contenuto);
            $zip->setMtimeName($nome, time());
        }

        $zip->close();
        $contenuto = (string) file_get_contents($percorso);
        @unlink($percorso);

        self::manda(self::NOME_ZIP, 'application/zip', $contenuto);
    }

    /**
     * Il nome del file: il titolo del corso senza i caratteri che Windows
     * non accetta, e un numero se due corsi hanno lo stesso titolo.
     *
     * @param array<string, true> $usati i nomi gia' dati, in minuscolo
     */
    public static function nomeFile(string $titolo, array &$usati): string
    {
        $base = trim((string) preg_replace(self::VIETATI, ' ', $titolo));
        $base = rtrim((string) preg_replace('/\s+/u', ' ', $base), ' .');

        if ($base === '') {
            $base = 'Corso';
        }

        $base = mb_substr($base, 0, 120);
        $nome = $base . '.pdf';

        for ($n = 2; isset($usati[mb_strtolower($nome)]); $n++) {
            $nome = $base . ' (' . $n . ').pdf';
        }

        $usati[mb_strtolower($nome)] = true;

        return $nome;
    }

    /**
     * L'HTML del PDF di un corso, prima di Dompdf.
     *
     * @param array<string, mixed> $scheda
     * @param array<string, mixed> $corso una riga di `ReportModel::studentDetail`
     */
    public static function html(int $userId, array $scheda, array $corso): string
    {
        $courseId = (int) $corso['course_id'];
        $incontri = LiveSessionModel::delCorso(LiveSessionModel::forUserWithAttendance($userId), $courseId);
        usort($incontri, static fn (array $a, array $b): int => [$a['starts_at'], $a['id']] <=> [$b['starts_at'], $b['id']]);

        $dati = [
            'organizzazione' => Marchio::nome(),
            'logo' => Marchio::logoDataUri(),
            'scheda' => $scheda,
            'corso' => $corso,
            'gruppi' => RiepilogoPercorsoModel::gruppi($userId, $courseId),
            'moduli' => RiepilogoPercorsoModel::moduli($userId, $courseId),
            'incontri' => $incontri,
            'questionari' => QuizAttemptModel::summaryForUserAndCourse($userId, $courseId),
        ];

        ob_start();
        View::render('percorso/pdf', $dati, false);

        return (string) ob_get_clean();
    }

    /**
     * Una percentuale senza decimali, per difetto: il 100% solo quando c'e'
     * davvero tutto (18/12).
     */
    public static function percento(float|int|string|null $valore): string
    {
        return (int) floor((float) $valore) . '%';
    }

    /**
     * @param array<string, mixed> $scheda
     * @param array<string, mixed> $corso
     */
    private static function pdf(int $userId, array $scheda, array $corso): string
    {
        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false]);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->loadHtml(self::html($userId, $scheda, $corso), 'UTF-8');
        $dompdf->render();

        // Il piede di ogni pagina: il corso, quando e' stato creato, il
        // numero di pagina. Scritto sulla pagina gia' composta, perche' il
        // totale delle pagine Dompdf lo sa solo alla fine.
        $foglio = $dompdf->getCanvas();
        $misure = $dompdf->getFontMetrics();
        $carattere = $misure->getFont('DejaVu Sans');
        $grigio = [0.373, 0.42, 0.392];
        $y = $foglio->get_height() - 36;
        $pagine = 'Pagina {PAGE_NUM} di {PAGE_COUNT}';
        $foglio->page_text(48, $y, 'Il tuo percorso · ' . $corso['course_title'] . ' · creato il ' . date('d/m/Y H:i') . ' da Pistacchio LMS', $carattere, 7, $grigio);
        $foglio->page_text($foglio->get_width() - 48 - $misure->getTextWidth('Pagina 00 di 00', $carattere, 7), $y, $pagine, $carattere, 7, $grigio);

        return (string) $dompdf->output();
    }

    private static function manda(string $nome, string $tipo, string $contenuto): void
    {
        // Il nome con le lettere accentate in filename*, e in filename la
        // stessa cosa senza accenti per i programmi che non lo leggono.
        $semplice = strtr($nome, ['à' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
            'À' => 'A', 'È' => 'E', 'É' => 'E', 'Ì' => 'I', 'Ò' => 'O', 'Ù' => 'U', '’' => "'"]);
        $semplice = (string) preg_replace('/[^\x20-\x7E]|["\\\\]/', '', $semplice);

        header('Content-Type: ' . $tipo);
        header('Content-Disposition: attachment; filename="' . $semplice . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
        header('Content-Length: ' . strlen($contenuto));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo $contenuto;
    }
}
