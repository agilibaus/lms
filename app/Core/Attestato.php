<?php

declare(strict_types=1);

namespace App\Core;

use App\Auth\Auth;

/**
 * Che cosa compare sull'attestato oltre allo studente e al corso (12/12,
 * Alessandro): Impostazioni › Attestati.
 *
 *   - **Intestazione:** l'ente che rilascia l'attestato, sotto il logo.
 *     Vuoto, il nome di Aspetto (Marchio::nome()).
 *   - **Piede:** indirizzo, Partita IVA e Codice fiscale, su una riga in
 *     fondo. I campi vuoti non compaiono; tutti vuoti, niente piede.
 *   - **Firma:** un'immagine PNG, JPG o GIF, fino a 1 MB, con ruolo e nome
 *     sotto. Si salva ridisegnata in PNG (trasparenza tenuta, metadati via),
 *     al massimo 900 × 300 pixel, in `storage/marchio` come il logo. Non ha
 *     un indirizzo pubblico: finisce solo nel PDF e nell'anteprima del
 *     pannello, tutte e due come `data:`.
 *
 * Il PDF si crea quando l'attestato viene rilasciato e resta quello: le
 * impostazioni valgono per gli attestati rilasciati da quel momento.
 */
final class Attestato
{
    public const KEY_ENTE = 'CERT_ENTE';
    public const KEY_INDIRIZZO = 'CERT_INDIRIZZO';
    public const KEY_PIVA = 'CERT_PIVA';
    public const KEY_CF = 'CERT_CF';
    public const KEY_FIRMA = 'CERT_FIRMA';
    public const KEY_RUOLO = 'CERT_FIRMA_RUOLO';
    public const KEY_FIRMATARIO = 'CERT_FIRMA_NOME';

    public const KEYS = [
        self::KEY_ENTE,
        self::KEY_INDIRIZZO,
        self::KEY_PIVA,
        self::KEY_CF,
        self::KEY_FIRMA,
        self::KEY_RUOLO,
        self::KEY_FIRMATARIO,
    ];

    /** I campi di testo e la loro lunghezza massima. */
    public const TESTI = [
        self::KEY_ENTE => 120,
        self::KEY_INDIRIZZO => 200,
        self::KEY_PIVA => 20,
        self::KEY_CF => 20,
        self::KEY_RUOLO => 80,
        self::KEY_FIRMATARIO => 80,
    ];

    public const MAX_BYTES = 1024 * 1024;

    private const MAX_LARGHEZZA = 900;
    private const MAX_ALTEZZA = 300;

    /** La stessa cartella del logo e dello sfondo: Marchio::cancella() vale anche qui. */
    private const CARTELLA = 'marchio';

    private const TIPI = [IMAGETYPE_PNG => 'PNG', IMAGETYPE_JPEG => 'JPG', IMAGETYPE_GIF => 'GIF'];

    /** Il valore salvato di un campo di testo, su una riga sola. */
    public static function testo(string $chiave): string
    {
        return self::pulisci((string) (Settings::stored($chiave) ?? ''), self::TESTI[$chiave] ?? 200);
    }

    /** Il nome in cima all'attestato: l'ente, se no il nome di Aspetto. */
    public static function ente(): string
    {
        $ente = self::testo(self::KEY_ENTE);

        return $ente !== '' ? $ente : Marchio::nome();
    }

    /** La riga in fondo: «indirizzo · P. IVA … · C.F. …», o '' se e' tutto vuoto. */
    public static function piede(): string
    {
        $parti = [];
        $indirizzo = self::testo(self::KEY_INDIRIZZO);
        $piva = self::testo(self::KEY_PIVA);
        $cf = self::testo(self::KEY_CF);

        if ($indirizzo !== '') {
            $parti[] = $indirizzo;
        }

        if ($piva !== '') {
            $parti[] = 'P. IVA ' . $piva;
        }

        if ($cf !== '') {
            $parti[] = 'C.F. ' . $cf;
        }

        return implode(' · ', $parti);
    }

    public static function haFirma(): bool
    {
        return Marchio::file(self::KEY_FIRMA) !== null;
    }

    /** L'immagine della firma come `data:` (PDF e anteprima), o null. */
    public static function firmaDataUri(): ?string
    {
        $file = Marchio::file(self::KEY_FIRMA);

        if ($file === null) {
            return null;
        }

        $contenuto = file_get_contents($file);

        return $contenuto === false ? null : 'data:image/png;base64,' . base64_encode($contenuto);
    }

