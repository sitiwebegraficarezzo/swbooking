<?php
/**
 * SW Booking - Frammento embed di un appartamento
 *
 * Stampato dentro una pagina del sito ospite. Nessun tag <html>,
 * <head> o <body>: eredita il documento che lo include.
 *
 * Tutte le classi hanno prefisso swb- e ogni regola e' contenuta
 * sotto .swb-embed: lo stile del sito ospite non viene toccato, e
 * non lo tocca.
 *
 * Foglio e script si caricano UNA SOLA VOLTA anche se in pagina ci
 * sono piu' appartamenti: la costante segna che e' gia' stato fatto.
 * I riquadri successivi si limitano al proprio contenitore, e lo
 * script li trova tutti da solo.
 *
 * @var array  $apartment Dati dell'appartamento (gia' verificato attivo)
 * @var array  $griglia      Righe/colonne del calendario
 * @var string $currency     Simbolo di valuta, per la lettura umana
 * @var string $currencyCode Codice ISO, per l'SDK di pagamento
 * @var string $baseUrl   Indirizzo assoluto dell'installazione
 */

use SWB\Core\H;

defined('SWB') || exit;

$id = (int) $apartment['id'];
$primoRiquadro = !defined('SWB_EMBED_ASSETS_DONE');

if ($primoRiquadro) {
    define('SWB_EMBED_ASSETS_DONE', true);
}
?>
<?php if ($primoRiquadro): ?>
    <link rel="stylesheet" href="<?= H::e($baseUrl) ?>/assets/css/embed.css">
<?php endif ?>

