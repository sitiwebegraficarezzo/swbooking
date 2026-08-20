<?php
/**
 * SW Booking - Aggiornamento disponibile
 *
 * @var int    $daVersione
 * @var int    $aVersione
 * @var string $errore
 * @var string $csrfField
 */

use SWB\Core\H;

defined('SWB') || exit;
?>
<h2 class="swb-title">Aggiornamento del database</h2>

<?php if ($errore !== ''): ?>
    <p class="swb-alert is-error">
        L'aggiornamento non è riuscito: <?= H::e($errore) ?>
        <br>Puoi riprovare: i passi già applicati non vengono ripetuti.
    </p>
<?php endif ?>

<p>Hai caricato una versione più recente di SW Booking. Il database è alla
   <strong>versione <?= H::e((string) $daVersione) ?></strong>, il programma
   richiede la <strong><?= H::e((string) $aVersione) ?></strong>.</p>

<p class="swb-alert is-warning">
    Verranno applicati solo i passi mancanti.
    <strong>Nessun dato viene cancellato:</strong> appartamenti, prezzi, chiusure,
    prenotazioni, impostazioni e credenziali restano come sono.
</p>

<form method="post" action="install.php">
    <?= $csrfField ?>
    <p class="swb-actions">
        <button class="swb-button" type="submit">Aggiorna il database</button>
    </p>
</form>

<p class="swb-hint">Se qualcosa si interrompe puoi ricaricare questa pagina:
   l'operazione riprende da dove era rimasta.</p>
