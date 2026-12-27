<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Auth\StudentScope;
use App\Core\CertificateService;
use App\Core\Upload;
use App\Core\View;
use App\Models\CertificateModel;
use App\Models\CourseModel;
use App\Models\UserModel;
use App\Core\Errore;

class CertificateController
{
    /**
     * Studente: i propri certificati. Staff: quelli degli studenti che segue,
     * con la regola del report dello studente (17/10, StudentScope); l'admin
     * tutti. Prima lo staff li vedeva tutti, di qualunque studente.
     */
    public function index(array $params = []): void
    {
        Auth::requireLogin();

        $isStaff = Auth::hasRole('admin', 'tutor', 'assistente');

        View::render('certificates/index', [
            'pageTitle' => 'Attestati',
            'isStaff' => $isStaff,
            // Dal 26/10 solo nei corsi che chi guarda segue con lo studente.
            'certificates' => $isStaff
                ? array_values(array_filter(
                    CertificateModel::all(StudentScope::studentIds()),
                    static fn (array $c): bool => StudentScope::puoVedereNelCorso((int) $c['user_id'], (int) $c['course_id'])
                ))
                : CertificateModel::forUser((int) Auth::id()),
            'dompdfAvailable' => CertificateService::dompdfAvailable(),
        ]);
    }

    public function download(array $params): void
    {
        Auth::requireLogin();

        $certificate = CertificateModel::find((int) $params['id']);

        if (!$certificate) {
            Errore::pagina(404, 'Attestato non trovato.');
            return;
        }

        // Il proprio, o quello di uno studente che si segue, come l'elenco
        // (17/10). Prima bastava essere staff per scaricare quello di
        // chiunque.
        if ((int) $certificate['user_id'] !== (int) Auth::id()
            && !StudentScope::puoVedereNelCorso((int) $certificate['user_id'], (int) $certificate['course_id'])) {
            Errore::pagina(403, 'Non puoi scaricare questo attestato.');
            return;
        }

        if ($certificate['revoked_at'] !== null) {
            Errore::pagina(410, 'Questo attestato è stato revocato e non è più scaricabile.');
            return;
        }

        $absolute = Upload::absolutePath((string) $certificate['file_path']);

        if (!is_file($absolute)) {
            Errore::pagina(404, 'File dell’attestato non trovato sul server.');
            return;
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="attestato-' . $certificate['certificate_code'] . '.pdf"');
        header('Content-Length: ' . filesize($absolute));
        header('X-Content-Type-Options: nosniff');
        readfile($absolute);
        exit;
    }

    /**
     * Emissione manuale (permesso `certificate.issue`), anche in deroga ai
     * requisiti automatici.
     */
    public function issue(array $params = []): void
    {
        Auth::requirePermission('certificate.issue');

        $userId = (int) ($_POST['user_id'] ?? 0);
        $courseId = (int) ($_POST['course_id'] ?? 0);
        $redirectTo = $this->safeRedirectTarget($_POST['redirect_to'] ?? '/certificates');

        $utente = UserModel::find($userId);

        if ($utente === null || CourseModel::find($courseId) === null) {
            $_SESSION['flash_error'] = 'Utente o corso non validi.';
            $this->redirect($redirectTo);
        }

        // Il certificato si emette solo a uno studente (13/11): a chi e'
        // diventato staff non piu', anche se ha le iscrizioni di allora. Nel
        // Report per corso «Emetti attestato» per lui non c'e'.
        if (($utente['role'] ?? '') !== 'studente') {
            $_SESSION['flash_error'] = 'L’attestato si emette solo agli studenti.';
            $this->redirect($redirectTo);
        }

        try {
            CertificateService::issueManually($userId, $courseId, (int) Auth::id());
            $_SESSION['flash_success'] = 'Attestato emesso.';
        } catch (\RuntimeException $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        }

        $this->redirect($redirectTo);
    }

    public function revoke(array $params): void
    {
        Auth::requirePermission('certificate.issue');

        $certificate = CertificateModel::find((int) $params['id']);
        $redirectTo = $this->safeRedirectTarget($_POST['redirect_to'] ?? '/certificates');

        if (!$certificate) {
            Errore::pagina(404, 'Attestato non trovato.');
            return;
        }

        $reason = trim($_POST['reason'] ?? '');
        CertificateService::revoke((int) $certificate['id'], $reason === '' ? null : $reason);
        $_SESSION['flash_success'] = 'Attestato revocato.';

        $this->redirect($redirectTo);
    }

    /**
     * Verifica pubblica del certificato tramite codice — nessun login richiesto,
     * mostra solo nome, corso e data (nessun dato di contatto).
     */
    public function verify(array $params): void
    {
        $certificate = CertificateModel::findByCode((string) ($params['code'] ?? ''));

        View::render('certificates/verify', [
            'pageTitle' => 'Verifica attestato',
            'code' => (string) ($params['code'] ?? ''),
            'certificate' => $certificate,
        ], false);
    }

    // ---------------------------------------------------------------

    /**
     * Dove tornare dopo l'emissione o la revoca: solo le due pagine che hanno
     * quei moduli, l'elenco degli attestati e il report di un corso, con il
     * gruppo scelto (`FiltroGruppo`). Il valore arriva da un campo del
     * modulo, quindi da chiunque. Prima bastava che cominciasse con una barra
     * sola, e «/\sito», che i browser leggono come «//sito», portava fuori
     * (27/12, scansione con Semgrep).
     */
    private function safeRedirectTarget(string $target): string
    {
        return preg_match('#^/reports/courses/\d+(\?gruppo=[a-z0-9-]+)?\z#', $target) === 1
            ? $target
            : '/certificates';
    }

    private function redirect(string $location): void
    {
        header('Location: ' . $location);
        exit;
    }
}
