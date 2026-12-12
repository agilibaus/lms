<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Errore;
use App\Core\Marchio;
use App\Core\SfondoAccesso;

/**
 * Il logo e la favicon dell'organizzazione (06/12), caricati in
 * Impostazioni › Aspetto.
 *
 * Senza accesso: le pagine di accesso, registrazione e password li mostrano
 * a chi non e' ancora entrato, e la favicon la chiede il browser per ogni
 * scheda. Sono le sole immagini di `storage` che si aprono cosi'. Il file e'
 * sempre un PNG ridisegnato dal server (`Marchio::disegna`).
 */
class MarchioController
{
    public function logo(array $params = []): void
    {
        $this->servi(Marchio::KEY_LOGO);
    }

    public function favicon(array $params = []): void
    {
        $this->servi(Marchio::KEY_FAVICON);
    }

    /** Lo sfondo della pagina di accesso (07/12): un JPG ridisegnato dal server. */
    public function sfondo(array $params = []): void
    {
        $this->servi(SfondoAccesso::KEY_IMMAGINE, 'image/jpeg');
    }

    private function servi(string $chiave, string $tipo = 'image/png'): void
    {
        $file = Marchio::file($chiave);

        if ($file === null) {
            Errore::pagina(404, 'Immagine non trovata.');
            return;
        }

        header('Content-Type: ' . $tipo);
        header('Content-Length: ' . filesize($file));
        header('X-Content-Type-Options: nosniff');
        // L'indirizzo porta la data del file (?v=): cambiando l'immagine
        // cambia l'indirizzo, quindi la cache lunga non mostra mai la vecchia:
        // un anno, senza nemmeno chiedere al server se e' cambiata (12/12).
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($file);
        exit;
    }
}
