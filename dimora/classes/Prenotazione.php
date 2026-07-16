<?php
/**
 * Classe Prenotazione
 * ---------------------------------------------------------------
 * Rappresenta la tabella `prenotazioni`, che raccoglie due flussi:
 *
 *  - PRENOTAZIONI dei soggiorni brevi: hanno check-in/check-out,
 *    ospiti e prezzo totale; nascono 'confermata'.
 *  - RICHIESTE DI CONTATTO per gli affitti lunghi: hanno un
 *    messaggio; nascono 'in_attesa' e l'admin le valuta.
 *
 * Il metodo più delicato è crea() per i soggiorni brevi: usa una
 * TRANSAZIONE con blocco di riga (SELECT ... FOR UPDATE) per
 * impedire il double-booking quando due clienti tentano di
 * prenotare date sovrapposte nello stesso istante.
 *
 * Regola di sovrapposizione fra intervalli [in1, out1) e [in2, out2):
 *     si sovrappongono  <=>  in1 < out2  AND  in2 < out1
 * (il giorno di check-out è escluso: chi esce il 15 e chi entra
 *  il 15 non sono in conflitto).
 */

class Prenotazione extends Modello
{
    /** Stati ammessi (rispecchia l'ENUM MySQL). */
    private const STATI_VALIDI = ['in_attesa', 'confermata', 'annullata'];

    /** Durata massima di un soggiorno breve, in notti. */
    private const MAX_NOTTI = 90;

    /**
     * Lettura comune: il JOIN con `immobili` arricchisce ogni riga
     * con titolo, città e tipo di contratto dell'annuncio.
     */
    private const SQL_LETTURA = '
        SELECT
            p.id,
            p.id_immobile,
            i.titolo    AS titolo_immobile,
            i.citta     AS citta,
            i.contratto AS contratto,
            p.nome_cliente,
            p.email_cliente,
            p.check_in,
            p.check_out,
            p.ospiti,
            p.messaggio,
            p.prezzo_totale,
            p.codice_prenotazione,
            p.stato,
            p.creata_il
        FROM prenotazioni p
        INNER JOIN immobili i ON i.id = p.id_immobile';

    /**
     * READ (elenco, area riservata) — tutte le prenotazioni e
     * richieste, eventualmente filtrate per immobile.
     */
    public function getTutte(?int $idImmobile = null): array
    {
        $sql = self::SQL_LETTURA;
        if ($idImmobile !== null) {
            $sql .= ' WHERE p.id_immobile = :id_immobile';
        }
        $sql .= ' ORDER BY p.creata_il DESC';

        $stmt = $this->db->prepare($sql);
        if ($idImmobile !== null) {
            $stmt->bindParam(':id_immobile', $idImmobile, PDO::PARAM_INT);
        }
        $stmt->execute();

        return array_map([$this, 'normalizza'], $stmt->fetchAll());
    }

    /**
     * READ (dettaglio per id, uso interno/area riservata).
     */
    public function getPerId(int $id): ?array
    {
        $stmt = $this->db->prepare(self::SQL_LETTURA . ' WHERE p.id = :id');
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $riga = $stmt->fetch();
        return $riga === false ? null : $this->normalizza($riga);
    }

    /**
     * READ (pubblico) — il cliente ritrova prenotazione o richiesta
     * con il codice univoco ricevuto alla conferma.
     */
    public function getPerCodice(string $codice): ?array
    {
        $codice = strtoupper(trim($codice));

        $stmt = $this->db->prepare(self::SQL_LETTURA . ' WHERE p.codice_prenotazione = :codice');
        $stmt->bindParam(':codice', $codice, PDO::PARAM_STR);
        $stmt->execute();

        $riga = $stmt->fetch();
        return $riga === false ? null : $this->normalizza($riga);
    }

