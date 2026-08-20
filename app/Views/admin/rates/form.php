<?php
/**
 * SW Booking - Modulo di un prezzo
 *
 * Il prezzo si scrive una volta, i periodi si aggiungono sotto.
 *
 * @var array      $appartamenti
 * @var int        $apartmentId
 * @var array|null $gruppo   Prezzo in modifica, null se nuovo
 * @var array      $vecchi   Valori inviati, presenti solo dopo un errore
 * @var array      $errori
 * @var string     $currency
 * @var string     $csrfField
 */

use SWB\Core\H;
use SWB\Services\CoverageService;

defined('SWB') || exit;

$nuovo = $gruppo === null;
$gid = $nuovo ? 0 : (int) $gruppo['group_id'];

$val = static function (string $campo, string|int|float|null $pre = '')
        use ($vecchi, $gruppo): string {
    if (array_key_exists($campo, $vecchi)) {
        return (string) ($vecchi[$campo] ?? '');
    }

    if ($gruppo !== null && array_key_exists($campo, $gruppo)) {
        return (string) ($gruppo[$campo] ?? '');
    }

    return (string) $pre;
};

$attivo = array_key_exists('is_active', $vecchi)
    ? (int) $vecchi['is_active'] === 1
    : ($nuovo || (int) $gruppo['is_active'] === 1);

// I periodi da mostrare: quelli inviati se il salvataggio è fallito,
// quelli salvati se si modifica, una riga vuota se è nuovo.
$periodi = $vecchi['periods'] ?? ($gruppo['periods'] ?? []);

if ($periodi === []) {
    $periodi = [['date_start' => '', 'date_end' => '']];
}

$minData = CoverageService::windowStart();
$maxData = CoverageService::windowEnd();
?>
<div class="swb-head-row">
    <h1 class="swb-title">
        <?= $nuovo ? 'Nuovo prezzo' : H::e((string) $gruppo['label']) ?>
    </h1>
    <a class="swb-link-back" href="index.php?r=rates&amp;apartment=<?= H::e((string) $apartmentId) ?>">
        Torna ai prezzi
    </a>
</div>

