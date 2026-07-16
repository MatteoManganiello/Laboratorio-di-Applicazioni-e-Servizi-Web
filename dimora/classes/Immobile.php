<?php
/**
 * Classe Immobile
 * ---------------------------------------------------------------
 * Rappresenta la tabella `immobili` ed espone le operazioni CRUD
 * usate dall'area riservata e la RICERCA FILTRATA usata dal
 * marketplace pubblico (città, prezzo, camere, servizi, contratto
 * e disponibilità su un intervallo di date).
 *
 * La clausola WHERE della ricerca viene costruita dinamicamente,
 * ma SOLO da frammenti SQL fissi scelti da una whitelist: i valori
 * dell'utente viaggiano sempre come parametri legati (bindValue),
 * mai concatenati nel testo della query.
 */

class Immobile extends Modello
{
    /** Vocabolari chiusi: rispecchiano gli ENUM/SET dello schema. */
    public const TIPOLOGIE = ['appartamento', 'casa', 'villa', 'loft', 'monolocale', 'baita'];
    public const CONTRATTI = ['breve', 'lungo'];
    public const SERVIZI   = ['wifi', 'cucina', 'parcheggio', 'aria_condizionata',
                              'riscaldamento', 'lavatrice', 'tv', 'piscina',
                              'giardino', 'animali_ammessi'];

    /**
     * READ (ricerca) — elenco degli annunci, con filtri opzionali.
     *
     * Filtri riconosciuti (tutti facoltativi):
     *   contratto  'breve' | 'lungo'
     *   citta      ricerca parziale (LIKE)
     *   prezzo_max prezzo massimo (a notte o al mese, secondo il contratto)
     *   camere_min numero minimo di camere
     *   ospiti     capienza minima richiesta
     *   servizi    array di servizi che l'annuncio DEVE offrire tutti
     *   check_in / check_out
     *              esclude gli immobili con una prenotazione
     *              confermata che si sovrappone all'intervallo
     *
     * @param array $filtri coppie chiave => valore grezze (da $_GET)
     * @return array annunci corrispondenti
     * @throws EccezioneDominio 400 se un filtro ha un valore non valido
     */
    public function getTutti(array $filtri = []): array
    {
        $where  = [];   // frammenti SQL fissi (whitelist)
        $params = [];   // valori da legare con bindValue

        // --- contratto: breve | lungo -------------------------------
        if (isset($filtri['contratto']) && $filtri['contratto'] !== '') {
            if (!in_array($filtri['contratto'], self::CONTRATTI, true)) {
                throw new EccezioneDominio("Filtro 'contratto' non valido.", 400);
            }
            $where[]              = 'i.contratto = :contratto';
            $params[':contratto'] = $filtri['contratto'];
        }

        // --- città: ricerca parziale, case-insensitive --------------
        if (isset($filtri['citta']) && trim((string) $filtri['citta']) !== '') {
            $where[]          = 'i.citta LIKE :citta';
            // I caratteri jolly vengono aggiunti QUI, al valore legato
            $params[':citta'] = '%' . trim((string) $filtri['citta']) . '%';
        }

        // --- prezzo massimo -----------------------------------------
        if (isset($filtri['prezzo_max']) && $filtri['prezzo_max'] !== '') {
            $prezzoMax = filter_var($filtri['prezzo_max'], FILTER_VALIDATE_FLOAT);
            if ($prezzoMax === false || $prezzoMax <= 0) {
                throw new EccezioneDominio("Filtro 'prezzo_max' non valido.", 400);
            }
            $where[]               = 'i.prezzo <= :prezzo_max';
            $params[':prezzo_max'] = $prezzoMax;
        }

        // --- numero minimo di camere --------------------------------
        if (isset($filtri['camere_min']) && $filtri['camere_min'] !== '') {
            $camereMin = filter_var($filtri['camere_min'], FILTER_VALIDATE_INT);
            if ($camereMin === false || $camereMin < 1) {
                throw new EccezioneDominio("Filtro 'camere_min' non valido.", 400);
            }
            $where[]               = 'i.camere >= :camere_min';
            $params[':camere_min'] = $camereMin;
        }

        // --- capienza minima (ospiti) -------------------------------
        if (isset($filtri['ospiti']) && $filtri['ospiti'] !== '') {
            $ospiti = filter_var($filtri['ospiti'], FILTER_VALIDATE_INT);
            if ($ospiti === false || $ospiti < 1) {
                throw new EccezioneDominio("Filtro 'ospiti' non valido.", 400);
            }
            $where[]           = 'i.ospiti_max >= :ospiti';
            $params[':ospiti'] = $ospiti;
        }

        // --- servizi richiesti (l'annuncio deve offrirli TUTTI) ------
        if (!empty($filtri['servizi']) && is_array($filtri['servizi'])) {
            foreach (array_values($filtri['servizi']) as $n => $servizio) {
                if (!in_array($servizio, self::SERVIZI, true)) {
                    throw new EccezioneDominio("Servizio sconosciuto nel filtro: '$servizio'.", 400);
                }
                // FIND_IN_SET verifica l'appartenenza al SET MySQL
                $where[]              = "FIND_IN_SET(:servizio$n, i.servizi) > 0";
                $params[":servizio$n"] = $servizio;
            }
        }

        // --- disponibilità su un intervallo di date ------------------
        // Due intervalli [in1, out1) e [in2, out2) si sovrappongono
        // se e solo se: in1 < out2 AND in2 < out1.
        // Il NOT EXISTS esclude gli immobili che hanno almeno una
        // prenotazione confermata in conflitto. Le richieste degli
        // affitti lunghi hanno date NULL e non entrano mai in gioco.
        $checkIn  = $this->validaData($filtri['check_in']  ?? '');
        $checkOut = $this->validaData($filtri['check_out'] ?? '');
        if ($checkIn !== null && $checkOut !== null) {
            if ($checkOut <= $checkIn) {
                throw new EccezioneDominio('Il check-out deve essere successivo al check-in.', 400);
            }
            $where[] = "NOT EXISTS (
                            SELECT 1 FROM prenotazioni p
                            WHERE p.id_immobile = i.id
                              AND p.stato = 'confermata'
                              AND p.check_in  < :disp_out
                              AND p.check_out > :disp_in
                        )";
            $params[':disp_in']  = $checkIn;
            $params[':disp_out'] = $checkOut;
        }

