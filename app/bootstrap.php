<?php

/**
 * SW Booking - Avvio del codice applicativo
 *
 * Questo file contiene SOLO cio' che deve esistere prima che una classe
 * sia istanziabile. Non dipende da config.php e non tocca il database:
 * install.php lo include su un'installazione ancora vuota.
 *
 * Responsabilita':
 *   1. verifica del requisito minimo di PHP
 *   2. definizione delle tre costanti globali
 *   3. registrazione dell'autoloader PSR-4
 *   4. handler di emergenza per gli errori che avvengono prima di App
 *
 * Tutto cio' che richiede config.php - connessione, sessione, fuso orario,
 * impostazioni, routing - appartiene ad App. Vedi SPECIFICHE.md par. 5.
 *
 * NOTA: questo e' l'unico file di app/ senza la guardia "defined('SWB')",
 * perche' e' il file che quella costante la definisce. Un accesso diretto
 * via browser non produce output ne' effetti: registra un autoloader e
 * termina.
 *
 * @package SWB
 */

declare(strict_types=1);

// ==============================================================
// 1. REQUISITO MINIMO DI PHP
// ==============================================================
//
// Il controllo viene prima di tutto il resto: su PHP 7.x le sintassi
// usate nel progetto (enum, readonly, tipi never) generano un errore
// di parsing incomprensibile per chi installa. Meglio un messaggio
// leggibile che una pagina bianca.

if (version_compare(PHP_VERSION, '8.2.0', '<')) {
    $messaggio = 'SW Booking richiede PHP 8.2 o superiore. '
        . 'Versione attualmente in uso: ' . PHP_VERSION . '. '
        . 'Contatta il tuo hosting per aggiornare la versione di PHP.';

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $messaggio . PHP_EOL);
        exit(1);
    }

    if (!headers_sent()) {
        header('HTTP/1.1 500 Internal Server Error');
        header('Content-Type: text/plain; charset=utf-8');
    }

    echo $messaggio;
    exit(1);
}

// ==============================================================
// 2. COSTANTI GLOBALI
// ==============================================================
//
// Sono tre e restano tre (SPECIFICHE.md par. 5). Ogni proposta di
// aggiungerne una quarta passa da LA REGOLA del README.
//
// I percorsi derivati si compongono al punto d'uso a partire da
// SWB_ROOT: "SWB_ROOT . '/storage/logs'" e' piu' leggibile di una
// costante in piu' da ricordare.

/**
 * Guardia contro l'accesso diretto ai file di app/.
 * Ogni altro file PHP dell'applicazione si apre con:
 *     defined('SWB') || exit;
 */
define('SWB', true);

/**
 * Radice del progetto, senza barra finale.
 * Questo file sta in app/, quindi la radice e' la cartella superiore.
 */
define('SWB_ROOT', dirname(__DIR__));

/**
 * Versione del codice installato.
 *
 * E' l'UNICA fonte della versione nel progetto: non esistono altre
 * costanti o proprieta' di versione. Nel database vive
 * settings.app_version, che ha significato diverso - la versione con
 * cui il database e' allineato - e il cui scostamento da questa
 * costante innesca le migrazioni.
 *
 * Usata da: footer del pannello, installer, header HTML, log,
 * controllo aggiornamenti, cache busting di CSS e JS.
 */
define('SWB_VERSION', '0.1.2');

// ==============================================================
// 3. IMPOSTAZIONI DI BASE DEL RUNTIME
// ==============================================================
//
// Impostazioni valide in ogni contesto, database o meno.
// Il fuso orario NON viene impostato qui: dipende dalle impostazioni
// salvate nel database ed e' compito di App.

// Gli errori non si mostrano mai al visitatore per impostazione
// predefinita. App riattiva la visualizzazione se config.php ha
// debug = true.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

// L'intero progetto lavora in UTF-8: dal database alle email.
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

