<?php

/**
 * SW Booking - Installazione
 *
 * Punto di ingresso separato da tutto il resto: non usa App::boot(),
 * che richiede config.php e il database, cioe' proprio cio' che
 * questa procedura deve creare.
 *
 * Si autoelimina al termine. Se non ci riesce, l'ultima pagina lo
 * segnala e la dashboard continua a ricordarlo finche' il file
 * esiste.
 */

declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

use SWB\Controllers\InstallController;

(new InstallController())->run();
