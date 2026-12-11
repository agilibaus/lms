<?php

declare(strict_types=1);

namespace App\Core;

use App\Auth\Auth;

/**
 * Logo, favicon e nome dell'organizzazione che eroga i corsi (06/12,
 * Alessandro): si impostano in Impostazioni › Aspetto, «Logo, favicon e
 * nome».
 *
 * Il nome della piattaforma e' una cosa, l'organizzazione che la usa
 * un'altra: in alto nella barra laterale, nelle pagine di accesso, nel
 * titolo della scheda del browser, nell'informativa e nel certificato
 * compaiono logo e nome dell'organizzazione. «Pistacchio LMS» resta scritto
 * nel codice solo dove si parla del programma («Informazioni su Pistacchio
 * LMS», il repository, Stripe, Healthchecks.io).
 *
 * LE REGOLE
 *   - **Senza niente impostato** tutto resta com'era: il fiore di Pistacchio,
 *     «Pistacchio LMS», e in cima alla barra il fiore con «LMS».
 *   - **Logo e favicon quadrati**, PNG, JPG o WebP, fino a 1 MB. Si salvano
 *     ridisegnati in PNG (la trasparenza resta, i metadati no) in
 *     `storage/marchio`, con un nome nuovo a ogni caricamento. Come il logo
 *     del gruppo, il file sostituito o rimosso si cancella: pesa poco e non
 *     c'e' niente da recuperare.
 *   - **La favicon ricade sul logo**, e il logo sul fiore.
 *   - Sono le sole immagini di `storage` che si aprono senza accesso: le
 *     pagine di accesso le mostrano a chi non e' ancora entrato.
 */
final class Marchio
{
    public const KEY_NOME = 'BRAND_NAME';
    public const KEY_LOGO = 'BRAND_LOGO';
    public const KEY_FAVICON = 'BRAND_FAVICON';

    /** Le chiavi in `settings`, scritte dal pannello. */
    public const KEYS = [self::KEY_NOME, self::KEY_LOGO, self::KEY_FAVICON];

    /** Il nome quando non ce n'e' uno: quello del programma. */
    public const NOME_PREDEFINITO = 'Pistacchio LMS';

    public const MAX_NOME = 80;

    public const MAX_BYTES = 1024 * 1024;

    /** Lato massimo dell'immagine salvata: nitida al doppio della misura piu' grande (64 px). */
    private const LATO = 512;

    /** Quanto puo' scostarsi dal quadrato: un pixel ogni cento, per gli arrotondamenti. */
    private const TOLLERANZA = 0.01;

    private const CARTELLA = 'marchio';

    /** I tipi ammessi, per numero di getimagesize(). */
    private const TIPI = [IMAGETYPE_PNG => 'PNG', IMAGETYPE_JPEG => 'JPG', IMAGETYPE_WEBP => 'WebP'];

    /** Il nome mostrato: quello impostato, o «Pistacchio LMS». */
    public static function nome(): string
    {
        $nome = trim((string) Settings::stored(self::KEY_NOME));

        return $nome !== '' ? $nome : self::NOME_PREDEFINITO;
    }

    public static function nomePersonalizzato(): bool
    {
        return trim((string) Settings::stored(self::KEY_NOME)) !== '';
    }

    /**
     * Il nome in cima alla barra laterale. Senza un nome impostato resta
     * «LMS» accanto al fiore, come prima: il fiore e' gia' Pistacchio.
     */
    public static function nomeBarra(): string
    {
        return self::nomePersonalizzato() ? self::nome() : 'LMS';
    }

    /** Il percorso assoluto del logo o della favicon caricati, o null. */
    public static function file(string $chiave): ?string
    {
        $relativo = trim((string) Settings::stored($chiave));

        if ($relativo === '' || !str_starts_with($relativo, self::CARTELLA . '/')) {
            return null;
        }

        $assoluto = Upload::absolutePath($relativo);

        return is_file($assoluto) ? $assoluto : null;
    }

    public static function haLogo(): bool
    {
        return self::file(self::KEY_LOGO) !== null;
    }

    public static function haFavicon(): bool
    {
        return self::file(self::KEY_FAVICON) !== null;
    }

    /**
     * L'indirizzo del logo: quello caricato, con la data del file perche' il
     * browser non tenga quello vecchio, o il fiore.
     */
    public static function logoUrl(): string
    {
        $file = self::file(self::KEY_LOGO);

        return $file !== null ? '/marchio/logo?v=' . filemtime($file) : '/assets/img/pistacchio.png';
    }

    /** L'indirizzo dell'anteprima della favicon nel pannello (anche quando ricade sul logo). */
    public static function faviconUrl(): string
    {
        $file = self::file(self::KEY_FAVICON);

        return $file !== null ? '/marchio/favicon?v=' . filemtime($file) : self::logoUrl();
    }

