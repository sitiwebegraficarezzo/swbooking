<?php
/**
 * SW Booking - Impostazioni
 *
 * Una scheda alla volta, ciascuna con il proprio pulsante di
 * salvataggio: salvare i dati bancari non deve richiedere di
 * ricompilare il fuso orario.
 *
 * @var array  $schede    Chiave => etichetta
 * @var string $scheda    Scheda corrente
 * @var array  $valori    Valori salvati (o appena inviati, dopo un errore)
 * @var array  $errori    Messaggi per campo
 * @var string $csrfField Campo nascosto con il token
 * @var string $cronUrl   Indirizzo per la manutenzione via HTTP
 */

use SWB\Controllers\Admin\SettingsController;
use SWB\Core\H;

defined('SWB') || exit;

/** Valore da mostrare in un campo. */
$val = static fn (string $chiave, string $predefinito = ''): string
    => (string) ($valori[$chiave] ?? $predefinito);

/** Classe di errore su un campo. */
$err = static fn (string $chiave): string
    => isset($errori[$chiave]) ? ' is-invalid' : '';
?>
<h1 class="swb-title">Impostazioni</h1>

<nav class="swb-tabs">
    <?php foreach ($schede as $chiave => $etichetta): ?>
        <a class="swb-tab<?= $chiave === $scheda ? ' is-active' : '' ?>"
           href="index.php?r=settings&amp;tab=<?= H::e($chiave) ?>">
            <?= H::e($etichetta) ?>
        </a>
    <?php endforeach ?>
</nav>

