<?php
/**
 * SW Booking - Installazione, passo 3
 *
 * @var array  $dati
 * @var array  $errori
 * @var string $csrfField
 */

use SWB\Core\H;

defined('SWB') || exit;

$campi = [
    'db_host'   => ['Server del database', 'Di solito localhost', 'text'],
    'db_name'   => ['Nome del database', 'Il database deve gia\' esistere', 'text'],
    'db_user'   => ['Utente', '', 'text'],
    'db_pass'   => ['Password', '', 'password'],
    'db_prefix' => ['Prefisso delle tabelle', 'Lascialo cosi\' se non hai motivo di cambiarlo', 'text'],
];

$predefiniti = ['db_host' => 'localhost', 'db_prefix' => 'swb_'];
?>
<h2 class="swb-title">Database</h2>

<p>Inserisci i dati di connessione. Verranno verificati prima di proseguire.</p>

<form class="swb-form" method="post" action="install.php?step=database">

    <?= $csrfField ?>

    <?php foreach ($campi as $nome => [$etichetta, $aiuto, $tipo]): ?>
        <div class="swb-field">
            <label class="swb-label" for="f-<?= H::e($nome) ?>"><?= H::e($etichetta) ?></label>

            <input class="swb-input<?= isset($errori[$nome]) ? ' is-invalid' : '' ?>"
                   type="<?= H::e($tipo) ?>"
                   id="f-<?= H::e($nome) ?>"
                   name="<?= H::e($nome) ?>"
                   value="<?= H::e((string) ($dati[$nome] ?? $predefiniti[$nome] ?? '')) ?>"
                   autocomplete="off">

            <?php if (isset($errori[$nome])): ?>
                <p class="swb-error"><?= H::e($errori[$nome]) ?></p>
            <?php elseif ($aiuto !== ''): ?>
                <p class="swb-hint"><?= H::e($aiuto) ?></p>
            <?php endif ?>
        </div>
    <?php endforeach ?>

    <div class="swb-actions">
        <button class="swb-button" type="submit">Verifica e prosegui</button>
    </div>

</form>