// ==============================================================
// 4. AUTOLOADER PSR-4
// ==============================================================
//
// Mappa il namespace SWB\ sulla cartella app/.
//
//     SWB\Core\Db              ->  app/Core/Db.php
//     SWB\Models\Apartment     ->  app/Models/Apartment.php
//     SWB\Controllers\Admin\X  ->  app/Controllers/Admin/X.php
//
// Nessun Composer, nessuna mappa di classi da rigenerare: il nome del
// file corrisponde sempre al nome della classe.

spl_autoload_register(
    /**
     * @param string $class Nome completo della classe da caricare
     */
    static function (string $class): void {
        $prefisso = 'SWB\\';
        $lunghezza = strlen($prefisso);

        // Non e' una nostra classe: lascia il turno agli altri autoloader.
        if (strncmp($class, $prefisso, $lunghezza) !== 0) {
            return;
        }

        $relativo = substr($class, $lunghezza);

        // Difesa contro il path traversal.
        //
        // I nomi di classe provengono sempre dal codice sorgente, mai da
        // input dell'utente, quindi in condizioni normali questo controllo
        // non scatta mai. Costa nulla e chiude la porta a un eventuale
        // class_exists() su un valore che arriva dall'esterno.
        if (preg_match('/^[A-Za-z0-9_\\\\]+$/', $relativo) !== 1) {
            return;
        }

        $file = SWB_ROOT . '/app/' . str_replace('\\', '/', $relativo) . '.php';

        if (is_file($file)) {
            require $file;
        }
    }
);

// ==============================================================
// 5. ECCEZIONI DEL CORE
// ==============================================================
//
// app/Core/Exceptions.php dichiara piu' classi in un solo file, cosa
// che l'autoloader PSR-4 non puo' risolvere: cerca un file per
// classe. Sono classi vuote e il caricamento costa nulla, quindi si
// includono qui una volta per tutte.

require SWB_ROOT . '/app/Core/Exceptions.php';

// ==============================================================
// 6. HANDLER DI EMERGENZA
// ==============================================================
//
// Cattura gli errori che avvengono PRIMA che App abbia installato
// l'handler completo: un config.php malformato, un file mancante,
// un errore dentro App::boot() stesso.
//
// Registra su error_log() di PHP e non su storage/logs, perche' in
// questa fase la cartella potrebbe non esistere o non essere
// scrivibile: error_log() funziona sempre e finisce dove l'hosting
// ha deciso.
//
// App sostituisce entrambi gli handler con quelli basati su Log non
// appena la configurazione e' disponibile.

/**
 * Mostra al visitatore un messaggio generico e registra il dettaglio.
 *
 * Il messaggio all'utente non contiene mai percorsi, nomi di file o
 * numeri di riga: sono informazioni utili a chi attacca e inutili a
 * chi legge.
 *
 * @param string $dettaglio Testo tecnico destinato solo al log
 */
function swb_emergenza(string $dettaglio): void
{
    error_log('[SW Booking] ' . $dettaglio);

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Errore: ' . $dettaglio . PHP_EOL);
        return;
    }

    // Se l'output e' gia' partito non si puo' fare altro senza
    // rovinare la pagina a meta'.
    if (headers_sent()) {
        return;
    }

    header('HTTP/1.1 500 Internal Server Error');
    header('Content-Type: text/html; charset=utf-8');

    echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8">'
        . '<title>Errore</title></head><body>'
        . '<h1>Si &egrave; verificato un errore</h1>'
        . '<p>Il servizio non &egrave; momentaneamente disponibile. '
        . 'Riprova fra qualche minuto.</p>'
        . '</body></html>';
}

/**
 * Eccezioni non catturate.
 */
set_exception_handler(static function (Throwable $e): void {
    swb_emergenza(sprintf(
        '%s: %s in %s:%d',
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    ));
    exit(1);
});

/**
 * Errori fatali, che non passano da set_exception_handler.
 */
register_shutdown_function(static function (): void {
    $errore = error_get_last();

    if ($errore === null) {
        return;
    }

    $fatali = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR;

    if (($errore['type'] & $fatali) === 0) {
        return;
    }

    swb_emergenza(sprintf(
        'Errore fatale: %s in %s:%d',
        $errore['message'],
        $errore['file'],
        $errore['line']
    ));
});
