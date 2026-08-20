<?php
/**
 * SW Booking - Chiusure
 *
 * Le date memorizzate hanno la fine esclusa, come il checkout; qui
 * si mostra l'ultimo giorno chiuso, che è come l'amministratore le
 * ha scritte.
 *
 * @var array      $appartamenti
 * @var array|null $scelto
 * @var array      $chiusure
 * @var string     $dateFormat
 * @var string     $csrfField
 */

use SWB\Core\H;
use SWB\Services\CoverageService;

defined('SWB') || exit;

$minData = CoverageService::windowStart();
$maxData = CoverageService::windowEnd();
$oggi = H::today();
?>
<h1 class="swb-title">Chiusure</h1>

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
                   href="index.php?r=blocked&amp;apartment=<?= H::e((string) (int) $a['id']) ?>">
                    <?= H::e((string) $a['name']) ?>
                </a>
            <?php endforeach ?>
        </nav>
    <?php endif ?>

    <p class="swb-lead">
        Un periodo chiuso non è prenotabile, indipendentemente dal prezzo.
        Serve per manutenzione, uso personale o stagione chiusa.
    </p>

    <form class="swb-form swb-form-wide" method="post" action="index.php?r=blocked.save">

        <?= $csrfField ?>
        <input type="hidden" name="apartment_id" value="<?= H::e((string) (int) $scelto['id']) ?>">

        <fieldset class="swb-periods-box">
            <legend class="swb-label">Nuove chiusure</legend>

            <div data-swb-role="periods">
                <div class="swb-period-row" data-swb-role="period">
                    <label class="swb-period-field">
                        <span class="swb-period-label">Dal</span>
                        <input class="swb-input" type="date" name="date_start[]"
                               min="<?= H::e($minData) ?>" max="<?= H::e($maxData) ?>">
                    </label>
                    <label class="swb-period-field">
                        <span class="swb-period-label">Al (compreso)</span>
                        <input class="swb-input" type="date" name="date_end[]"
                               min="<?= H::e($minData) ?>" max="<?= H::e($maxData) ?>">
                    </label>
                    <button type="button" class="swb-link-button is-danger"
                            data-swb-role="remove" hidden>Togli</button>
                </div>
            </div>

            <p class="swb-actions">
                <button type="button" class="swb-button is-quiet" data-swb-role="add">
                    Aggiungi un periodo
                </button>
            </p>
        </fieldset>

        <div class="swb-field">
            <label class="swb-label" for="f-reason">Nota</label>
            <input class="swb-input" type="text" id="f-reason" name="reason" maxlength="180">
            <p class="swb-hint">Facoltativa, visibile solo a te: "manutenzione", "uso personale".</p>
        </div>

        <div class="swb-actions">
            <button class="swb-button" type="submit">Chiudi queste date</button>
        </div>

    </form>

    <h2 class="swb-subtitle">Chiusure impostate</h2>

    <?php if ($chiusure === []): ?>

        <div class="swb-empty">
            <p>Nessuna chiusura per questo appartamento.</p>
        </div>

    <?php else: ?>

        <table class="swb-table">
            <thead>
                <tr>
                    <th>Dal</th>
                    <th>Al (compreso)</th>
                    <th>Giorni</th>
                    <th>Nota</th>
                    <th>Origine</th>
                    <th class="swb-actions-col">Azioni</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($chiusure as $c): ?>
                    <?php
                    // In tabella la fine è esclusa: si mostra il giorno prima.
                    $ultimo = H::addDays((string) $c['date_end'], -1);
                    $passata = (string) $c['date_end'] <= $oggi;
                    $manuale = (string) ($c['source'] ?? 'manual') === 'manual';
                    ?>
                    <tr class="<?= $passata ? 'is-inactive' : '' ?>">
                        <td><?= H::e(H::formatDate((string) $c['date_start'], $dateFormat)) ?></td>
                        <td><?= H::e(H::formatDate($ultimo, $dateFormat)) ?></td>
                        <td><?= H::e((string) H::nights((string) $c['date_start'], (string) $c['date_end'])) ?></td>
                        <td>
                            <?= H::e((string) ($c['reason'] ?? '')) ?>
                            <?php if ($passata): ?>
                                <span class="swb-badge is-off">passata</span>
                            <?php endif ?>
                        </td>
                        <td>
                            <?php if ($manuale): ?>
                                <span class="swb-hint-inline">manuale</span>
                            <?php else: ?>
                                <span class="swb-badge is-off">Google</span>
                            <?php endif ?>
                        </td>
                        <td class="swb-row-actions">
                            <?php if ($manuale): ?>
                                <form method="post" action="index.php?r=blocked.delete"
                                      class="swb-inline-form"
                                      onsubmit="return confirm('Rimuovere questa chiusura? Le date torneranno prenotabili.');">
                                    <?= $csrfField ?>
                                    <input type="hidden" name="id" value="<?= H::e((string) (int) $c['id']) ?>">
                                    <button type="submit" class="swb-link-button is-danger">Rimuovi</button>
                                </form>
                            <?php else: ?>
                                <span class="swb-hint-inline">da Google Calendar</span>
                            <?php endif ?>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>

    <?php endif ?>

<?php endif ?>

<script src="../assets/js/admin-periods.js" defer></script>
