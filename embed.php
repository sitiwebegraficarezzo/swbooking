<?php

/**
 * SW Booking - Embed di un singolo appartamento
 *
 * Si include in una pagina qualsiasi del sito ospite - Joomla,
 * WordPress, o PHP semplice - per mostrare il motore di prenotazione
 * di UN appartamento:
 *
 *     <?php
 *     $swBookingApartment = 1;
 *     include '/percorso/della/installazione/embed.php';
 *
 * Stampa un frammento HTML - contenitore del calendario, selezione
 * delle date, preventivo e form - con il proprio CSS e il proprio JS
 * prefissati. Non usa iframe: il markup entra nella pagina ospite ed
 * eredita larghezza e contesto. Non mostra gli altri appartamenti.
 *
 * ==============================================================
 * PUNTO DI INGRESSO AUTONOMO
 * ==============================================================
 *
 * Come install.php, non passa dal router: e' incluso da codice
 * esterno, non raggiunto da una rotta. Fa il proprio bootstrap in
 * modo protetto, perche' un errore qui non deve interrompere la
 * pagina che lo ospita.
 *
 * ==============================================================
 * STATO NELLA 0.1
 * ==============================================================
 *
 * Il contratto d'uso e la validazione dell'ingresso sono definitivi.
 * Il rendering vivo del calendario e il JavaScript che dialoga con
 * gli endpoint calendar/quote/prenotazione arrivano con la 0.2, dove
 * quegli endpoint e il form esistono. Fino ad allora l'embed mostra
 * il contenitore e un avviso, senza fingere una funzione che non c'e'
 * ancora (SPECIFICHE.md par. 3.6).
 *
 * @package SWB
 */

declare(strict_types=1);

// L'appartamento da mostrare arriva dalla pagina ospite. Va letto
// PRIMA del bootstrap, perche' e' l'unico dato che il chiamante ci
// passa, e va normalizzato subito a intero.
$swbApartmentId = isset($swBookingApartment) ? (int) $swBookingApartment : 0;

// Bootstrap protetto: se qualcosa va storto, la pagina ospite deve
// continuare a vivere. Un motore di prenotazione che non parte non
// puo' portarsi dietro l'intero sito del cliente.
try {
    require __DIR__ . '/app/bootstrap.php';

    \SWB\Core\App::boot();
} catch (\Throwable $e) {
    echo '<div class="swb-embed swb-embed-error">'
        . 'Il modulo di prenotazione non e\' al momento disponibile.'
        . '</div>';

    return;
}

// Delego a un controller dedicato: embed.php resta un semplice
// punto di ingresso, la logica di composizione sta altrove.
(new \SWB\Controllers\Front\EmbedController())->render($swbApartmentId);
