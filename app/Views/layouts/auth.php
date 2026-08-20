<?php
/**
 * SW Booking - Struttura della pagina di accesso
 *
 * Isolata dal pannello: nessun menu, nessuna barra. Chi arriva qui
 * non e' ancora autenticato e non deve vedere nulla della struttura
 * interna.
 *
 * @var string $content   Contenuto della pagina
 * @var string $siteName  Nome della struttura
 * @var string $version   Versione installata
 * @var array  $flashes   Messaggi temporanei
 */

use SWB\Core\H;
use SWB\Core\View;

defined('SWB') || exit;
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Accesso &middot; <?= H::e($siteName) ?></title>
<link rel="stylesheet" href="../assets/css/admin.css?v=<?= H::e($version) ?>">
</head>
<body class="swb-auth-body">

<main class="swb-auth">
    <h1 class="swb-auth-title"><?= H::e($siteName) ?></h1>

    <?php View::partial('partials/alerts', ['flashes' => $flashes]) ?>

    <?= $content ?>
</main>

<p class="swb-auth-version">SW Booking <?= H::e($version) ?></p>

</body>
</html>
