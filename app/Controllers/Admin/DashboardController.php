<?php

/**
 * SW Booking - Pagina iniziale del pannello
 *
 * In questa versione mostra lo stato di preparazione: cosa manca
 * perche' il sito sia vendibile. I contatori di prenotazioni,
 * arrivi, partenze e incassi arrivano nella 0.2, quando avranno un
 * significato (SPECIFICHE.md par. 6.4).
 *
 * @package SWB\Controllers\Admin
 */

declare(strict_types=1);

namespace SWB\Controllers\Admin;

use SWB\Controllers\Controller;
use SWB\Services\DashboardService;

defined('SWB') || exit;

final class DashboardController extends Controller
{
    protected bool $requiresAuth = true;

    protected string $layout = 'admin';

    /**
     * Stato del sistema.
     */
    public function index(): void
    {
        $this->render('admin/dashboard', [
            'stato' => (new DashboardService())->build(),
        ]);
    }
}
