<?php
/**
 * SW Booking - Elenco dei prezzi
 *
 * Un prezzo per riquadro, con sotto i suoi periodi: e' come
 * l'amministratore li ha pensati quando li ha scritti.
 *
 * @var array      $appartamenti
 * @var array|null $scelto
 * @var array      $gruppi     Prezzi con i loro periodi
 * @var array      $vuoti      Intervalli senza prezzo (informativi)
 * @var string     $currency
 * @var string     $dateFormat
 * @var string     $csrfField
 */

use SWB\Core\H;

defined('SWB') || exit;
?>
<div class="swb-head-row">
    <h1 class="swb-title">Prezzi</h1>
    <?php if ($scelto !== null): ?>
        <a class="swb-button"
           href="index.php?r=rates.form&amp;apartment=<?= H::e((string) (int) $scelto['id']) ?>">
            Nuovo prezzo
        </a>
    <?php endif ?>
</div>

<?php if ($appartamenti === []): ?>

    <div class="swb-empty">
        <p>Non hai ancora nessun appartamento.</p>
        <p><a class="swb-button" href="index.php?r=apartments.form">Crea un appartamento</a></p>
    </div>

<?php else: ?>

    <?php if (count($appartamenti) > 1): ?>
        <nav class="swb-tabs">
            <?php foreach ($appartamenti as $a): ?>
                <a class="swb-tab<?= (int) $a['id'] === (int) $scelto['id'] ? ' is-active' : '' ?>"
                   href="index.php?r=rates&amp;apartment=<?= H::e((string) (int) $a['id']) ?>">
                    <?= H::e((string) $a['name']) ?>
                </a>
            <?php endforeach ?>
        </nav>
    <?php endif ?>

    <p class="swb-lead">
        Prezzo base:
        <?php if ((float) $scelto['base_price'] > 0): ?>
            <strong><?= H::e(H::money((float) $scelto['base_price'], $currency)) ?></strong> a notte,
            per le notti non coperte dai periodi qui sotto.
        <?php else: ?>
            <span class="swb-missing">non impostato</span> &mdash; solo le date coperte da un
            periodo sono prenotabili.
        <?php endif ?>
    </p>

    <?php if ($vuoti !== []): ?>
        <div class="swb-alert is-warning">
            <strong>⚠️ Periodi senza prezzo</strong>
            <ul class="swb-gaps">
                <?php foreach ($vuoti as $g): ?>
                    <li>
                        <?= H::e(H::formatDate($g['from'], $dateFormat)) ?>
                        &rarr; <?= H::e(H::formatDate($g['to'], $dateFormat)) ?>
                        <span class="swb-hint-inline">
                            (<?= H::e((string) $g['nights']) ?>
                            <?= (int) $g['nights'] === 1 ? 'giorno' : 'giorni' ?>)
                        </span>
                    </li>
                <?php endforeach ?>
            </ul>
            <p class="swb-hint">Queste date non sono prenotabili perché non hanno né un prezzo
               né una chiusura. È solo un promemoria: puoi lasciarle così se è quello che vuoi.</p>
        </div>
    <?php endif ?>

    <?php if ($gruppi === []): ?>

        <div class="swb-empty">
            <p>Nessun prezzo impostato per questo appartamento.</p>
            <p>Crea un prezzo e indica in quali periodi vale.</p>
        </div>

    <?php else: ?>

        <?php foreach ($gruppi as $g): ?>
            <?php
            $gid = $g['group_id'];
            $attivo = (int) $g['is_active'] === 1;
            ?>
            <div class="swb-group<?= $attivo ? '' : ' is-inactive' ?>">

                <div class="swb-group-head">
                    <div>
                        <span class="swb-group-price">
                            <?= H::e(H::money((float) $g['price'], $currency)) ?>
                        </span>
                        <span class="swb-group-label"><?= H::e((string) $g['label']) ?></span>
                        <span class="swb-badge <?= $attivo ? 'is-on' : 'is-off' ?>">
                            <?= $attivo ? 'attivo' : 'sospeso' ?>
                        </span>
                    </div>

                    <div class="swb-row-actions">
                        <?php if ($gid !== null): ?>
                            <a href="index.php?r=rates.form&amp;apartment=<?= H::e((string) (int) $scelto['id']) ?>&amp;group=<?= H::e((string) $gid) ?>">Modifica</a>

                            <form method="post" action="index.php?r=rates.toggle" class="swb-inline-form">
                                <?= $csrfField ?>
                                <input type="hidden" name="apartment" value="<?= H::e((string) (int) $scelto['id']) ?>">
                                <input type="hidden" name="group" value="<?= H::e((string) $gid) ?>">
                                <button type="submit" class="swb-link-button">
                                    <?= $attivo ? 'Sospendi' : 'Riattiva' ?>
                                </button>
                            </form>

                            <form method="post" action="index.php?r=rates.delete"
                                  class="swb-inline-form"
                                  onsubmit="return confirm('Eliminare questo prezzo e tutti i suoi periodi?');">
                                <?= $csrfField ?>
                                <input type="hidden" name="apartment" value="<?= H::e((string) (int) $scelto['id']) ?>">
                                <input type="hidden" name="group" value="<?= H::e((string) $gid) ?>">
                                <button type="submit" class="swb-link-button is-danger">Elimina</button>
                            </form>
                        <?php else: ?>
                            <span class="swb-hint-inline">periodo singolo, creato prima dei gruppi</span>
                        <?php endif ?>
                    </div>
                </div>

                <ul class="swb-periods">
                    <?php foreach ($g['periods'] as $p): ?>
                        <li>
                            <?= H::e(H::formatDate($p['date_start'], $dateFormat)) ?>
                            &rarr; <?= H::e(H::formatDate($p['date_end'], $dateFormat)) ?>
                        </li>
                    <?php endforeach ?>
                </ul>

                <?php if ($g['min_nights'] !== null || (int) $g['priority'] !== 10): ?>
                    <p class="swb-group-meta">
                        <?php if ($g['min_nights'] !== null): ?>
                            Soggiorno minimo <?= H::e((string) $g['min_nights']) ?> notti.
                        <?php endif ?>
                        <?php if ((int) $g['priority'] !== 10): ?>
                            Priorità <?= H::e((string) $g['priority']) ?>.
                        <?php endif ?>
                    </p>
                <?php endif ?>

            </div>
        <?php endforeach ?>

        <div class="swb-note">
            <h2 class="swb-subtitle">Come vengono scelti i prezzi</h2>
            <p>Quando più periodi coprono la stessa notte vince quello con la
               <strong>priorità più alta</strong>; a parità di priorità l'intervallo
               <strong>più breve</strong>, perché più specifico.</p>
            <p class="swb-hint">Così puoi tenere "Agosto" a 90 € e "Ferragosto" a 150 €
               con priorità maggiore: convivono senza conflitti.</p>
        </div>

    <?php endif ?>

<?php endif ?>
