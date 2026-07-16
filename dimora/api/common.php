<?php
/**
 * common.php — bootstrap condiviso da tutti gli endpoint API
 * ---------------------------------------------------------------
 * Ogni endpoint (eventi.php, prenotazioni.php, ...) include questo
 * file per ottenere:
 *   1. l'autoloader delle classi;
 *   2. la sessione PHP (per riconoscere l'admin loggato);
 *   3. l'intestazione Content-Type: application/json;
 *   4. le funzioni di utilità per rispondere in JSON.
 */

require_once __DIR__ . '/../includes/autoload.php';
require_once __DIR__ . '/../includes/sessione.php';

// Avvio della sessione (opzioni di sicurezza centralizzate in
// includes/sessione.php, condivise con le pagine dell'area riservata)
avviaSessione();

// Tutte le risposte di questi endpoint sono JSON in UTF-8
header('Content-Type: application/json; charset=utf-8');

/**
 * Invia la risposta JSON al client e TERMINA lo script.
 *
 * @param int   $statoHttp codice di stato HTTP (200, 201, 400, ...)
 * @param array $dati      payload da serializzare in JSON
 */
function rispondi(int $statoHttp, array $dati): void
{
    // http_response_code() imposta la riga di stato della risposta
    http_response_code($statoHttp);

    // JSON_UNESCAPED_UNICODE: le lettere accentate restano leggibili;
    // JSON_PRETTY_PRINT: output indentato, comodo in fase di sviluppo
    echo json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/**
 * Legge e decodifica il corpo JSON della richiesta (POST/PUT).
 * In caso di JSON assente o malformato risponde 400 e termina.
 *
 * @return array il corpo della richiesta come array associativo
 */
function leggiCorpoJson(): array
{
    // php://input è il flusso grezzo del corpo della richiesta HTTP
    $grezzo = file_get_contents('php://input');

    // json_decode con secondo parametro true -> array associativi
    $dati = json_decode($grezzo, true);

    if (!is_array($dati)) {
        rispondi(400, ['errore' => 'Il corpo della richiesta deve essere JSON valido.']);
    }

    return $dati;
}

/**
 * Estrae e valida il parametro ?id=N dalla query string.
 * Risponde 400 e termina se assente o non valido.
 *
 * Nota REST: in un'API con URL "puliti" l'id starebbe nel percorso
 * (/api/eventi/5). Senza configurare l'URL rewriting del server,
 * la query string è l'equivalente più semplice e portabile.
 */
function parametroId(): int
{
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

    if ($id === false || $id === null || $id < 1) {
        rispondi(400, ['errore' => "Parametro 'id' mancante o non valido."]);
    }

    return $id;
}

/**
 * Indica se nella sessione corrente c'è un amministratore loggato.
 */
function utenteAutenticato(): bool
{
    return isset($_SESSION['utente']) && is_array($_SESSION['utente']);
}

/**
 * "Guardia" per le operazioni riservate: se nessun admin è loggato
 * risponde 401 Unauthorized e termina lo script.
 * Da chiamare all'inizio di ogni ramo protetto (POST/PUT/DELETE).
 */
function richiediAutenticazione(): void
{
    if (!utenteAutenticato()) {
        rispondi(401, ['errore' => 'Autenticazione richiesta: effettuare il login.']);
    }
}

/**
 * Restituisce il token CSRF della sessione, generandolo alla prima
 * richiesta. Il token è un valore casuale segreto, noto solo al
 * server e alla pagina dell'area riservata a cui è stato consegnato.
 *
 * Il cookie SameSite=Lax già blocca gran parte delle richieste
 * cross-site; il token CSRF aggiunge una seconda barriera: un sito
 * malevolo non può conoscerlo, quindi non può forgiare richieste di
 * scrittura valide a nome dell'admin loggato.
 */
function tokenCsrf(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/**
 * "Guardia" CSRF per le operazioni di scrittura riservate: verifica
 * che l'intestazione X-CSRF-Token della richiesta coincida con il
 * token in sessione. In caso contrario risponde 403 e termina.
 *
 * Da chiamare, dopo richiediAutenticazione(), nei rami POST/PUT/DELETE
 * riservati agli amministratori. NON si applica alla prenotazione
 * pubblica (che non gode di alcun privilegio da abusare).
 */
function richiediCsrf(): void
{
    // I nomi di intestazione arrivano in $_SERVER come HTTP_*, maiuscoli
    // e con i trattini convertiti in underscore.
    $inviato  = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $atteso   = $_SESSION['csrf'] ?? '';

    // hash_equals confronta le stringhe in tempo costante (evita i
    // timing attack) e non solleva errori se una delle due è vuota.
    if ($atteso === '' || !hash_equals($atteso, $inviato)) {
        rispondi(403, ['errore' => 'Token CSRF mancante o non valido.']);
    }
}

/**
 * Gestione centralizzata delle eccezioni per gli endpoint.
 * Traduce le eccezioni in risposte JSON con il corretto codice HTTP:
 *  - EccezioneDominio -> codice suggerito dal dominio (400/404/409...)
 *  - qualunque altro Throwable -> 500, SENZA esporre dettagli interni
 *    (il messaggio reale finisce solo nel log del server).
 */
function gestisciEccezione(Throwable $e): void
{
    if ($e instanceof EccezioneDominio) {
        $risposta = ['errore' => $e->getMessage()];
        if ($e->getDettagli() !== []) {
            $risposta['dettagli'] = $e->getDettagli();
        }
        rispondi($e->getStatoHttp(), $risposta);
    }

    error_log('Errore API: ' . $e->getMessage());
    rispondi(500, ['errore' => 'Errore interno del server.']);
}