    /**
     * Le righe delle icone di ogni pagina (`icon` e `apple-touch-icon`): la
     * favicon caricata, se no il logo, se no le icone di Pistacchio.
     */
    public static function faviconHtml(): string
    {
        if (!self::haFavicon() && !self::haLogo()) {
            return '<link rel="icon" href="/favicon.ico" sizes="any">' . "\n"
                . '    <link rel="icon" type="image/png" href="/assets/img/pistacchio-32.png" sizes="32x32">' . "\n"
                . '    <link rel="apple-touch-icon" href="/assets/img/pistacchio-180.png">';
        }

        $href = htmlspecialchars(self::faviconUrl());

        return '<link rel="icon" type="image/png" href="' . $href . '">' . "\n"
            . '    <link rel="apple-touch-icon" href="' . $href . '">';
    }

    /**
     * Il logo come `data:` per il certificato: Dompdf non apre indirizzi, e
     * il file e' gia' sul disco. Null senza un logo caricato.
     */
    public static function logoDataUri(): ?string
    {
        $file = self::file(self::KEY_LOGO);

        if ($file === null) {
            return null;
        }

        $contenuto = file_get_contents($file);

        return $contenuto === false ? null : 'data:image/png;base64,' . base64_encode($contenuto);
    }

    /**
     * Controlla l'immagine caricata e la ridisegna, senza ancora usarla:
     * restituisce il percorso relativo a `storage` del file pronto. Se poi
     * qualcos'altro va storto, il file si butta con cancella().
     *
     * @param array{name:string,type:string,tmp_name:string,error:int,size:int} $file
     * @throws \RuntimeException con il motivo, da mostrare
     */
    public static function prepara(array $file): string
    {
        if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException(Upload::errorMessage((int) $file['error']));
        }

        return self::disegna($file['tmp_name'], (int) $file['size']);
    }

    /** Usa come logo o favicon un file preparato e cancella quello di prima. */
    public static function assegna(string $chiave, string $relativo): void
    {
        $prima = trim((string) Settings::stored($chiave));
        Settings::set($chiave, $relativo, Auth::id());
        self::cancella($prima);
    }

    /** Toglie logo o favicon: torna la ricaduta (il logo, il fiore). */
    public static function rimuovi(string $chiave): void
    {
        $prima = trim((string) Settings::stored($chiave));
        Settings::set($chiave, '', Auth::id());
        self::cancella($prima);
    }

    /**
     * Controlla e ridisegna in PNG. Separata da prepara() perche'
     * is_uploaded_file() non si collauda da riga di comando.
     *
     * @throws \RuntimeException
     */
    public static function disegna(string $sorgente, int $byte): string
    {
        if ($byte <= 0 || $byte > self::MAX_BYTES) {
            throw new \RuntimeException('L’immagine supera 1 MB.');
        }

        $info = @getimagesize($sorgente);

        if ($info === false || !isset(self::TIPI[(int) $info[2]])) {
            throw new \RuntimeException('Il file deve essere un’immagine PNG, JPG o WebP.');
        }

        // Le misure come la foto si vede: con un quarto di giro (il dato
        // Orientation dei telefoni) i lati si scambiano (11/12).
        [$larghezza, $altezza] = Orientamento::dimensioni($sorgente, (int) $info[0], (int) $info[1]);

        if ($larghezza < 1 || abs($larghezza - $altezza) > max(1, (int) floor(max($larghezza, $altezza) * self::TOLLERANZA))) {
            throw new \RuntimeException(sprintf(
                'L’immagine deve essere quadrata: questa è %d × %d pixel.',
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
            throw new \RuntimeException('L’immagine non si apre: prova a salvarla di nuovo, in PNG.');
        }

        $immagine = Orientamento::raddrizza($immagine, $sorgente);

        $lato = min(self::LATO, $larghezza, $altezza);
        $tela = imagecreatetruecolor($lato, $lato);
        imagealphablending($tela, false);
        imagesavealpha($tela, true);
        imagefill($tela, 0, 0, imagecolorallocatealpha($tela, 0, 0, 0, 127));
        imagealphablending($tela, true);
        imagecopyresampled($tela, $immagine, 0, 0, 0, 0, $lato, $lato, $larghezza, $altezza);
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
            throw new \RuntimeException('Impossibile salvare l’immagine sul server.');
        }

        return $relativo;
    }

    /** Cancella un file di `storage/marchio` (anche lo sfondo di accesso). */
    public static function cancella(string $relativo): void
    {
        if ($relativo === '' || !str_starts_with($relativo, self::CARTELLA . '/')) {
            return;
        }

        $assoluto = Upload::absolutePath($relativo);

        if (is_file($assoluto)) {
            @unlink($assoluto);
        }
    }
}
