<?php

declare(strict_types=1);

namespace App\Core;

/**
 * L'occhio nei campi della propria password (11/12, Alessandro): un
 * pulsante dentro il campo, a destra, che mostra la password in chiaro e la
 * rinasconde. Vale per accesso, registrazione, nuova password, primo
 * accesso e Profilo › Password; l'installazione, che non usa le classi di
 * app/, scrive lo stesso pulsante da se' (Installer::occhioPassword()).
 *
 * Nella vista il campo sta dentro `<span class="campo-password">` con il
 * pulsante dopo di lui, e la pagina carica lo script una volta:
 *
 *     <span class="campo-password">
 *         <input type="password" …>
 *         <?= OcchioPassword::pulsante() ?>
 *     </span>
 *     …
 *     <?= OcchioPassword::script() ?>
 *
 * Il pulsante nasce `hidden` e lo accende lo script: senza JavaScript il
 * campo resta com'era, senza un comando che non farebbe niente. E' l'unica
 * icona sola della piattaforma (la regola e' in Icona): il nome lo dicono
 * `aria-label` e `title`, lo stato `aria-pressed` (premuto = in chiaro).
 */
final class OcchioPassword
{
    public const NOME = 'Mostra la password';

    /** Il pulsante, da scrivere subito dopo il campo, dentro .campo-password. */
    public static function pulsante(): string
    {
        return '<button type="button" class="campo-password-occhio" aria-pressed="false"'
            . ' aria-label="' . self::NOME . '" title="' . self::NOME . '" hidden>'
            . Icona::svg('eye') . Icona::svg('eye-slash')
            . '</button>';
    }

    /** Lo script che accende i pulsanti della pagina: una volta per pagina. */
    public static function script(): string
    {
        return '<script src="' . Risorsa::url('/assets/js/password-occhio.js') . '" defer></script>';
    }
}
