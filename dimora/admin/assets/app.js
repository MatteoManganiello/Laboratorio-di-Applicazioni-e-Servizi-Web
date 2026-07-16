/* ==========================================================================
   app.js — logica della dashboard dell'area riservata
   --------------------------------------------------------------------------
   Consuma le API RESTful del progetto con fetch() e async/await.
   Le operazioni di scrittura inviano il token CSRF (letto dal <meta>)
   nell'intestazione X-CSRF-Token, come richiesto dal server.
   ========================================================================== */

'use strict';

// Percorso base delle API (relativo a /admin/)
const API = '../api';

// Token CSRF stampato dal server nel <meta name="csrf-token">
const CSRF = document.querySelector('meta[name="csrf-token"]').content;

/* --------------------------------------------------------------------------
   Utility di rete
   -------------------------------------------------------------------------- */

/**
 * Wrapper attorno a fetch che:
 *  - serializza il corpo in JSON e imposta gli header giusti;
 *  - allega il token CSRF alle richieste di scrittura;
 *  - decodifica la risposta JSON;
 *  - su 401 (sessione scaduta) rimanda al login;
 *  - lancia un Error con il messaggio dell'API sugli altri stati != 2xx.
 *
 * @param {string} risorsa  es. '/eventi.php'
 * @param {object} opzioni  { method, body }
 * @returns {Promise<any>}  il JSON della risposta
 */