        // --- composizione finale della query ------------------------
        $sql = 'SELECT i.* FROM immobili i';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY i.creato_il DESC, i.id DESC';

        $stmt = $this->db->prepare($sql);
        // bindValue (per valore) è la scelta giusta dentro un ciclo:
        // bindParam legherebbe la VARIABILE per riferimento.
        foreach ($params as $segnaposto => $valore) {
            $stmt->bindValue($segnaposto, $valore);
        }
        $stmt->execute();

        return array_map([$this, 'normalizza'], $stmt->fetchAll());
    }

    /**
     * READ (dettaglio) — un singolo annuncio.
     */
    public function getPerId(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT i.* FROM immobili i WHERE i.id = :id');
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $riga = $stmt->fetch();
        return $riga === false ? null : $this->normalizza($riga);
    }

    /**
     * CREATE — pubblica un nuovo annuncio.
     *
     * @param array $dati       dati grezzi dal client (JSON decodificato)
     * @param int   $idCreatore admin loggato (dalla sessione)
     * @throws EccezioneDominio 400 se la validazione fallisce
     */
    public function crea(array $dati, int $idCreatore): array
    {
        $puliti = $this->valida($dati);

        $sql = 'INSERT INTO immobili
                    (titolo, descrizione, tipologia, contratto, citta, indirizzo,
                     prezzo, camere, bagni, ospiti_max, superficie, servizi,
                     immagine, id_creatore)
                VALUES
                    (:titolo, :descrizione, :tipologia, :contratto, :citta, :indirizzo,
                     :prezzo, :camere, :bagni, :ospiti_max, :superficie, :servizi,
                     :immagine, :id_creatore)';

        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':titolo',      $puliti['titolo'],      PDO::PARAM_STR);
        $stmt->bindParam(':descrizione', $puliti['descrizione'], PDO::PARAM_STR);
        $stmt->bindParam(':tipologia',   $puliti['tipologia'],   PDO::PARAM_STR);
        $stmt->bindParam(':contratto',   $puliti['contratto'],   PDO::PARAM_STR);
        $stmt->bindParam(':citta',       $puliti['citta'],       PDO::PARAM_STR);
        $stmt->bindParam(':indirizzo',   $puliti['indirizzo'],   PDO::PARAM_STR);
        $stmt->bindParam(':prezzo',      $puliti['prezzo'],      PDO::PARAM_STR);
        $stmt->bindParam(':camere',      $puliti['camere'],      PDO::PARAM_INT);
        $stmt->bindParam(':bagni',       $puliti['bagni'],       PDO::PARAM_INT);
        $stmt->bindParam(':ospiti_max',  $puliti['ospiti_max'],  PDO::PARAM_INT);
        $stmt->bindParam(':superficie',  $puliti['superficie'],  PDO::PARAM_INT);
        $stmt->bindParam(':servizi',     $puliti['servizi'],     PDO::PARAM_STR);
        $stmt->bindParam(':immagine',    $puliti['immagine'],    PDO::PARAM_STR);
        $stmt->bindParam(':id_creatore', $idCreatore,            PDO::PARAM_INT);
        $stmt->execute();

        return $this->getPerId((int) $this->db->lastInsertId());
    }

    /**
     * UPDATE — modifica completa di un annuncio (semantica PUT).
     *
     * @return array|null l'annuncio aggiornato, o null se non esiste
     */
    public function aggiorna(int $id, array $dati): ?array
    {
        if ($this->getPerId($id) === null) {
            return null; // 404 gestito dal livello API
        }

        $puliti = $this->valida($dati);

        $sql = 'UPDATE immobili
                SET titolo      = :titolo,
                    descrizione = :descrizione,
                    tipologia   = :tipologia,
                    contratto   = :contratto,
                    citta       = :citta,
                    indirizzo   = :indirizzo,
                    prezzo      = :prezzo,
                    camere      = :camere,
                    bagni       = :bagni,
                    ospiti_max  = :ospiti_max,
                    superficie  = :superficie,
                    servizi     = :servizi,
                    immagine    = :immagine
                WHERE id = :id';

        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':titolo',      $puliti['titolo'],      PDO::PARAM_STR);
        $stmt->bindParam(':descrizione', $puliti['descrizione'], PDO::PARAM_STR);
        $stmt->bindParam(':tipologia',   $puliti['tipologia'],   PDO::PARAM_STR);
        $stmt->bindParam(':contratto',   $puliti['contratto'],   PDO::PARAM_STR);
        $stmt->bindParam(':citta',       $puliti['citta'],       PDO::PARAM_STR);
        $stmt->bindParam(':indirizzo',   $puliti['indirizzo'],   PDO::PARAM_STR);
        $stmt->bindParam(':prezzo',      $puliti['prezzo'],      PDO::PARAM_STR);
        $stmt->bindParam(':camere',      $puliti['camere'],      PDO::PARAM_INT);
        $stmt->bindParam(':bagni',       $puliti['bagni'],       PDO::PARAM_INT);
        $stmt->bindParam(':ospiti_max',  $puliti['ospiti_max'],  PDO::PARAM_INT);
        $stmt->bindParam(':superficie',  $puliti['superficie'],  PDO::PARAM_INT);
        $stmt->bindParam(':servizi',     $puliti['servizi'],     PDO::PARAM_STR);
        $stmt->bindParam(':immagine',    $puliti['immagine'],    PDO::PARAM_STR);
        $stmt->bindParam(':id',          $id,                    PDO::PARAM_INT);
        $stmt->execute();

        return $this->getPerId($id);
    }

    /**
     * DELETE — rimuove un annuncio (le sue prenotazioni/richieste
     * spariscono a cascata per il vincolo ON DELETE CASCADE).
     */
    public function elimina(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM immobili WHERE id = :id');
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    // ================================================================
    // METODI DI SUPPORTO (private)
    // ================================================================

    /**
     * Valida una data in formato 'AAAA-MM-GG'.
     * Restituisce la stringa normalizzata, null se assente,
     * oppure solleva EccezioneDominio se presente ma malformata.
     */
    private function validaData(string $valore): ?string
    {
        $valore = trim($valore);
        if ($valore === '') {
            return null;
        }
        $data = DateTime::createFromFormat('Y-m-d', $valore);
        // Il confronto respinge sia i formati errati sia le date
        // "arrotolate" (es. 2026-02-31 -> 3 marzo)
        if ($data === false || $data->format('Y-m-d') !== $valore) {
            throw new EccezioneDominio('Data non valida: usare il formato AAAA-MM-GG.', 400);
        }
        return $valore;
    }

    /**
     * Valida e pulisce i dati di un annuncio.
     * Raccoglie tutti gli errori e li restituisce insieme (400).
     */
    private function valida(array $dati): array
    {
        $errori = [];

        $titolo = trim((string) ($dati['titolo'] ?? ''));
        if (mb_strlen($titolo) < 3 || mb_strlen($titolo) > 150) {
            $errori['titolo'] = 'Il titolo è obbligatorio (da 3 a 150 caratteri).';
        }

        $citta = trim((string) ($dati['citta'] ?? ''));
        if (mb_strlen($citta) < 2 || mb_strlen($citta) > 80) {
            $errori['citta'] = 'La città è obbligatoria (da 2 a 80 caratteri).';
        }

        $indirizzo = trim((string) ($dati['indirizzo'] ?? ''));
        if (mb_strlen($indirizzo) < 3 || mb_strlen($indirizzo) > 150) {
            $errori['indirizzo'] = 'L\'indirizzo è obbligatorio (da 3 a 150 caratteri).';
        }

        $descrizione = trim((string) ($dati['descrizione'] ?? ''));
        if (mb_strlen($descrizione) > 5000) {
            $errori['descrizione'] = 'La descrizione non può superare i 5000 caratteri.';
        }

        $tipologia = (string) ($dati['tipologia'] ?? '');
        if (!in_array($tipologia, self::TIPOLOGIE, true)) {
            $errori['tipologia'] = 'Tipologia non valida.';
        }

        $contratto = (string) ($dati['contratto'] ?? '');
        if (!in_array($contratto, self::CONTRATTI, true)) {
            $errori['contratto'] = "Contratto non valido: usare 'breve' o 'lungo'.";
        }

        $prezzo = filter_var($dati['prezzo'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($prezzo === false || $prezzo === null || $prezzo <= 0 || $prezzo > 100000) {
            $errori['prezzo'] = 'Il prezzo deve essere un numero positivo.';
        }

        // Interi con limiti di buon senso (evitano valori assurdi)
        $camere = filter_var($dati['camere'] ?? null, FILTER_VALIDATE_INT);
        if ($camere === false || $camere === null || $camere < 1 || $camere > 20) {
            $errori['camere'] = 'Le camere devono essere un intero tra 1 e 20.';
        }

        $bagni = filter_var($dati['bagni'] ?? null, FILTER_VALIDATE_INT);
        if ($bagni === false || $bagni === null || $bagni < 1 || $bagni > 10) {
            $errori['bagni'] = 'I bagni devono essere un intero tra 1 e 10.';
        }

        $ospitiMax = filter_var($dati['ospiti_max'] ?? null, FILTER_VALIDATE_INT);
        if ($ospitiMax === false || $ospitiMax === null || $ospitiMax < 1 || $ospitiMax > 30) {
            $errori['ospiti_max'] = 'Gli ospiti massimi devono essere un intero tra 1 e 30.';
        }

        $superficie = filter_var($dati['superficie'] ?? null, FILTER_VALIDATE_INT);
        if ($superficie === false || $superficie === null || $superficie < 10 || $superficie > 2000) {
            $errori['superficie'] = 'La superficie deve essere un intero tra 10 e 2000 m².';
        }

        // servizi: array facoltativo, solo valori del vocabolario
        $servizi = $dati['servizi'] ?? [];
        if (!is_array($servizi)) {
            $errori['servizi'] = 'I servizi devono essere una lista.';
            $servizi = [];
        } else {
            foreach ($servizi as $s) {
                if (!in_array($s, self::SERVIZI, true)) {
                    $errori['servizi'] = "Servizio sconosciuto: '$s'.";
                    break;
                }
            }
        }

        // immagine: solo file locali della cartella assets/img
        $immagine = trim((string) ($dati['immagine'] ?? ''));
        if (!preg_match('#^assets/img/[a-z0-9\-]+\.svg$#', $immagine)) {
            $errori['immagine'] = 'Immagine non valida: scegliere un file di assets/img.';
        }

        if (!empty($errori)) {
            throw new EccezioneDominio('Dati dell\'annuncio non validi.', 400, $errori);
        }

        return [
            'titolo'      => $titolo,
            'descrizione' => $descrizione,
            'tipologia'   => $tipologia,
            'contratto'   => $contratto,
            'citta'       => $citta,
            'indirizzo'   => $indirizzo,
            'prezzo'      => number_format($prezzo, 2, '.', ''),
            'camere'      => $camere,
            'bagni'       => $bagni,
            'ospiti_max'  => $ospitiMax,
            'superficie'  => $superficie,
            // il SET MySQL accetta i valori separati da virgola
            'servizi'     => implode(',', array_values(array_unique($servizi))),
            'immagine'    => $immagine,
        ];
    }

    /**
     * Conversione dei tipi per una serializzazione JSON pulita:
     * numeri come numeri, servizi come array di stringhe.
     */
    private function normalizza(array $riga): array
    {
        $riga['id']          = (int)   $riga['id'];
        $riga['prezzo']      = (float) $riga['prezzo'];
        $riga['camere']      = (int)   $riga['camere'];
        $riga['bagni']       = (int)   $riga['bagni'];
        $riga['ospiti_max']  = (int)   $riga['ospiti_max'];
        $riga['superficie']  = (int)   $riga['superficie'];
        $riga['id_creatore'] = (int)   $riga['id_creatore'];
        // Il SET arriva come stringa 'wifi,cucina,...' -> array
        $riga['servizi']     = $riga['servizi'] === ''
            ? []
            : explode(',', $riga['servizi']);
        return $riga;
    }
}
