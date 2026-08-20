<?php
/**
 * SW Booking - Struttura del pannello
 *
 * Cinque voci di menu, e restano cinque: un menu che cresce e' il
 * primo sintomo di un prodotto che diventa un gestionale (UI.md).
 *
 * @var string $content   Contenuto della pagina
 * @var string $siteName  Nome della struttura
 * @var string $action    Azione corrente, per evidenziare la voce
 * @var string $version   Versione installata
 * @var array  $flashes   Messaggi temporanei
 */

use SWB\Core\Auth;
use SWB\Core\H;
use SWB\Core\View;

defined('SWB') || exit;

$voci = [
    'dashboard'  => 'Dashboard',
    'bookings'   => 'Prenotazioni',
    'apartments' => 'Appartamenti',
    'rates'      => 'Prezzi',
    'blocked'    => 'Chiusure',
    'settings'   => 'Impostazioni',
];

// L'azione puo' essere "apartments.form": la voce di menu da
// evidenziare e' la parte prima del punto.
$attiva = explode('.', $action === '' ? 'dashboard' : $action)[0];
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= H::e($siteName) ?> &middot; Pannello</title>
<link rel="stylesheet" href="../assets/css/admin.css?v=<?= H::e($version) ?>">
</head>
<body>

<header class="swb-bar">
    <div class="swb-bar-inner">
        <a class="swb-brand" href="index.php">SW Booking</a>

        <nav class="swb-nav">
            <?php foreach ($voci as $chiave => $etichetta): ?>
                <a href="index.php?r=<?= H::e($chiave) ?>"
                   class="swb-nav-link<?= $attiva === $chiave ? ' is-active' : '' ?>">
                    <?= H::e($etichetta) ?>
                </a>
            <?php endforeach ?>
        </nav>

        <div class="swb-bar-user">
            <span class="swb-user"><?= H::e((string) Auth::username()) ?></span>
            <a class="swb-logout" href="index.php?r=logout">Esci</a>
        </div>
    </div>
</header>

<main class="swb-main">
    <?php View::partial('partials/alerts', ['flashes' => $flashes]) ?>

    <?= $content ?>
</main>

<footer class="swb-footer">
    <?= H::e($siteName) ?> &middot; SW Booking <?= H::e($version) ?>
</footer>

</body>
</html>
