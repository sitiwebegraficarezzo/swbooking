<?php

/**
 * SW Booking - Endpoint pubblici
 *
 * Due sole azioni: calendar e quote. Non serve un'API completa -
 * non esistono client esterni, non c'e' app mobile, non e' previsto
 * un channel manager (API.md).
 *
 * ==============================================================
 * NON ESTENDE Controller
 * ==============================================================
 *
 * Controller compone un contesto per pagine HTML e i suoi metodi di
 * risposta rendono template. Qui ogni uscita e' JSON.
 *
 * ==============================================================
 * COMPONE LE DUE AUTORITA', NON LE SOSTITUISCE
 * ==============================================================
 *
 * quote() interroga prima AvailabilityService e poi PricingService.
 * Le due restano indipendenti - il prezzo non conosce la
 * disponibilita' e viceversa - ed e' il controller ad accostarle,
 * che e' il suo mestiere (SPECIFICHE.md par. 1.15).
 *
 * ==============================================================
 * NESSUN DATO PERSONALE NELLE RISPOSTE
 * ==============================================================
 *
 * Il calendario dice se una data e' occupata, mai da chi. Un
 * endpoint pubblico che rivelasse nomi o recapiti sarebbe una
 * fuga di dati raggiungibile con un browser.
 *
 * @package SWB\Controllers\Api
 */

declare(strict_types=1);

namespace SWB\Controllers\Api;

use SWB\Core\H;
use SWB\Core\Log;
use SWB\Core\Http;
use SWB\Core\Validator;
use SWB\Core\Setting;
use SWB\Models\Apartment;
use SWB\Services\AvailabilityService;
use SWB\Services\BookingService;
use SWB\Services\PaymentService;
use SWB\Services\PayPalClient;
use SWB\Services\CalendarBuilder;
use SWB\Services\PricingService;

defined('SWB') || exit;

final class ApiController
{
    /**
     * Ampiezza massima di una richiesta di calendario.
     *
     * Dodici mesi coprono qualunque uso reale. Senza un tetto, una
     * richiesta su dieci anni costringerebbe il server a comporre
     * migliaia di notti per un client che ne mostra trenta.
     */
    private const MAX_DAYS = 400;

    /**
     * Stato e prezzi di un periodo.
     *
     * GET api.php?action=calendar&apartment=1&from=...&to=...
     */
    public function calendar(): void
    {
        $apartment = $this->requireApartment();

        $from = Http::str('from', H::today());
        $to = Http::str('to', '');

        if (!H::validDate($from)) {
            Http::fail('Le date richieste non sono valide.', 'bad_range');
        }

        if ($to === '' || !H::validDate($to)) {
            $to = H::addDays($from, 62);
        }

        if ($to <= $from) {
            Http::fail('Le date richieste non sono valide.', 'bad_range');
        }

        if (count(H::range($from, $to)) > self::MAX_DAYS) {
            Http::fail('Il periodo richiesto e\' troppo ampio.', 'range_too_wide');
        }

        Http::ok([
            'apartment' => (int) $apartment['id'],
            'currency'  => (string) Setting::get('currency_symbol', '€'),
            'days'      => (new CalendarBuilder())->build((int) $apartment['id'], $from, $to),
        ]);
    }

    /**
     * Preventivo di un soggiorno.
     *
     * GET api.php?action=quote&apartment=1&checkin=...&checkout=...&guests=2
     *
     * Un soggiorno non accettabile non e' un errore di sistema: la
     * risposta resta ok=true con valid=false, perche' il client deve
     * mostrare il motivo, non un guasto.
     */
    public function quote(): void
    {
        $apartment = $this->requireApartment();

        $checkin = Http::str('checkin');
        $checkout = Http::str('checkout');
        $guests = Http::int('guests', 1);

        if (!H::validDate($checkin) || !H::validDate($checkout)) {
            Http::fail('Le date selezionate non sono valide.', 'bad_dates');
        }

        $id = (int) $apartment['id'];

        // La disponibilita' si verifica per prima: se le date sono
        // occupate non serve calcolare un preventivo che nessuno
        // potra' usare. Le due autorita' restano separate.
        if (!(new AvailabilityService())->isRangeAvailable($id, $checkin, $checkout)) {
            Http::ok([
                'valid'  => false,
                'errors' => ['Le date selezionate non sono piu\' disponibili.'],
            ]);
        }

        Http::ok((new PricingService())->quote($id, $checkin, $checkout, $guests));
    }

