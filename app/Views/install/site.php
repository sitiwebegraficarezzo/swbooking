<?php
/**
 * SW Booking - Installazione, passo 5
 *
 * @var array  $dati
 * @var array  $errori
 * @var string $csrfField
 */

use SWB\Core\H;

defined('SWB') || exit;

$fusi = [
    'Europe/Rome', 'Europe/London', 'Europe/Paris', 'Europe/Madrid',
    'Europe/Berlin', 'Europe/Lisbon', 'Europe/Athens', 'UTC',
];

$scelto = (string) ($dati['timezone'] ?? 'Europe/Rome');
?>
<h2 class="swb-title">La tua struttura</h2>

<p>Ultimi dati. Potrai modificarli in qualsiasi momento dalle impostazioni.</p>

<form class="swb-form" method="post" action="install.php?step=site">

    <?= $csrfField ?>

    <div class="swb-field">
        <label class="swb-label" for="f-site_name">Nome della struttura</label>
        <input class="swb-input<?= isset($errori['site_name']) ? ' is-invalid' : '' ?>"
               type="text" id="f-site_name" name="site_name"
               value="<?= H::e((string) ($dati['site_name'] ?? '')) ?>">
        <?php if (isset($errori['site_name'])): ?>
            <p class="swb-error"><?= H::e($errori['site_name']) ?></p>
        <?php else: ?>
            <p class="swb-hint">Compare nelle pagine pubbliche e nelle email.</p>
        <?php endif ?>
    </div>

    <div class="swb-field">
        <label class="swb-label" for="f-site_email">Indirizzo di posta</label>
        <input class="swb-input<?= isset($errori['site_email']) ? ' is-invalid' : '' ?>"
               type="email" id="f-site_email" name="site_email"
               value="<?= H::e((string) ($dati['site_email'] ?? '')) ?>">
        <?php if (isset($errori['site_email'])): ?>
            <p class="swb-error"><?= H::e($errori['site_email']) ?></p>
        <?php else: ?>
            <p class="swb-hint">Qui riceverai le notifiche delle richieste.</p>
        <?php endif ?>
    </div>

    <div class="swb-field">
        <label class="swb-label" for="f-site_phone">Telefono</label>
        <input class="swb-input" type="text" id="f-site_phone" name="site_phone"
               value="<?= H::e((string) ($dati['site_phone'] ?? '')) ?>">
        <p class="swb-hint">Facoltativo.</p>
    </div>

    <div class="swb-field">
        <label class="swb-label" for="f-timezone">Fuso orario</label>
        <select class="swb-input" id="f-timezone" name="timezone">
            <?php foreach ($fusi as $fuso): ?>
                <option value="<?= H::e($fuso) ?>"<?= $fuso === $scelto ? ' selected' : '' ?>>
                    <?= H::e($fuso) ?>
                </option>
            <?php endforeach ?>
        </select>
        <?php if (isset($errori['timezone'])): ?>
            <p class="swb-error"><?= H::e($errori['timezone']) ?></p>
        <?php endif ?>
    </div>

    <div class="swb-actions">
        <button class="swb-button" type="submit">Installa</button>
    </div>

</form>
