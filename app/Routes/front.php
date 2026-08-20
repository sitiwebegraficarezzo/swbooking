<?php

/**
 * SW Booking - Rotte pubbliche
 *
 * Le rotte sono dati, non logica: questo file restituisce una mappa
 * azione -> [classe, metodo] e non contiene altro.
 *
 * Aggiungere una pagina significa aggiungere una riga qui e scrivere
 * il metodo nel controller. Nessun pattern matching, nessuna
 * riflessione: tutte le pagine pubbliche del sistema sono visibili
 * leggendo questo elenco.
 *
 * Gli endpoint AJAX NON stanno qui: passano da api.php, che ha un
 * front controller separato per non attraversare mai il layout HTML
 * (SPECIFICHE.md par. 3.5).
 *
 * Anche l'embed di singolo appartamento NON sta qui: non e' raggiunto
 * dal router, ma incluso direttamente dalla pagina ospite tramite
 * embed.php (SPECIFICHE.md par. 3.6). EmbedController non ha una
 * rotta perche' non ha un URL proprio.
 *
 * @package SWB\Routes
 * @return  array<string, array{0: class-string, 1: string}>
 */

declare(strict_types=1);

defined('SWB') || exit;

use SWB\Controllers\Front\ApartmentController;
use SWB\Controllers\Front\HomeController;

return [

    // Elenco degli appartamenti.
    // Con una sola unita' attiva reindirizza alla sua pagina.
    'home' => [HomeController::class, 'index'],

    // Pagina di un appartamento: descrizione, calendario, preventivo.
    'apartment' => [ApartmentController::class, 'show'],

];
