<?php
/**
 * SW Booking - Elenco appartamenti
 *
 * L'identificativo e' mostrato in evidenza accanto a ogni riga: e'
 * cio' che serve alla pagina ospite per incorporare il calendario di
 * quella singola unita' (SPECIFICHE.md par. 3.6).
 *
 * @var array  $apartments Tutte le unita', ordinate
 * @var string $currency   Simbolo di valuta
 * @var string $csrfField  Campo nascosto con il token
 */

use SWB\Core\H;

defined('SWB') || exit;
?>
<div class="swb-head-row">
    <h1 class="swb-title">Appartamenti</h1>
    <a class="swb-button" href="index.php?r=apartments.form">Nuovo appartamento</a>
</div>

<?php if ($apartments === []): ?>

    <div class="swb-empty">
        <p>Non hai ancora nessun appartamento.</p>
        <p>Creane uno per poter impostare i prezzi e ricevere richieste.</p>
        <p><a class="swb-button" href="index.php?r=apartments.form">Crea il primo</a></p>
    </div>

<?php else: ?>

    <table class="swb-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nome</th>
                <th>Indirizzo</th>
                <th class="swb-num">Ospiti</th>
                <th class="swb-num">Min. notti</th>
                <th class="swb-num">Prezzo base</th>
                <th>Stato</th>
                <?php if ($gcalAttivo): ?><th>Google</th><?php endif ?>
                <th class="swb-actions-col">Azioni</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($apartments as $a): ?>
                <?php $id = (int) $a['id']; $attivo = (int) $a['is_active'] === 1; ?>
                <tr class="<?= $attivo ? '' : 'is-inactive' ?>">

                    <td><code class="swb-id"><?= H::e((string) $id) ?></code></td>

                    <td>
                        <a href="index.php?r=apartments.form&amp;id=<?= H::e((string) $id) ?>">
                            <?= H::e((string) $a['name']) ?>
                        </a>
                    </td>

                    <td><code class="swb-slug"><?= H::e((string) $a['slug']) ?></code></td>

                    <td class="swb-num"><?= H::e((string) $a['max_guests']) ?></td>

                    <td class="swb-num"><?= H::e((string) $a['min_nights']) ?></td>

                    <td class="swb-num">
                        <?php if ((float) $a['base_price'] > 0): ?>
                            <?= H::e(H::money((float) $a['base_price'], $currency)) ?>
                        <?php else: ?>
                            <span class="swb-missing">non impostato</span>
                        <?php endif ?>
                    </td>

                    <td>
                        <span class="swb-badge <?= $attivo ? 'is-on' : 'is-off' ?>">
                            <?= $attivo ? 'attivo' : 'disattivato' ?>
                        </span>
                    </td>

                    <?php if ($gcalAttivo): ?>
                        <td>
                            <?php if (trim((string) ($a['gcal_id'] ?? '')) !== ''): ?>
                                <span class="swb-badge is-on">● configurato</span>
                            <?php else: ?>
                                <span class="swb-badge is-warn">⚠ non configurato</span>
                            <?php endif ?>
                        </td>
                    <?php endif ?>

                    <td class="swb-row-actions">
                        <a href="index.php?r=apartments.form&amp;id=<?= H::e((string) $id) ?>">Modifica</a>

                        <form method="post" action="index.php?r=apartments.toggle" class="swb-inline-form">
                            <?= $csrfField ?>
                            <input type="hidden" name="id" value="<?= H::e((string) $id) ?>">
                            <button type="submit" class="swb-link-button">
                                <?= $attivo ? 'Disattiva' : 'Attiva' ?>
                            </button>
                        </form>

                        <form method="post" action="index.php?r=apartments.delete"
                              class="swb-inline-form"
                              onsubmit="return confirm('Eliminare definitivamente questo appartamento, con i suoi prezzi e blocchi?');">
                            <?= $csrfField ?>
                            <input type="hidden" name="id" value="<?= H::e((string) $id) ?>">
                            <button type="submit" class="swb-link-button is-danger">Elimina</button>
                        </form>
                    </td>

                </tr>
            <?php endforeach ?>
        </tbody>
    </table>

    <div class="swb-embed-help">
        <h2 class="swb-subtitle">Come inserire un appartamento nel tuo sito</h2>
        <p>Nella pagina del tuo sito, inserisci questo codice indicando
           l'identificativo dell'appartamento:</p>
        <pre class="swb-code">&lt;?php
$swBookingApartment = <?= H::e((string) ((int) $apartments[0]['id'])) ?>;
include '<?= H::e(SWB_ROOT) ?>/embed.php';
?&gt;</pre>
        <p class="swb-hint">Ogni appartamento va inserito in una pagina diversa.
           Il calendario mostrera' solo l'unita' indicata.</p>
    </div>

<?php endif ?>
