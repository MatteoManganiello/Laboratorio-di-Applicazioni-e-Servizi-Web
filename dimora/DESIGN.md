# Dimora — DESIGN.md

## Tema
Light e dark automatici (`prefers-color-scheme`). Superficie bianca pura;
l'identità vive nel verde primario e nell'accento terracotta, non nello
sfondo. Strategia colore: **restrained** ovunque, **committed** solo nella
fascia hero di ricerca (pannello verde profondo con card di ricerca bianca).

## Palette (OKLCH)
| Ruolo | Light | Dark |
|---|---|---|
| bg | `oklch(1 0 0)` | `oklch(0.13 0 0)` |
| surface | `oklch(0.965 0.004 140)` | `oklch(0.19 0.006 145)` |
| ink | `oklch(0.22 0.02 145)` | `oklch(0.93 0.006 145)` |
| muted | `oklch(0.50 0.015 145)` | `oklch(0.70 0.01 145)` |
| primary | `oklch(0.46 0.10 145)` | `oklch(0.60 0.10 145)` |
| primary-hover | `oklch(0.40 0.10 145)` | `oklch(0.54 0.10 145)` |
| accent (terracotta) | `oklch(0.60 0.13 50)` | `oklch(0.68 0.12 50)` |
| border | `oklch(0.90 0.004 140)` | `oklch(0.30 0.006 145)` |
| hero (pannello) | `oklch(0.30 0.07 148)` | `oklch(0.24 0.05 148)` |

Testo su riempimenti saturi (primary, accent): sempre bianco.

## Tipografia
Una sola famiglia: `system-ui` stack. Scala rem fissa (product register):
0.8 / 0.92 / 1 / 1.15 / 1.35 / 1.7 / 2.2rem. Titoli weight 800,
letter-spacing -0.02em, `text-wrap: balance`. Prose ≤ 70ch.

## Componenti
- **Card annuncio**: immagine 4:3 in testa, badge contratto sovrapposto,
  titolo, città·tipologia, meta-riga (camere · bagni · ospiti/m²), prezzo
  in terracotta con unità (/notte, /mese). Raggio 16px, ombra morbida,
  hover: lift 2px + ombra.
- **Barra di ricerca hero**: card bianca su pannello verde; segmented
  control Brevi/Lunghi; campi città, date, ospiti; bottone primario.
- **Filtri**: riga di select (prezzo max, camere) + chip toggle servizi.
- **Skeleton**: card grigie pulsanti durante il fetch (niente spinner).
- **Modali**: dettaglio annuncio + prenotazione, ricerca codice. Backdrop
  scuro, focus gestito, Esc chiude. `[hidden]{display:none!important}`.
- **Toast**: pill in basso, successo verde / errore rosso.

## Spaziatura & layout
Contenitore max 1120px. Sezioni: 3–4rem. Card gap 1.5rem. Griglia
`repeat(auto-fill, minmax(280px, 1fr))`. Z-scale: sticky 10, backdrop 50,
modal 60, toast 100.

## Motion
150–250ms, ease-out. Hover lift card, fade modali, skeleton pulse.
Nessuna sequenza orchestrata al load. `prefers-reduced-motion`: tutto
istantaneo.
