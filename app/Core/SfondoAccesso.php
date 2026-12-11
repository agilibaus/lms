<?php

declare(strict_types=1);

namespace App\Core;

use App\Auth\Auth;

/**
 * Lo sfondo della pagina di accesso (07/12, Alessandro): si imposta in
 * Impostazioni › Aspetto, «Solo le pagine pubbliche» › «Sfondo», e si salva
 * con il «Salva» della pagina. Vale per tutte le pagine pubbliche con la stessa cornice
 * (accesso, registrazione, password): nel guscio dietro il riquadro,
 * nell'affiancato nella parte di sinistra.
 *
 * LE REGOLE
 *   - **Senza niente impostato** resta il colore della tavolozza scelta, con
 *     i tre cerchi.
 *   - **Il colore** prende il posto di quello della tavolozza; i cerchi
 *     restano. Si rifiuta un colore su cui i testi della presentazione, o la
 *     riga in fondo, non arriverebbero a 4,5:1.
 *   - **L'immagine** copre tutto lo sfondo e vince sul colore; i cerchi
 *     spariscono, e sotto marchio, titolo, testo e riga in fondo compare un
 *     velo chiaro (`.auth-con-immagine`), che si puo' spegnere (08/12,
 *     Alessandro): spento, i testi stanno direttamente sull'immagine. PNG, JPG o WebP, fino a 2 MB, larga
 *     almeno 1600 pixel; si salva ridisegnata in JPG, larga al massimo 2400
 *     pixel, senza metadati, in `storage/marchio` come il logo, e si apre
 *     senza accesso (`/marchio/sfondo`). Rimossa, torna il colore.
 */
final class SfondoAccesso
{
    public const KEY_IMMAGINE = 'AUTH_BG_IMAGE';
    public const KEY_COLORE = 'AUTH_BG_COLOR';
    public const KEY_VELO = 'AUTH_BG_VELO';

    /** Le chiavi in `settings`, scritte dal pannello. */
    public const KEYS = [self::KEY_IMMAGINE, self::KEY_COLORE, self::KEY_VELO];

    public const MAX_BYTES = 2 * 1024 * 1024;

    /** Sotto questa larghezza sugli schermi grandi si sgrana. */
    public const MIN_LARGHEZZA = 1600;

    /** Oltre non serve: pesa e basta. */
    private const MAX_LARGHEZZA = 2400;

    private const CARTELLA = 'marchio';

    /** Il contrasto minimo dei testi sul colore scelto. */
    private const MINIMO = 4.5;

    /** I tipi ammessi, per numero di getimagesize(). */
    private const TIPI = [IMAGETYPE_PNG => 'PNG', IMAGETYPE_JPEG => 'JPG', IMAGETYPE_WEBP => 'WebP'];

    public static function haImmagine(): bool
    {
        return Marchio::file(self::KEY_IMMAGINE) !== null;
    }

    /** Il velo dietro i testi sull'immagine: acceso finche' non lo si spegne. */
    public static function velo(): bool
    {
        return Settings::get(self::KEY_VELO, '1') !== '0';
    }

    /** L'indirizzo dell'immagine, con la data del file per la cache, o null. */
    public static function immagineUrl(): ?string
    {
        $file = Marchio::file(self::KEY_IMMAGINE);

        return $file !== null ? '/marchio/sfondo?v=' . filemtime($file) : null;
    }

    /** Il colore scelto, o null: vale quello della tavolozza. */
    public static function colore(): ?string
    {
        return Theme::coloreValido((string) Settings::stored(self::KEY_COLORE));
    }

    /** Il colore che si vede senza immagine: lo scelto, o quello della tavolozza. */
    public static function coloreInVigore(): string
    {
        return self::colore() ?? strtolower((string) Theme::valori()['auth_bg']);
    }

    /** Il colore della tavolozza, quello che torna svuotando il campo. */
    public static function coloreTavolozza(): string
    {
        return strtolower((string) Theme::valori()['auth_bg']);
    }

    /**
     * Le regole da stampare dopo il foglio di stile nelle pagine pubbliche.
     * Il colore passa da `coloreValido()`, l'indirizzo dell'immagine e' fatto
     * qui: niente di quello che arriva dal database finisce nel CSS cosi'
     * com'e'.
     */
    public static function blocco(): string
    {
        $css = '';
        $colore = self::colore();

        if ($colore !== null) {
            $css .= ':root{--color-auth-bg:' . $colore . '}';
        }

        $url = self::immagineUrl();

        if ($url !== null) {
            $css .= '.auth-body,.auth-scene{background-image:url("' . $url . '");'
                . 'background-size:cover;background-position:center;background-repeat:no-repeat}';
        }

        return $css;
    }

    /**
     * Perche' un colore non va bene, o null se va bene: i testi che ci stanno
     * sopra devono arrivare a 4,5:1.
     */
    public static function perche(string $colore): ?string
    {
        $valori = Theme::valori();
        [$testo] = Theme::coloriTesto();

        foreach ([
            'il titolo della presentazione' => (string) $valori['scene_h'],
            'il testo della presentazione' => (string) $valori['scene_p'],
            'la riga in fondo alla pagina' => $testo,
            'il nome e il collegamento' => (string) $valori['primary'],
        ] as $cosa => $suo) {
            $rapporto = Theme::contrasto($colore, $suo);

            if ($rapporto < self::MINIMO) {
                return sprintf(
                    'Colore dello sfondo: su questo colore %s non si legge (%s:1, ne serve almeno 4,5:1). Scegline uno più chiaro.',
                    $cosa,
                    number_format(floor($rapporto * 100) / 100, 2, ',', '')
                );
            }
        }

        return null;
    }

