<?php
/**
 * SW Booking - Installazione gia' eseguita
 *
 * Rifare l'installazione su un sito attivo sarebbe il modo piu'
 * semplice per cancellarne i dati: la procedura si rifiuta.
 */

defined('SWB') || exit;
?>
<h2 class="swb-title">Gia' installato</h2>

<p>SW Booking risulta gia' installato su questo sito.</p>

<p class="swb-alert is-warning">
    Per sicurezza <strong>elimina il file <code>install.php</code></strong>:
    finche' resta, chiunque puo' raggiungerlo.
</p>

<p>Se devi reinstallare da capo, elimina prima <code>config.php</code> e le
tabelle del database.</p>

<p class="swb-actions">
    <a class="swb-button" href="admin/login.php">Vai al pannello</a>
</p>
