<?php

/**
 * SW Booking - Front controller del pannello
 *
 * Instrada le azioni amministrative. L'autenticazione e' verificata
 * dai controller, non qui: il router instrada e basta.
 */

declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use SWB\Core\App;

App::boot();

App::runAdmin();
