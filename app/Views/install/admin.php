<?php
/**
 * SW Booking - Installazione, passo 4
 *
 * @var array  $dati
 * @var array  $errori
 * @var string $csrfField
 */

use SWB\Core\H;

defined('SWB') || exit;

$campi = [
    'admin_username'  => ['Nome utente', '', 'text', 'username'],
    'admin_email'     => ['Indirizzo di posta', 'Serve solo per il recupero della password', 'email', 'email'],
    'admin_password'  => ['Password', 'Almeno 8 caratteri', 'password', 'new-password'],
    'admin_password2' => ['Ripeti la password', '', 'password', 'new-password'],
];
?>
<h2 class="swb-title">Amministratore</h2>

<p>Questi dati ti serviranno per accedere al pannello. Annotali.</p>

<form class="swb-form" method="post" action="install.php?step=admin">

    <?= $csrfField ?>

    <?php foreach ($campi as $nome => [$etichetta, $aiuto, $tipo, $completamento]): ?>
        <div class="swb-field">
            <label class="swb-label" for="f-<?= H::e($nome) ?>"><?= H::e($etichetta) ?></label>

            <input class="swb-input<?= isset($errori[$nome]) ? ' is-invalid' : '' ?>"
                   type="<?= H::e($tipo) ?>"
                   id="f-<?= H::e($nome) ?>"
                   name="<?= H::e($nome) ?>"
                   value="<?= $tipo === 'password' ? '' : H::e((string) ($dati[$nome] ?? '')) ?>"
                   autocomplete="<?= H::e($completamento) ?>">

            <?php if (isset($errori[$nome])): ?>
                <p class="swb-error"><?= H::e($errori[$nome]) ?></p>
            <?php elseif ($aiuto !== ''): ?>
                <p class="swb-hint"><?= H::e($aiuto) ?></p>
            <?php endif ?>
        </div>
    <?php endforeach ?>

    <div class="swb-actions">
        <button class="swb-button" type="submit">Prosegui</button>
    </div>

</form>
