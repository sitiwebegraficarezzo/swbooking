<?php
/**
 * SW Booking - Messaggi temporanei
 *
 * Riceve solo cio' che gli viene passato: un frammento non eredita
 * il contesto del chiamante (SPECIFICHE.md par. 5).
 *
 * @var array<int, array{type: string, message: string}> $flashes
 */

use SWB\Core\H;

defined('SWB') || exit;

if ($flashes === []) {
    return;
}

$classi = [
    'success' => 'is-success',
    'error'   => 'is-error',
    'warning' => 'is-warning',
    'info'    => 'is-info',
];
?>
<div class="swb-alerts">
    <?php foreach ($flashes as $flash): ?>
        <p class="swb-alert <?= H::e($classi[$flash['type']] ?? 'is-info') ?>">
            <?= H::e($flash['message']) ?>
        </p>
    <?php endforeach ?>
</div>