<form class="swb-form swb-form-wide" method="post" action="index.php?r=settings.save">

    <?= $csrfField ?>
    <input type="hidden" name="tab" value="<?= H::e($scheda) ?>">

    <?php if ($scheda === 'general'): ?>

        <div class="swb-field">
            <label class="swb-label" for="f-site_name">Nome della struttura</label>
            <input class="swb-input<?= $err('site_name') ?>" type="text"
                   id="f-site_name" name="site_name" maxlength="120"
                   value="<?= H::e($val('site_name')) ?>" required>
            <?php if (isset($errori['site_name'])): ?>
                <p class="swb-error"><?= H::e($errori['site_name']) ?></p>
            <?php else: ?>
                <p class="swb-hint">Compare nelle pagine pubbliche e nelle comunicazioni.</p>
            <?php endif ?>
        </div>

        <div class="swb-field-row">

            <div class="swb-field">
                <label class="swb-label" for="f-site_email">Posta della struttura</label>
                <input class="swb-input<?= $err('site_email') ?>" type="email"
                       id="f-site_email" name="site_email"
                       value="<?= H::e($val('site_email')) ?>" required>
                <?php if (isset($errori['site_email'])): ?>
                    <p class="swb-error"><?= H::e($errori['site_email']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">Indirizzo pubblico, mostrato agli ospiti.</p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-site_phone">Telefono</label>
                <input class="swb-input<?= $err('site_phone') ?>" type="text"
                       id="f-site_phone" name="site_phone" maxlength="40"
                       value="<?= H::e($val('site_phone')) ?>">
                <?php if (isset($errori['site_phone'])): ?>
                    <p class="swb-error"><?= H::e($errori['site_phone']) ?></p>
                <?php endif ?>
            </div>

        </div>

        <div class="swb-field">
            <label class="swb-label" for="f-admin_email">Posta dell'amministratore</label>
            <input class="swb-input<?= $err('admin_email') ?>" type="email"
                   id="f-admin_email" name="admin_email"
                   value="<?= H::e($val('admin_email')) ?>">
            <?php if (isset($errori['admin_email'])): ?>
                <p class="swb-error"><?= H::e($errori['admin_email']) ?></p>
            <?php else: ?>
                <p class="swb-hint">Facoltativo. Serve per il recupero della password.</p>
            <?php endif ?>
        </div>

        <div class="swb-field-row">

            <div class="swb-field">
                <label class="swb-label" for="f-timezone">Fuso orario</label>
                <select class="swb-input<?= $err('timezone') ?>" id="f-timezone" name="timezone">
                    <?php foreach (timezone_identifiers_list() as $fuso): ?>
                        <option value="<?= H::e($fuso) ?>"
                            <?= $fuso === $val('timezone', 'Europe/Rome') ? ' selected' : '' ?>>
                            <?= H::e($fuso) ?>
                        </option>
                    <?php endforeach ?>
                </select>
                <?php if (isset($errori['timezone'])): ?>
                    <p class="swb-error"><?= H::e($errori['timezone']) ?></p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-date_format">Formato delle date</label>
                <select class="swb-input<?= $err('date_format') ?>" id="f-date_format" name="date_format">
                    <?php foreach (SettingsController::dateFormats() as $formato): ?>
                        <option value="<?= H::e($formato) ?>"
                            <?= $formato === $val('date_format', 'd/m/Y') ? ' selected' : '' ?>>
                            <?= H::e($formato) ?> &middot; <?= H::e(date($formato)) ?>
                        </option>
                    <?php endforeach ?>
                </select>
                <?php if (isset($errori['date_format'])): ?>
                    <p class="swb-error"><?= H::e($errori['date_format']) ?></p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-currency_symbol">Simbolo di valuta</label>
                <input class="swb-input<?= $err('currency_symbol') ?>" type="text"
                       id="f-currency_symbol" name="currency_symbol" maxlength="8"
                       value="<?= H::e($val('currency_symbol', '€')) ?>" required>
                <?php if (isset($errori['currency_symbol'])): ?>
                    <p class="swb-error"><?= H::e($errori['currency_symbol']) ?></p>
                <?php endif ?>
            </div>

        </div>

        <div class="swb-note">
            <h2 class="swb-subtitle">Manutenzione automatica</h2>
            <p>Uno script periodico fa scadere le prenotazioni non pagate entro il
               termine, avvisa i clienti e ripulisce il registro degli errori.</p>

            <?php if ($cronUrl === ''): ?>
                <p class="swb-hint">La chiave di esecuzione non è ancora stata generata.</p>
            <?php else: ?>
                <p>Da riga di comando, se il tuo hosting la offre:</p>
                <pre class="swb-code">/usr/bin/php <?= H::e(SWB_ROOT) ?>/cron.php</pre>

                <p>Oppure da un cron via web, incollando questo indirizzo:</p>
                <pre class="swb-code"><?= H::e($cronUrl) ?></pre>

                <p class="swb-hint">Ogni 15 minuti è più che sufficiente; anche ogni ora
                   va bene. <strong>Non condividere questo indirizzo:</strong> la chiave
                   permette di avviare la manutenzione.</p>
                <p class="swb-hint">Senza cron il sistema funziona comunque — le date
                   scadute non risultano mai occupate — ma gli stati si aggiornano solo
                   quando qualcuno apre il pannello o arriva una nuova prenotazione.</p>
            <?php endif ?>
        </div>

    <?php elseif ($scheda === 'booking'): ?>

        <div class="swb-field-row">

            <div class="swb-field">
                <label class="swb-label" for="f-booking_min_nights">Soggiorno minimo generale</label>
                <input class="swb-input<?= $err('booking_min_nights') ?>" type="number"
                       id="f-booking_min_nights" name="booking_min_nights"
                       min="1" max="365" step="1"
                       value="<?= H::e($val('booking_min_nights', '1')) ?>" required>
                <?php if (isset($errori['booking_min_nights'])): ?>
                    <p class="swb-error"><?= H::e($errori['booking_min_nights']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">Pavimento assoluto: nessun appartamento o tariffa
                       può scendere sotto questo valore.</p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-booking_max_nights">Soggiorno massimo</label>
                <input class="swb-input<?= $err('booking_max_nights') ?>" type="number"
                       id="f-booking_max_nights" name="booking_max_nights"
                       min="1" max="365" step="1"
                       value="<?= H::e($val('booking_max_nights', '30')) ?>" required>
                <?php if (isset($errori['booking_max_nights'])): ?>
                    <p class="swb-error"><?= H::e($errori['booking_max_nights']) ?></p>
                <?php endif ?>
            </div>

        </div>

        <div class="swb-field-row">

            <div class="swb-field">
                <label class="swb-label" for="f-booking_advance_days">Preavviso minimo (giorni)</label>
                <input class="swb-input<?= $err('booking_advance_days') ?>" type="number"
                       id="f-booking_advance_days" name="booking_advance_days"
                       min="0" max="365" step="1"
                       value="<?= H::e($val('booking_advance_days', '0')) ?>" required>
                <?php if (isset($errori['booking_advance_days'])): ?>
                    <p class="swb-error"><?= H::e($errori['booking_advance_days']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">Con 2, nessuno può arrivare oggi o domani.</p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-booking_window_days">Finestra di prenotazione (giorni)</label>
                <input class="swb-input<?= $err('booking_window_days') ?>" type="number"
                       id="f-booking_window_days" name="booking_window_days"
                       min="1" max="1095" step="1"
                       value="<?= H::e($val('booking_window_days', '540')) ?>" required>
                <?php if (isset($errori['booking_window_days'])): ?>
                    <p class="swb-error"><?= H::e($errori['booking_window_days']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">Quanto avanti si può prenotare. Oltre, le date
                       risultano chiuse.</p>
                <?php endif ?>
            </div>

        </div>

        <div class="swb-field-row">

            <div class="swb-field">
                <label class="swb-label" for="f-deposit_type">Caparra predefinita</label>
                <select class="swb-input<?= $err('deposit_type') ?>" id="f-deposit_type" name="deposit_type">
                    <?php foreach (['percent' => 'Percentuale', 'fixed' => 'Importo fisso', 'none' => 'Nessuna'] as $k => $etichetta): ?>
                        <option value="<?= H::e($k) ?>"
                            <?= $k === $val('deposit_type', 'percent') ? ' selected' : '' ?>>
                            <?= H::e($etichetta) ?>
                        </option>
                    <?php endforeach ?>
                </select>
                <?php if (isset($errori['deposit_type'])): ?>
                    <p class="swb-error"><?= H::e($errori['deposit_type']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">Vale per gli appartamenti che non ne indicano una propria.</p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-deposit_value">Valore della caparra</label>
                <input class="swb-input<?= $err('deposit_value') ?>" type="text"
                       inputmode="decimal" id="f-deposit_value" name="deposit_value"
                       value="<?= H::e($val('deposit_value', '30')) ?>">
                <?php if (isset($errori['deposit_value'])): ?>
                    <p class="swb-error"><?= H::e($errori['deposit_value']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">In percentuale o in valuta, secondo il tipo scelto.</p>
                <?php endif ?>
            </div>

        </div>

    <?php elseif ($scheda === 'calendar'): ?>

        <p class="swb-lead">Quanti mesi mostrare insieme nel calendario pubblico.
           Tre affiancati su schermo largo lasciano vedere una stagione intera
           senza navigare; su telefono uno solo resta leggibile.</p>

        <h2 class="swb-subtitle">Schermo largo</h2>

        <div class="swb-field-row">
            <div class="swb-field">
                <label class="swb-label" for="f-calendar_desktop_rows">Righe</label>
                <input class="swb-input<?= $err('calendar_desktop_rows') ?>" type="number"
                       id="f-calendar_desktop_rows" name="calendar_desktop_rows"
                       min="1" max="3" step="1"
                       value="<?= H::e($val('calendar_desktop_rows', '1')) ?>" required>
                <?php if (isset($errori['calendar_desktop_rows'])): ?>
                    <p class="swb-error"><?= H::e($errori['calendar_desktop_rows']) ?></p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-calendar_desktop_cols">Colonne</label>
                <input class="swb-input<?= $err('calendar_desktop_cols') ?>" type="number"
                       id="f-calendar_desktop_cols" name="calendar_desktop_cols"
                       min="1" max="4" step="1"
                       value="<?= H::e($val('calendar_desktop_cols', '3')) ?>" required>
                <?php if (isset($errori['calendar_desktop_cols'])): ?>
                    <p class="swb-error"><?= H::e($errori['calendar_desktop_cols']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">Predefinito 1 × 3: tre mesi affiancati.</p>
                <?php endif ?>
            </div>
        </div>

        <h2 class="swb-subtitle">Telefono</h2>

        <div class="swb-field-row">
            <div class="swb-field">
                <label class="swb-label" for="f-calendar_mobile_rows">Righe</label>
                <input class="swb-input<?= $err('calendar_mobile_rows') ?>" type="number"
                       id="f-calendar_mobile_rows" name="calendar_mobile_rows"
                       min="1" max="3" step="1"
                       value="<?= H::e($val('calendar_mobile_rows', '1')) ?>" required>
                <?php if (isset($errori['calendar_mobile_rows'])): ?>
                    <p class="swb-error"><?= H::e($errori['calendar_mobile_rows']) ?></p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-calendar_mobile_cols">Colonne</label>
                <input class="swb-input<?= $err('calendar_mobile_cols') ?>" type="number"
                       id="f-calendar_mobile_cols" name="calendar_mobile_cols"
                       min="1" max="2" step="1"
                       value="<?= H::e($val('calendar_mobile_cols', '1')) ?>" required>
                <?php if (isset($errori['calendar_mobile_cols'])): ?>
                    <p class="swb-error"><?= H::e($errori['calendar_mobile_cols']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">Predefinito 1 × 1: un mese per volta.</p>
                <?php endif ?>
            </div>
        </div>

        <h2 class="swb-subtitle">Altro</h2>

        <div class="swb-field-row">
            <div class="swb-field">
                <label class="swb-label" for="f-calendar_months_ahead">Mesi consultabili</label>
                <input class="swb-input<?= $err('calendar_months_ahead') ?>" type="number"
                       id="f-calendar_months_ahead" name="calendar_months_ahead"
                       min="1" max="24" step="1"
                       value="<?= H::e($val('calendar_months_ahead', '12')) ?>" required>
                <?php if (isset($errori['calendar_months_ahead'])): ?>
                    <p class="swb-error"><?= H::e($errori['calendar_months_ahead']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">Fin dove l'ospite può navigare in avanti.</p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-check-label">
                    <input type="checkbox" name="calendar_show_prices" value="1"
                        <?= $val('calendar_show_prices', '1') === '1' ? ' checked' : '' ?>>
                    <span>Mostra il prezzo su ogni giorno</span>
                </label>
            </div>
        </div>

    <?php elseif ($scheda === 'google'): ?>

        <div class="swb-field">
            <label class="swb-check-label">
                <input type="checkbox" name="gcal_enabled" value="1"
                    <?= $val('gcal_enabled') === '1' ? ' checked' : '' ?>>
                <span>Crea un evento nel calendario a ogni prenotazione confermata</span>
            </label>
            <p class="swb-hint">Il calendario riceve gli eventi, ma <strong>non decide</strong>
               la disponibilità: quella resta di SW Booking. Un guasto di Google non
               blocca né le prenotazioni né i pagamenti.</p>
        </div>

        <div class="swb-alert is-info">
            <strong>Il calendario si imposta su ogni appartamento.</strong>
            Le credenziali qui sotto valgono per tutta l'installazione; l'identificativo
            del calendario è nella scheda di ciascuna unità, così ogni appartamento
            ha il proprio.
        </div>

        <div class="swb-field">
            <label class="swb-label" for="f-gcal_service_account">Credenziali (file JSON)</label>
            <textarea class="swb-input swb-textarea<?= $err('gcal_service_account') ?>"
                      id="f-gcal_service_account" name="gcal_service_account" rows="4"
                      placeholder="<?= $val('gcal_service_account') !== ''
                          ? '••••••••  (già impostate)' : 'Incolla qui il contenuto del file JSON' ?>"></textarea>
            <?php if (isset($errori['gcal_service_account'])): ?>
                <p class="swb-error"><?= H::e($errori['gcal_service_account']) ?></p>
            <?php else: ?>
                <p class="swb-hint">Conservate cifrate. Lascia vuoto per non modificarle.</p>
            <?php endif ?>
        </div>

        <div class="swb-field">
            <label class="swb-label" for="f-gcal_event_title">Titolo degli eventi</label>
            <input class="swb-input<?= $err('gcal_event_title') ?>" type="text"
                   id="f-gcal_event_title" name="gcal_event_title" maxlength="190"
                   value="<?= H::e($val('gcal_event_title', '{apartment} - {customer}')) ?>">
            <?php if (isset($errori['gcal_event_title'])): ?>
                <p class="swb-error"><?= H::e($errori['gcal_event_title']) ?></p>
            <?php else: ?>
                <p class="swb-hint">Segnaposto disponibili:
                   <code>{apartment}</code>, <code>{customer}</code>, <code>{code}</code>.</p>
            <?php endif ?>
        </div>

        <div class="swb-note">
            <h2 class="swb-subtitle">Come si configura</h2>
            <ol class="swb-next">
                <li>Nella console Google Cloud crea un <strong>account di servizio</strong>
                    e scarica la sua chiave in formato JSON.</li>
                <li>Attiva la <strong>Google Calendar API</strong> per quel progetto.</li>
                <li>In Google Calendar, <strong>condividi il calendario</strong> con
                    l'indirizzo dell'account di servizio, dandogli il permesso di
                    <em>modificare gli eventi</em>. Senza questo passaggio Google
                    risponde «accesso negato».</li>
                <li>Incolla qui il contenuto del file JSON e l'ID del calendario.</li>
            </ol>
        </div>

    <?php else: ?>

        <div class="swb-field">
            <label class="swb-check-label">
                <input type="checkbox" name="payment_bank_enabled" value="1"
                    <?= $val('payment_bank_enabled') === '1' ? ' checked' : '' ?>>
                <span>Accetta pagamenti con bonifico bancario</span>
            </label>
            <p class="swb-hint">La prenotazione resta in attesa finché non confermi
               l'accredito dal pannello.</p>
        </div>

        <div class="swb-field-row">

            <div class="swb-field">
                <label class="swb-label" for="f-bank_account_holder">Intestatario del conto</label>
                <input class="swb-input<?= $err('bank_account_holder') ?>" type="text"
                       id="f-bank_account_holder" name="bank_account_holder" maxlength="120"
                       value="<?= H::e($val('bank_account_holder')) ?>">
                <?php if (isset($errori['bank_account_holder'])): ?>
                    <p class="swb-error"><?= H::e($errori['bank_account_holder']) ?></p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-bank_name">Banca</label>
                <input class="swb-input<?= $err('bank_name') ?>" type="text"
                       id="f-bank_name" name="bank_name" maxlength="120"
                       value="<?= H::e($val('bank_name')) ?>">
                <?php if (isset($errori['bank_name'])): ?>
                    <p class="swb-error"><?= H::e($errori['bank_name']) ?></p>
                <?php endif ?>
            </div>

        </div>

        <div class="swb-field-row">

            <div class="swb-field">
                <label class="swb-label" for="f-bank_iban">IBAN</label>
                <input class="swb-input<?= $err('bank_iban') ?>" type="text"
                       id="f-bank_iban" name="bank_iban" maxlength="34"
                       value="<?= H::e($val('bank_iban')) ?>">
                <?php if (isset($errori['bank_iban'])): ?>
                    <p class="swb-error"><?= H::e($errori['bank_iban']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">Gli spazi vengono rimossi automaticamente.</p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-bank_bic">BIC / SWIFT</label>
                <input class="swb-input<?= $err('bank_bic') ?>" type="text"
                       id="f-bank_bic" name="bank_bic" maxlength="11"
                       value="<?= H::e($val('bank_bic')) ?>">
                <?php if (isset($errori['bank_bic'])): ?>
                    <p class="swb-error"><?= H::e($errori['bank_bic']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">Facoltativo. Serve per i bonifici dall'estero.</p>
                <?php endif ?>
            </div>

        </div>

        <div class="swb-field">
            <label class="swb-label" for="f-bank_instructions">Istruzioni per il cliente</label>
            <textarea class="swb-input swb-textarea<?= $err('bank_instructions') ?>"
                      id="f-bank_instructions" name="bank_instructions" rows="4"
                      maxlength="1000"><?= H::e($val('bank_instructions')) ?></textarea>
            <?php if (isset($errori['bank_instructions'])): ?>
                <p class="swb-error"><?= H::e($errori['bank_instructions']) ?></p>
            <?php else: ?>
                <p class="swb-hint">Testo aggiuntivo mostrato con i dati bancari:
                   termini di pagamento, causale da indicare.</p>
            <?php endif ?>
        </div>

        <hr class="swb-sep">

        <div class="swb-field">
            <label class="swb-check-label">
                <input type="checkbox" name="payment_paypal_enabled" value="1"
                    <?= $val('payment_paypal_enabled') === '1' ? ' checked' : '' ?>>
                <span>Accetta pagamenti con carta o PayPal</span>
            </label>
            <p class="swb-hint">Il cliente paga subito e la prenotazione si conferma
               da sola. Senza credenziali il metodo non viene mostrato.</p>
        </div>

        <div class="swb-field-row">

            <div class="swb-field">
                <label class="swb-label" for="f-paypal_mode">Modalità</label>
                <select class="swb-input<?= $err('paypal_mode') ?>"
                        id="f-paypal_mode" name="paypal_mode">
                    <?php foreach (['sandbox' => 'Prova (sandbox)', 'live' => 'Reale (live)'] as $k => $et): ?>
                        <option value="<?= H::e($k) ?>"
                            <?= $k === $val('paypal_mode', 'sandbox') ? ' selected' : '' ?>>
                            <?= H::e($et) ?>
                        </option>
                    <?php endforeach ?>
                </select>
                <?php if (isset($errori['paypal_mode'])): ?>
                    <p class="swb-error"><?= H::e($errori['paypal_mode']) ?></p>
                <?php else: ?>
                    <p class="swb-hint">In prova nessun denaro viene movimentato.
                       Passa a reale solo dopo aver verificato il flusso.</p>
                <?php endif ?>
            </div>

            <div class="swb-field">
                <label class="swb-label" for="f-paypal_client_id">Client ID</label>
                <input class="swb-input<?= $err('paypal_client_id') ?>" type="text"
                       id="f-paypal_client_id" name="paypal_client_id" maxlength="120"
                       value="<?= H::e($val('paypal_client_id')) ?>" autocomplete="off">
                <?php if (isset($errori['paypal_client_id'])): ?>
                    <p class="swb-error"><?= H::e($errori['paypal_client_id']) ?></p>
                <?php endif ?>
            </div>

        </div>

        <div class="swb-field">
            <label class="swb-label" for="f-paypal_secret">Secret</label>
            <input class="swb-input<?= $err('paypal_secret') ?>" type="password"
                   id="f-paypal_secret" name="paypal_secret" maxlength="200"
                   autocomplete="new-password"
                   placeholder="<?= $val('paypal_secret') !== '' ? '••••••••  (già impostato)' : '' ?>">
            <?php if (isset($errori['paypal_secret'])): ?>
                <p class="swb-error"><?= H::e($errori['paypal_secret']) ?></p>
            <?php else: ?>
                <p class="swb-hint">Conservato cifrato. Lascialo vuoto per non modificarlo:
                   non viene mai rimostrato.</p>
            <?php endif ?>
        </div>

        <p class="swb-hint">
            Le credenziali si trovano nel pannello sviluppatori di PayPal,
            sotto <em>Apps &amp; Credentials</em>. Quelle di prova e quelle reali
            sono diverse: usa quelle corrispondenti alla modalità scelta.
        </p>

    <?php endif ?>

    <div class="swb-actions">
        <button class="swb-button" type="submit">Salva impostazioni</button>
    </div>

</form>
