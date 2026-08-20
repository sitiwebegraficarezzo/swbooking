<?php
/**
 * SW Booking - Installazione, passo 6
 *
 * @var bool   $configScritto
 * @var string $configManuale
 * @var bool   $eliminato
 */

use SWB\Core\H;

defined('SWB') || exit;
?>
<h2 class="swb-title">Installazione completata</h2>

<?php if (!$configScritto): ?>

    <p class="swb-alert is-error">
        Non e' stato possibile creare il file <code>config.php</code>: la cartella
        principale non e' scrivibile.
    </p>

    <p><strong>Il sito non funzionera' finche' non lo crei a mano.</strong>
    Copia il testo qui sotto, salvalo in un file chiamato
    <code>config.php</code> e caricalo via FTP nella cartella principale.</p>

    <pre class="swb-code"><?= H::e($configManuale) ?></pre>

<?php endif ?>

<?php if (!$eliminato): ?>

    <p class="swb-alert is-warning">
        Non e' stato possibile eliminare <code>install.php</code>.
        <strong>Cancellalo via FTP</strong>: finche' resta, chiunque puo'
        eseguirlo.
    </p>

<?php endif ?>

<p>Puoi entrare nel pannello con il nome utente e la password che hai appena
scelto.</p>

<p class="swb-actions">
    <a class="swb-button" href="admin/login.php">Entra nel pannello</a>
</p>

<h3 class="swb-subtitle">I prossimi passi</h3>

<ol class="swb-next">
    <li>Crea il tuo primo appartamento.</li>
    <li>Imposta il prezzo base e i periodi tariffari.</li>
    <li>Controlla la dashboard: ti dira' cosa manca prima di andare online.</li>
</ol>