<form class="swb-form swb-form-wide" method="post" action="index.php?r=rates.save">

    <?= $csrfField ?>
    <input type="hidden" name="group_id" value="<?= H::e((string) $gid) ?>">

    <div class="swb-field">
        <label class="swb-label" for="f-apartment_id">Appartamento</label>
        <select class="swb-input<?= isset($errori['apartment_id']) ? ' is-invalid' : '' ?>"
                id="f-apartment_id" name="apartment_id" required>
            <?php foreach ($appartamenti as $a): ?>
                <option value="<?= H::e((string) (int) $a['id']) ?>"
                    <?= (int) $a['id'] === $apartmentId ? ' selected' : '' ?>>
                    <?= H::e((string) $a['name']) ?>
                </option>
            <?php endforeach ?>
        </select>
        <?php if (isset($errori['apartment_id'])): ?>
            <p class="swb-error"><?= H::e($errori['apartment_id']) ?></p>
        <?php endif ?>
    </div>

    <div class="swb-field-row">

        <div class="swb-field">
            <label class="swb-label" for="f-label">Nome del prezzo</label>
            <input class="swb-input<?= isset($errori['label']) ? ' is-invalid' : '' ?>"
                   type="text" id="f-label" name="label" maxlength="80"
                   value="<?= H::e($val('label')) ?>" required autofocus>
            <?php if (isset($errori['label'])): ?>
                <p class="swb-error"><?= H::e($errori['label']) ?></p>
            <?php else: ?>
                <p class="swb-hint">"Bassa stagione", "Agosto", "Ferragosto".</p>
            <?php endif ?>
        </div>

        <div class="swb-field">
            <label class="swb-label" for="f-price">Prezzo a notte (<?= H::e($currency) ?>)</label>
            <input class="swb-input<?= isset($errori['price']) ? ' is-invalid' : '' ?>"
                   type="text" inputmode="decimal" id="f-price" name="price"
                   value="<?= H::e($val('price')) ?>" required>
            <?php if (isset($errori['price'])): ?>
                <p class="swb-error"><?= H::e($errori['price']) ?></p>
            <?php else: ?>
                <p class="swb-hint">Vale per tutti i periodi qui sotto.</p>
            <?php endif ?>
        </div>

    </div>

    <fieldset class="swb-periods-box">
        <legend class="swb-label">Periodi in cui vale questo prezzo</legend>

        <?php if (isset($errori['periods'])): ?>
            <p class="swb-error"><?= H::e($errori['periods']) ?></p>
        <?php endif ?>

        <div data-swb-role="periods">
            <?php foreach ($periodi as $p): ?>
                <div class="swb-period-row" data-swb-role="period">
                    <label class="swb-period-field">
                        <span class="swb-period-label">Dal</span>
                        <input class="swb-input" type="date" name="date_start[]"
                               min="<?= H::e($minData) ?>" max="<?= H::e($maxData) ?>"
                               value="<?= H::e((string) $p['date_start']) ?>">
                    </label>
                    <label class="swb-period-field">
                        <span class="swb-period-label">Al</span>
                        <input class="swb-input" type="date" name="date_end[]"
                               min="<?= H::e($minData) ?>" max="<?= H::e($maxData) ?>"
                               value="<?= H::e((string) $p['date_end']) ?>">
                    </label>
                    <button type="button" class="swb-link-button is-danger"
                            data-swb-role="remove">Togli</button>
                </div>
            <?php endforeach ?>
        </div>

        <p class="swb-actions">
            <button type="button" class="swb-button is-quiet" data-swb-role="add">
                Aggiungi un periodo
            </button>
        </p>

        <p class="swb-hint">
            Estremi compresi: "1&ndash;31 agosto" include la notte del 31.
            Puoi impostare periodi da <?= H::e(H::formatDate($minData)) ?>
            a <?= H::e(H::formatDate($maxData)) ?>.
        </p>
    </fieldset>

    <div class="swb-field-row">

        <div class="swb-field">
            <label class="swb-label" for="f-min_nights">Soggiorno minimo</label>
            <input class="swb-input<?= isset($errori['min_nights']) ? ' is-invalid' : '' ?>"
                   type="number" id="f-min_nights" name="min_nights"
                   min="0" max="255" step="1"
                   value="<?= H::e($val('min_nights', 0)) ?>">
            <?php if (isset($errori['min_nights'])): ?>
                <p class="swb-error"><?= H::e($errori['min_nights']) ?></p>
            <?php else: ?>
                <p class="swb-hint">Zero: vale quello dell'appartamento.</p>
            <?php endif ?>
        </div>

        <div class="swb-field">
            <label class="swb-label" for="f-priority">Priorità</label>
            <input class="swb-input<?= isset($errori['priority']) ? ' is-invalid' : '' ?>"
                   type="number" id="f-priority" name="priority"
                   min="0" max="255" step="1"
                   value="<?= H::e($val('priority', 10)) ?>" required>
            <?php if (isset($errori['priority'])): ?>
                <p class="swb-error"><?= H::e($errori['priority']) ?></p>
            <?php else: ?>
                <p class="swb-hint">Più alta vince sulle date condivise. Predefinita 10.</p>
            <?php endif ?>
        </div>

    </div>

    <div class="swb-field">
        <label class="swb-check-label">
            <input type="checkbox" name="is_active" value="1"<?= $attivo ? ' checked' : '' ?>>
            <span>Attivo</span>
        </label>
        <p class="swb-hint">Sospendendolo resta scritto ma non entra nei preventivi.</p>
    </div>

    <div class="swb-actions">
        <button class="swb-button" type="submit">
            <?= $nuovo ? 'Crea prezzo' : 'Salva modifiche' ?>
        </button>
        <a class="swb-button is-quiet"
           href="index.php?r=rates&amp;apartment=<?= H::e((string) $apartmentId) ?>">Annulla</a>
    </div>

</form>

<script src="../assets/js/admin-periods.js" defer></script>
