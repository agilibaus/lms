<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\TentativiAccesso;
use App\Core\Welcome;
use App\Models\UserModel;
use App\Auth\Auth;
use App\Core\View;

class AuthController
{
    public function showLogin(array $params = []): void
    {
        if (Auth::check()) {
            header('Location: /');
            exit;
        }

        $error = $_SESSION['login_error'] ?? null;
        $notice = $_SESSION['login_notice'] ?? null;
        $unverified = ($_SESSION['login_unverified'] ?? false) === true;
        $credenziali = ($_SESSION['login_credenziali'] ?? false) === true;
        $emailScritta = (string) ($_SESSION['login_email'] ?? '');
        unset($_SESSION['login_error'], $_SESSION['login_notice'], $_SESSION['login_unverified'], $_SESSION['login_credenziali'], $_SESSION['login_email']);

        // Chi arriva qui perche' la sua sessione e' stata chiusa non puo'
        // essere avvisato con un messaggio in sessione: la sessione non c'e'
        // piu'. Il motivo viaggia quindi nell'indirizzo, e qui diventa una
        // frase scelta fra queste, mai il testo ricevuto: cosi' nessuno puo'
        // far scrivere quello che vuole nella pagina di accesso.
        $notice ??= match ($_GET['motivo'] ?? null) {
            'password' => 'La password di questo account è stata cambiata. Entra con quella nuova.',
            'sessione' => 'La sessione non è più valida. Entra di nuovo.',
            // Lo stesso account studente e' entrato da un altro dispositivo (09/12).
            'altrove' => 'Sei uscito perché il tuo account è entrato da un altro dispositivo. Se non sei stato tu, dopo l’accesso cambia la password.',
            'disattivato' => 'Questo account è stato disattivato: contatta chi gestisce la piattaforma.',
            // Dopo «Chiedi la cancellazione dei tuoi dati» (18/11).
            'cancellazione' => 'Abbiamo ricevuto la tua richiesta. L’accesso è chiuso e cancelleremo il tuo account entro un mese.',
            default => null,
        };

        View::render('auth/login', [
            'pageTitle' => 'Accedi',
            'error' => $error,
            'notice' => $notice,
            'unverified' => $unverified,
            'credenziali' => $credenziali,
            'emailScritta' => $emailScritta,
        ], withShell: false);
    }

    public function login(array $params = []): void
    {
        $email = trim($_POST['email'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $ip = TentativiAccesso::ip();

        // Il limite ai tentativi (13/10) viene prima della password: chi e'
        // fermato non la vede nemmeno controllare, giusta o sbagliata, cosi'
        // continuare a provare non serve a niente.
        $blocco = $email !== '' ? TentativiAccesso::blocco($email, $ip) : null;

        if ($blocco !== null) {
            $_SESSION['login_error'] = TentativiAccesso::messaggio($blocco);
            $_SESSION['login_unverified'] = false;
            $_SESSION['login_email'] = mb_substr($email, 0, 190);

            header('Location: /login');
            exit;
        }

        if ($email === '' || $password === '' || !Auth::attempt($email, $password)) {
            $contato = $email !== '' && $password !== '' && Auth::failureReason() === Auth::FAILURE_CREDENTIALS;

            if ($contato) {
                TentativiAccesso::registraErrore($email, $ip);
            }

            // Il motivo si puo' dettagliare solo quando la password era giusta:
            // altrimenti si direbbe a un estraneo quali indirizzi sono registrati.
            [$message, $unverified] = match (Auth::failureReason()) {
                Auth::FAILURE_UNVERIFIED => [
                    'Devi confermare il tuo indirizzo email prima di accedere.',
                    true,
                ],
                Auth::FAILURE_INACTIVE => [
                    'Questo account è disattivato: contatta chi gestisce la piattaforma.',
                    false,
                ],
                Auth::FAILURE_CANCELLAZIONE => [
                    'Hai chiesto la cancellazione dei tuoi dati: l’accesso è chiuso. Per qualunque domanda scrivi a chi gestisce la piattaforma.',
                    false,
                ],
                // Una password sbagliata: dalla terza l'avviso dice quanti
                // tentativi restano, alla quinta che l'account e' bloccato.
                default => [$contato ? TentativiAccesso::avvisoErrore($email, $ip) : 'Email o password non corretti.', false],
            };

            $_SESSION['login_error'] = $message;
            $_SESSION['login_unverified'] = $unverified;
            // L'email scritta resta nel campo (24/11): dopo una password
            // sbagliata si riscrive solo quella.
            $_SESSION['login_email'] = mb_substr($email, 0, 190);
            // Email o password sbagliate (24/11): i due campi si segnano come
            // non validi per i lettori di schermo. Gli altri motivi (account
            // da confermare, disattivato) non dicono che i campi siano sbagliati.
            $_SESSION['login_credenziali'] = !in_array(Auth::failureReason(), [Auth::FAILURE_UNVERIFIED, Auth::FAILURE_INACTIVE, Auth::FAILURE_CANCELLAZIONE], true);

            header('Location: /login');
            exit;
        }

        TentativiAccesso::azzera($email);

        // Il saluto «Che bello rivederti, Marta! 🌸» (08/10, chiesto da Elena):
        // solo agli studenti, a ogni accesso tranne il primo in assoluto, che
        // ha il video di benvenuto, e tranne quando c'e' una password
        // temporanea da cambiare. Si annota qui il nome; lo mostra, una volta
        // sola, la prima pagina che si apre. Una frase senza genere, scelta
        // di Elena: Pistacchio non sa se dire «bentornata» o «bentornato».
        //
        // «Ha il video da vedere» si chiede come lo chiede il cancello del
        // video (Auth::guardSession): non solo se non l'ha ancora visto, ma
        // se un video c'e'. Senza video configurato nessuno lo vede mai, e
        // chi e' arrivato dopo la migrazione della 0112 restava per sempre
        // «da accogliere» e senza saluto (Elena, 08/10: Carlo, Lucia...).
        $videoAdesso = Auth::welcomePending() && Welcome::configurato();

        // E non al primo accesso (08/10): chi entra per la prima volta passa
        // dalla pagina «Primo accesso», e un «Che bello rivederti» li' non ha
        // senso.
        if (Auth::hasRole('studente') && !$videoAdesso && !Auth::mustChangePassword() && !Auth::primoAccessoPending()) {
            $_SESSION['saluto'] = (string) (UserModel::find((int) Auth::id())['first_name'] ?? '');
        }

        // La pagina che si era chiesta prima dell'accesso, per esempio il
        // corso dal collegamento di un'email (06/11); se no, «I miei corsi».
        // Primo accesso, password da cambiare e video di benvenuto passano
        // comunque prima: li impone ogni pagina.
        header('Location: ' . (Auth::destinazioneDopoAccesso() ?? '/'));
        exit;
    }

    public function logout(array $params = []): void
    {
        Auth::logout();
        header('Location: /login');
        exit;
    }
}
