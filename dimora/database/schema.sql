-- ============================================================
-- DIMORA — Marketplace di affitti immobiliari
-- Schema del database MySQL
--
-- Progetto d'esame - Laboratorio di Applicazioni e Servizi Web
--
-- Relazioni:
--   utenti (1) ──< immobili (N)       : un admin pubblica molti annunci
--   immobili (1) ──< prenotazioni (N) : un immobile riceve molte
--                                       prenotazioni / richieste
--
-- Due modelli di contratto convivono nella stessa tabella:
--   'breve' : prezzo A NOTTE, prenotazione con check-in/check-out
--             (stile Airbnb/Booking), conferma immediata;
--   'lungo' : canone AL MESE, il visitatore invia una richiesta di
--             contatto che l'amministratore valuta (stile Idealista).
-- ============================================================

CREATE DATABASE IF NOT EXISTS dimora
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE dimora;

-- ------------------------------------------------------------
-- Tabella: utenti
-- Amministratori dell'area riservata. La password è memorizzata
-- SOLO come hash bcrypt generato da password_hash().
-- ------------------------------------------------------------
CREATE TABLE utenti (
    id            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    username      VARCHAR(50)      NOT NULL,
    email         VARCHAR(100)     NOT NULL,
    password_hash VARCHAR(255)     NOT NULL,
    nome_completo VARCHAR(100)     NOT NULL,
    ruolo         ENUM('admin')    NOT NULL DEFAULT 'admin',
    creato_il     TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_utenti_username (username),
    UNIQUE KEY uq_utenti_email    (email)
) ENGINE = InnoDB;

