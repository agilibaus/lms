<?php

declare(strict_types=1);

/**
 * Invia le risposte a un questionario come farebbe lo studente, in un
 * processo a parte: l'invio finisce con un redirect, cioe' con un exit.
 * Stampa le letture fatte e l'errore mostrato, se c'e'.
 *
 *   php tests/aiuti/invia_questionario.php <quiz> <studente> '<json delle risposte>'
 */

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../../config/config.php';
require __DIR__ . '/query_contate.php';

[, $quiz, $studente, $risposte] = $argv;
$_SESSION = ['user_id' => (int) $studente, 'user_role' => 'studente', 'user_name' => 'Prova', 'user_email' => 'prova@esempio.invalid'];
$_POST = ['answers' => json_decode($risposte, true)];
$contata = installaContatore(true);

register_shutdown_function(static function () use ($contata): void {
    echo json_encode(['letture' => $contata->letture, 'errore' => $_SESSION['flash_error'] ?? null]);
});

(new App\Controllers\QuizController())->submit(['id' => $quiz]);
