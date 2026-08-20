<?php

/**
 * SW Booking - Endpoint JSON
 *
 * Front controller separato da index.php: le risposte JSON non devono
 * mai attraversare il layout ne' il buffer HTML, e separarli elimina
 * un'intera categoria di errori - output spurio prima dell'header
 * Content-Type (SPECIFICHE.md par. 3.5).
 *
 * ==============================================================
 * NON USA Router
 * ==============================================================
 *
 * Router legge il parametro 'r' e, quando una rotta non e' servibile,
 * chiama Http::abort(), che stampa HTML. Per un endpoint sarebbe la
 * risposta sbagliata: chi chiama si aspetta JSON anche sugli errori,
 * e riceverebbe invece una pagina che il suo parser non capisce.
 *
 * Il dispatch e' quindi qui, su una lista chiusa di azioni, e ogni
 * uscita passa da Http::ok() o Http::fail().
 */

declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

use SWB\Controllers\Api\ApiController;
use SWB\Core\App;
use SWB\Core\Http;

App::boot();

$azione = Http::str('action');

$api = new ApiController();

match ($azione) {
    'calendar' => $api->calendar(),
    'quote'    => $api->quote(),
    'book'     => $api->book(),

    // Il punto separa l'area dall'operazione, come previsto da
    // API.md: paypal.create apre l'ordine, paypal.capture incassa.
    'paypal.create'  => $api->paypalCreate(),
    'paypal.capture' => $api->paypalCapture(),
    default    => Http::fail('Richiesta non riconosciuta.', 'unknown_action', 404),
};