    /**
     * CREATE (pubblico) — nuova prenotazione (breve) o richiesta (lungo).
     *
     * @param array $dati dal client:
     *   comuni : id_immobile, nome_cliente, email_cliente
     *   breve  : check_in, check_out, ospiti
     *   lungo  : messaggio (facoltativo)
     *
     * @return array la riga creata (con codice da comunicare)
     * @throws EccezioneDominio 400 dati non validi, 404 immobile
     *                          inesistente, 409 date non disponibili
     */
    public function crea(array $dati): array
    {
        // ---------- 1) Validazione dei campi comuni -----------------
        $errori = [];

        $idImmobile = filter_var($dati['id_immobile'] ?? null, FILTER_VALIDATE_INT);
        if ($idImmobile === false || $idImmobile === null || $idImmobile < 1) {
            $errori['id_immobile'] = 'Identificativo immobile mancante o non valido.';
        }

        $nome = trim((string) ($dati['nome_cliente'] ?? ''));
        if (mb_strlen($nome) < 2 || mb_strlen($nome) > 100) {
            $errori['nome_cliente'] = 'Il nome è obbligatorio (da 2 a 100 caratteri).';
        }

        $email = trim((string) ($dati['email_cliente'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 100) {
            $errori['email_cliente'] = 'Indirizzo email non valido.';
        }

        if (!empty($errori)) {
            throw new EccezioneDominio('Dati non validi.', 400, $errori);
        }

        // ---------- 2) Transazione ----------------------------------
        try {
            $this->db->beginTransaction();

            // FOR UPDATE blocca la riga dell'immobile fino al commit:
            // due richieste concorrenti sullo stesso immobile vengono
            // serializzate, rendendo affidabile il controllo date.
            $stmt = $this->db->prepare(
                'SELECT contratto, prezzo, ospiti_max FROM immobili WHERE id = :id FOR UPDATE'
            );
            $stmt->bindParam(':id', $idImmobile, PDO::PARAM_INT);
            $stmt->execute();
            $immobile = $stmt->fetch();

            if ($immobile === false) {
                throw new EccezioneDominio('Immobile non trovato.', 404);
            }

            if ($immobile['contratto'] === 'breve') {
                $nuovoId = $this->creaPrenotazioneBreve($idImmobile, $nome, $email, $dati, $immobile);
            } else {
                $nuovoId = $this->creaRichiestaLunga($idImmobile, $nome, $email, $dati);
            }

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e; // la traduzione in HTTP spetta al livello API
        }

        return $this->getPerId($nuovoId);
    }

    /**
     * UPDATE (area riservata) — cambia lo stato di una prenotazione
     * o richiesta. La (ri)conferma di una prenotazione breve riesegue
     * il controllo di sovrapposizione: le date potrebbero essere
     * state occupate nel frattempo.
     *
     * @return array|null la riga aggiornata, o null se non esiste
     * @throws EccezioneDominio 400 stato sconosciuto, 409 date occupate
     */
    public function cambiaStato(int $id, string $stato): ?array
    {
        if (!in_array($stato, self::STATI_VALIDI, true)) {
            throw new EccezioneDominio(
                "Stato non valido: usare uno tra '" . implode("', '", self::STATI_VALIDI) . "'.",
                400
            );
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'SELECT id_immobile, check_in, check_out, stato
                 FROM prenotazioni WHERE id = :id FOR UPDATE'
            );
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $riga = $stmt->fetch();

            if ($riga === false) {
                $this->db->rollBack();
                return null; // 404 gestito dal livello API
            }

            // Se si sta CONFERMANDO una prenotazione con date che
            // prima non era confermata, le date vanno ricontrollate.
            $vaRicontrollata = $stato === 'confermata'
                && $riga['stato'] !== 'confermata'
                && $riga['check_in'] !== null;

            if ($vaRicontrollata) {
                // Blocco dell'immobile per serializzare il controllo
                $stmt = $this->db->prepare('SELECT id FROM immobili WHERE id = :id FOR UPDATE');
                $stmt->bindParam(':id', $riga['id_immobile'], PDO::PARAM_INT);
                $stmt->execute();

                if ($this->esisteSovrapposizione(
                    (int) $riga['id_immobile'],
                    $riga['check_in'],
                    $riga['check_out'],
                    $id // esclude sé stessa dal controllo
                )) {
                    throw new EccezioneDominio(
                        'Impossibile confermare: le date sono state nel frattempo occupate da un\'altra prenotazione.',
                        409
                    );
                }
            }

            $stmt = $this->db->prepare('UPDATE prenotazioni SET stato = :stato WHERE id = :id');
            $stmt->bindParam(':stato', $stato, PDO::PARAM_STR);
            $stmt->bindParam(':id',    $id,    PDO::PARAM_INT);
            $stmt->execute();

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $this->getPerId($id);
    }

    /**
     * DELETE (area riservata) — elimina definitivamente una riga.
     */
    public function elimina(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM prenotazioni WHERE id = :id');
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    // ================================================================
    // METODI DI SUPPORTO (private)
    // ================================================================

    /**
     * Flusso SOGGIORNO BREVE: valida le date e gli ospiti, controlla
     * la sovrapposizione, calcola il prezzo totale e inserisce.
     * Va chiamato DENTRO la transazione aperta da crea().
     *
     * @return int l'id della prenotazione inserita
     */
    private function creaPrenotazioneBreve(
        int $idImmobile,
        string $nome,
        string $email,
        array $dati,
        array $immobile
    ): int {
        $errori = [];

        // --- date in formato stretto AAAA-MM-GG ---------------------
        $checkIn  = $this->parsaData((string) ($dati['check_in']  ?? ''));
        $checkOut = $this->parsaData((string) ($dati['check_out'] ?? ''));

        if ($checkIn === null)  { $errori['check_in']  = 'Data di check-in non valida (AAAA-MM-GG).'; }
        if ($checkOut === null) { $errori['check_out'] = 'Data di check-out non valida (AAAA-MM-GG).'; }

        if ($checkIn !== null && $checkOut !== null) {
            $oggi = new DateTime('today');

            if ($checkIn < $oggi) {
                $errori['check_in'] = 'Il check-in non può essere nel passato.';
            } elseif ($checkOut <= $checkIn) {
                $errori['check_out'] = 'Il check-out deve essere successivo al check-in.';
            } else {
                $notti = (int) $checkIn->diff($checkOut)->days;
                if ($notti > self::MAX_NOTTI) {
                    $errori['check_out'] = 'Soggiorno troppo lungo: massimo ' . self::MAX_NOTTI . ' notti.';
                }
            }
        }

        // --- ospiti entro la capienza -------------------------------
        $ospiti = filter_var($dati['ospiti'] ?? null, FILTER_VALIDATE_INT);
        if ($ospiti === false || $ospiti === null || $ospiti < 1) {
            $errori['ospiti'] = 'Il numero di ospiti deve essere un intero maggiore di zero.';
        } elseif ($ospiti > (int) $immobile['ospiti_max']) {
            $errori['ospiti'] = 'L\'immobile ospita al massimo ' . $immobile['ospiti_max'] . ' persone.';
        }

        if (!empty($errori)) {
            throw new EccezioneDominio('Dati della prenotazione non validi.', 400, $errori);
        }

        // --- controllo di sovrapposizione (l'immobile è già bloccato) --
        if ($this->esisteSovrapposizione(
            $idImmobile,
            $checkIn->format('Y-m-d'),
            $checkOut->format('Y-m-d')
        )) {
            throw new EccezioneDominio(
                'L\'immobile non è disponibile nelle date scelte.',
                409
            );
        }

        // --- prezzo totale: notti × prezzo a notte (snapshot) --------
        $notti  = (int) $checkIn->diff($checkOut)->days;
        $totale = number_format($notti * (float) $immobile['prezzo'], 2, '.', '');

        $codice  = $this->generaCodiceUnivoco();
        $dataIn  = $checkIn->format('Y-m-d');
        $dataOut = $checkOut->format('Y-m-d');

        $stmt = $this->db->prepare(
            "INSERT INTO prenotazioni
                 (id_immobile, nome_cliente, email_cliente, check_in, check_out,
                  ospiti, prezzo_totale, codice_prenotazione, stato)
             VALUES
                 (:id_immobile, :nome, :email, :check_in, :check_out,
                  :ospiti, :totale, :codice, 'confermata')"
        );
        $stmt->bindParam(':id_immobile', $idImmobile, PDO::PARAM_INT);
        $stmt->bindParam(':nome',        $nome,       PDO::PARAM_STR);
        $stmt->bindParam(':email',       $email,      PDO::PARAM_STR);
        $stmt->bindParam(':check_in',    $dataIn,     PDO::PARAM_STR);
        $stmt->bindParam(':check_out',   $dataOut,    PDO::PARAM_STR);
        $stmt->bindParam(':ospiti',      $ospiti,     PDO::PARAM_INT);
        $stmt->bindParam(':totale',      $totale,     PDO::PARAM_STR);
        $stmt->bindParam(':codice',      $codice,     PDO::PARAM_STR);
        $stmt->execute();

        return (int) $this->db->lastInsertId();
    }

    /**
     * Flusso AFFITTO LUNGO: registra una richiesta di contatto
     * 'in_attesa' con l'eventuale messaggio del cliente.
     *
     * @return int l'id della richiesta inserita
     */
    private function creaRichiestaLunga(
        int $idImmobile,
        string $nome,
        string $email,
        array $dati
    ): int {
        $messaggio = trim((string) ($dati['messaggio'] ?? ''));
        if (mb_strlen($messaggio) > 2000) {
            throw new EccezioneDominio(
                'Dati della richiesta non validi.',
                400,
                ['messaggio' => 'Il messaggio non può superare i 2000 caratteri.']
            );
        }

        $codice = $this->generaCodiceUnivoco();

        $stmt = $this->db->prepare(
            "INSERT INTO prenotazioni
                 (id_immobile, nome_cliente, email_cliente, messaggio,
                  codice_prenotazione, stato)
             VALUES
                 (:id_immobile, :nome, :email, :messaggio, :codice, 'in_attesa')"
        );
        $stmt->bindParam(':id_immobile', $idImmobile, PDO::PARAM_INT);
        $stmt->bindParam(':nome',        $nome,       PDO::PARAM_STR);
        $stmt->bindParam(':email',       $email,      PDO::PARAM_STR);
        $stmt->bindParam(':messaggio',   $messaggio,  PDO::PARAM_STR);
        $stmt->bindParam(':codice',      $codice,     PDO::PARAM_STR);
        $stmt->execute();

        return (int) $this->db->lastInsertId();
    }

    /**
     * Verifica se esiste una prenotazione CONFERMATA dell'immobile
     * che si sovrappone all'intervallo [checkIn, checkOut).
     *
     * @param int      $idImmobile immobile da controllare
     * @param string   $checkIn    data 'AAAA-MM-GG'
     * @param string   $checkOut   data 'AAAA-MM-GG'
     * @param int|null $escludiId  id di una prenotazione da ignorare
     *                             (usato nella riconferma di sé stessa)
     */
    private function esisteSovrapposizione(
        int $idImmobile,
        string $checkIn,
        string $checkOut,
        ?int $escludiId = null
    ): bool {
        $sql = "SELECT COUNT(*)
                FROM prenotazioni
                WHERE id_immobile = :id_immobile
                  AND stato = 'confermata'
                  AND check_in  < :check_out
                  AND check_out > :check_in";
        if ($escludiId !== null) {
            $sql .= ' AND id <> :escludi';
        }

        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':id_immobile', $idImmobile, PDO::PARAM_INT);
        $stmt->bindParam(':check_in',    $checkIn,    PDO::PARAM_STR);
        $stmt->bindParam(':check_out',   $checkOut,   PDO::PARAM_STR);
        if ($escludiId !== null) {
            $stmt->bindParam(':escludi', $escludiId, PDO::PARAM_INT);
        }
        $stmt->execute();

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Data 'AAAA-MM-GG' -> DateTime a mezzanotte, oppure null se
     * malformata (il chiamante decide il messaggio d'errore).
     */
    private function parsaData(string $valore): ?DateTime
    {
        $valore = trim($valore);
        $data = DateTime::createFromFormat('Y-m-d', $valore);
        if ($data === false || $data->format('Y-m-d') !== $valore) {
            return null;
        }
        $data->setTime(0, 0, 0);
        return $data;
    }

    /**
     * Genera un codice di 8 caratteri esadecimali crittograficamente
     * casuali, garantendone l'unicità in tabella (il vincolo UNIQUE
     * dello schema resta come ultima linea di difesa).
     */
    private function generaCodiceUnivoco(): string
    {
        do {
            $codice = strtoupper(bin2hex(random_bytes(4)));

            $stmt = $this->db->prepare(
                'SELECT COUNT(*) FROM prenotazioni WHERE codice_prenotazione = :codice'
            );
            $stmt->bindParam(':codice', $codice, PDO::PARAM_STR);
            $stmt->execute();
        } while ((int) $stmt->fetchColumn() > 0);

        return $codice;
    }

    /**
     * Conversione dei tipi per una serializzazione JSON pulita.
     */
    private function normalizza(array $riga): array
    {
        $riga['id']            = (int) $riga['id'];
        $riga['id_immobile']   = (int) $riga['id_immobile'];
        $riga['ospiti']        = $riga['ospiti'] === null ? null : (int) $riga['ospiti'];
        $riga['prezzo_totale'] = $riga['prezzo_totale'] === null ? null : (float) $riga['prezzo_totale'];
        return $riga;
    }
}
