/* ==========================================================================
   app.js — logica della pagina pubblica (client)
   --------------------------------------------------------------------------
   Consuma le API RESTful del progetto con fetch() e async/await:
     - GET  /api/eventi.php?futuri=1        elenco eventi futuri
     - POST /api/prenotazioni.php           nuova prenotazione
     - GET  /api/prenotazioni.php?codice=…  ricerca per codice
   Nessuna autenticazione: sono tutte operazioni pubbliche.
   ========================================================================== */

'use strict';

const API = 'api';

// Scorciatoie DOM
const el = (id) => document.getElementById(id);

/* --------------------------------------------------------------------------
   Utility
   -------------------------------------------------------------------------- */

/**
 * Chiamata alle API con fetch + async/await. Decodifica il JSON e,
 * sugli stati != 2xx, lancia un Error con il messaggio dell'API
 * (inclusi i dettagli di validazione, se presenti).
 */
async function chiamaApi(risorsa, opzioni = {}) {
    const headers = {};
    if (opzioni.body !== undefined) headers['Content-Type'] = 'application/json';

    const risposta = await fetch(`${API}/${risorsa}`, {
        method: opzioni.method || 'GET',
        headers,
        body: opzioni.body !== undefined ? JSON.stringify(opzioni.body) : undefined,
    });

    const testo = await risposta.text();
    const dati = testo ? JSON.parse(testo) : null;

    if (!risposta.ok) {
        let messaggio = (dati && dati.errore) || 'Operazione non riuscita.';
        if (dati && dati.dettagli) {
            messaggio += '\n• ' + Object.values(dati.dettagli).join('\n• ');
        }
        // Si allega lo stato HTTP per distinguere, ad es., il 404
        const err = new Error(messaggio);
        err.stato = risposta.status;
        throw err;
    }
    return dati;
}

/** Escapa il testo prima di inserirlo nell'HTML (difesa da XSS). */
function esc(v) {
    const d = document.createElement('div');
    d.textContent = v ?? '';
    return d.innerHTML;
}

/** Data 'YYYY-MM-DD HH:MM:SS' -> formato italiano esteso. */
function formattaData(sql) {
    const d = new Date(sql.replace(' ', 'T'));
    return d.toLocaleString('it-IT', {
        weekday: 'short', day: '2-digit', month: 'long',
        hour: '2-digit', minute: '2-digit',
    });
}

/** Data breve (giorno + mese) per la "fascia data" della card. */
function dataBreve(sql) {
    const d = new Date(sql.replace(' ', 'T'));
    return d.toLocaleDateString('it-IT', { day: '2-digit', month: 'short' });
}

function formattaPrezzo(p) { return p > 0 ? `€ ${p.toFixed(2)}` : 'Gratuito'; }

/** Notifica temporanea. */
let timerToast = null;
function toast(msg, tipo = 'successo') {
    const box = el('toast');
    box.textContent = msg;
    box.className = `toast toast-${tipo}`;
    box.hidden = false;
    clearTimeout(timerToast);
    timerToast = setTimeout(() => { box.hidden = true; }, 3500);
}

/* --------------------------------------------------------------------------
   Gestione delle modali (con accessibilità: focus + Esc + focus di ritorno)
   -------------------------------------------------------------------------- */
let elementoPrecedente = null;

function apriModale(idModale) {
    elementoPrecedente = document.activeElement;
    const modale = el(idModale);
    modale.hidden = false;
    // Porta il focus sul primo campo/elemento interattivo
    const focusabile = modale.querySelector('input, button');
    if (focusabile) focusabile.focus();
}

function chiudiModale(modale) {
    modale.hidden = true;
    // Ripristina il focus sull'elemento che aveva aperto la modale
    if (elementoPrecedente) elementoPrecedente.focus();
}

/* ==========================================================================
   ELENCO EVENTI
   ========================================================================== */

async function caricaEventi() {
    const stato = el('stato-eventi');
    const lista = el('lista-eventi');
    stato.hidden = false;
    stato.textContent = 'Caricamento eventi…';
    lista.innerHTML = '';

    try {
        // ?futuri=1 -> solo gli eventi non ancora svolti
        const eventi = await chiamaApi('eventi.php?futuri=1');

        if (eventi.length === 0) {
            stato.textContent = 'Al momento non ci sono eventi in programma. Torna presto!';
            return;
        }
        stato.hidden = true;
        eventi.forEach((ev) => lista.appendChild(creaCard(ev)));
    } catch (err) {
        stato.textContent = 'Impossibile caricare gli eventi. Riprova più tardi.';
        toast(err.message, 'errore');
    }
}

function creaCard(ev) {
    const card = document.createElement('article');
    card.className = 'card';

    const esaurito = ev.posti_disponibili <= 0;

    // Classe/testo della disponibilità posti
    let classePosti = 'posti', testoPosti;
    if (esaurito) {
        classePosti += ' esauriti';
        testoPosti = 'Esaurito';
    } else if (ev.posti_disponibili <= 10) {
        classePosti += ' pochi';
        testoPosti = `Solo ${ev.posti_disponibili} posti rimasti`;
    } else {
        testoPosti = `${ev.posti_disponibili} posti disponibili`;
    }

    card.innerHTML = `
        <span class="card-data">🗓️ ${esc(dataBreve(ev.data_evento))}</span>
        <h3>${esc(ev.titolo)}</h3>
        <div class="dettagli">
            <span>📍 ${esc(ev.luogo)}</span>
            <span>🕗 ${esc(formattaData(ev.data_evento))}</span>
            ${ev.descrizione ? `<span>${esc(ev.descrizione)}</span>` : ''}
        </div>
        <div class="fascia-basso">
            <span class="${classePosti}">${esc(testoPosti)}</span>
            <span class="prezzo-tag">${esc(formattaPrezzo(ev.prezzo))}</span>
        </div>
        <button class="btn btn-primario largo" ${esaurito ? 'disabled' : ''}>
            ${esaurito ? 'Non disponibile' : 'Prenota'}
        </button>
    `;

    if (!esaurito) {
        card.querySelector('button').addEventListener('click', () => apriPrenotazione(ev));
    }
    return card;
}