async function chiamaApi(risorsa, opzioni = {}) {
    const metodo = opzioni.method || 'GET';
    const headers = {};

    // Il corpo, se presente, viaggia come JSON
    if (opzioni.body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    // Le scritture richiedono il token CSRF
    if (['POST', 'PUT', 'DELETE'].includes(metodo)) {
        headers['X-CSRF-Token'] = CSRF;
    }

    const risposta = await fetch(API + risorsa, {
        method: metodo,
        headers,
        body: opzioni.body !== undefined ? JSON.stringify(opzioni.body) : undefined,
    });

    // Sessione scaduta o assente: torna al login
    if (risposta.status === 401) {
        window.location.href = 'login.php';
        throw new Error('Sessione scaduta.');
    }

    // 204 o corpo vuoto: nessun JSON da decodificare
    const testo = await risposta.text();
    const dati = testo ? JSON.parse(testo) : null;

    if (!risposta.ok) {
        // Costruisce un messaggio leggibile, includendo i dettagli di
        // validazione se presenti (campo => messaggio)
        let messaggio = (dati && dati.errore) || 'Operazione non riuscita.';
        if (dati && dati.dettagli) {
            messaggio += '\n• ' + Object.values(dati.dettagli).join('\n• ');
        }
        throw new Error(messaggio);
    }

    return dati;
}

/* --------------------------------------------------------------------------
   Utility di interfaccia
   -------------------------------------------------------------------------- */

// Riferimenti agli elementi usati di frequente
const el = (id) => document.getElementById(id);

/** Escapa il testo prima di inserirlo nell'HTML (difesa da XSS). */
function esc(valore) {
    const div = document.createElement('div');
    div.textContent = valore ?? '';
    return div.innerHTML;
}

/** Formatta una data 'YYYY-MM-DD HH:MM:SS' in formato italiano leggibile. */
function formattaData(sql) {
    // Si sostituisce lo spazio con 'T' per un parsing affidabile
    const d = new Date(sql.replace(' ', 'T'));
    return d.toLocaleString('it-IT', {
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
}

/** Formatta un prezzo numerico in euro (o "Gratuito" se 0). */
function formattaPrezzo(prezzo) {
    return prezzo > 0 ? `€ ${prezzo.toFixed(2)}` : 'Gratuito';
}

/** Mostra una notifica temporanea (toast) di successo o errore. */
let timerToast = null;
function toast(messaggio, tipo = 'successo') {
    const box = el('toast');
    box.textContent = messaggio;
    box.className = `toast toast-${tipo}`;
    box.hidden = false;
    clearTimeout(timerToast);
    timerToast = setTimeout(() => { box.hidden = true; }, 3500);
}

/* ==========================================================================
   SEZIONE EVENTI (CRUD)
   ========================================================================== */

// Cache locale degli eventi (serve anche a popolare il filtro prenotazioni)
let eventiCorrenti = [];

/** Carica e mostra tutti gli eventi. */
async function caricaEventi() {
    const stato = el('stato-eventi');
    const lista = el('lista-eventi');
    stato.hidden = false;
    stato.textContent = 'Caricamento…';
    lista.innerHTML = '';

    try {
        eventiCorrenti = await chiamaApi('/eventi.php');

        if (eventiCorrenti.length === 0) {
            stato.textContent = 'Nessun evento presente. Creane uno con "+ Nuovo evento".';
            return;
        }
        stato.hidden = true;
        eventiCorrenti.forEach((evento) => lista.appendChild(creaCardEvento(evento)));
        aggiornaFiltroEventi();
    } catch (err) {
        stato.textContent = 'Errore nel caricamento degli eventi.';
        toast(err.message, 'errore');
    }
}

/** Costruisce l'elemento DOM di una scheda evento. */
function creaCardEvento(evento) {
    const card = document.createElement('article');
    card.className = 'card-evento';

    // Badge dei posti disponibili (o "Esaurito")
    const esaurito = evento.posti_disponibili <= 0;
    const badgePosti = esaurito
        ? '<span class="badge badge-esaurito">Esaurito</span>'
        : `<span class="badge badge-posti">${evento.posti_disponibili} posti liberi</span>`;

    const badgePrezzo = evento.prezzo > 0
        ? ''
        : '<span class="badge badge-gratuito">Gratuito</span>';

    card.innerHTML = `
        <h3>${esc(evento.titolo)}</h3>
        <div class="meta">
            <span>📍 ${esc(evento.luogo)}</span>
            <span>🗓️ ${formattaData(evento.data_evento)}</span>
            <span>🎟️ ${esc(formattaPrezzo(evento.prezzo))} · capienza ${evento.posti_totali}</span>
        </div>
        <div>${badgePosti} ${badgePrezzo}</div>
        <div class="azioni">
            <button class="btn btn-secondario btn-piccolo" data-azione="modifica">Modifica</button>
            <button class="btn btn-pericolo btn-piccolo" data-azione="elimina">Elimina</button>
        </div>
    `;

    // Collega i pulsanti alle azioni
    card.querySelector('[data-azione="modifica"]')
        .addEventListener('click', () => apriModaleEvento(evento));
    card.querySelector('[data-azione="elimina"]')
        .addEventListener('click', () => eliminaEvento(evento));

    return card;
}

/** Elimina un evento previa conferma. */
async function eliminaEvento(evento) {
    if (!confirm(`Eliminare l'evento "${evento.titolo}"?\nVerranno rimosse anche le sue prenotazioni.`)) {
        return;
    }
    try {
        await chiamaApi(`/eventi.php?id=${evento.id}`, { method: 'DELETE' });
        toast('Evento eliminato.');
        await caricaEventi();
    } catch (err) {
        toast(err.message, 'errore');
    }
}

/* --- Modale crea/modifica evento ---------------------------------------- */

/** Apre la modale; con un evento passato entra in modalità "modifica". */
function apriModaleEvento(evento = null) {
    el('errore-evento').hidden = true;
    el('form-evento').reset();

    if (evento) {
        el('titolo-modale').textContent = 'Modifica evento';
        el('evento-id').value = evento.id;
        el('evento-titolo').value = evento.titolo;
        el('evento-luogo').value = evento.luogo;
        el('evento-descrizione').value = evento.descrizione || '';
        // datetime-local vuole 'YYYY-MM-DDTHH:MM': si taglia la data SQL
        el('evento-data').value = evento.data_evento.slice(0, 16).replace(' ', 'T');
        el('evento-posti').value = evento.posti_totali;
        el('evento-prezzo').value = evento.prezzo;
    } else {
        el('titolo-modale').textContent = 'Nuovo evento';
        el('evento-id').value = '';
    }

    el('modale-evento').hidden = false;
    el('evento-titolo').focus();
}

function chiudiModaleEvento() {
    el('modale-evento').hidden = true;
}

/** Invia il form: POST (creazione) o PUT (modifica) a seconda dell'id. */
async function salvaEvento(evento) {
    evento.preventDefault();
    el('errore-evento').hidden = true;

    const id = el('evento-id').value;
    const payload = {
        titolo:       el('evento-titolo').value.trim(),
        luogo:        el('evento-luogo').value.trim(),
        descrizione:  el('evento-descrizione').value.trim(),
        data_evento:  el('evento-data').value,       // 'YYYY-MM-DDTHH:MM'
        posti_totali: Number(el('evento-posti').value),
        prezzo:       Number(el('evento-prezzo').value),
    };

    const btn = el('btn-salva-evento');
    btn.disabled = true;

    try {
        if (id) {
            // Modifica: PUT sulla risorsa identificata dall'id
            await chiamaApi(`/eventi.php?id=${id}`, { method: 'PUT', body: payload });
            toast('Evento aggiornato.');
        } else {
            // Creazione: POST sulla collezione
            await chiamaApi('/eventi.php', { method: 'POST', body: payload });
            toast('Evento creato.');
        }
        chiudiModaleEvento();
        await caricaEventi();
    } catch (err) {
        // Errori di validazione (400) mostrati dentro la modale
        const box = el('errore-evento');
        box.textContent = err.message;
        box.hidden = false;
    } finally {
        btn.disabled = false;
    }
}

/* ==========================================================================
   SEZIONE PRENOTAZIONI
   ========================================================================== */

/** Popola la tendina di filtro con gli eventi correnti. */
function aggiornaFiltroEventi() {
    const select = el('filtro-evento');
    const selezionato = select.value;
    // Si mantiene la prima opzione "Tutti gli eventi"
    select.length = 1;
    eventiCorrenti.forEach((ev) => {
        const opt = document.createElement('option');
        opt.value = ev.id;
        opt.textContent = ev.titolo;
        select.appendChild(opt);
    });
    select.value = selezionato;
}

/** Carica le prenotazioni, eventualmente filtrate per evento. */
async function caricaPrenotazioni() {
    const stato = el('stato-prenotazioni');
    const corpo = el('tabella-prenotazioni').querySelector('tbody');
    stato.hidden = false;
    stato.textContent = 'Caricamento…';
    corpo.innerHTML = '';

    const idEvento = el('filtro-evento').value;
    const risorsa = idEvento
        ? `/prenotazioni.php?id_evento=${idEvento}`
        : '/prenotazioni.php';

    try {
        const prenotazioni = await chiamaApi(risorsa);

        if (prenotazioni.length === 0) {
            stato.textContent = 'Nessuna prenotazione.';
            return;
        }
        stato.hidden = true;
        prenotazioni.forEach((p) => corpo.appendChild(creaRigaPrenotazione(p)));
    } catch (err) {
        stato.textContent = 'Errore nel caricamento delle prenotazioni.';
        toast(err.message, 'errore');
    }
}

/** Costruisce una riga <tr> della tabella prenotazioni. */
function creaRigaPrenotazione(p) {
    const tr = document.createElement('tr');
    const annullata = p.stato === 'annullata';

    // Pulsante per invertire lo stato (annulla <-> riconferma)
    const nuovoStato = annullata ? 'confermata' : 'annullata';
    const testoBottone = annullata ? 'Riconferma' : 'Annulla';

    tr.innerHTML = `
        <td><code>${esc(p.codice_prenotazione)}</code></td>
        <td>${esc(p.titolo_evento)}</td>
        <td>${esc(p.nome_cliente)}</td>
        <td>${esc(p.email_cliente)}</td>
        <td>${p.num_posti}</td>
        <td><span class="stato-${p.stato}">${esc(p.stato)}</span></td>
        <td>
            <div class="azioni-riga">
                <button class="btn btn-secondario btn-piccolo" data-azione="stato">${testoBottone}</button>
                <button class="btn btn-pericolo btn-piccolo" data-azione="elimina">Elimina</button>
            </div>
        </td>
    `;

    tr.querySelector('[data-azione="stato"]')
        .addEventListener('click', () => cambiaStatoPrenotazione(p, nuovoStato));
    tr.querySelector('[data-azione="elimina"]')
        .addEventListener('click', () => eliminaPrenotazione(p));

    return tr;
}

/** Cambia lo stato di una prenotazione (PUT). */
async function cambiaStatoPrenotazione(p, nuovoStato) {
    try {
        await chiamaApi(`/prenotazioni.php?id=${p.id}`, {
            method: 'PUT',
            body: { stato: nuovoStato },
        });
        toast(`Prenotazione ${nuovoStato}.`);
        await caricaPrenotazioni();
        // I posti disponibili degli eventi possono essere cambiati
        await caricaEventi();
    } catch (err) {
        toast(err.message, 'errore');
    }
}

/** Elimina definitivamente una prenotazione (DELETE). */
async function eliminaPrenotazione(p) {
    if (!confirm(`Eliminare la prenotazione ${p.codice_prenotazione} di ${p.nome_cliente}?`)) {
        return;
    }
    try {
        await chiamaApi(`/prenotazioni.php?id=${p.id}`, { method: 'DELETE' });
        toast('Prenotazione eliminata.');
        await caricaPrenotazioni();
        await caricaEventi();
    } catch (err) {
        toast(err.message, 'errore');
    }
}

/* ==========================================================================
   LOGOUT
   ========================================================================== */
async function logout() {
    try {
        await chiamaApi('/auth.php', { method: 'DELETE' });
    } catch (_) {
        // Anche in caso di errore si torna comunque al login
    } finally {
        window.location.href = 'login.php';
    }
}

/* ==========================================================================
   NAVIGAZIONE A SCHEDE
   ========================================================================== */
function cambiaSezione(nome) {
    // Aggiorna lo stato visivo delle schede
    document.querySelectorAll('.tab').forEach((tab) => {
        const attiva = tab.dataset.sezione === nome;
        tab.classList.toggle('attiva', attiva);
        tab.setAttribute('aria-selected', attiva ? 'true' : 'false');
    });

    el('sezione-eventi').hidden = (nome !== 'eventi');
    el('sezione-prenotazioni').hidden = (nome !== 'prenotazioni');

    // Carica i dati della sezione mostrata
    if (nome === 'prenotazioni') {
        caricaPrenotazioni();
    }
}

/* ==========================================================================
   INIZIALIZZAZIONE (collegamento degli eventi del DOM)
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
    // Schede
    document.querySelectorAll('.tab').forEach((tab) => {
        tab.addEventListener('click', () => cambiaSezione(tab.dataset.sezione));
    });

    // Eventi: modale
    el('btn-nuovo-evento').addEventListener('click', () => apriModaleEvento());
    el('btn-annulla-evento').addEventListener('click', chiudiModaleEvento);
    el('form-evento').addEventListener('submit', salvaEvento);

    // Chiusura modale cliccando sullo sfondo scuro o con il tasto Esc
    el('modale-evento').addEventListener('click', (e) => {
        if (e.target === el('modale-evento')) chiudiModaleEvento();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !el('modale-evento').hidden) chiudiModaleEvento();
    });

    // Prenotazioni: filtro per evento
    el('filtro-evento').addEventListener('change', caricaPrenotazioni);

    // Logout
    el('btn-logout').addEventListener('click', logout);

    // Caricamento iniziale
    caricaEventi();
});
