<?php
/**
 * admin/login.php — pagina di login dell'area riservata
 * ---------------------------------------------------------------
 * Server-side: se un amministratore è GIÀ autenticato in sessione
 * viene rimandato subito alla dashboard, senza rimostrargli il form.
 * Il form non fa un POST classico: invia le credenziali all'API
 * /api/auth.php con fetch() (vedi in fondo), coerentemente con
 * l'architettura del progetto (consumo delle API via JavaScript).
 */

require_once __DIR__ . '/../includes/sessione.php';
avviaSessione();

// Guardia lato server basata su $_SESSION: già loggato -> dashboard
if (isset($_SESSION['utente'])) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Accesso Area Riservata · Gestione Eventi</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="pagina-login">

    <main class="card-login">
        <h1>Area Riservata</h1>
        <p class="sottotitolo">Accedi per gestire eventi e prenotazioni.</p>

        <!-- novalidate: la validazione la gestiamo noi via JS/API,
             ma i type/required restano per accessibilità e UX -->
        <form id="form-login" novalidate>
            <div class="campo">
                <label for="username">Nome utente</label>
                <input type="text" id="username" name="username"
                       autocomplete="username" required autofocus>
            </div>

            <div class="campo">
                <label for="password">Password</label>
                <input type="password" id="password" name="password"
                       autocomplete="current-password" required>
            </div>

            <!-- role=alert: gli screen reader annunciano l'errore appena compare -->
            <p id="errore-login" class="messaggio-errore" role="alert" hidden></p>

            <button type="submit" id="btn-accedi">Accedi</button>
        </form>

        <p class="credenziali-demo">
            Demo: <strong>admin</strong> / <strong>admin123</strong>
        </p>
    </main>

    <script>
    /**
     * Gestione del login via fetch + async/await verso /api/auth.php.
     */
    const form    = document.getElementById('form-login');
    const boxErr  = document.getElementById('errore-login');
    const bottone = document.getElementById('btn-accedi');

    // Mostra un messaggio d'errore accessibile
    function mostraErrore(testo) {
        boxErr.textContent = testo;
        boxErr.hidden = false;
    }

    form.addEventListener('submit', async (evento) => {
        // Evita l'invio classico del form (ricarica di pagina)
        evento.preventDefault();
        boxErr.hidden = true;
        bottone.disabled = true;
        bottone.textContent = 'Accesso in corso…';

        try {
            const risposta = await fetch('../api/auth.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    username: form.username.value.trim(),
                    password: form.password.value,
                }),
            });

            const dati = await risposta.json();

            if (!risposta.ok) {
                // 400/401: mostra il messaggio restituito dall'API
                mostraErrore(dati.errore || 'Accesso non riuscito.');
                return;
            }

            // Login riuscito: la sessione è impostata dal server,
            // si passa alla dashboard.
            window.location.href = 'index.php';
        } catch (err) {
            // Errore di rete o server irraggiungibile
            mostraErrore('Impossibile contattare il server. Riprova.');
        } finally {
            bottone.disabled = false;
            bottone.textContent = 'Accedi';
        }
    });
    </script>
</body>
</html>
