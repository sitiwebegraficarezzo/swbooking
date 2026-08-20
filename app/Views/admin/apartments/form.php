<?php
/**
 * SW Booking - Modulo appartamento
 *
 * Serve sia la creazione sia la modifica: stessi campi, stesse
 * regole. I valori mostrati vengono, in ordine: da quanto appena
 * inviato se il salvataggio e' fallito, dall'appartamento se si sta
 * modificando, dal valore predefinito se e' nuovo. Cosi' un errore
 * di compilazione non cancella quanto gia' scritto.
 *
 * @var array|null $apartment Unita' in modifica, null se nuova
 * @var array      $vecchi    Valori inviati, presenti solo dopo un errore
 * @var array      $errori    Messaggi per campo
 * @var string     $currency  Simbolo di valuta
 * @var string     $csrfField Campo nascosto con il token
 */

use SWB\Core\H;

defined('SWB') || exit;

$nuovo = $apartment === null;
$id = $nuovo ? 0 : (int) $apartment['id'];

/** Valore da mostrare in un campo. */
$val = static function (string $campo, string|int|float $predefinito = '')
        use ($vecchi, $apartment): string {
    if (array_key_exists($campo, $vecchi)) {
        return (string) $vecchi[$campo];
    }

    if ($apartment !== null && array_key_exists($campo, $apartment)) {
        return (string) $apartment[$campo];
    }

    return (string) $predefinito;
};

$attivo = array_key_exists('is_active', $vecchi)
    ? (int) $vecchi['is_active'] === 1
    : ($nuovo || (int) $apartment['is_active'] === 1);
?>
<div class="swb-head-row">
    <h1 class="swb-title">
        <?= $nuovo ? 'Nuovo appartamento' : H::e((string) $apartment['name']) ?>
    </h1>
    <a class="swb-link-back" href="index.php?r=apartments">Torna all'elenco</a>
</div>