    /**
     * Il colore da salvare, controllato: null per un campo vuoto, o uguale a
     * quello della tavolozza (vale la tavolozza). Lo salva il «Salva» della
     * pagina, con tutto il resto.
     *
     * @throws \RuntimeException con il motivo, da mostrare
     */
    public static function coloreDaSalvare(string $scritto): ?string
    {
        $scritto = trim($scritto);

        if ($scritto === '') {
            return null;
        }

        if (!str_starts_with($scritto, '#')) {
            $scritto = '#' . $scritto;
        }

        $colore = Theme::coloreValido($scritto);

        if ($colore === null) {
            throw new \RuntimeException('Il colore dello sfondo va scritto come #rrggbb, per esempio #E3ECF2.');
        }

        $colore = strtolower($colore);

        if ($colore === self::coloreTavolozza()) {
            return null;
        }

        $motivo = self::perche($colore);

        if ($motivo !== null) {
            throw new \RuntimeException($motivo);
        }

        return $colore;
    }

    /**
     * Controlla l'immagine caricata e la ridisegna, senza ancora usarla:
     * restituisce il percorso del file pronto (vedi Marchio::prepara()).
     *
     * @param array{name:string,type:string,tmp_name:string,error:int,size:int} $file
     * @throws \RuntimeException con il motivo, da mostrare
     */
    public static function preparaImmagine(array $file): string
    {
        if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException(Upload::errorMessage((int) $file['error']));
        }

        return self::disegna($file['tmp_name'], (int) $file['size']);
    }

    /** Usa come sfondo un file preparato e cancella quello di prima. */
    public static function assegnaImmagine(string $relativo): void
    {
        $prima = trim((string) Settings::stored(self::KEY_IMMAGINE));
        Settings::set(self::KEY_IMMAGINE, $relativo, Auth::id());
        Marchio::cancella($prima);
    }

    /** Toglie l'immagine: torna il colore. */
    public static function rimuoviImmagine(): void
    {
        $prima = trim((string) Settings::stored(self::KEY_IMMAGINE));
        Settings::set(self::KEY_IMMAGINE, '', Auth::id());
        Marchio::cancella($prima);
    }

    /**
     * Controlla e ridisegna in JPG. Separata da preparaImmagine() perche'
     * is_uploaded_file() non si collauda da riga di comando.
     *
     * @throws \RuntimeException
     */
    public static function disegna(string $sorgente, int $byte): string
    {
        if ($byte <= 0 || $byte > self::MAX_BYTES) {
            throw new \RuntimeException('L’immagine supera 2 MB.');
        }

        $info = @getimagesize($sorgente);

        if ($info === false || !isset(self::TIPI[(int) $info[2]])) {
            throw new \RuntimeException('Il file deve essere un’immagine PNG, JPG o WebP.');
        }

        // Le misure come la foto si vede: con un quarto di giro (il dato
        // Orientation dei telefoni) i lati si scambiano (11/12).
        [$larghezza, $altezza] = Orientamento::dimensioni($sorgente, (int) $info[0], (int) $info[1]);

        if ($larghezza < self::MIN_LARGHEZZA || $altezza < 1) {
            throw new \RuntimeException(sprintf(
                'L’immagine deve essere larga almeno %d pixel: questa è %d × %d.',
                self::MIN_LARGHEZZA,
                $larghezza,
                $altezza
            ));
        }

        if (!extension_loaded('gd')) {
            throw new \RuntimeException('Sul server manca l’estensione GD di PHP, che serve per salvare le immagini.');
        }

        $immagine = match ((int) $info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($sorgente),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sorgente),
            default => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sorgente) : false,
        };

        if ($immagine === false) {
            throw new \RuntimeException('L’immagine non si apre: prova a salvarla di nuovo, in JPG.');
        }

        $immagine = Orientamento::raddrizza($immagine, $sorgente);

        $nuovaLarghezza = min(self::MAX_LARGHEZZA, $larghezza);
        $nuovaAltezza = max(1, (int) round($altezza * $nuovaLarghezza / $larghezza));
        $tela = imagecreatetruecolor($nuovaLarghezza, $nuovaAltezza);
        // Un PNG trasparente diventa su bianco: il JPG la trasparenza non ce
        // l'ha.
        imagefill($tela, 0, 0, imagecolorallocate($tela, 255, 255, 255));
        imagecopyresampled($tela, $immagine, 0, 0, 0, 0, $nuovaLarghezza, $nuovaAltezza, $larghezza, $altezza);
        imagedestroy($immagine);

        $cartella = Upload::absolutePath(self::CARTELLA);

        if (!is_dir($cartella) && !mkdir($cartella, 0775, true) && !is_dir($cartella)) {
            imagedestroy($tela);

            throw new \RuntimeException('Impossibile creare la cartella delle immagini sul server.');
        }

        $relativo = self::CARTELLA . '/sfondo-' . bin2hex(random_bytes(16)) . '.jpg';
        $salvato = imagejpeg($tela, Upload::absolutePath($relativo), 85);
        imagedestroy($tela);

        if (!$salvato) {
            throw new \RuntimeException('Impossibile salvare l’immagine sul server.');
        }

        return $relativo;
    }
}