/* ==========================================================================
   PRENOTAZIONE
   ========================================================================== */

function apriPrenotazione(ev) {
    // Reset dello stato della modale (torna alla vista form)
    el('vista-form').hidden = false;
    el('vista-conferma').hidden = true;
    el('errore-prenota').hidden = true;
    el('form-prenota').reset();

    // Precompila i dati dipendenti dall'evento
    el('prenota-id-evento').value = ev.id;
    el('prenota-evento-info').innerHTML =
        `<strong>${esc(ev.titolo)}</strong><br>${esc(formattaData(ev.data_evento))} · ${esc(ev.luogo)}`;
    el('prenota-posti').max = ev.posti_disponibili;
    el('prenota-posti').value = 1;
    el('prenota-disponibili').textContent = `Massimo ${ev.posti_disponibili} posti per prenotazione.`;

    apriModale('modale-prenota');
}

async function inviaPrenotazione(evento) {
    evento.preventDefault();
    el('errore-prenota').hidden = true;

    const payload = {
        id_evento:     Number(el('prenota-id-evento').value),
        nome_cliente:  el('prenota-nome').value.trim(),
        email_cliente: el('prenota-email').value.trim(),
        num_posti:     Number(el('prenota-posti').value),
    };

    const btn = el('btn-conferma');
    btn.disabled = true;
    btn.textContent = 'Invio in corso…';

    try {
        const prenotazione = await chiamaApi('prenotazioni.php', {
            method: 'POST',
            body: payload,
        });
        mostraConferma(prenotazione);
        // Aggiorna i posti disponibili nell'elenco
        await caricaEventi();
    } catch (err) {
        const box = el('errore-prenota');
        box.textContent = err.message;
        box.hidden = false;
    } finally {
        btn.disabled = false;
        btn.textContent = 'Conferma prenotazione';
    }
}

function mostraConferma(p) {
    el('vista-form').hidden = true;
    el('vista-conferma').hidden = false;

    el('codice-conferma').textContent = p.codice_prenotazione;
    el('riepilogo-conferma').innerHTML = `
        <dt>Evento</dt><dd>${esc(p.titolo_evento)}</dd>
        <dt>Data</dt><dd>${esc(formattaData(p.data_evento))}</dd>
        <dt>Intestatario</dt><dd>${esc(p.nome_cliente)}</dd>
        <dt>Posti</dt><dd>${p.num_posti}</dd>
    `;
    // Sposta il focus sul codice per gli screen reader
    el('vista-conferma').querySelector('button').focus();
}

/* ==========================================================================
   RICERCA PRENOTAZIONE PER CODICE
   ========================================================================== */

async function cercaPrenotazione(evento) {
    evento.preventDefault();
    const box = el('risultato-cerca');
    const codice = el('cerca-codice').value.trim().toUpperCase();

    if (codice === '') return;

    box.hidden = false;
    box.className = 'risultato';
    box.textContent = 'Ricerca in corso…';

    try {
        const p = await chiamaApi(`prenotazioni.php?codice=${encodeURIComponent(codice)}`);
        box.className = 'risultato';
        box.innerHTML = `
            <p><strong>Prenotazione trovata ✓</strong></p>
            <dl class="riepilogo">
                <dt>Codice</dt><dd>${esc(p.codice_prenotazione)}</dd>
                <dt>Evento</dt><dd>${esc(p.titolo_evento)}</dd>
                <dt>Data</dt><dd>${esc(formattaData(p.data_evento))}</dd>
                <dt>Intestatario</dt><dd>${esc(p.nome_cliente)}</dd>
                <dt>Posti</dt><dd>${p.num_posti}</dd>
                <dt>Stato</dt><dd>${esc(p.stato)}</dd>
            </dl>
        `;
    } catch (err) {
        box.className = 'risultato non-trovato';
        // 404 -> messaggio dedicato; altri errori -> messaggio dell'API
        box.textContent = err.stato === 404
            ? 'Nessuna prenotazione trovata con questo codice.'
            : err.message;
    }
}

/* ==========================================================================
   INIZIALIZZAZIONE
   ========================================================================== */
document.addEventListener('DOMContentLoaded', () => {
    // Prenotazione
    el('form-prenota').addEventListener('submit', inviaPrenotazione);

    // Ricerca
    el('btn-cerca').addEventListener('click', () => {
        el('risultato-cerca').hidden = true;
        el('form-cerca').reset();
        apriModale('modale-cerca');
    });
    el('form-cerca').addEventListener('submit', cercaPrenotazione);

    // Chiusura modali: pulsanti [data-chiudi], click sullo sfondo, tasto Esc
    document.querySelectorAll('.modale').forEach((modale) => {
        modale.querySelectorAll('[data-chiudi]').forEach((b) =>
            b.addEventListener('click', () => chiudiModale(modale)));
        modale.addEventListener('click', (e) => {
            if (e.target === modale) chiudiModale(modale);
        });
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modale:not([hidden])')
                .forEach((m) => chiudiModale(m));
        }
    });

    // Caricamento iniziale degli eventi
    caricaEventi();
});
