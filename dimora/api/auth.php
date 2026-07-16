<?php
/**
 * API RESTful — risorsa: AUTENTICAZIONE (sessione admin)
 * ---------------------------------------------------------------
 * Endpoint: /api/auth.php
 *
 *   GET    /api/auth.php  -> stato della sessione corrente
 *                           { autenticato: bool, utente?, csrf_token? }
 *   POST   /api/auth.php  -> login  (corpo JSON: {username, password})
 *   DELETE /api/auth.php  -> logout (distrugge la sessione)
 *
 * Gestisce esclusivamente la sessione: verifica le credenziali con
 * la classe Utente, memorizza l'autenticazione in $_SESSION e
 * consegna al client il token CSRF da usare nelle scritture.
 */

require_once __DIR__ . '/common.php';

try {
    switch ($_SERVER['REQUEST_METHOD']) {

        // ============================================================
        // GET — stato della sessione
        // La pagina di login lo usa per rimbalzare subito in dashboard
        // un admin già autenticato; la dashboard per recuperare i
        // propri dati e il token CSRF.
        // ============================================================
        case 'GET':
            if (!utenteAutenticato()) {
                rispondi(200, ['autenticato' => false]);
            }
            rispondi(200, [
                'autenticato' => true,
                'utente'      => $_SESSION['utente'],
                'csrf_token'  => tokenCsrf(),
            ]);

        // ============================================================
        // POST — loginhttps://imgur.com/j5SB9N0.png
        // ============================================================
        case 'POST':
            $corpo    = leggiCorpoJson();
            $username = trim((string) ($corpo['username'] ?? ''));
            $password = (string) ($corpo['password'] ?? '');

            if ($username === '' || $password === '') {
                rispondi(400, ['errore' => 'Username e password sono obbligatori.']);
            }

            $utente = (new Utente())->verificaCredenziali($username, $password);

            // Credenziali errate: 401. Si restituisce un messaggio
            // generico, senza rivelare se è sbagliato lo username o
            // la password (nessun indizio utile a un attaccante).
            if ($utente === null) {
                rispondi(401, ['errore' => 'Credenziali non valide.']);
            }

            // Login riuscito: si rigenera l'id di sessione PRIMA di
            // salvare i dati (difesa contro la session fixation: un
            // eventuale id noto all'attaccante viene invalidato).
            session_regenerate_id(true);

            $_SESSION['utente'] = $utente;

            rispondi(200, [
                'autenticato' => true,
                'utente'      => $utente,
                'csrf_token'  => tokenCsrf(),
            ]);

        // ============================================================
        // DELETE — logout
        // ============================================================
        case 'DELETE':
            // Svuota i dati di sessione e distrugge sia la sessione
            // lato server sia il relativo cookie lato client.
            $_SESSION = [];

            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(
                    session_name(), '', time() - 42000,
                    $p['path'], $p['domain'], $p['secure'], $p['httponly']
                );
            }
            session_destroy();

            rispondi(200, ['messaggio' => 'Logout effettuato.']);

        // ============================================================
        default:
            header('Allow: GET, POST, DELETE');
            rispondi(405, ['errore' => 'Metodo non consentito.']);
    }
} catch (Throwable $e) {
    gestisciEccezione($e);
}
