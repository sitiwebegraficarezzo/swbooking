<?php
/**
 * SW Booking - Struttura delle pagine di installazione
 *
 * Autonoma: non legge impostazioni e non richiede il database, che
 * nei primi passi non esiste ancora.
 *
 * @var string $content
 * @var int    $numeroPasso
 * @var int    $totaleStep
 * @var string $version
 */

use SWB\Core\H;

defined('SWB') || exit;

$titoli = [
    1 => 'Benvenuto',
    2 => 'Requisiti',
    3 => 'Database',
    4 => 'Amministratore',
    5 => 'Struttura',
    6 => 'Fine',
];
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Installazione &middot; SW Booking</title>
<link rel="stylesheet" href="assets/css/install.css?v=<?= H::e($version) ?>">
</head>
<body>

<div class="swb-wrap">

    <header class="swb-head">
        <h1 class="swb-logo">SW Booking</h1>
        <?php // Aggiornamento e pagine di esito non fanno parte della
              // progressione: mostrare "Passo -1 di 6" sarebbe assurdo. ?>
        <?php if ($numeroPasso > 0): ?>
            <p class="swb-step">
                Passo <?= H::e((string) $numeroPasso) ?> di <?= H::e((string) $totaleStep) ?>
                &middot; <?= H::e($titoli[$numeroPasso] ?? '') ?>
            </p>
        <?php endif ?>
    </header>

    <?php if ($numeroPasso > 0): ?>
        <ol class="swb-progress">
            <?php for ($i = 1; $i <= $totaleStep; $i++): ?>
                <li class="swb-progress-item<?= $i <= $numeroPasso ? ' is-done' : '' ?>"></li>
            <?php endfor ?>
        </ol>
    <?php endif ?>

    <main class="swb-card">
        <?= $content ?>
    </main>

    <p class="swb-version">SW Booking <?= H::e($version) ?></p>

</div>

</body>
</html>
