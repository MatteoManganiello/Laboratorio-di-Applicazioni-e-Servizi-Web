<?php
/**
 * admin/index.php — dashboard dell'area riservata
 * ---------------------------------------------------------------
 * Server-side: GUARDIA di sessione. Se nessun amministratore è
 * autenticato in $_SESSION, si viene rimandati alla pagina di login
 * PRIMA di produrre qualsiasi output (è la protezione richiesta
 * dalla traccia per l'area riservata).
 *
 * La struttura HTML è solo il "guscio": tutti i dati (eventi e
 * prenotazioni) vengono caricati dinamicamente via fetch dalle API
 * (assets/app.js). Il token CSRF, necessario alle operazioni di
 * scrittura, viene passato al JavaScript tramite un <meta>.
 */

require_once __DIR__ . '/../includes/autoload.php';
require_once __DIR__ . '/../includes/sessione.php';
avviaSessione();

// Guardia: nessun admin loggato -> alla pagina di login
if (!isset($_SESSION['utente'])) {
    header('Location: login.php');
    exit;
}

// Token CSRF per le scritture (generato alla prima richiesta)
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$utente     = $_SESSION['utente'];
$tokenCsrf  = $_SESSION['csrf'];

/**
 * Escapa una stringa per l'inserimento sicuro nell'HTML,
 * neutralizzando eventuali caratteri speciali (difesa da XSS).
 */
function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Il token CSRF viaggia in un meta: app.js lo leggerà e lo
         invierà nell'intestazione X-CSRF-Token delle scritture -->
    <meta name="csrf-token" content="<?= h($tokenCsrf) ?>">
    <title>Dashboard · Gestione Eventi</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="pagina-admin">

    <header class="barra-superiore">
        <div class="barra-contenuto">
            <h1>Gestione Eventi</h1>
            <div class="utente-info">
                <span>Ciao, <strong><?= h($utente['nome_completo']) ?></strong></span>
                <button id="btn-logout" class="btn btn-secondario">Esci</button>
            </div>
        </div>
    </header>

    <main class="contenitore">

        <!-- Navigazione a schede tra Eventi e Prenotazioni -->
        <nav class="tab-nav" role="tablist" aria-label="Sezioni">
            <button class="tab attiva" role="tab" aria-selected="true"
                    data-sezione="eventi">Eventi</button>
            <button class="tab" role="tab" aria-selected="false"
                    data-sezione="prenotazioni">Prenotazioni</button>
        </nav>

        <!-- ============ SEZIONE EVENTI ============ -->
        <section id="sezione-eventi" class="sezione" role="tabpanel">
            <div class="intestazione-sezione">
                <h2>Eventi</h2>
                <button id="btn-nuovo-evento" class="btn btn-primario">
                    + Nuovo evento
                </button>
            </div>

            <!-- Area di stato: caricamento / errori / lista vuota -->
            <p id="stato-eventi" class="stato" aria-live="polite">Caricamento…</p>

            <div id="lista-eventi" class="griglia-eventi"></div>
        </section>

        <!-- ============ SEZIONE PRENOTAZIONI ============ -->
        <section id="sezione-prenotazioni" class="sezione" role="tabpanel" hidden>
            <div class="intestazione-sezione">
                <h2>Prenotazioni</h2>
                <label class="filtro-evento">
                    Filtra per evento:
                    <select id="filtro-evento">
                        <option value="">Tutti gli eventi</option>
                    </select>
                </label>
            </div>

            <p id="stato-prenotazioni" class="stato" aria-live="polite">Caricamento…</p>

            <div class="tabella-wrapper">
                <table id="tabella-prenotazioni" class="tabella">
                    <thead>
                        <tr>
                            <th>Codice</th>
                            <th>Evento</th>
                            <th>Cliente</th>
                            <th>Email</th>
                            <th>Posti</th>
                            <th>Stato</th>
                            <th>Azioni</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </main>

    <!-- ============ MODALE: form crea/modifica evento ============ -->
    <!-- aria-hidden gestito da JS; il dialog è nascosto di default -->
    <div id="modale-evento" class="modale" hidden>
        <div class="modale-contenuto" role="dialog" aria-modal="true"
             aria-labelledby="titolo-modale">
            <h2 id="titolo-modale">Nuovo evento</h2>

            <form id="form-evento" novalidate>
                <!-- id nascosto: valorizzato in fase di modifica -->
                <input type="hidden" id="evento-id">

                <div class="campo">
                    <label for="evento-titolo">Titolo</label>
                    <input type="text" id="evento-titolo" required
                           minlength="3" maxlength="150">
                </div>

                <div class="campo">
                    <label for="evento-luogo">Luogo</label>
                    <input type="text" id="evento-luogo" required
                           minlength="3" maxlength="150">
                </div>

                <div class="campo">
                    <label for="evento-descrizione">Descrizione</label>
                    <textarea id="evento-descrizione" rows="3"></textarea>
                </div>

                <div class="riga-campi">
                    <div class="campo">
                        <label for="evento-data">Data e ora</label>
                        <input type="datetime-local" id="evento-data" required>
                    </div>
                    <div class="campo">
                        <label for="evento-posti">Posti totali</label>
                        <input type="number" id="evento-posti" required min="1">
                    </div>
                    <div class="campo">
                        <label for="evento-prezzo">Prezzo (€)</label>
                        <input type="number" id="evento-prezzo" min="0" step="0.01" value="0">
                    </div>
                </div>

                <p id="errore-evento" class="messaggio-errore" role="alert" hidden></p>

                <div class="azioni-modale">
                    <button type="button" id="btn-annulla-evento"
                            class="btn btn-secondario">Annulla</button>
                    <button type="submit" id="btn-salva-evento"
                            class="btn btn-primario">Salva</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Area notifiche "toast" (feedback delle operazioni) -->
    <div id="toast" class="toast" role="status" aria-live="polite" hidden></div>

    <script src="assets/app.js"></script>
</body>
</html>
