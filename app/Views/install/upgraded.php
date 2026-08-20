<?php
/**
 * SW Booking - Aggiornamento completato
 *
 * @var int   $daVersione
 * @var int   $aVersione
 * @var array $applicate
 */

use SWB\Core\H;

defined('SWB') || exit;
?>
<h2 class="swb-title">Aggiornamento completato</h2>

<p>Il database è passato dalla versione <?= H::e((string) $daVersione) ?>
   alla <?= H::e((string) $aVersione) ?>.</p>

<?php if ($applicate !== []): ?>
    <p class="swb-hint">
        Passi applicati:
        <?= H::e(implode(', ', array_map(static fn ($v): string => (string) $v, $applicate))) ?>.
    </p>
<?php endif ?>

<p class="swb-alert is-warning">
    Per sicurezza <strong>elimina il file <code>install.php</code></strong>:
    finché resta, chiunque può raggiungerlo.
</p>

<p class="swb-actions">
    <a class="swb-button" href="admin/login.php">Vai al pannello</a>
</p>
