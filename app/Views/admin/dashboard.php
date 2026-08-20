<?php
/**
 * SW Booking - Stato di preparazione
 *
 * Non mostra contatori: in questa versione non esistono ancora
 * prenotazioni, e quattro zeri occuperebbero il posto migliore della
 * pagina senza informare nessuno (UI.md).
 *
 * @var array{ready: bool, apartments: int, checks: array} $stato
 */

use SWB\Core\H;
use SWB\Services\DashboardService;

defined('SWB') || exit;

$simboli = [
    DashboardService::CRITICAL => '⛔',
    DashboardService::WARNING  => '⚠',
    DashboardService::INFO     => 'ℹ',
];

$classi = [
    DashboardService::CRITICAL => 'is-critical',
    DashboardService::WARNING  => 'is-warning',
    DashboardService::INFO     => 'is-info',
];
?>
<h1 class="swb-title">Dashboard</h1>

<p class="swb-lead">
    <?php if ($stato['apartments'] === 0): ?>
        Nessun appartamento attivo.
    <?php elseif ($stato['apartments'] === 1): ?>
        1 appartamento attivo.
    <?php else: ?>
        <?= H::e((string) $stato['apartments']) ?> appartamenti attivi.
    <?php endif ?>
</p>

<?php if ($stato['ready'] && $stato['checks'] === []): ?>

    <div class="swb-ready">
        <p class="swb-ready-title">Tutto pronto.</p>
        <p>La configurazione e' completa e il sito e' pronto a ricevere richieste.</p>
    </div>

<?php else: ?>

    <ul class="swb-checks">
        <?php foreach ($stato['checks'] as $check): ?>
            <li class="swb-check <?= H::e($classi[$check['level']] ?? '') ?>">
                <span class="swb-check-icon"><?= $simboli[$check['level']] ?? '' ?></span>
                <span class="swb-check-text"><?= H::e($check['message']) ?></span>
            </li>
        <?php endforeach ?>
    </ul>

<?php endif ?>