-- ------------------------------------------------------------
-- Tabella: immobili
-- Gli annunci pubblicati sul marketplace.
--
-- `servizi` usa il tipo SET: l'annuncio può offrire più servizi
-- scelti da un vocabolario chiuso e filtrabile con FIND_IN_SET().
-- Scelta difendibile all'esame: il vocabolario è fisso e limitato;
-- una tabella many-to-many sarebbe più normalizzata ma qui
-- aggiungerebbe complessità senza benefici concreti.
-- ------------------------------------------------------------
CREATE TABLE immobili (
    id          INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    titolo      VARCHAR(150)   NOT NULL,
    descrizione TEXT           NULL,
    tipologia   ENUM('appartamento','casa','villa','loft','monolocale','baita')
                               NOT NULL DEFAULT 'appartamento',
    contratto   ENUM('breve','lungo') NOT NULL DEFAULT 'breve',
    citta       VARCHAR(80)    NOT NULL,
    indirizzo   VARCHAR(150)   NOT NULL,
    -- prezzo a notte (contratto 'breve') o canone mensile ('lungo')
    prezzo      DECIMAL(8,2)   NOT NULL,
    camere      TINYINT UNSIGNED NOT NULL DEFAULT 1,
    bagni       TINYINT UNSIGNED NOT NULL DEFAULT 1,
    ospiti_max  TINYINT UNSIGNED NOT NULL DEFAULT 2,   -- posti letto/ospiti
    superficie  SMALLINT UNSIGNED NOT NULL DEFAULT 50, -- m²
    servizi     SET('wifi','cucina','parcheggio','aria_condizionata',
                    'riscaldamento','lavatrice','tv','piscina',
                    'giardino','animali_ammessi') NOT NULL DEFAULT '',
    immagine    VARCHAR(255)   NOT NULL DEFAULT 'assets/img/villa-colline.svg',
    id_creatore INT UNSIGNED   NOT NULL,
    creato_il     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    modificato_il TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
                               ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_immobili_citta     (citta),      -- ricerche per città
    KEY idx_immobili_contratto (contratto),  -- filtro breve/lungo
    KEY idx_immobili_prezzo    (prezzo),     -- filtro per prezzo

    CONSTRAINT fk_immobili_utenti
        FOREIGN KEY (id_creatore) REFERENCES utenti (id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE = InnoDB;

-- ------------------------------------------------------------
-- Tabella: prenotazioni
-- Contiene sia le PRENOTAZIONI dei soggiorni brevi (con date e
-- prezzo totale calcolato) sia le RICHIESTE DI CONTATTO per gli
-- affitti lunghi (con messaggio, senza date).
--
-- prezzo_totale è uno "snapshot" voluto: fotografa il prezzo al
-- momento della prenotazione, così un successivo cambio di listino
-- non altera le ricevute già emesse (denormalizzazione motivata).
-- ------------------------------------------------------------
CREATE TABLE prenotazioni (
    id                  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    id_immobile         INT UNSIGNED  NOT NULL,
    nome_cliente        VARCHAR(100)  NOT NULL,
    email_cliente       VARCHAR(100)  NOT NULL,
    check_in            DATE          NULL,     -- solo soggiorni brevi
    check_out           DATE          NULL,     -- solo soggiorni brevi
    ospiti              TINYINT UNSIGNED NULL,  -- solo soggiorni brevi
    messaggio           TEXT          NULL,     -- solo richieste (lungo)
    prezzo_totale       DECIMAL(10,2) NULL,     -- notti × prezzo (breve)
    codice_prenotazione CHAR(8)       NOT NULL,
    -- 'in_attesa'  : richiesta di contatto da valutare (lungo)
    -- 'confermata' : prenotazione attiva (breve) o richiesta accettata
    -- 'annullata'  : annullata dall'admin
    stato               ENUM('in_attesa','confermata','annullata')
                                      NOT NULL DEFAULT 'confermata',
    creata_il           TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_prenotazioni_codice (codice_prenotazione),
    KEY idx_prenotazioni_immobile (id_immobile),
    -- indice composito per il controllo di sovrapposizione date
    KEY idx_prenotazioni_date     (id_immobile, check_in, check_out),

    CONSTRAINT fk_prenotazioni_immobili
        FOREIGN KEY (id_immobile) REFERENCES immobili (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE = InnoDB;

-- ============================================================
-- DATI DI ESEMPIO (seed)
-- ============================================================

-- Amministratore di prova. Credenziali: admin / admin123
-- (hash generato con password_hash('admin123', PASSWORD_DEFAULT))
INSERT INTO utenti (username, email, password_hash, nome_completo) VALUES
('admin', 'admin@dimora.it',
 '$2y$12$/PvtC4kQWjAh4Aw3yacaNORmdvKYmttp40lgZMAnTlZLqVVDXLivK',
 'Amministratore Dimora');

-- Annunci dimostrativi: 5 soggiorni brevi + 3 affitti lunghi
INSERT INTO immobili
(titolo, descrizione, tipologia, contratto, citta, indirizzo, prezzo,
 camere, bagni, ospiti_max, superficie, servizi, immagine, id_creatore) VALUES

('Villa tra le colline con vista',
 'Villa indipendente immersa nel verde delle colline toscane: pergolato con tavolo per cene all''aperto, cucina attrezzata e tre camere luminose. Ideale per famiglie o gruppi di amici in cerca di tranquillità, a 15 minuti dal centro di Firenze.',
 'villa', 'breve', 'Firenze', 'Via delle Colline 42', 185.00,
 3, 2, 6, 160, 'wifi,cucina,parcheggio,giardino,lavatrice,tv',
 'assets/img/villa-colline.svg', 1),

('Loft di design in Porta Romana',
 'Open space al quarto piano con soffitti alti, grandi vetrate e zona notte soppalcata. Arredo di design, fibra ottica e aria condizionata: perfetto per coppie o trasferte di lavoro nel cuore di Milano.',
 'loft', 'breve', 'Milano', 'Corso di Porta Romana 88', 120.00,
 1, 1, 2, 65, 'wifi,cucina,aria_condizionata,tv,lavatrice',
 'assets/img/loft-milano.svg', 1),

('Baita ai piedi delle Tofane',
 'Baita in legno con stufa a legna, balcone panoramico sulle Dolomiti e parcheggio privato. A cinque minuti dagli impianti di risalita: il rifugio perfetto per la settimana bianca o l''estate in quota.',
 'baita', 'breve', 'Cortina d''Ampezzo', 'Località Ronco 7', 210.00,
 2, 1, 4, 90, 'wifi,cucina,parcheggio,riscaldamento,tv,animali_ammessi',
 'assets/img/baita-cortina.svg', 1),

('Casa sul canale a Dorsoduro',
 'Casa veneziana su due piani con affaccio diretto sul canale: travi a vista, cucina abitabile e due camere. Dorsoduro è il quartiere degli artisti, a dieci minuti a piedi dalle Gallerie dell''Accademia.',
 'casa', 'breve', 'Venezia', 'Fondamenta delle Zattere 15', 165.00,
 2, 1, 4, 85, 'wifi,cucina,riscaldamento,tv',
 'assets/img/casa-venezia.svg', 1),

('Attico con terrazza sul golfo',
 'Attico all''ultimo piano con terrazza di 40 m² e vista sul golfo: colazione all''alba davanti al Vesuvio. Due camere, aria condizionata e ascensore, nel cuore del centro storico di Napoli.',
 'appartamento', 'breve', 'Napoli', 'Via Toledo 210', 140.00,
 2, 2, 5, 110, 'wifi,cucina,aria_condizionata,tv,lavatrice',
 'assets/img/attico-napoli.svg', 1),

('Bilocale ristrutturato al Pigneto',
 'Bilocale al secondo piano completamente ristrutturato: cucina nuova, infissi insonorizzati e condizionatore. Il Pigneto è servito da metro C e tram, quartiere vivace pieno di locali e mercati rionali. Contratto 4+4, spese condominiali incluse.',
 'appartamento', 'lungo', 'Roma', 'Via del Pigneto 103', 950.00,
 1, 1, 3, 55, 'wifi,cucina,aria_condizionata,lavatrice,tv',
 'assets/img/bilocale-roma.svg', 1),

('Trilocale luminoso in Saragozza',
 'Trilocale al terzo piano con doppia esposizione, balcone e cantina. Riscaldamento autonomo, a due passi dai portici e dai Giardini Margherita: ideale per famiglie o coinquilini. Richiesta referenziata, contratto 4+4.',
 'appartamento', 'lungo', 'Bologna', 'Via Saragozza 57', 1250.00,
 2, 1, 4, 95, 'cucina,riscaldamento,lavatrice,parcheggio',
 'assets/img/trilocale-bologna.svg', 1),

('Monolocale con giardino a San Salvario',
 'Monolocale al piano terra con giardinetto privato di 20 m², angolo cottura e bagno finestrato. San Salvario è il quartiere più vivace di Torino, a cinque minuti da Porta Nuova. Perfetto per studenti o giovani lavoratori.',
 'monolocale', 'lungo', 'Torino', 'Via Baretti 12', 620.00,
 1, 1, 2, 38, 'wifi,cucina,giardino,riscaldamento,animali_ammessi',
 'assets/img/monolocale-torino.svg', 1);

-- Una prenotazione dimostrativa (soggiorno breve: villa di Firenze,
-- 5 notti × 185.00 = 925.00)
INSERT INTO prenotazioni
(id_immobile, nome_cliente, email_cliente, check_in, check_out, ospiti,
 prezzo_totale, codice_prenotazione, stato) VALUES
(1, 'Mario Rossi', 'mario.rossi@example.com',
 '2026-08-10', '2026-08-15', 4, 925.00, 'A1B2C3D4', 'confermata');

-- Una richiesta di contatto dimostrativa (affitto lungo: bilocale Roma)
INSERT INTO prenotazioni
(id_immobile, nome_cliente, email_cliente, messaggio,
 codice_prenotazione, stato) VALUES
(6, 'Giulia Conti', 'giulia.conti@example.com',
 'Buongiorno, mi trasferisco a Roma per lavoro da settembre e cerco un bilocale in zona. Sarei interessata a una visita la prossima settimana.',
 'E5F6A7B8', 'in_attesa');
