<?php
/**
 * SW Booking - Modulo di accesso
 *
 * @var string $csrfField Campo nascosto con il token
 */

defined('SWB') || exit;
?>
<form class="swb-form" method="post" action="login.php" autocomplete="on">

    <?= $csrfField ?>

    <label class="swb-field">
        <span class="swb-label">Nome utente</span>
        <input class="swb-input" type="text" name="username"
               autocomplete="username" required autofocus>
    </label>

    <label class="swb-field">
        <span class="swb-label">Password</span>
        <input class="swb-input" type="password" name="password"
               autocomplete="current-password" required>
    </label>

    <button class="swb-button" type="submit">Entra</button>

</form>
