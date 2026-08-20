<?php

/**
 * SW Booking - Pagamenti
 *
 * AUTORITA' sulla domanda "questo pagamento e' valido?".
 *
 * ==============================================================
 * IL RITORNO DEL BROWSER NON E' UNA PROVA
 * ==============================================================
 *
 * Quando il cliente torna da PayPal, il suo browser dice soltanto
 * che e' passato di li'. Chiunque puo' costruire quella stessa
 * richiesta senza aver pagato nulla.
 *
 * L'unica prova e' la risposta di PayPal alla nostra chiamata, fatta
 * dal server: si incassa l'ordine e si legge cosa risponde. Se non
 * risponde COMPLETED, non si conferma niente.
 *
 * ==============================================================
 * L'IMPORTO NON ARRIVA MAI DAL BROWSER
 * ==============================================================
 *
 * Viene letto dalla prenotazione salvata e confrontato con quello
 * che PayPal dichiara per l'ordine. Se non coincidono - importo o
 * valuta - l'incasso NON viene nemmeno tentato: significa che
 * l'ordine e' stato creato altrove o manomesso.
 *
 * ==============================================================
 * PRIMA SI GUARDA, POI SI INCASSA
 * ==============================================================
 *
 *   1. l'ordine appartiene a questa prenotazione?
 *   2. getOrder(): cosa dice PayPal dell'ordine?
 *   3. e' APPROVED, cioe' il cliente ha confermato?
 *   4. importo e valuta corrispondono alla prenotazione?
 *   5. solo allora captureOrder()
 *   6. l'incasso e' COMPLETED per l'importo giusto?
 *   7. solo allora si conferma la prenotazione
 *
 * L'ordine dei passi non e' un dettaglio. Incassare e poi accorgersi
 * che l'importo era sbagliato lascerebbe un addebito da rimborsare a
 * mano, con il cliente che ha visto il pagamento riuscire e la
 * prenotazione non confermata. Verificando prima, quando qualcosa
 * non torna non e' stato mosso un centesimo.
 *
 * Il controllo si ripete dopo l'incasso, perche' cio' che conta e'
 * quanto e' stato davvero addebitato: se li' non coincide, il denaro
 * e' gia' partito e il caso richiede una persona.
 *
 * ==============================================================
 * UN PAGAMENTO SI ELABORA UNA VOLTA SOLA
 * ==============================================================
 *
 * Se la prenotazione ha gia' un identificativo di incasso, la
 * richiesta viene riconosciuta come ripetuta e restituisce l'esito
 * gia' raggiunto senza chiamare PayPal. Un doppio clic, un
 * aggiornamento della pagina o una richiesta rigiocata non
 * producono un secondo incasso.
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\Log;
use SWB\Models\Booking;

defined('SWB') || exit;

final class PaymentService
{
    private Booking $bookings;
    private PayPalClient $paypal;
    private BookingService $prenotazioni;

    public function __construct()
    {
        $this->bookings = new Booking();
        $this->paypal = new PayPalClient();
        $this->prenotazioni = new BookingService();
    }

    /**
     * Apre un ordine PayPal per una prenotazione.
     *
     * L'importo e' quello della prenotazione salvata: nessun valore
     * proveniente dalla richiesta entra nel calcolo.
     *
     * @return array{ok: bool, errors: array<int, string>, order_id?: string}
     */
    public function createOrder(string $code): array
    {
        if (!PayPalClient::isUsable()) {
            return $this->rifiuta('Il pagamento in linea non e\' disponibile.');
        }

        $prenotazione = $this->bookings->findByCode($code);

        if ($prenotazione === null) {
            return $this->rifiuta('Prenotazione non trovata.');
        }

        $problema = $this->pagabile($prenotazione);

        if ($problema !== null) {
            return $this->rifiuta($problema);
        }

        // Si versa la caparra quando e' prevista, il totale quando
        // non lo e': e' la stessa logica che il preventivo ha gia'
        // mostrato all'ospite.
        $importo = $this->importoDovuto($prenotazione);
        $valuta = (string) $prenotazione['currency'];

        $ordine = $this->paypal->createOrder(
            $importo,
            $valuta,
            (string) $prenotazione['code'],
            'Prenotazione ' . $prenotazione['code']
        );

        if ($ordine === null) {
            return $this->rifiuta(
                'Non e\' stato possibile avviare il pagamento. Riprova fra qualche istante.'
            );
        }

        // L'ordine viene legato alla prenotazione subito: se il
        // cliente abbandona, resta traccia del tentativo.
        $this->bookings->update((int) $prenotazione['id'], [
            'paypal_order_id' => (string) $ordine['id'],
        ]);

        return ['ok' => true, 'errors' => [], 'order_id' => (string) $ordine['id']];
    }

    /**
     * Incassa un ordine e conferma la prenotazione.
     *
     * @return array{ok: bool, errors: array<int, string>, code?: string, status?: string}
     */
    public function captureOrder(string $code, string $orderId): array
    {
        if (!PayPalClient::isUsable()) {
            return $this->rifiuta('Il pagamento in linea non e\' disponibile.');
        }

        $prenotazione = $this->bookings->findByCode($code);

        if ($prenotazione === null) {
            return $this->rifiuta('Prenotazione non trovata.');
        }

        $id = (int) $prenotazione['id'];

        // Gia' incassata: si risponde con l'esito raggiunto senza
        // chiamare PayPal una seconda volta.
        if (trim((string) ($prenotazione['paypal_capture_id'] ?? '')) !== '') {
            return [
                'ok'     => true,
                'errors' => [],
                'code'   => (string) $prenotazione['code'],
                'status' => (string) $prenotazione['status'],
            ];
        }

        // L'ordine deve essere quello che abbiamo aperto noi per
        // questa prenotazione: un identificativo altrui, anche se
        // valido su PayPal, non conferma nulla qui.
        $atteso = trim((string) ($prenotazione['paypal_order_id'] ?? ''));

        if ($atteso === '' || !hash_equals($atteso, $orderId)) {
            Log::warning('paypal', 'Ordine non corrispondente alla prenotazione', [
                'ref_id' => $id,
            ]);

            return $this->rifiuta('Il pagamento non corrisponde a questa prenotazione.');
        }

        $problema = $this->pagabile($prenotazione);

        if ($problema !== null) {
            return $this->rifiuta($problema);
        }

        $dovuto = $this->importoDovuto($prenotazione);
        $valuta = strtoupper((string) $prenotazione['currency']);

        // ==========================================================
        // PRIMA SI GUARDA, POI SI INCASSA
        // ==========================================================
        //
        // L'ordine viene letto e verificato PRIMA della cattura. Se
        // l'importo non corrisponde, il denaro non viene mosso
        // affatto: incassare e poi accorgersene lascerebbe un
        // addebito da rimborsare a mano, con il cliente che ha visto
        // il pagamento riuscire e la prenotazione non confermata.

        $ordine = $this->paypal->getOrder($orderId);

        if ($ordine === null) {
            Log::warning('paypal', 'Ordine non leggibile', ['ref_id' => $id]);

            return $this->rifiuta(
                'Non e\' stato possibile verificare il pagamento. La prenotazione resta in attesa.'
            );
        }

        // Solo un ordine approvato dal cliente puo' essere incassato.
        // CREATED significa che non ha ancora confermato; COMPLETED
        // che l'incasso e' gia' avvenuto - caso che la guardia sul
        // capture_id ha gia' intercettato, ma che qui si riconosce
        // comunque invece di chiamare PayPal a vuoto.
        $statoOrdine = (string) ($ordine['status'] ?? '');

        if ($statoOrdine === 'COMPLETED') {
            Log::warning('paypal', 'Ordine gia\' incassato su PayPal', ['ref_id' => $id]);

            return $this->rifiuta(
                'Questo pagamento risulta gia\' elaborato. Contattaci se la prenotazione '
                . 'non risulta confermata.'
            );
        }

        if ($statoOrdine !== 'APPROVED') {
            Log::warning('paypal', 'Ordine non approvato', [
                'ref_id' => $id,
                'stato'  => $statoOrdine,
            ]);

            return $this->rifiuta(
                'Il pagamento non risulta approvato. La prenotazione resta in attesa.'
            );
        }

        $atteso = $this->importoOrdine($ordine);

        if ($atteso === null) {
            Log::error('paypal', 'Importo dell\'ordine non leggibile', ['ref_id' => $id]);

            return $this->rifiuta('Il pagamento non e\' stato riconosciuto. Contattaci.');
        }

        // Il confronto che rende inutile manomettere il browser, ed
        // e' fatto mentre si puo' ancora rinunciare.
        if (
            strtoupper($atteso['currency']) !== $valuta
            || abs($atteso['amount'] - $dovuto) > 0.009
        ) {
            $this->bookings->update($id, ['payment_status' => 'failed']);

            Log::error('paypal', 'Ordine di importo diverso da quello dovuto: incasso annullato', [
                'ref_id'          => $id,
                'dovuto'          => $dovuto,
                'ordine'          => $atteso['amount'],
                'valuta_attesa'   => $valuta,
                'valuta_ordine'   => $atteso['currency'],
            ]);

            return $this->rifiuta(
                'L\'importo del pagamento non corrisponde a quello della prenotazione. '
                . 'Non e\' stato addebitato nulla. Contattaci.'
            );
        }

        // ==========================================================
        // DA QUI SI INCASSA
        // ==========================================================

        $esito = $this->paypal->captureOrder($orderId);

        if ($esito === null || ($esito['status'] ?? '') !== 'COMPLETED') {
            $this->bookings->update($id, ['payment_status' => 'failed']);

            Log::warning('paypal', 'Incasso non completato', [
                'ref_id' => $id,
                'stato'  => is_array($esito) ? ($esito['status'] ?? '?') : 'nessuna risposta',
            ]);

            return $this->rifiuta(
                'Il pagamento non e\' andato a buon fine. La prenotazione resta in attesa.'
            );
        }

        $incasso = $this->estraiIncasso($esito);

        if ($incasso === null) {
            Log::error('paypal', 'Risposta di incasso non leggibile', ['ref_id' => $id]);

            return $this->rifiuta('Il pagamento non e\' stato riconosciuto. Contattaci.');
        }

        // Ricontrollo dopo l'incasso: l'ordine era corretto un
        // istante fa, ma cio' che conta e' quanto e' stato davvero
        // addebitato. Se qui non coincide, il denaro e' gia' stato
        // mosso e serve una persona.
        if (
            strtoupper($incasso['currency']) !== $valuta
            || abs($incasso['amount'] - $dovuto) > 0.009
        ) {
            $this->bookings->update($id, [
                'payment_status'    => 'failed',
                'paypal_capture_id' => $incasso['id'],
            ]);

            Log::error('paypal', 'Importo incassato diverso da quello verificato', [
                'ref_id'   => $id,
                'dovuto'   => $dovuto,
                'ricevuto' => $incasso['amount'],
                'incasso'  => $incasso['id'],
            ]);

            return $this->rifiuta(
                'L\'importo pagato non corrisponde a quello della prenotazione. Contattaci.'
            );
        }

        // Da qui il pagamento e' provato. La conferma passa da
        // BookingService, che possiede le regole su quali
        // prenotazioni possano essere confermate: scadute e annullate
        // vengono rifiutate anche adesso.
        $stato = $dovuto < (float) $prenotazione['total'] ? 'deposit_paid' : 'paid';

        $conferma = $this->prenotazioni->confirmPayment($id, $stato);

        if (!$conferma['ok']) {
            // Incassato ma non confermabile: e' un caso che richiede
            // una persona, e va registrato come errore perche' del
            // denaro e' stato ricevuto.
            Log::error('paypal', 'Pagamento incassato su prenotazione non confermabile', [
                'ref_id'  => $id,
                'incasso' => $incasso['id'],
                'motivo'  => $conferma['errors'][0] ?? '',
            ]);

            $this->bookings->update($id, [
                'paypal_capture_id' => $incasso['id'],
                'paid_at'           => date('Y-m-d H:i:s'),
            ]);

            return $this->rifiuta(
                'Il pagamento e\' stato ricevuto ma la prenotazione non e\' piu\' confermabile. '
                . 'Ti contatteremo al piu\' presto.'
            );
        }

        $this->bookings->update($id, [
            'paypal_capture_id' => $incasso['id'],
            'paid_at'           => date('Y-m-d H:i:s'),
        ]);

        Log::info('paypal', 'Pagamento completato', [
            'ref_id'  => $id,
            'importo' => $incasso['amount'],
        ]);

        return [
            'ok'     => true,
            'errors' => [],
            'code'   => (string) $prenotazione['code'],
            'status' => 'confirmed',
        ];
    }

    // ==========================================================
    // REGOLE
    // ==========================================================

    /**
     * Motivo per cui la prenotazione non e' pagabile, o null.
     *
     * @param array<string, mixed> $prenotazione
     */
    private function pagabile(array $prenotazione): ?string
    {
        $stato = (string) $prenotazione['status'];

        if ($stato === 'confirmed') {
            return 'Questa prenotazione e\' gia\' confermata.';
        }

        if ($stato === 'expired') {
            return 'Questa prenotazione e\' scaduta: le sue date sono tornate disponibili.';
        }

        if ($stato === 'cancelled') {
            return 'Questa prenotazione e\' stata annullata.';
        }

        // Scaduta di fatto ma non ancora marcata: il termine e' la
        // verita', lo stato registrato puo' essere in ritardo.
        $termine = (string) ($prenotazione['expires_at'] ?? '');

        if ($termine !== '' && $termine < date('Y-m-d H:i:s')) {
            return 'Il tempo per completare il pagamento e\' scaduto.';
        }

        return null;
    }

    /**
     * Quanto va versato adesso.
     *
     * La caparra quando e' prevista, il totale quando non lo e'. Il
     * saldo non passa da qui.
     *
     * @param array<string, mixed> $prenotazione
     */
    private function importoDovuto(array $prenotazione): float
    {
        $caparra = round((float) $prenotazione['deposit_amount'], 2);

        return $caparra > 0 ? $caparra : round((float) $prenotazione['total'], 2);
    }

    /**
     * Importo e valuta dichiarati da un ordine non ancora incassato.
     *
     * Si legge dall'unita' d'acquisto, che e' cio' che il cliente ha
     * approvato: e' il valore che verrebbe addebitato chiamando la
     * cattura.
     *
     * @param  array<string, mixed> $ordine
     * @return array{amount: float, currency: string}|null
     */
    private function importoOrdine(array $ordine): ?array
    {
        $unita = $ordine['purchase_units'][0]['amount'] ?? null;

        if (!is_array($unita) || !isset($unita['value'], $unita['currency_code'])) {
            return null;
        }

        return [
            'amount'   => (float) $unita['value'],
            'currency' => (string) $unita['currency_code'],
        ];
    }

    /**
     * Identificativo e importo dell'incasso.
     *
     * @param  array<string, mixed> $esito
     * @return array{id: string, amount: float, currency: string}|null
     */
    private function estraiIncasso(array $esito): ?array
    {
        $cattura = $esito['purchase_units'][0]['payments']['captures'][0] ?? null;

        if (!is_array($cattura) || !isset($cattura['id'], $cattura['amount'])) {
            return null;
        }

        // Un incasso che PayPal non dichiara completato non e' denaro
        // ricevuto: puo' essere in attesa di revisione.
        if (($cattura['status'] ?? '') !== 'COMPLETED') {
            return null;
        }

        return [
            'id'       => (string) $cattura['id'],
            'amount'   => (float) ($cattura['amount']['value'] ?? 0),
            'currency' => (string) ($cattura['amount']['currency_code'] ?? ''),
        ];
    }

    /**
     * @return array{ok: bool, errors: array<int, string>}
     */
    private function rifiuta(string $messaggio): array
    {
        return ['ok' => false, 'errors' => [$messaggio]];
    }
}
