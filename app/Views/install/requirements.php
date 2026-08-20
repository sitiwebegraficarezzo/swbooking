<?php
/**
 * SW Booking - Installazione, passo 2
 *
 * @var array $controlli
 * @var bool  $puoiProseguire
 */

use SWB\Core\Environment;
use SWB\Core\H;

defined('SWB') || exit;

$simboli = [
    Environment::OK      => '✔',
    Environment::WARNING => '⚠',
    Environment::ERROR   => '✘',
];
?>
<h2 class="swb-title">Requisiti</h2>

<p>Verifica di cosa dispone il tuo server.</p>

<ul class="swb-checks">
    <?php foreach ($controlli as $c): ?>
        <li class="swb-check is-<?= H::e($c['level']) ?>">
            <span class="swb-check-icon"><?= $simboli[$c['level']] ?? '' ?></span>
            <span>
                <strong><?= H::e($c['label']) ?></strong><br>
                <span class="swb-detail"><?= H::e($c['detail']) ?></span>
            </span>
        </li>
    <?php endforeach ?>
</ul>

<?php if ($puoiProseguire): ?>
    <p class="swb-actions">
        <a class="swb-button" href="install.php?step=database">Prosegui</a>
    </p>
<?php else: ?>
    <p class="swb-alert is-error">
        Alcuni requisiti indispensabili non sono soddisfatti. Risolvili e
        ricarica questa pagina.
    </p>
    <p class="swb-actions">
        <a class="swb-button is-quiet" href="install.php?step=requirements">Verifica di nuovo</a>
    </p>
<?php endif ?>
