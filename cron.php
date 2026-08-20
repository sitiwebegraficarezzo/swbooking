<?php

/**
 * SW Booking - Manutenzione periodica
 *
 * Fa scadere le prenotazioni non pagate entro il termine e ripulisce
 * il registro. Non contiene regole proprie: chiama BookingService,
 * che possiede gia' la logica di scadenza e l'invio delle
 * notifiche.
 *
 * ==============================================================
 * COME SI ESEGUE
 * ==============================================================
 *
 * Da riga di comando, se l'hosting la offre:
 *
 *     /usr/bin/php /percorso/della/installazione/cron.php
 *
 * Oppure via HTTP, indicando la chiave che si trova nel pannello:
 *
 *     https://ilmiosito.it/booking/cron.php?key=LA-CHIAVE
 *
 * Ogni quindici minuti e' piu' che sufficiente. Anche ogni ora va
 * bene: le date restano comunque corrette, perche' le query di
 * disponibilita' escludono le prenotazioni oltre il termine anche
 * prima che qualcuno le marchi.
 *
 * ==============================================================
 * ESEGUIRLO PIU' VOLTE E' SICURO
 * ==============================================================
 *
 * Una prenotazione gia' scaduta non viene toccata di nuovo, perche'
 * expireStale() cerca solo quelle ancora in attesa. Le email non si
 * ripetono, perche' MailService registra cosa ha gia' inviato. Due
 * esecuzioni sovrapposte non fanno danni.
 *
 * ==============================================================
 * NON PRODUCE HTML
 * ==============================================================
 *
 * Poche righe di testo, cosi' che il messaggio del cron sia
 * leggibile nella posta del sistema e nei registri dell'hosting.
 */

declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

use SWB\Core\App;
use SWB\Core\Log;
use SWB\Core\Setting;
use SWB\Services\BookingService;

/** Vero se avviato da riga di comando. */
$daShell = PHP_SAPI === 'cli';

/**
 * Scrive una riga e prosegue.
 */
$riga = static function (string $testo) use ($daShell): void {
    echo $testo . ($daShell ? PHP_EOL : "\n");
};

// Da HTTP la risposta e' testo semplice: un cron che riceve HTML si
// ritrova marcatura nel messaggio di posta del sistema.
if (!$daShell) {
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
}

// ==============================================================
// AVVIO
// ==============================================================

try {
    App::boot();
} catch (Throwable $e) {
    if (!$daShell) {
        http_response_code(503);
    }

    $riga('ERRORE: il programma non e\' configurato.');

    exit(1);
}

// ==============================================================
// CHIAVE
// ==============================================================
//
// Da riga di comando non serve: chi ha accesso alla shell ha gia'
// accesso al database. Da HTTP e' obbligatoria, altrimenti chiunque
// conosca l'indirizzo potrebbe eseguire operazioni sui dati.

if (!$daShell) {
    $attesa = trim((string) Setting::get('cron_key', ''));
    $ricevuta = isset($_GET['key']) ? trim((string) $_GET['key']) : '';

    // hash_equals confronta in tempo costante: un confronto normale
    // impiega tempi diversi secondo quanti caratteri combaciano, e
    // quella differenza permette di indovinare la chiave un
    // carattere alla volta.
    if ($attesa === '' || $ricevuta === '' || !hash_equals($attesa, $ricevuta)) {
        http_response_code(403);

        Log::warning('cron', 'Esecuzione rifiutata: chiave non valida');

        $riga('Accesso negato.');

        exit(1);
    }
}

// ==============================================================
// MANUTENZIONE
// ==============================================================

$inizio = microtime(true);
$uscita = 0;

$riga('SW Booking - manutenzione ' . date('d/m/Y H:i:s'));

// --- Prenotazioni scadute -------------------------------------
//
// La regola vive in BookingService: quante notti, quali stati, quali
// email. Qui si chiede soltanto di applicarla adesso.

try {
    $scadute = (new BookingService())->expireStale();

    $riga($scadute === 0
        ? 'Prenotazioni scadute: nessuna.'
        : 'Prenotazioni scadute: ' . $scadute . ' (clienti avvisati).');

    if ($scadute > 0) {
        Log::info('cron', 'Prenotazioni scadute', ['quante' => $scadute]);
    }
} catch (Throwable $e) {
    // Un guasto qui non deve impedire il resto della manutenzione:
    // si registra e si prosegue.
    Log::error('cron', 'Scadenza prenotazioni non riuscita', ['errore' => $e->getMessage()]);

    $riga('ERRORE durante la scadenza delle prenotazioni: ' . $e->getMessage());

    $uscita = 1;
}

// --- Registro -------------------------------------------------
//
// Senza cron la pulizia scatta a caso, circa una volta ogni
// duecento scritture. Con il cron avviene a orario fisso, e su un
// sito poco visitato e' l'unico momento in cui accade davvero.

try {
    Log::purge();

    $riga('Registro ripulito.');
} catch (Throwable $e) {
    Log::error('cron', 'Pulizia del registro non riuscita', ['errore' => $e->getMessage()]);

    $riga('ERRORE durante la pulizia del registro: ' . $e->getMessage());

    $uscita = 1;
}

// ==============================================================
// FINE
// ==============================================================

$riga('Completato in ' . number_format(microtime(true) - $inizio, 2) . ' s.');

// Il codice di uscita permette al cron di sistema di accorgersi di
// un problema e di segnalarlo, invece di far finta di nulla.
exit($uscita);
