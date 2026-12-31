<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Mail\Mailer;
use App\Models\CertificateModel;
use App\Models\CourseModel;
use App\Models\EnrollmentModel;
use App\Models\UserModel;

/**
 * Idoneita' ed emissione dei certificati.
 *
 * Regola di idoneita': la stessa del corso completato, che ogni corso sceglie
 * (25/12, `EnrollmentModel::requisiti`).
 * Admin/tutor possono comunque emettere o revocare manualmente.
 *
 * Un corso puo' non rilasciare l'attestato (31/12, Alessandro;
 * `courses.rilascia_attestato`): allora non si emette, nemmeno a mano, e chi
 * finisce riceve l'email «Corso completato» senza link.
 */
class CertificateService
{
    private const STORAGE_SUBDIR = 'certificates';

    public static function isEligible(int $userId, int $courseId): bool
    {
        return EnrollmentModel::haIRequisiti($userId, $courseId);
    }

    /**
     * Emissione automatica: genera il certificato se lo studente e' idoneo e
     * non ne ha gia' uno valido. Un certificato revocato non viene rigenerato
     * automaticamente (serve un'emissione manuale da parte dello staff).
     *
     * @return array|null il certificato emesso, oppure null se non dovuto
     */
    public static function issueIfEligible(int $userId, int $courseId): ?array
    {
        if (!CourseModel::rilasciaAttestato($courseId)) {
            self::avvisaSenzaAttestato($userId, $courseId);

            return null;
        }

        $existing = CertificateModel::findForUserAndCourse($userId, $courseId);

        if ($existing !== null) {
            return null;
        }

        if (!self::isEligible($userId, $courseId)) {
            return null;
        }

        return self::issue($userId, $courseId, null);
    }

    /**
     * In un corso senza attestato (31/12): l'email «Corso completato», una
     * volta sola. Vero se lo studente ha completato il corso adesso.
     */
    public static function avvisaSenzaAttestato(int $userId, int $courseId): bool
    {
        if (!EnrollmentModel::prendiAvvisoCompletato($userId, $courseId)) {
            return false;
        }

        $user = UserModel::find($userId);
        $course = CourseModel::find($courseId);

        if ($user !== null && $course !== null && (int) $user['is_active'] === 1) {
            Mailer::subitoOInCoda(Mailer::courseCompletedWithoutCertificate(
                (string) $user['email'],
                (string) $user['full_name'],
                (string) $course['title']
            ));
        }

        return true;
    }

    /**
     * Emissione manuale da parte di admin/tutor (anche in deroga ai requisiti).
     * Se esiste un certificato revocato per la stessa coppia utente/corso,
     * viene riemesso mantenendo il codice di verifica originale.
     */
    public static function issueManually(int $userId, int $courseId, int $issuedBy): array
    {
        if (!CourseModel::rilasciaAttestato($courseId)) {
            throw new \RuntimeException('Questo corso non rilascia l’attestato.');
        }

        $existing = CertificateModel::findForUserAndCourse($userId, $courseId);

        if ($existing !== null && $existing['revoked_at'] === null) {
            return $existing;
        }

        return self::issue($userId, $courseId, $issuedBy);
    }

    public static function revoke(int $certificateId, ?string $reason): void
    {
        CertificateModel::revoke($certificateId, $reason);
    }

    public static function dompdfAvailable(): bool
    {
        return class_exists(\Dompdf\Dompdf::class);
    }

    // ---------------------------------------------------------------

    private static function issue(int $userId, int $courseId, ?int $issuedBy): array
    {
        $user = UserModel::find($userId);
        $course = CourseModel::find($courseId);

        if ($user === null || $course === null) {
            throw new \RuntimeException('Utente o corso non trovato: attestato non emesso.');
        }

        $existing = CertificateModel::findForUserAndCourse($userId, $courseId);
        $code = $existing['certificate_code'] ?? CertificateModel::generateUniqueCode();

        $filePath = self::renderPdf($code, (string) $user['full_name'], (string) $course['title'], $courseId);

        if ($existing !== null) {
            CertificateModel::reinstate((int) $existing['id'], $filePath, $issuedBy);
        } else {
            CertificateModel::create($userId, $courseId, $code, $filePath, $issuedBy);
        }

        $certificate = CertificateModel::findForUserAndCourse($userId, $courseId);

        // Appena scritto, non puo' mancare: se manca e' un guasto del database,
        // e va detto come tale invece di restituire un "certificato" vuoto.
        if ($certificate === null) {
            throw new \RuntimeException('Attestato non salvato: la riga appena scritta non si rilegge.');
        }

        EnrollmentModel::segnaAvvisoAttestato($userId, $courseId);

        // «Corso completato» (12/10), a ogni emissione: automatica o a mano.
        // Non deve poter fermare l'emissione: se la posta non parte, il
        // certificato c'e' lo stesso e l'errore finisce nel log.
        if ((int) $user['is_active'] === 1) {
            Mailer::subitoOInCoda(Mailer::courseCompleted(
                (string) $user['email'],
                (string) $user['full_name'],
                (string) $course['title'],
                Url::to('/certificates/' . (int) $certificate['id'] . '/download')
            ));
        }

        return $certificate;
    }

    /**
     * Genera il PDF con Dompdf e restituisce il percorso relativo a /storage.
     */
    private static function renderPdf(string $code, string $fullName, string $courseTitle, int $courseId): string
    {
        if (!self::dompdfAvailable()) {
            throw new \RuntimeException(
                'Dompdf non è installato: esegui "composer install" (o "composer require dompdf/dompdf") per generare gli attestati.'
            );
        }

        $html = self::renderTemplate([
            'code' => $code,
            'fullName' => $fullName,
            'courseTitle' => $courseTitle,
            'issuedAt' => new \DateTimeImmutable('now'),
            'verifyUrl' => rtrim((string) Env::get('APP_URL', ''), '/') . '/verify/' . $code,
        ]);

        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false]);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        $relativePath = self::STORAGE_SUBDIR . '/' . $courseId . '/' . $code . '.pdf';
        $absolutePath = Upload::absolutePath($relativePath);

        if (!is_dir(dirname($absolutePath)) && !mkdir(dirname($absolutePath), 0775, true) && !is_dir(dirname($absolutePath))) {
            throw new \RuntimeException('Impossibile creare la cartella degli attestati.');
        }

        file_put_contents($absolutePath, $dompdf->output());

        return $relativePath;
    }

    private static function renderTemplate(array $data): string
    {
        extract($data, EXTR_SKIP);

        ob_start();
        require __DIR__ . '/../Views/certificates/template.php';

        return (string) ob_get_clean();
    }
}