<form class="swb-form swb-form-wide" method="post" action="index.php?r=apartments.save">

    <?= $csrfField ?>
    <input type="hidden" name="id" value="<?= H::e((string) $id) ?>">

    <div class="swb-field">
        <label class="swb-label" for="f-name">Nome</label>
        <input class="swb-input<?= isset($errori['name']) ? ' is-invalid' : '' ?>"
               type="text" id="f-name" name="name" maxlength="120"
               value="<?= H::e($val('name')) ?>" required autofocus>
        <?php if (isset($errori['name'])): ?>
            <p class="swb-error"><?= H::e($errori['name']) ?></p>
        <?php else: ?>
            <p class="swb-hint">Come lo chiamano i tuoi ospiti: "Bilocale Mare", "Casa Ulivi".</p>
        <?php endif ?>
    </div>

    <div class="swb-field">
        <label class="swb-label" for="f-slug">Indirizzo web</label>
        <input class="swb-input<?= isset($errori['slug']) ? ' is-invalid' : '' ?>"
               type="text" id="f-slug" name="slug" maxlength="140"
               value="<?= H::e($val('slug')) ?>">
        <?php if (isset($errori['slug'])): ?>
            <p class="swb-error"><?= H::e($errori['slug']) ?></p>
        <?php else: ?>
            <p class="swb-hint">
                Lascialo vuoto per ricavarlo dal nome. Se l'indirizzo e' gia' in uso,
                viene aggiunto un numero. Modificalo solo se sai cosa stai facendo:
                cambiarlo rompe i collegamenti gia' pubblicati.
            </p>
        <?php endif ?>
    </div>

    <div class="swb-field-row">

        <div class="swb-field">
            <label class="swb-label" for="f-max_guests">Ospiti massimi</label>
            <input class="swb-input<?= isset($errori['max_guests']) ? ' is-invalid' : '' ?>"
                   type="number" id="f-max_guests" name="max_guests"
                   min="1" max="50" step="1"
                   value="<?= H::e($val('max_guests', 2)) ?>" required>
            <?php if (isset($errori['max_guests'])): ?>
                <p class="swb-error"><?= H::e($errori['max_guests']) ?></p>
            <?php endif ?>
        </div>

        <div class="swb-field">
            <label class="swb-label" for="f-min_nights">Soggiorno minimo</label>
            <input class="swb-input<?= isset($errori['min_nights']) ? ' is-invalid' : '' ?>"
                   type="number" id="f-min_nights" name="min_nights"
                   min="1" max="255" step="1"
                   value="<?= H::e($val('min_nights', 3)) ?>" required>
            <?php if (isset($errori['min_nights'])): ?>
                <p class="swb-error"><?= H::e($errori['min_nights']) ?></p>
            <?php else: ?>
                <p class="swb-hint">Notti minime per prenotare. Un periodo tariffario
                   potra' allentarlo o irrigidirlo sulle proprie date.</p>
            <?php endif ?>
        </div>

        <div class="swb-field">
            <label class="swb-label" for="f-base_price">
                Prezzo base a notte (<?= H::e($currency) ?>)
            </label>
            <input class="swb-input<?= isset($errori['base_price']) ? ' is-invalid' : '' ?>"
                   type="text" inputmode="decimal" id="f-base_price" name="base_price"
                   value="<?= H::e($val('base_price', '0')) ?>">
            <?php if (isset($errori['base_price'])): ?>
                <p class="swb-error"><?= H::e($errori['base_price']) ?></p>
            <?php else: ?>
                <p class="swb-hint">
                    Vale per le date non coperte da un periodo tariffario.
                    A zero, l'appartamento non e' prenotabile.
                </p>
            <?php endif ?>
        </div>

    </div>

    <?php if ($gcalAttivo): ?>
        <div class="swb-field">
            <label class="swb-label" for="f-gcal_id">Google Calendar ID</label>
            <input class="swb-input<?= isset($errori['gcal_id']) ? ' is-invalid' : '' ?>"
                   type="text" id="f-gcal_id" name="gcal_id" maxlength="190"
                   value="<?= H::e($val('gcal_id')) ?>" autocomplete="off">
            <?php if (isset($errori['gcal_id'])): ?>
                <p class="swb-error"><?= H::e($errori['gcal_id']) ?></p>
            <?php else: ?>
                <?php $configurato = trim($val('gcal_id')) !== ''; ?>
                <p class="swb-hint">
                    <?php if ($configurato): ?>
                        <span class="swb-badge is-on">● Configurato</span>
                        Le prenotazioni confermate di questa unità finiscono in questo calendario.
                    <?php else: ?>
                        <span class="swb-badge is-warn">⚠ Non configurato</span>
                        Le prenotazioni funzionano comunque, ma non vengono sincronizzate.
                    <?php endif ?>
                </p>
                <p class="swb-hint">In Google Calendar: impostazioni del calendario →
                   <em>Integra il calendario</em> → <em>ID calendario</em>.
                   Ogni appartamento può avere il suo.</p>
            <?php endif ?>
        </div>
    <?php endif ?>

    <div class="swb-field">
        <label class="swb-check-label">
            <input type="checkbox" name="is_active" value="1"<?= $attivo ? ' checked' : '' ?>>
            <span>Attivo e visibile al pubblico</span>
        </label>
        <p class="swb-hint">Disattivandolo sparisce dal calendario e dall'embed, ma resta con i suoi prezzi.</p>
    </div>

    <div class="swb-actions">
        <button class="swb-button" type="submit">
            <?= $nuovo ? 'Crea appartamento' : 'Salva modifiche' ?>
        </button>
        <a class="swb-button is-quiet" href="index.php?r=apartments">Annulla</a>
    </div>

</form>

<?php if (!$nuovo): ?>
    <div class="swb-embed-help">
        <h2 class="swb-subtitle">Codice per il tuo sito</h2>
        <pre class="swb-code">&lt;?php
$swBookingApartment = <?= H::e((string) $id) ?>;
include '<?= H::e(SWB_ROOT) ?>/embed.php';
?&gt;</pre>
    </div>
<?php endif ?>
