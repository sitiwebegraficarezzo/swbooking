<?php
/**
 * SW Booking - Messaggio di posta
 *
 * Un solo modello per tutte le notifiche: cambia il testo, non la
 * forma. Cinque file quasi identici si sarebbero disallineati alla
 * prima modifica del piè di pagina.
 *
 * Tabelle e stili in linea: nei programmi di posta il CSS esterno
 * non arriva e i fogli di stile vengono rimossi. E' l'unico punto
 * del progetto in cui gli stili in linea sono corretti.
 *
 * @var string $titolo      Intestazione del messaggio
 * @var string $apertura    Paragrafi iniziali, HTML
 * @var string $chiusura    Paragrafi finali, HTML (facoltativo)
 * @var bool   $riepilogo   Mostra la tabella della prenotazione
 * @var bool   $bonifico    Mostra le coordinate bancarie
 * @var string $avviso      Riquadro in evidenza (facoltativo)
 * @var string $avvisoTipo  ok | attenzione | neutro
 */

use SWB\Core\H;

defined('SWB') || exit;

$riga = static function (string $etichetta, string $valore, bool $forte = false): string {
    if (trim($valore) === '') {
        return '';
    }

    return '<tr>'
        . '<td style="padding:7px 0;color:#647382;font-size:14px;vertical-align:top;">'
        . H::e($etichetta) . '</td>'
        . '<td style="padding:7px 0;text-align:right;font-size:14px;vertical-align:top;'
        . ($forte ? 'font-weight:700;' : '') . '">' . H::e($valore) . '</td>'
        . '</tr>';
};

$coloriAvviso = [
    'ok'         => ['#e7f5ed', '#1e6b46'],
    'attenzione' => ['#fff6e0', '#8a6100'],
    'neutro'     => ['#e8f1f8', '#245a86'],
];

[$sfondoAvviso, $testoAvviso] = $coloriAvviso[$avvisoTipo ?? 'neutro'] ?? $coloriAvviso['neutro'];
?>
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= H::e($titolo) ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f6f8;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#1f2933;">

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f8;padding:24px 12px;">
<tr><td align="center">

    <table role="presentation" width="600" cellpadding="0" cellspacing="0"
           style="max-width:600px;width:100%;background:#ffffff;border:1px solid #dfe4e9;border-radius:8px;">

        <tr><td style="padding:20px 24px;border-bottom:1px solid #dfe4e9;font-size:17px;font-weight:700;">
            <?= H::e($siteName) ?>
        </td></tr>

        <tr><td style="padding:24px;font-size:15px;line-height:1.6;">

            <h1 style="margin:0 0 16px;font-size:19px;line-height:1.3;"><?= H::e($titolo) ?></h1>

            <?= $apertura ?>

            <?php if (($avviso ?? '') !== ''): ?>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0;">
                <tr><td style="padding:12px 16px;background:<?= $sfondoAvviso ?>;color:<?= $testoAvviso ?>;border-radius:6px;font-size:14px;">
                    <?= $avviso ?>
                </td></tr>
                </table>
            <?php endif ?>

            <?php if ($riepilogo ?? true): ?>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                       style="margin:20px 0;border-top:1px solid #dfe4e9;border-bottom:1px solid #dfe4e9;">
                    <?= $riga('Codice prenotazione', $code, true) ?>
                    <?= $riga('Appartamento', $apartmentName) ?>
                    <?= $riga('Ospite', $customerName) ?>
                    <?= $riga('Arrivo', $checkin) ?>
                    <?= $riga('Partenza', $checkout) ?>
                    <?= $riga('Notti', (string) $nights) ?>
                    <?= $riga('Ospiti', (string) $guests) ?>
                    <?= $riga('Totale', $total, true) ?>
                    <?php if ($hasDeposit): ?>
                        <?= $riga('Caparra alla conferma', $deposit) ?>
                        <?= $riga('Saldo all\'arrivo', $balance) ?>
                    <?php endif ?>
                    <?= $riga('Metodo di pagamento', $paymentMethod) ?>
                    <?= $riga('Stato', $statusLabel) ?>
                </table>
            <?php endif ?>

            <?php if (($bonifico ?? false) && $bankIban !== ''): ?>
                <h2 style="margin:24px 0 8px;font-size:16px;">Come effettuare il bonifico</h2>

                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                       style="margin:8px 0;background:#f9fafb;border:1px solid #dfe4e9;border-radius:6px;">
                <tr><td style="padding:14px 16px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                        <?= $riga('Intestatario', $bankHolder) ?>
                        <?= $riga('Banca', $bankName) ?>
                        <?= $riga('IBAN', $bankIban, true) ?>
                        <?= $riga('BIC / SWIFT', $bankBic) ?>
                        <?= $riga('Importo da versare', $amountDue, true) ?>
                        <?= $riga('Causale', $code) ?>
                    </table>
                </td></tr>
                </table>

                <?php if ($payBy !== ''): ?>
                    <p style="margin:12px 0;font-size:14px;">
                        Il pagamento va effettuato entro il
                        <strong><?= H::e($payBy) ?></strong>.
                        Oltre quel termine la prenotazione scade e le date
                        tornano disponibili per altri ospiti.
                    </p>
                <?php endif ?>

                <?php if ($bankNotes !== ''): ?>
                    <p style="margin:12px 0;font-size:14px;color:#647382;">
                        <?= nl2br(H::e($bankNotes)) ?>
                    </p>
                <?php endif ?>
            <?php endif ?>

            <?= $chiusura ?? '' ?>

        </td></tr>

        <tr><td style="padding:16px 24px;border-top:1px solid #dfe4e9;font-size:13px;color:#647382;">
            <?= H::e($siteName) ?>
            <?php if ($siteEmail !== ''): ?>
                &middot; <a href="mailto:<?= H::e($siteEmail) ?>" style="color:#2a6f9e;"><?= H::e($siteEmail) ?></a>
            <?php endif ?>
            <?php if ($sitePhone !== ''): ?>
                &middot; <?= H::e($sitePhone) ?>
            <?php endif ?>
        </td></tr>

    </table>

</td></tr>
</table>

</body>
</html>
