<?php
/**
 * API RESTful — risorsa: PRENOTAZIONI E RICHIESTE
 * ---------------------------------------------------------------
 * Endpoint: /api/prenotazioni.php
 *
 *   GET    /api/prenotazioni.php?codice=A1B2C3D4
 *              -> il cliente ritrova la propria prenotazione
 *                 o richiesta (pubblico)
 *   GET    /api/prenotazioni.php[?id_immobile=5]
 *              -> elenco completo, filtrabile          [solo admin]
 *   POST   /api/prenotazioni.php
 *              -> nuova prenotazione (immobile 'breve') o richiesta
 *                 di contatto ('lungo') — azione pubblica principale
 *   PUT    /api/prenotazioni.php?id=7
 *              -> cambia stato (conferma/annulla)      [solo admin]
 *   DELETE /api/prenotazioni.php?id=7
 *              -> elimina definitivamente              [solo admin]
 *
 * Tutte le richieste e le risposte sono in formato JSON.
 */

require_once __DIR__ . '/common.php';

try {
    // Istanziazione DENTRO il try: un errore di connessione al
    // database diventa un 500 JSON pulito (gestisciEccezione).
    $modelloPrenotazione = new Prenotazione();

    switch ($_SERVER['REQUEST_METHOD']) {

        // ============================================================
        // GET — LETTURA
        // ============================================================
        case 'GET':
            // Ramo PUBBLICO: ricerca per codice. Il codice casuale
            // (8 caratteri, ~4 miliardi di combinazioni) funge da
            // "chiave di accesso" alla singola prenotazione.
            if (isset($_GET['codice'])) {
                $prenotazione = $modelloPrenotazione->getPerCodice((string) $_GET['codice']);

                if ($prenotazione === null) {
                    rispondi(404, ['errore' => 'Nessuna prenotazione trovata con questo codice.']);
                }
                rispondi(200, $prenotazione);
            }

            // Ramo RISERVATO: elenco completo per l'area admin,
            // con filtro facoltativo ?id_immobile=N
            richiediAutenticazione();

            $idImmobile = null;
            if (isset($_GET['id_immobile'])) {
                $idImmobile = filter_var($_GET['id_immobile'], FILTER_VALIDATE_INT);
                if ($idImmobile === false || $idImmobile < 1) {
                    rispondi(400, ['errore' => "Parametro 'id_immobile' non valido."]);
                }
            }
            rispondi(200, $modelloPrenotazione->getTutte($idImmobile));

        // ============================================================
        // POST — CREAZIONE (pubblica)
        // Corpo JSON atteso, immobile 'breve':
        //   { "id_immobile": 1, "nome_cliente": "...",
        //     "email_cliente": "...", "check_in": "2026-08-01",
        //     "check_out": "2026-08-06", "ospiti": 2 }
        // Immobile 'lungo':
        //   { "id_immobile": 6, "nome_cliente": "...",
        //     "email_cliente": "...", "messaggio": "..." }
        // ============================================================
        case 'POST':
            $corpo  = leggiCorpoJson();
            $creata = $modelloPrenotazione->crea($corpo);

            // 201 Created + il codice che il cliente conserverà
            rispondi(201, $creata);

        // ============================================================
        // PUT — MODIFICA dello stato (riservata agli amministratori)
        // Corpo JSON: { "stato": "in_attesa"|"confermata"|"annullata" }
        // ============================================================
        case 'PUT':
            richiediAutenticazione();
            richiediCsrf();

            $id    = parametroId();
            $corpo = leggiCorpoJson();
            $stato = (string) ($corpo['stato'] ?? '');

            $aggiornata = $modelloPrenotazione->cambiaStato($id, $stato);
            if ($aggiornata === null) {
                rispondi(404, ['errore' => 'Prenotazione non trovata.']);
            }
            rispondi(200, $aggiornata);

        // ============================================================
        // DELETE — CANCELLAZIONE definitiva (riservata agli admin)
        // ============================================================
        case 'DELETE':
            richiediAutenticazione();
            richiediCsrf();

            if (!$modelloPrenotazione->elimina(parametroId())) {
                rispondi(404, ['errore' => 'Prenotazione non trovata.']);
            }
            rispondi(200, ['messaggio' => 'Prenotazione eliminata con successo.']);

        // ============================================================
        default:
            header('Allow: GET, POST, PUT, DELETE');
            rispondi(405, ['errore' => 'Metodo non consentito.']);
    }
} catch (Throwable $e) {
    gestisciEccezione($e);
}