    /**
     * Crea una prenotazione in attesa.
     *
     * POST api.php?action=book
     *
     * Dal browser arrivano solo le scelte dell'ospite: date, numero
     * di persone, recapiti, metodo di pagamento. Prezzi e totali NON
     * sono parametri - vengono ricalcolati dal servizio - e un
     * importo inviato qui verrebbe semplicemente ignorato.
     */
    public function book(): void
    {
        if (!Http::isPost()) {
            Http::fail('Metodo non consentito.', 'method_not_allowed', 405);
        }

        $apartment = $this->requireApartment();

        $campi = [
            'first_name' => trim(Http::str('first_name')),
            'last_name'  => trim(Http::str('last_name')),
            'email'      => trim(Http::str('email')),
            'phone'      => trim(Http::str('phone')),
            'notes'      => trim(Http::str('notes')),
            'guests'     => Http::int('guests', 1),
            'checkin'    => Http::str('checkin'),
            'checkout'   => Http::str('checkout'),
        ];

        $v = Validator::make($campi, [
            'first_name' => 'Il nome',
            'last_name'  => 'Il cognome',
            'email'      => 'L\'indirizzo di posta',
            'phone'      => 'Il telefono',
            'guests'     => 'Il numero di ospiti',
            'checkin'    => 'La data di arrivo',
            'checkout'   => 'La data di partenza',
        ])
            ->required('first_name')->minLen('first_name', 2)->maxLen('first_name', 60)
            ->required('last_name')->minLen('last_name', 2)->maxLen('last_name', 60)
            ->required('email')->email('email')->maxLen('email', 180)
            ->required('phone')->minLen('phone', 6)->maxLen('phone', 40)
            ->required('checkin')->date('checkin')
            ->required('checkout')->date('checkout')
            ->maxLen('notes', 2000)
            ->intBetween('guests', 1, (int) $apartment['max_guests']);

        if ($v->fails()) {
            Http::ok(['valid' => false, 'errors' => array_values($v->errors())]);
        }

        // Trappola antirobot: un campo che nessuna persona vede e che
        // quindi nessuna persona compila. Chi lo riempie riceve una
        // risposta apparentemente riuscita, cosi' non capisce di
        // essere stato riconosciuto e non prova un'altra strada.
        if (Http::str('website') !== '') {
            Log::warning('booking', 'Invio bloccato dalla trappola antirobot', [
                'apartment' => (int) $apartment['id'],
            ]);

            Http::ok(['valid' => true, 'code' => 'SWB-000000', 'message' => 'Richiesta registrata.']);
        }

        $esito = (new BookingService())->create([
            'apartment_id'   => (int) $apartment['id'],
            'checkin'        => $campi['checkin'],
            'checkout'       => $campi['checkout'],
            'guests'         => $campi['guests'],
            'first_name'     => $campi['first_name'],
            'last_name'      => $campi['last_name'],
            'email'          => $campi['email'],
            'phone'          => $campi['phone'],
            'notes'          => $campi['notes'],
            'payment_method' => Http::str('payment_method'),
            'ip_address'     => Http::ip(),
        ]);

        if (!$esito['ok']) {
            Http::ok(['valid' => false, 'errors' => $esito['errors']]);
        }

        $prenotazione = $esito['booking'];

        // La risposta contiene solo cio' che serve a mostrare la
        // conferma: nessun dato di altri ospiti, nessun dettaglio
        // interno.
        // Con PayPal il percorso non finisce qui: il browser deve
        // aprire il pagamento, e senza il codice non saprebbe per
        // quale prenotazione.
        $pagaOra = (string) ($prenotazione['payment_method'] ?? '') === 'paypal'
            && PayPalClient::isUsable();

        Http::ok([
            'valid'    => true,
            'pay_now'  => $pagaOra,
            'code'     => (string) $prenotazione['code'],
            'checkin'  => (string) $prenotazione['checkin'],
            'checkout' => (string) $prenotazione['checkout'],
            'nights'   => (int) $prenotazione['nights'],
            'total'    => (float) $prenotazione['total'],
            'deposit'  => (float) $prenotazione['deposit_amount'],
            'currency' => (string) Setting::get('currency_symbol', '€'),
            'message'  => 'Richiesta registrata. Ti contatteremo al piu\' presto per la conferma.',
        ]);
    }

    /**
     * Apre un ordine PayPal.
     *
     * POST api.php?action=paypal.create
     *
     * L'importo NON e' un parametro: viene letto dalla prenotazione
     * salvata. Inviarlo non avrebbe effetto.
     */
    public function paypalCreate(): void
    {
        if (!Http::isPost()) {
            Http::fail('Metodo non consentito.', 'method_not_allowed', 405);
        }

        $esito = (new PaymentService())->createOrder(trim(Http::str('code')));

        if (!$esito['ok']) {
            Http::ok(['valid' => false, 'errors' => $esito['errors']]);
        }

        Http::ok(['valid' => true, 'order_id' => $esito['order_id']]);
    }

    /**
     * Incassa un ordine approvato e conferma la prenotazione.
     *
     * POST api.php?action=paypal.capture
     *
     * Il ritorno del browser non e' una prova di pagamento: qui si
     * chiama PayPal dal server e si conferma solo se risponde che
     * l'incasso e' completato, per l'importo e la valuta giusti.
     */
    public function paypalCapture(): void
    {
        if (!Http::isPost()) {
            Http::fail('Metodo non consentito.', 'method_not_allowed', 405);
        }

        $esito = (new PaymentService())->captureOrder(
            trim(Http::str('code')),
            trim(Http::str('order_id'))
        );

        if (!$esito['ok']) {
            Http::ok(['valid' => false, 'errors' => $esito['errors']]);
        }

        Http::ok([
            'valid'   => true,
            'code'    => $esito['code'],
            'status'  => $esito['status'],
            'message' => 'Pagamento ricevuto: la prenotazione e\' confermata.',
        ]);
    }

    /**
     * Appartamento richiesto, o risposta di errore.
     *
     * Un'unita' inesistente e una disattivata ricevono lo stesso
     * messaggio: distinguerle direbbe a chi prova identificativi a
     * caso quali esistono.
     *
     * @return array<string, mixed>
     */
    private function requireApartment(): array
    {
        $id = Http::int('apartment', 0);

        if ($id < 1) {
            Http::fail('Appartamento non indicato.', 'missing_apartment');
        }

        $apartment = (new Apartment())->find($id);

        if ($apartment === null || (int) $apartment['is_active'] !== 1) {
            Http::fail('Appartamento non disponibile.', 'unknown_apartment', 404);
        }

        return $apartment;
    }
}
