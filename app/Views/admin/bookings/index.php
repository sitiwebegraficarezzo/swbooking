<?php
/**
 * SW Booking - Elenco prenotazioni
 *
 * Mostra data della richiesta, termine di pagamento e stato: sono
 * le tre informazioni che servono a capire cosa fare di ogni riga.
 *
 * @var array  $filtri     Stato => etichetta
 * @var string $filtro     Filtro corrente
 * @var array  $bookings   Prenotazioni
 * @var array  $unita      id => nome appartamento
 * @var int    $scadute    Quante ne sono state marcate scadute ora
 * @var string $currency   Simbolo di valuta
 * @var string $dateFormat Formato di visualizzazione
 * @var string $csrfField  Campo nascosto con il token
 */

use SWB\Core\H;

defined('SWB') || exit;

$etichetteStato = [
    'pending'   => 'in attesa',
    'confirmed' => 'confermata',
    'expired'   => 'scaduta',
    'cancelled' => 'annullata',
];

$classiStato = [
    'pending'   => 'is-warn',
    'confirmed' => 'is-on',
    'expired'   => 'is-off',
    'cancelled' => 'is-off',
];

$etichettePagamento = [
    'pending'      => 'in attesa',
    'deposit_paid' => 'caparra versata',
    'paid'         => 'pagato',
    'failed'       => 'fallito',
];

$metodi = [
    'bank_transfer' => 'bonifico',
    'paypal'        => 'PayPal',
];

$adesso = date('Y-m-d H:i:s');
?>
<h1 class="swb-title">Prenotazioni</h1>

<?php if ($scadute > 0): ?>
    <p class="swb-alert is-info">
        <?= H::e((string) $scadute) ?>
        <?= $scadute === 1 ? 'prenotazione è scaduta' : 'prenotazioni sono scadute' ?>
        e <?= $scadute === 1 ? 'le sue date sono tornate disponibili' : 'le loro date sono tornate disponibili' ?>.
    </p>
<?php endif ?>

<nav class="swb-tabs">
    <?php foreach ($filtri as $chiave => $etichetta): ?>
        <a class="swb-tab<?= $chiave === $filtro ? ' is-active' : '' ?>"
           href="index.php?r=bookings<?= $chiave === '' ? '' : '&amp;status=' . H::e($chiave) ?>">
            <?= H::e($etichetta) ?>
        </a>
    <?php endforeach ?>
</nav>

<?php if ($bookings === []): ?>

    <div class="swb-empty">
        <p>Nessuna prenotazione da mostrare.</p>
    </div>

