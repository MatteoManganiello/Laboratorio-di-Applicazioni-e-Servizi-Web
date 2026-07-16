<?php
/**
 * Classe Database
 * ---------------------------------------------------------------
 * Classe di utility per la connessione al database MySQL tramite
 * l'estensione PDO (PHP Data Objects).
 *
 * Implementa il design pattern SINGLETON: garantisce che esista
 * una sola istanza della connessione per l'intero ciclo di vita
 * della richiesta HTTP, evitando connessioni multiple inutili.
 *
 * Progetto d'esame - Laboratorio di Applicazioni e Servizi Web
 */

class Database
{
    // ------------------------------------------------------------
    // PARAMETRI DI CONFIGURAZIONE (incapsulamento: private const)
    // In un ambiente di produzione andrebbero letti da variabili
    // d'ambiente o da un file di configurazione esterno al web root.
    // ------------------------------------------------------------
    private const DB_HOST    = 'localhost';
    private const DB_NAME    = 'dimora';
    private const DB_USER    = 'root';
    private const DB_PASS    = '';
    private const DB_CHARSET = 'utf8mb4';

    /**
     * Unica istanza della classe (pattern Singleton).
     * "static" perché appartiene alla classe, non ai singoli oggetti;
     * "private" perché accessibile solo dall'interno della classe.
     */
    private static ?Database $istanza = null;

    /**
     * Oggetto PDO che rappresenta la connessione attiva al database.
     */
    private PDO $connessione;

    /**
     * COSTRUTTORE — dichiarato "private" per impedire l'istanziazione
     * diretta con "new Database()" dall'esterno: l'unico punto di
     * accesso è il metodo statico getInstance().
     *
     * @throws PDOException se la connessione al database fallisce
     */
    private function __construct()
    {
        // DSN (Data Source Name): stringa che descrive la sorgente dati
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            self::DB_HOST,
            self::DB_NAME,
            self::DB_CHARSET
        );

        // Opzioni di configurazione di PDO
        $opzioni = [
            // Gli errori sollevano eccezioni PDOException,
            // gestibili con blocchi try/catch
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            // I risultati delle query sono array associativi
            // (chiave = nome colonna), senza duplicati numerici
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            // Disabilita l'emulazione delle istruzioni preparate:
            // i prepared statement sono eseguiti nativamente dal
            // server MySQL, per la massima protezione da SQL injection
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        // La gestione dell'errore con try/catch è demandata al
        // chiamante (getInstance), che può decidere come reagire.
        $this->connessione = new PDO($dsn, self::DB_USER, self::DB_PASS, $opzioni);
    }

    /**
     * Punto di accesso pubblico all'istanza unica della classe.
     * Alla prima chiamata crea l'istanza (lazy initialization);
     * alle successive restituisce quella già esistente.
     *
     * @return Database l'istanza unica della classe
     */
    public static function getInstance(): Database
    {
        if (self::$istanza === null) {
            try {
                self::$istanza = new Database();
            } catch (PDOException $e) {
                // Non si espone MAI il messaggio originale dell'eccezione
                // (potrebbe contenere credenziali o dettagli interni):
                // lo si registra nel log del server e si rilancia
                // un'eccezione generica.
                error_log('Errore di connessione al database: ' . $e->getMessage());
                throw new RuntimeException('Impossibile connettersi al database.');
            }
        }
        return self::$istanza;
    }

    /**
     * Restituisce l'oggetto PDO per eseguire le query.
     * Le classi del modello (Evento, Utente, Prenotazione)
     * useranno questo metodo per preparare le istruzioni.
     *
     * @return PDO la connessione attiva
     */
    public function getConnessione(): PDO
    {
        return $this->connessione;
    }

    /**
     * Il pattern Singleton richiede di impedire anche la clonazione
     * dell'istanza ("clone $oggetto") ...
     */
    private function __clone()
    {
    }

    /**
     * ... e la sua deserializzazione (unserialize()), che creerebbe
     * una seconda istanza aggirando il costruttore privato.
     */
    public function __wakeup(): void
    {
        throw new RuntimeException('La deserializzazione di un Singleton non è consentita.');
    }
}