    /** Un testo come si salva: una riga, spazi in fila ridotti, tagliato. */
    public static function pulisci(string $valore, int $massimo): string
    {
        $riga = trim((string) preg_replace('/\s+/u', ' ', $valore));

        return mb_substr($riga, 0, $massimo);
    }

    /**
     * Controlla la firma caricata e la ridisegna, senza ancora usarla: come
     * Marchio::prepara().
     *
     * @param array{name:string,type:string,tmp_name:string,error:int,size:int} $file
     * @throws \RuntimeException con il motivo, da mostrare
     */
    public static function preparaFirma(array $file): string
    {
        if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException(Upload::errorMessage((int) $file['error']));
        }

        return self::disegnaFirma($file['tmp_name'], (int) $file['size']);
    }

    /** Usa come firma un file preparato e cancella quella di prima. */
    public static function assegnaFirma(string $relativo): void
    {
        $prima = trim((string) Settings::stored(self::KEY_FIRMA));
        Settings::set(self::KEY_FIRMA, $relativo, Auth::id());
        Marchio::cancella($prima);
    }

    /** Toglie la firma: gli attestati nuovi non l'hanno. */
    public static function rimuoviFirma(): void
    {
        $prima = trim((string) Settings::stored(self::KEY_FIRMA));
        Settings::set(self::KEY_FIRMA, '', Auth::id());
        Marchio::cancella($prima);
    }

    /**
     * Controlla e ridisegna in PNG. Separata da preparaFirma() perche'
     * is_uploaded_file() non si collauda da riga di comando.
     *
     * @throws \RuntimeException
     */
    public static function disegnaFirma(string $sorgente, int $byte): string
    {
        if ($byte <= 0 || $byte > self::MAX_BYTES) {
            throw new \RuntimeException('L’immagine della firma supera 1 MB.');
        }

        $info = @getimagesize($sorgente);

        if ($info === false || !isset(self::TIPI[(int) $info[2]])) {
            throw new \RuntimeException('La firma deve essere un’immagine PNG, JPG o GIF.');
        }

        if (!extension_loaded('gd')) {
            throw new \RuntimeException('Sul server manca l’estensione GD di PHP, che serve per salvare le immagini.');
        }

        $immagine = match ((int) $info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($sorgente),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sorgente),
            default => @imagecreatefromgif($sorgente),
        };

        if ($immagine === false) {
            throw new \RuntimeException('L’immagine della firma non si apre: prova a salvarla di nuovo, in PNG.');
        }

        // Una firma fotografata col telefono puo' arrivare girata (11/12).
        $immagine = Orientamento::raddrizza($immagine, $sorgente);
        $larghezza = imagesx($immagine);
        $altezza = imagesy($immagine);

        // Rimpicciolita se serve, mai ingrandita.
        $scala = min(1, self::MAX_LARGHEZZA / $larghezza, self::MAX_ALTEZZA / $altezza);
        $nuovaL = max(1, (int) round($larghezza * $scala));
        $nuovaA = max(1, (int) round($altezza * $scala));

        $tela = imagecreatetruecolor($nuovaL, $nuovaA);
        imagealphablending($tela, false);
        imagesavealpha($tela, true);
        imagefill($tela, 0, 0, imagecolorallocatealpha($tela, 0, 0, 0, 127));
        imagealphablending($tela, true);
        imagecopyresampled($tela, $immagine, 0, 0, 0, 0, $nuovaL, $nuovaA, $larghezza, $altezza);
        imagedestroy($immagine);

        $cartella = Upload::absolutePath(self::CARTELLA);

        if (!is_dir($cartella) && !mkdir($cartella, 0775, true) && !is_dir($cartella)) {
            imagedestroy($tela);

            throw new \RuntimeException('Impossibile creare la cartella delle immagini sul server.');
        }

        $relativo = self::CARTELLA . '/' . bin2hex(random_bytes(16)) . '.png';
        $salvato = imagepng($tela, Upload::absolutePath($relativo), 8);
        imagedestroy($tela);

        if (!$salvato) {
            throw new \RuntimeException('Impossibile salvare l’immagine della firma sul server.');
        }

        return $relativo;
    }
}
