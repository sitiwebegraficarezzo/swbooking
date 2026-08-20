<?php

/**
 * SW Booking - Accesso al pannello
 *
 * Punto di ingresso separato da index.php: la pagina di accesso e'
 * l'unica del pannello che non richiede una sessione autenticata, e
 * tenerla fuori dal router evita di dover prevedere un'eccezione
 * nella mappa delle rotte (SPECIFICHE.md par. 3.2).
 */

declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';

use SWB\Controllers\Admin\AuthController;
use SWB\Core\App;

App::boot();

(new AuthController())->login();
