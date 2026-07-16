<?php
/**
 * sessione.php — avvio centralizzato della sessione PHP
 * ---------------------------------------------------------------
 * Sia gli endpoint API (via common.php) sia le pagine dell'area
 * riservata (login.php, index.php) devono aprire LA STESSA sessione
 * con LE STESSE opzioni, altrimenti leggerebbero cookie diversi e
 * l'admin loggato via API non risulterebbe loggato nelle pagine.
 * Centralizzare qui l'avvio evita queste incongruenze.
 *
 * Opzioni di sicurezza applicate:
 *  - cookie_httponly: il cookie di sessione NON è leggibile da
 *    JavaScript (mitiga il furto di sessione tramite XSS);
 *  - cookie_samesite=Lax: il cookie non viene inviato nelle
 *    richieste cross-site "pericolose" (mitiga il CSRF);
 *  - use_strict_mode: il server rifiuta gli id di sessione che
 *    non ha generato lui (previene la session fixation).
 */

/**
 * Avvia la sessione se non è già attiva (idempotente: chiamarla
 * più volte non provoca errori né avvii multipli).
 */
function avviaSessione(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}