<?php else: ?>

    <table class="swb-table">
        <thead>
            <tr>
                <th>Codice</th>
                <th>Ospite</th>
                <th>Appartamento</th>
                <th>Soggiorno</th>
                <th>Richiesta</th>
                <th>Scadenza pagamento</th>
                <th class="swb-num">Totale</th>
                <th>Stato</th>
                <?php if ($gcalAttivo): ?><th>Google</th><?php endif ?>
                <th class="swb-actions-col">Azioni</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($bookings as $b): ?>
                <?php
                $stato = (string) $b['status'];
                $metodo = (string) ($b['payment_method'] ?? '');
                $termine = (string) ($b['expires_at'] ?? '');
                $inScadenza = $stato === 'pending' && $termine !== '' && $termine >= $adesso;
                ?>
                <tr class="<?= $stato === 'pending' ? '' : 'is-inactive' ?>">

                    <td><code class="swb-id"><?= H::e((string) $b['code']) ?></code></td>

                    <td>
                        <?= H::e(trim($b['customer_first_name'] . ' ' . $b['customer_last_name'])) ?>
                        <br><span class="swb-hint-inline"><?= H::e((string) $b['customer_email']) ?></span>
                    </td>

                    <td><?= H::e($unita[(int) $b['apartment_id']] ?? '—') ?></td>

                    <td>
                        <?= H::e(H::formatDate((string) $b['checkin'], $dateFormat)) ?>
                        → <?= H::e(H::formatDate((string) $b['checkout'], $dateFormat)) ?>
                        <br><span class="swb-hint-inline">
                            <?= H::e((string) $b['nights']) ?>
                            <?= (int) $b['nights'] === 1 ? 'notte' : 'notti' ?>,
                            <?= H::e((string) $b['guests']) ?>
                            <?= (int) $b['guests'] === 1 ? 'ospite' : 'ospiti' ?>
                        </span>
                    </td>

                    <td>
                        <?= H::e(H::formatDate(substr((string) $b['created_at'], 0, 10), $dateFormat)) ?>
                        <br><span class="swb-hint-inline">
                            <?= H::e(substr((string) $b['created_at'], 11, 5)) ?>
                        </span>
                    </td>

                    <td>
                        <?php if ($termine === ''): ?>
                            <span class="swb-hint-inline">—</span>
                        <?php else: ?>
                            <?= H::e(H::formatDate(substr($termine, 0, 10), $dateFormat)) ?>
                            <span class="swb-hint-inline"><?= H::e(substr($termine, 11, 5)) ?></span>
                            <?php if ($inScadenza): ?>
                                <br><span class="swb-badge is-warn">da pagare</span>
                            <?php endif ?>
                        <?php endif ?>
                    </td>

                    <td class="swb-num">
                        <?= H::e(H::money((float) $b['total'], $currency)) ?>
                        <br><span class="swb-hint-inline">
                            <?= H::e($metodi[$metodo] ?? '—') ?> ·
                            <?= H::e($etichettePagamento[(string) $b['payment_status']] ?? '') ?>
                        </span>
                    </td>

                    <td>
                        <span class="swb-badge <?= H::e($classiStato[$stato] ?? '') ?>">
                            <?= H::e($etichetteStato[$stato] ?? $stato) ?>
                        </span>
                    </td>

                    <?php if ($gcalAttivo): ?>
                        <td>
                            <?php
                            $evento = trim((string) ($b['gcal_event_id'] ?? ''));
                            $erroreGcal = trim((string) ($b['gcal_error'] ?? ''));
                            ?>
                            <?php if ($evento !== '' && $stato === 'confirmed'): ?>
                                <span class="swb-badge is-on">sincronizzata</span>
                                <br><code class="swb-slug swb-gcal-id"><?= H::e($evento) ?></code>

                            <?php elseif ($evento !== ''): ?>
                                <?php // Prenotazione non piu' viva ma evento ancora
                                      // nel calendario: va tolto. ?>
                                <span class="swb-badge is-warn">evento da rimuovere</span>
                                <br><code class="swb-slug swb-gcal-id"><?= H::e($evento) ?></code>
                                <?php if ($erroreGcal !== ''): ?>
                                    <br><span class="swb-gcal-error"><?= H::e($erroreGcal) ?></span>
                                <?php endif ?>

                            <?php elseif ($stato !== 'confirmed'): ?>
                                <span class="swb-hint-inline">—</span>

                            <?php elseif ($erroreGcal !== ''): ?>
                                <span class="swb-badge is-off">non riuscita</span>
                                <br><span class="swb-gcal-error"><?= H::e($erroreGcal) ?></span>

                            <?php else: ?>
                                <span class="swb-hint-inline">da sincronizzare</span>
                            <?php endif ?>

                            <?php
                            // Il pulsante serve in due casi opposti: creare
                            // l'evento che manca, o togliere quello rimasto.
                            $daCreare = $evento === '' && $stato === 'confirmed';
                            $daRimuovere = $evento !== '' && $stato !== 'confirmed';
                            ?>
                            <?php if ($daCreare || $daRimuovere): ?>
                                <form method="post" action="index.php?r=bookings.gcal"
                                      class="swb-inline-form">
                                    <?= $csrfField ?>
                                    <input type="hidden" name="id"
                                           value="<?= H::e((string) (int) $b['id']) ?>">
                                    <button type="submit" class="swb-link-button">
                                        <?= $daCreare ? 'Sincronizza' : 'Rimuovi evento' ?>
                                    </button>
                                </form>
                            <?php endif ?>
                        </td>
                    <?php endif ?>

                    <td class="swb-row-actions">
                        <?php if ($stato === 'pending'): ?>
                            <form method="post" action="index.php?r=bookings.confirm" class="swb-inline-form">
                                <?= $csrfField ?>
                                <input type="hidden" name="id" value="<?= H::e((string) (int) $b['id']) ?>">
                                <input type="hidden" name="payment_status" value="deposit_paid">
                                <button type="submit" class="swb-link-button">Pagamento ricevuto</button>
                            </form>

                            <form method="post" action="index.php?r=bookings.cancel"
                                  class="swb-inline-form"
                                  onsubmit="return confirm('Annullare questa prenotazione? Le date torneranno disponibili.');">
                                <?= $csrfField ?>
                                <input type="hidden" name="id" value="<?= H::e((string) (int) $b['id']) ?>">
                                <button type="submit" class="swb-link-button is-danger">Annulla</button>
                            </form>
                        <?php else: ?>
                            <span class="swb-hint-inline">—</span>
                        <?php endif ?>
                    </td>

                </tr>
            <?php endforeach ?>
        </tbody>
    </table>

    <div class="swb-note">
        <h2 class="swb-subtitle">Come funzionano le scadenze</h2>
        <p>Una richiesta con <strong>bonifico</strong> resta valida <strong>3 giorni</strong>
           dal momento in cui è stata inviata. Se entro quel termine non registri il pagamento,
           scade da sola e le sue date tornano prenotabili.</p>
        <p class="swb-hint">Le richieste con altri metodi hanno una riserva breve, il tempo
           di completare il pagamento. Una prenotazione scaduta non può essere confermata:
           le sue date potrebbero essere già state vendute.</p>
    </div>

<?php endif ?>
