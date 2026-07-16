# Dimora — PRODUCT.md

## Register
product — marketplace consumer con momenti brand nella hero di ricerca.
L'area admin è puro product UI.

## Cos'è
Marketplace immobiliare per l'affitto di case: **soggiorni brevi** (prezzo a
notte, prenotazione con check-in/check-out e ospiti, conferma immediata con
codice) e **affitti lunghi** (canone mensile, richiesta di contatto che
l'amministratore gestisce). Progetto d'esame universitario (PHP + PDO +
MySQL + API REST + JS vanilla), evoluzione del precedente sistema eventi.

## Utenti
- **Visitatore**: cerca casa per città e date, filtra (prezzo, camere,
  servizi), guarda i dettagli, prenota o invia una richiesta. Mobile-first.
- **Amministratore**: gestisce annunci e prenotazioni/richieste da
  dashboard riservata (login a sessione).

## Riferimenti e anti-riferimenti
- Ispirazione: Airbnb (card annuncio, dettaglio), Booking.com (fascia hero
  con box di ricerca), Idealista (filtri asciutti, taglio professionale).
- Anti-riferimenti: niente clone del corallo Airbnb né del blu Booking;
  niente cream/beige da AI; niente gradient-text, glassmorphism, eyebrow
  maiuscoli su ogni sezione.

## Personalità
Affidabile, concreta, mediterranea. Il verde profondo (fiducia, abitare)
è l'identità; la terracotta scalda prezzi e badge. Tutto il resto è bianco
puro e tipografia solida: la fotografia/illustrazione degli immobili è la
protagonista.

## Vincoli tecnici
- PHP ≥ 7.4, MySQL/MariaDB, nessun framework né dipendenza esterna.
- Font di sistema (il sito deve funzionare offline all'esame).
- Immagini annunci: SVG locali in `assets/img/`.
- Accessibilità WCAG AA: contrasto ≥ 4.5:1, focus visibili, `aria-live`,
  modali con gestione focus/Esc, `prefers-reduced-motion`.

## Lingua
Interfaccia e codice commentato in italiano.
