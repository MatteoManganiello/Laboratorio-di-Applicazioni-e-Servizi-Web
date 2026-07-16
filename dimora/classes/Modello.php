<?php
/**
 * Classe astratta Modello
 * ---------------------------------------------------------------
 * Classe base da cui derivano tutte le classi che rappresentano
 * le tabelle del database (Utente, Evento, Prenotazione).
 *
 * Dimostra due concetti chiave dell'OOP richiesti dalla traccia:
 *
 *  - EREDITARIETÀ: il codice comune (l'ottenimento della
 *    connessione PDO) è scritto una sola volta qui e riusato
 *    da tutte le classi figlie tramite "extends".
 *
 *  - INCAPSULAMENTO: la proprietà $db è dichiarata "protected",
 *    quindi è visibile alle classi figlie ma NON al codice
 *    esterno, che non deve poter manipolare direttamente
 *    la connessione.
 *
 * "abstract" impedisce di istanziare direttamente questa classe:
 * ha senso creare un Evento o un Utente, non un Modello generico.
 */

abstract class Modello
{
    /**
     * Connessione PDO condivisa, ottenuta dal Singleton Database.
     * Visibilità "protected": accessibile solo a questa classe
     * e alle sue sottoclassi.
     */
    protected PDO $db;

    /**
     * COSTRUTTORE — invocato (anche implicitamente, se la figlia
     * non lo ridefinisce) alla creazione di ogni oggetto modello.
     * Recupera l'unica istanza della connessione al database.
     */
    public function __construct()
    {
        $this->db = Database::getInstance()->getConnessione();
    }
}
