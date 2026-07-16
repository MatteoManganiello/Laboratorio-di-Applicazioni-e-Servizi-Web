<?php
/**
 * API RESTful — risorsa: IMMOBILI
 * ---------------------------------------------------------------
 * Endpoint: /api/immobili.php
 *
 * Il routing si basa sul metodo HTTP ($_SERVER['REQUEST_METHOD']),
 * usato in modo semantico come richiesto dai vincoli REST:
 *
 *   GET    /api/immobili.php             -> ricerca annunci (pubblico)
 *          filtri opzionali in query string:
 *            contratto=breve|lungo   citta=...   prezzo_max=...
 *            camere_min=...          ospiti=...
 *            servizi=wifi,piscina    check_in=... check_out=...
 *   GET    /api/immobili.php?id=5        -> dettaglio (pubblico)
 *   POST   /api/immobili.php             -> nuovo annuncio  [solo admin]
 *   PUT    /api/immobili.php?id=5        -> modifica        [solo admin]
 *   DELETE /api/immobili.php?id=5        -> eliminazione    [solo admin]
 *
 * Tutte le richieste e le risposte sono in formato JSON.
 * Codici di stato usati: 200, 201, 400, 401, 403, 404, 405, 500.
 */

require_once __DIR__ . '/common.php';

try {
    // L'istanziazione del modello (che apre la connessione PDO) è
    // DENTRO il try: un errore di connessione al database diventa
    // un 500 JSON pulito tramite gestisciEccezione().
    $modelloImmobile = new Immobile();

    // ----- ROUTING sul metodo HTTP della richiesta ------------------
    switch ($_SERVER['REQUEST_METHOD']) {

        // ============================================================
        // GET — LETTURA (pubblica)
        // ============================================================
        case 'GET':
            // Dettaglio singolo annuncio: /api/immobili.php?id=N
            if (isset($_GET['id'])) {
                $immobile = $modelloImmobile->getPerId(parametroId());

                if ($immobile === null) {
                    rispondi(404, ['errore' => 'Immobile non trovato.']);
                }
                rispondi(200, $immobile);
            }

            // Ricerca con filtri: si passano i parametri grezzi della
            // query string; la validazione avviene nella classe.
            $filtri = [
                'contratto'  => $_GET['contratto']  ?? '',
                'citta'      => $_GET['citta']      ?? '',
                'prezzo_max' => $_GET['prezzo_max'] ?? '',
                'camere_min' => $_GET['camere_min'] ?? '',
                'ospiti'     => $_GET['ospiti']     ?? '',
                'check_in'   => $_GET['check_in']   ?? '',
                'check_out'  => $_GET['check_out']  ?? '',
                // i servizi arrivano come lista separata da virgole
                'servizi'    => isset($_GET['servizi']) && $_GET['servizi'] !== ''
                    ? explode(',', (string) $_GET['servizi'])
                    : [],
            ];
            rispondi(200, $modelloImmobile->getTutti($filtri));

        // ============================================================
        // POST — CREAZIONE (riservata agli amministratori)
        // ============================================================
        case 'POST':
            richiediAutenticazione();
            richiediCsrf();

            $corpo  = leggiCorpoJson();
            $creato = $modelloImmobile->crea($corpo, (int) $_SESSION['utente']['id']);

            rispondi(201, $creato); // 201 Created

        // ============================================================
        // PUT — MODIFICA (riservata agli amministratori)
        // Semantica PUT: sostituzione completa della risorsa.
        // ============================================================
        case 'PUT':
            richiediAutenticazione();
            richiediCsrf();

            $id    = parametroId();
            $corpo = leggiCorpoJson();

            $aggiornato = $modelloImmobile->aggiorna($id, $corpo);
            if ($aggiornato === null) {
                rispondi(404, ['errore' => 'Immobile non trovato.']);
            }
            rispondi(200, $aggiornato);

        // ============================================================
        // DELETE — CANCELLAZIONE (riservata agli amministratori)
        // ============================================================
        case 'DELETE':
            richiediAutenticazione();
            richiediCsrf();

            if (!$modelloImmobile->elimina(parametroId())) {
                rispondi(404, ['errore' => 'Immobile non trovato.']);
            }
            rispondi(200, ['messaggio' => 'Annuncio eliminato con successo.']);

        // ============================================================
        default:
            header('Allow: GET, POST, PUT, DELETE');
            rispondi(405, ['errore' => 'Metodo non consentito.']);
    }
} catch (Throwable $e) {
    gestisciEccezione($e);
}
