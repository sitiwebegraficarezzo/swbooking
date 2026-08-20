<?php

/**
 * SW Booking - Client PayPal
 *
 * Parla con le API Orders v2 usando cURL. Nessuna libreria: l'SDK
 * ufficiale porta con se' decine di dipendenze per usare tre
 * chiamate HTTP, e questo programma non ha un gestore di pacchetti
 * (SPECIFICHE.md par. 1.1).
 *
 * Tre chiamate, in tutto:
 *
 *   token()    ottiene un token OAuth2 con le credenziali
 *   create()   apre un ordine dell'importo indicato
 *   capture()  incassa l'ordine che il cliente ha approvato
 *
 * ==============================================================
 * NON CONOSCE LE PRENOTAZIONI
 * ==============================================================
 *
 * Riceve importi e identificativi, restituisce le risposte di
 * PayPal. Quale sia l'importo giusto, se la prenotazione possa
 * essere pagata, cosa fare dopo l'incasso: sono domande di
 * PaymentService.
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\Log;
use SWB\Core\Setting;

defined('SWB') || exit;

final class PayPalClient
{
    private const HOST_SANDBOX = 'https://api-m.sandbox.paypal.com';
    private const HOST_LIVE = 'https://api-m.paypal.com';

    /** Oltre questo tempo la chiamata e' considerata fallita. */
    private const TIMEOUT = 20;

    /** Token in uso per questa richiesta. */
    private ?string $token = null;

    /**
     * Indica se il pagamento in linea e' utilizzabile.
     *
     * Attivo non basta: senza credenziali non si puo' aprire un
     * ordine, e mostrare il metodo al cliente lo porterebbe a una
     * pagina di errore.
     */
    public static function isUsable(): bool
    {
        return Setting::getBool('payment_paypal_enabled', false)
            && trim((string) Setting::get('paypal_client_id', '')) !== ''
            && trim((string) Setting::get('paypal_secret', '')) !== '';
    }

    /**
     * Modalita' in uso.
     */
    public static function mode(): string
    {
        return Setting::get('paypal_mode', 'sandbox') === 'live' ? 'live' : 'sandbox';
    }

    /**
     * Identificativo pubblico, per il codice del browser.
     *
     * E' l'unico dato delle credenziali che puo' uscire: il segreto
     * resta sul server.
     */
    public static function clientId(): string
    {
        return trim((string) Setting::get('paypal_client_id', ''));
    }

    /**
     * Apre un ordine.
     *
     * @param  float  $importo
     * @param  string $valuta    Codice ISO a tre lettere
     * @param  string $riferimento Codice della prenotazione
     * @param  string $descrizione
     * @return array<string, mixed>|null L'ordine, oppure null se fallisce
     */
    public function createOrder(
        float $importo,
        string $valuta,
        string $riferimento,
        string $descrizione
    ): ?array {
        $risposta = $this->chiama('POST', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $riferimento,
                'description'  => mb_substr($descrizione, 0, 127),
                'custom_id'    => $riferimento,
                'amount' => [
                    'currency_code' => strtoupper($valuta),
                    // Due decimali sempre, con il punto: PayPal
                    // rifiuta "90,00" e arrotonda male "90.5".
                    'value' => number_format($importo, 2, '.', ''),
                ],
            ]],
        ]);

        if ($risposta === null || !isset($risposta['id'])) {
            return null;
        }

        return $risposta;
    }

    /**
     * Legge un ordine senza modificarlo.
     *
     * Serve a verificare importo e valuta PRIMA di incassare: cosi'
     * un ordine creato altrove, o manomesso, non viene incassato.
     *
     * @return array<string, mixed>|null
     */
    public function getOrder(string $orderId): ?array
    {
        return $this->chiama('GET', '/v2/checkout/orders/' . rawurlencode($orderId));
    }

    /**
     * Incassa un ordine approvato dal cliente.
     *
     * @return array<string, mixed>|null
     */
    public function captureOrder(string $orderId): ?array
    {
        return $this->chiama('POST', '/v2/checkout/orders/' . rawurlencode($orderId) . '/capture', []);
    }

    // ==========================================================
    // TRASPORTO
    // ==========================================================

    /**
     * Token OAuth2.
     *
     * Vale alcune ore, ma non viene conservato fra una richiesta e
     * l'altra: una richiesta ne fa al massimo due chiamate, e
     * salvarlo introdurrebbe una scadenza da gestire in cambio di
     * nulla.
     */
    private function token(): ?string
    {
        if ($this->token !== null) {
            return $this->token;
        }

        $ch = curl_init($this->host() . '/v1/oauth2/token');

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => 'grant_type=client_credentials',
            CURLOPT_USERPWD        => self::clientId() . ':'
                . trim((string) Setting::get('paypal_secret', '')),
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);

        $corpo = curl_exec($ch);
        $stato = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errore = curl_error($ch);

        curl_close($ch);

        if ($corpo === false || $stato !== 200) {
            Log::error('paypal', 'Autenticazione non riuscita', [
                'stato'  => $stato,
                'errore' => $errore,
            ]);

            return null;
        }

        $dati = json_decode((string) $corpo, true);

        if (!is_array($dati) || !isset($dati['access_token'])) {
            Log::error('paypal', 'Risposta di autenticazione non leggibile');

            return null;
        }

        $this->token = (string) $dati['access_token'];

        return $this->token;
    }

    /**
     * Chiamata autenticata.
     *
     * @param  array<string, mixed>|null $corpo
     * @return array<string, mixed>|null
     */
    private function chiama(string $metodo, string $percorso, ?array $corpo = null): ?array
    {
        $token = $this->token();

        if ($token === null) {
            return null;
        }

        $ch = curl_init($this->host() . $percorso);

        $intestazioni = [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        $opzioni = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_HTTPHEADER     => $intestazioni,
        ];

        if ($corpo !== null) {
            $opzioni[CURLOPT_POSTFIELDS] = json_encode($corpo, JSON_UNESCAPED_SLASHES);
        }

        curl_setopt_array($ch, $opzioni);

        $risposta = curl_exec($ch);
        $stato = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errore = curl_error($ch);

        curl_close($ch);

        if ($risposta === false) {
            Log::error('paypal', 'Chiamata non riuscita', [
                'percorso' => $percorso,
                'errore'   => $errore,
            ]);

            return null;
        }

        $dati = json_decode((string) $risposta, true);

        if ($stato >= 400) {
            // Il corpo dell'errore puo' contenere l'indirizzo del
            // pagatore: si registra solo il nome del problema.
            Log::error('paypal', 'Risposta di errore', [
                'percorso' => $percorso,
                'stato'    => $stato,
                'nome'     => is_array($dati) ? ($dati['name'] ?? '') : '',
            ]);

            return null;
        }

        return is_array($dati) ? $dati : null;
    }

    private function host(): string
    {
        return self::mode() === 'live' ? self::HOST_LIVE : self::HOST_SANDBOX;
    }
}
