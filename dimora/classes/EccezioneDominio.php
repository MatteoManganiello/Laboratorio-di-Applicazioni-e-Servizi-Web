<?php
/**
 * Classe EccezioneDominio
 * ---------------------------------------------------------------
 * Eccezione personalizzata per gli errori di "logica di dominio":
 * dati non validi, evento inesistente, posti esauriti, ecc.
 *
 * Le classi del modello (Evento, Prenotazione, ...) la sollevano
 * SENZA sapere nulla di HTTP: si limitano a suggerire un codice
 * di stato appropriato. È poi il livello API a tradurla nella
 * risposta JSON con http_response_code().
 *
 * Questa separazione dei livelli (dominio ≠ trasporto HTTP)
 * mantiene le classi riutilizzabili anche fuori dalle API.
 */

class EccezioneDominio extends RuntimeException
{
    /**
     * Eventuali dettagli strutturati dell'errore, ad esempio
     * l'elenco campo => messaggio prodotto dalla validazione.
     */
    private array $dettagli;

    /**
     * COSTRUTTORE
     *
     * @param string $messaggio  descrizione leggibile dell'errore
     * @param int    $statoHttp  codice di stato HTTP suggerito
     *                           (400 dati non validi, 404 non trovato,
     *                            409 conflitto, ...)
     * @param array  $dettagli   dettagli opzionali per il client
     */
    public function __construct(string $messaggio, int $statoHttp = 400, array $dettagli = [])
    {
        // Il codice HTTP viene memorizzato nel campo "code"
        // già previsto dalla classe base Exception.
        parent::__construct($messaggio, $statoHttp);
        $this->dettagli = $dettagli;
    }

    /**
     * Restituisce il codice di stato HTTP suggerito.
     * Se per qualche motivo il codice non è valido, si
     * ripiega prudentemente su 400 Bad Request.
     */
    public function getStatoHttp(): int
    {
        $codice = $this->getCode();
        return ($codice >= 400 && $codice <= 599) ? $codice : 400;
    }

    /**
     * Restituisce i dettagli strutturati (può essere vuoto).
     */
    public function getDettagli(): array
    {
        return $this->dettagli;
    }
}
