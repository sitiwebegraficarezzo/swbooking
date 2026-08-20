<?php
/**
 * SW Booking - Versione testuale del messaggio
 *
 * Stessi contenuti dell'HTML, senza marcatura. Serve a chi legge in
 * solo testo e migliora il trattamento da parte dei filtri
 * antispam, che diffidano dei messaggi di solo HTML.
 *
 * @var string $titolo
 * @var string $aperturaTxt
 * @var string $chiusuraTxt
 * @var bool   $riepilogo
 * @var bool   $bonifico
 * @var string $avvisoTxt
 */

use SWB\Core\H;

defined('SWB') || exit;

$riga = static fn (string $e, string $v): string
    => trim($v) === '' ? '' : str_pad($e, 24) . $v . "\n";

echo $titolo . "\n" . str_repeat('=', mb_strlen($titolo)) . "\n\n";

echo trim($aperturaTxt) . "\n\n";

if (($avvisoTxt ?? '') !== '') {
    echo trim($avvisoTxt) . "\n\n";
}

if ($riepilogo ?? true) {
    echo "RIEPILOGO\n";
    echo str_repeat('-', 40) . "\n";
    echo $riga('Codice', $code);
    echo $riga('Appartamento', $apartmentName);
    echo $riga('Ospite', $customerName);
    echo $riga('Arrivo', $checkin);
    echo $riga('Partenza', $checkout);
    echo $riga('Notti', (string) $nights);
    echo $riga('Ospiti', (string) $guests);
    echo $riga('Totale', $total);

    if ($hasDeposit) {
        echo $riga('Caparra', $deposit);
        echo $riga('Saldo all\'arrivo', $balance);
    }

    echo $riga('Pagamento', $paymentMethod);
    echo $riga('Stato', $statusLabel);
    echo str_repeat('-', 40) . "\n\n";
}

if (($bonifico ?? false) && $bankIban !== '') {
    echo "COME EFFETTUARE IL BONIFICO\n";
    echo str_repeat('-', 40) . "\n";
    echo $riga('Intestatario', $bankHolder);
    echo $riga('Banca', $bankName);
    echo $riga('IBAN', $bankIban);
    echo $riga('BIC / SWIFT', $bankBic);
    echo $riga('Importo', $amountDue);
    echo $riga('Causale', $code);
    echo str_repeat('-', 40) . "\n";

    if ($payBy !== '') {
        echo "\nIl pagamento va effettuato entro il " . $payBy . ".\n"
            . "Oltre quel termine la prenotazione scade e le date tornano\n"
            . "disponibili per altri ospiti.\n";
    }

    if ($bankNotes !== '') {
        echo "\n" . trim($bankNotes) . "\n";
    }

    echo "\n";
}

if (($chiusuraTxt ?? '') !== '') {
    echo trim($chiusuraTxt) . "\n\n";
}

echo str_repeat('-', 40) . "\n";
echo $siteName;
echo $siteEmail !== '' ? "\n" . $siteEmail : '';
echo $sitePhone !== '' ? "\n" . $sitePhone : '';
echo "\n";
