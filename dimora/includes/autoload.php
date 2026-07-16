<?php
/**
 * Autoloader delle classi
 * ---------------------------------------------------------------
 * Registra una funzione che PHP invoca automaticamente la prima
 * volta che una classe viene utilizzata: il file corrispondente
 * viene caricato dalla cartella /classes senza bisogno di
 * scrivere manualmente decine di require_once.
 *
 * Convenzione adottata: nome classe = nome file (Evento.php).
 */

spl_autoload_register(function (string $nomeClasse): void {
    $percorso = __DIR__ . '/../classes/' . $nomeClasse . '.php';

    if (is_file($percorso)) {
        require_once $percorso;
    }
});