<section class="swb-embed"
         data-swb-apartment="<?= H::e((string) $id) ?>"
         data-swb-api="<?= H::e($baseUrl) ?>/api.php"
         data-swb-currency="<?= H::e($currency) ?>"
         data-swb-currency-code="<?= H::e($currencyCode) ?>"
         data-swb-paypal="<?= H::e($paypalId) ?>"
         data-swb-maxguests="<?= H::e((string) (int) $apartment['max_guests']) ?>"
         data-swb-desktop-rows="<?= H::e((string) $griglia['desktopRows']) ?>"
         data-swb-desktop-cols="<?= H::e((string) $griglia['desktopCols']) ?>"
         data-swb-mobile-rows="<?= H::e((string) $griglia['mobileRows']) ?>"
         data-swb-mobile-cols="<?= H::e((string) $griglia['mobileCols']) ?>"
         data-swb-months-ahead="<?= H::e((string) $griglia['monthsAhead']) ?>"
         data-swb-show-prices="<?= H::e((string) $griglia['showPrices']) ?>">

    <header class="swb-embed-head">
        <h2 class="swb-embed-title"><?= H::e((string) $apartment['name']) ?></h2>
        <?php if (($apartment['short_desc'] ?? '') !== ''): ?>
            <p class="swb-embed-sub"><?= H::e((string) $apartment['short_desc']) ?></p>
        <?php endif ?>
    </header>

    <?php // Il calendario occupa tutta la larghezza: e' l'elemento su
          // cui si lavora, e su tre mesi affiancati una colonna
          // laterale lo comprimerebbe fino a renderlo inutilizzabile.
          // Il preventivo sta sotto, dove lo sguardo arriva dopo aver
          // scelto le date. ?>
    <div class="swb-embed-body">

        <div class="swb-cal" data-swb-role="calendar">
            <p class="swb-loading">Caricamento del calendario…</p>
        </div>

        <section class="swb-panel" data-swb-role="panel">

            <div class="swb-dates">
                <div class="swb-date">
                    <span class="swb-date-label">Arrivo</span>
                    <output class="swb-date-value" data-swb-role="checkin">—</output>
                </div>
                <div class="swb-date">
                    <span class="swb-date-label">Partenza</span>
                    <output class="swb-date-value" data-swb-role="checkout">—</output>
                </div>
            </div>

            <p class="swb-help" data-swb-role="help">
                Scegli la data di arrivo sul calendario.
            </p>

            <div class="swb-quote" data-swb-role="quote" hidden></div>

            <div class="swb-panel-actions">
                <button type="button" class="swb-book" data-swb-role="book" hidden>
                    Richiedi prenotazione
                </button>
                <button type="button" class="swb-reset" data-swb-role="reset" hidden>
                    Cambia date
                </button>
            </div>

        </section>

    </div>

    <div class="swb-form-wrap" data-swb-role="form" hidden>

        <h3 class="swb-form-title">I tuoi dati</h3>

        <div class="swb-form-errors" data-swb-role="formerrors" hidden></div>

        <div class="swb-fields">

            <label class="swb-f">
                <span class="swb-f-label">Nome</span>
                <input class="swb-f-input" type="text" data-swb-field="first_name"
                       maxlength="60" autocomplete="given-name" required>
            </label>

            <label class="swb-f">
                <span class="swb-f-label">Cognome</span>
                <input class="swb-f-input" type="text" data-swb-field="last_name"
                       maxlength="60" autocomplete="family-name" required>
            </label>

            <label class="swb-f">
                <span class="swb-f-label">Email</span>
                <input class="swb-f-input" type="email" data-swb-field="email"
                       maxlength="180" autocomplete="email" required>
            </label>

            <label class="swb-f">
                <span class="swb-f-label">Telefono</span>
                <input class="swb-f-input" type="tel" data-swb-field="phone"
                       maxlength="40" autocomplete="tel" required>
            </label>

            <label class="swb-f">
                <span class="swb-f-label">Ospiti</span>
                <input class="swb-f-input" type="number" data-swb-field="guests"
                       min="1" max="<?= H::e((string) (int) $apartment['max_guests']) ?>"
                       step="1" value="2" required>
            </label>

            <?php if (count($metodi) > 1): ?>
                <label class="swb-f">
                    <span class="swb-f-label">Come vuoi pagare</span>
                    <select class="swb-f-input" data-swb-field="payment_method">
                        <?php foreach ($metodi as $valore => $etichetta): ?>
                            <option value="<?= H::e($valore) ?>"><?= H::e($etichetta) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php elseif ($metodi !== []): ?>
                <?php // Un metodo solo non e' una scelta: si registra
                      // senza chiedere nulla. ?>
                <input type="hidden" data-swb-field="payment_method"
                       value="<?= H::e((string) array_key_first($metodi)) ?>">
            <?php endif ?>

            <label class="swb-f swb-f-full">
                <span class="swb-f-label">Note (facoltative)</span>
                <textarea class="swb-f-input swb-f-area" data-swb-field="notes"
                          rows="3" maxlength="2000"></textarea>
            </label>

            <?php // Trappola antirobot: nascosta agli occhi e alle
                  // tecnologie assistive, resta compilabile solo da un
                  // programma automatico. ?>
            <label class="swb-trap" aria-hidden="true">
                Non compilare
                <input type="text" data-swb-field="website" tabindex="-1" autocomplete="off">
            </label>

        </div>

        <p class="swb-form-note">
            La richiesta non è ancora una prenotazione confermata:
            ti contatteremo per confermarla.
        </p>

        <div class="swb-form-actions">
            <button type="button" class="swb-book" data-swb-role="submit">
                Invia richiesta
            </button>
            <button type="button" class="swb-reset" data-swb-role="cancel">
                Annulla
            </button>
        </div>

    </div>

    <div class="swb-pay" data-swb-role="pay" hidden>
        <p class="swb-pay-intro" data-swb-role="payintro"></p>
        <div class="swb-pay-buttons" data-swb-role="paypal"></div>
        <div class="swb-form-errors" data-swb-role="payerrors" hidden></div>
    </div>

    <div class="swb-done" data-swb-role="done" hidden></div>

</section>

<?php if ($primoRiquadro): ?>
    <script src="<?= H::e($baseUrl) ?>/assets/js/embed.js" defer></script>
<?php endif ?>
