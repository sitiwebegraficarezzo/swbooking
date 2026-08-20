<?php

/**
 * SW Booking - Rotte amministrative
 *
 * Le rotte sono dati, non logica: questo file restituisce una mappa
 * azione -> [classe, metodo] e non contiene altro.
 *
 * L'autenticazione non si dichiara qui: la verificano i controller.
 * Il router instrada e basta.
 *
 * La rotta di accesso al pannello NON e' presente: admin/login.php e'
 * un punto di ingresso separato, che non richiede una sessione gia'
 * autenticata (SPECIFICHE.md par. 3.2).
 *
 * @package SWB\Routes
 * @return  array<string, array{0: class-string, 1: string}>
 */

declare(strict_types=1);

defined('SWB') || exit;

use SWB\Controllers\Admin\ApartmentsController;
use SWB\Controllers\Admin\BookingsController;
use SWB\Controllers\Admin\AuthController;
use SWB\Controllers\Admin\BlockedController;
use SWB\Controllers\Admin\DashboardController;
use SWB\Controllers\Admin\LogsController;
use SWB\Controllers\Admin\RatesController;
use SWB\Controllers\Admin\SettingsController;

return [

    // --- Dashboard ---------------------------------------------
    'dashboard' => [DashboardController::class, 'index'],

    // --- Appartamenti ------------------------------------------
    'bookings'         => [BookingsController::class, 'index'],
    'bookings.confirm' => [BookingsController::class, 'confirm'],
    'bookings.cancel'  => [BookingsController::class, 'cancel'],
    'bookings.gcal'    => [BookingsController::class, 'gcalSync'],

    'apartments'        => [ApartmentsController::class, 'index'],
    'apartments.form'   => [ApartmentsController::class, 'form'],
    'apartments.save'   => [ApartmentsController::class, 'save'],
    'apartments.toggle' => [ApartmentsController::class, 'toggle'],
    'apartments.delete' => [ApartmentsController::class, 'delete'],
    'apartments.sort'   => [ApartmentsController::class, 'sort'],

    // --- Prezzi -------------------------------------------------
    // La pagina Prezzi raccoglie tre schede: periodi tariffari,
    // calendario annuale e periodi bloccati. Le schede sono servite
    // da due controller distinti, perche' un solo controller da 900
    // righe sarebbe peggio di due piccoli (SPECIFICHE.md par. 4).
    'rates'        => [RatesController::class, 'index'],
    'rates.form'   => [RatesController::class, 'form'],
    'rates.save'   => [RatesController::class, 'save'],
    'rates.toggle' => [RatesController::class, 'toggle'],
    'rates.delete' => [RatesController::class, 'delete'],


    // rates.duplicate e rates.calendar arriveranno con la
    // duplicazione su piu' appartamenti e la vista calendario
    // annuale: finche' i metodi non esistono, le rotte non vanno
    // dichiarate, altrimenti il router risponde 500 invece di 404.

    'blocked'        => [BlockedController::class, 'index'],
    'blocked.save'   => [BlockedController::class, 'save'],
    'blocked.delete' => [BlockedController::class, 'delete'],

    // --- Impostazioni -------------------------------------------
    'settings'      => [SettingsController::class, 'index'],
    'settings.save' => [SettingsController::class, 'save'],

    // --- Registro errori ----------------------------------------
    'logs'       => [LogsController::class, 'index'],
    'logs.clear' => [LogsController::class, 'clear'],

    // --- Uscita --------------------------------------------------
    'logout' => [AuthController::class, 'logout'],

];
