<?php
/**
 * Classe Utente
 * ---------------------------------------------------------------
 * Rappresenta la tabella `utenti` e incapsula tutta la logica
 * di autenticazione degli amministratori.
 *
 * Estende la classe astratta Modello, dalla quale eredita la
 * connessione PDO ($this->db, proprietà protected).
 *
 * Sicurezza:
 *  - le query usano SEMPRE istruzioni preparate (prepare/bindParam)
 *    per prevenire la SQL injection;
 *  - le password sono verificate con password_verify() contro
 *    l'hash bcrypt salvato: la password in chiaro non viene mai
 *    memorizzata né confrontata direttamente.
 */

class Utente extends Modello
{
    /**
     * Verifica le credenziali di accesso di un amministratore.
     *
     * @param string $username lo username inserito nel form di login
     * @param string $password la password in chiaro inserita nel form
     *
     * @return array|null i dati dell'utente (SENZA l'hash della
     *                    password) se le credenziali sono corrette,
     *                    null in caso contrario
     */
    public function verificaCredenziali(string $username, string $password): ?array
    {
        $sql = 'SELECT id, username, email, password_hash, nome_completo, ruolo
                FROM utenti
                WHERE username = :username';

        // Istruzione preparata: il valore dell'utente viaggia come
        // parametro separato dal testo SQL, quindi non può alterarlo.
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':username', $username, PDO::PARAM_STR);
        $stmt->execute();

        $utente = $stmt->fetch();

        // Utente inesistente: si restituisce null senza specificare
        // al chiamante SE è sbagliato lo username o la password
        // (non dare indizi utili a un attaccante).
        if ($utente === false) {
            return null;
        }

        // password_verify() confronta la password in chiaro con
        // l'hash bcrypt in modo sicuro (resistente ai timing attack).
        if (!password_verify($password, $utente['password_hash'])) {
            return null;
        }

        // Se l'algoritmo di hashing predefinito di PHP è cambiato
        // (o il "cost" è aumentato), si aggiorna l'hash in modo
        // trasparente al prossimo login riuscito.
        if (password_needs_rehash($utente['password_hash'], PASSWORD_DEFAULT)) {
            $this->aggiornaHashPassword((int) $utente['id'], $password);
        }

        // L'hash non deve MAI uscire da questa classe
        // (né finire in sessione o in una risposta JSON).
        unset($utente['password_hash']);

        return $utente;
    }

    /**
     * Recupera un utente a partire dal suo id (usato ad esempio
     * per mostrare i dati dell'admin loggato nell'area riservata).
     *
     * @param int $id chiave primaria dell'utente
     * @return array|null i dati dell'utente, senza hash, o null
     */
    public function getPerId(int $id): ?array
    {
        $sql = 'SELECT id, username, email, nome_completo, ruolo, creato_il
                FROM utenti
                WHERE id = :id';

        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $utente = $stmt->fetch();
        return $utente === false ? null : $utente;
    }

    /**
     * Rigenera e salva l'hash della password di un utente.
     * Metodo "private": è un dettaglio interno di implementazione,
     * il codice esterno non deve poterlo invocare direttamente.
     */
    private function aggiornaHashPassword(int $id, string $password): void
    {
        $nuovoHash = password_hash($password, PASSWORD_DEFAULT);

        $sql = 'UPDATE utenti SET password_hash = :hash WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        $stmt->bindParam(':hash', $nuovoHash, PDO::PARAM_STR);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
    }
}
