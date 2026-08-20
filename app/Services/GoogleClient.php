<?php

/**
 * SW Booking - Client Google
 *
 * Autenticazione con account di servizio e chiamate alla Calendar
 * API v3, usando openssl e cURL. Nessuna libreria: quella ufficiale
 * di Google porta con se' l'intero ecosistema per firmare un token e
 * fare una POST, e questo programma non ha un gestore di pacchetti
 * (SPECIFICHE.md par. 1.1).
 *
 * ==============================================================
 * PERCHE' UN ACCOUNT DI SERVIZIO
 * ==============================================================
 *
 * L'alternativa e' OAuth con il consenso del proprietario, che pero'
 * richiede un giro di autorizzazione nel browser e un token di
 * aggiornamento da conservare e rinnovare. Un account di servizio
 * agisce da solo: si condivide il calendario con il suo indirizzo
 * e da quel momento funziona, senza scadenze da gestire.
 *
 * Il file JSON delle credenziali contiene una chiave privata, ed e'
 * conservato cifrato (chiave gcal_service_account fra le
 * ENCRYPTED_KEYS di Setting).
 *
 * ==============================================================
 * NON CONOSCE LE PRENOTAZIONI
 * ==============================================================
 *
 * Riceve un calendario e un evento gia' composto. Cosa scriverci,
 * quando, e cosa fare se fallisce sono domande di
 * GoogleCalendarService.
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\Log;
use SWB\Core\Setting;

defined('SWB') || exit;

final class GoogleClient
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const API = 'https://www.googleapis.com/calendar/v3';

    /** Permesso richiesto: scrivere sugli eventi dei calendari. */
    private const SCOPE = 'https://www.googleapis.com/auth/calendar.events';

    private const TIMEOUT = 20;

    /** Token valido per questa richiesta. */
    private ?string $token = null;

    /** Ultimo errore leggibile da una persona. */
    private string $errore = '';

    /**
     * Indica se la sincronizzazione e' utilizzabile.
     *
     * Attiva e con credenziali. Il calendario NON entra qui: e' di
     * ogni appartamento, e un'unita' senza identificativo non deve
     * spegnere la sincronizzazione anche per le altre.
     */
    public static function isUsable(): bool
    {
        return Setting::getBool('gcal_enabled', false)
            && trim((string) Setting::get('gcal_service_account', '')) !== '';
    }

    /**
     * Messaggio dell'ultimo errore.
     */
    public function lastError(): string
    {
        return $this->errore;
    }

    /**
     * Crea un evento.
     *
     * @param  array<string, mixed> $evento
     * @return string|null Identificativo dell'evento, o null
     */
    public function createEvent(string $calendarId, array $evento): ?string
    {
        $risposta = $this->chiama(
            'POST',
            '/calendars/' . rawurlencode($calendarId) . '/events',
            $evento
        );

        if ($risposta === null || !isset($risposta['id'])) {
            return null;
        }

        return (string) $risposta['id'];
    }

    /**
     * Elimina un evento.
     *
     * ==============================================================
     * UN EVENTO GIA' SPARITO E' UN SUCCESSO
     * ==============================================================
     *
     * Google risponde 404 se l'evento non esiste e 410 se e' gia'
     * stato eliminato. In entrambi i casi il risultato voluto - che
     * quell'evento non sia piu' nel calendario - e' gia' raggiunto.
     *
     * Trattarli come errori costringerebbe l'amministratore a
     * riprovare all'infinito una cancellazione gia' avvenuta, magari
     * fatta a mano dal telefono.
     */
    public function deleteEvent(string $calendarId, string $eventId): bool
    {
        $stato = $this->chiamaStato(
            'DELETE',
            '/calendars/' . rawurlencode($calendarId) . '/events/' . rawurlencode($eventId)
        );

        if ($stato === null) {
            return false;
        }

        if (in_array($stato, [200, 204, 404, 410], true)) {
            return true;
        }

        $this->errore = $this->messaggioUtile($stato, '');

        return false;
    }

    /**
     * Verifica che il calendario sia raggiungibile e scrivibile.
     *
     * Usata dal pannello per il pulsante di prova: dice subito se la
     * configurazione funziona, invece di scoprirlo alla prima
     * prenotazione confermata.
     */
    public function checkCalendar(string $calendarId): bool
    {
        return $this->chiama('GET', '/calendars/' . rawurlencode($calendarId)) !== null;
    }

    // ==========================================================
    // AUTENTICAZIONE
    // ==========================================================

    /**
     * Token di accesso, ottenuto firmando un JWT.
     *
     * Il giro e' quello previsto per gli account di servizio: si
     * costruisce un'asserzione firmata con la chiave privata e la si
     * scambia con un token. Vale un'ora, ma non viene conservato: una
     * richiesta ne fa al massimo due chiamate.
     */
    private function token(): ?string
    {
        if ($this->token !== null) {
            return $this->token;
        }

        $credenziali = $this->credentials();

        if ($credenziali === null) {
            return null;
        }

        $jwt = $this->buildJwt($credenziali);

        if ($jwt === null) {
            return null;
        }

        $ch = curl_init(self::TOKEN_URL);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]),
        ]);

        $corpo = curl_exec($ch);
        $stato = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        if ($corpo === false || $stato !== 200) {
            $this->errore = 'Autenticazione con Google non riuscita.';

            Log::error('gcal', 'Autenticazione non riuscita', ['stato' => $stato]);

            return null;
        }

        $dati = json_decode((string) $corpo, true);

        if (!is_array($dati) || !isset($dati['access_token'])) {
            $this->errore = 'Risposta di autenticazione non leggibile.';

            return null;
        }

        $this->token = (string) $dati['access_token'];

        return $this->token;
    }

    /**
     * Credenziali dell'account di servizio.
     *
     * @return array{client_email: string, private_key: string}|null
     */
    private function credentials(): ?array
    {
        $json = trim((string) Setting::get('gcal_service_account', ''));

        if ($json === '') {
            $this->errore = 'Credenziali Google non configurate.';

            return null;
        }

        $dati = json_decode($json, true);

        if (!is_array($dati) || !isset($dati['client_email'], $dati['private_key'])) {
            $this->errore = 'Il file delle credenziali non e\' valido: '
                . 'deve contenere client_email e private_key.';

            return null;
        }

        return [
            'client_email' => (string) $dati['client_email'],
            'private_key'  => (string) $dati['private_key'],
        ];
    }

    /**
     * Asserzione firmata.
     *
     * @param array{client_email: string, private_key: string} $credenziali
     */
    private function buildJwt(array $credenziali): ?string
    {
        $adesso = time();

        $intestazione = ['alg' => 'RS256', 'typ' => 'JWT'];

        $corpo = [
            'iss'   => $credenziali['client_email'],
            'scope' => self::SCOPE,
            'aud'   => self::TOKEN_URL,
            'iat'   => $adesso,
            // Un'ora e' il massimo accettato da Google.
            'exp'   => $adesso + 3600,
        ];

        $daFirmare = $this->base64url(json_encode($intestazione, JSON_UNESCAPED_SLASHES))
            . '.' . $this->base64url(json_encode($corpo, JSON_UNESCAPED_SLASHES));

        $chiave = openssl_pkey_get_private($credenziali['private_key']);

        if ($chiave === false) {
            $this->errore = 'La chiave privata delle credenziali non e\' leggibile.';

            Log::error('gcal', 'Chiave privata non leggibile');

            return null;
        }

        $firma = '';

        if (!openssl_sign($daFirmare, $firma, $chiave, OPENSSL_ALGO_SHA256)) {
            $this->errore = 'Firma delle credenziali non riuscita.';

            return null;
        }

        return $daFirmare . '.' . $this->base64url($firma);
    }

    /**
     * Base64 nella variante per indirizzi web, senza riempimento.
     */
    private function base64url(string $dati): string
    {
        return rtrim(strtr(base64_encode($dati), '+/', '-_'), '=');
    }

    // ==========================================================
    // TRASPORTO
    // ==========================================================

    /**
     * Chiamata autenticata all'API.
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

        $ch = curl_init(self::API . $percorso);

        $opzioni = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ],
        ];

        if ($corpo !== null) {
            $opzioni[CURLOPT_POSTFIELDS] = json_encode(
                $corpo,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        }

        curl_setopt_array($ch, $opzioni);

        $risposta = curl_exec($ch);
        $stato = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erroreRete = curl_error($ch);

        curl_close($ch);

        if ($risposta === false) {
            $this->errore = 'Google non raggiungibile.';

            Log::error('gcal', 'Chiamata non riuscita', [
                'percorso' => $percorso,
                'errore'   => $erroreRete,
            ]);

            return null;
        }

        $dati = json_decode((string) $risposta, true);

        if ($stato >= 400) {
            $messaggio = is_array($dati) ? ($dati['error']['message'] ?? '') : '';

            $this->errore = $this->messaggioUtile($stato, (string) $messaggio);

            Log::error('gcal', 'Risposta di errore', [
                'percorso' => $percorso,
                'stato'    => $stato,
                'messaggio' => $messaggio,
            ]);

            return null;
        }

        return is_array($dati) ? $dati : null;
    }

    /**
     * Chiamata che interessa per il codice di stato, non per il corpo.
     *
     * DELETE risponde con un corpo vuoto: chiama() lo leggerebbe come
     * risposta non valida e restituirebbe null anche quando
     * l'operazione e' riuscita.
     *
     * @return int|null Codice HTTP, o null se Google non e' stato raggiunto
     */
    private function chiamaStato(string $metodo, string $percorso): ?int
    {
        $token = $this->token();

        if ($token === null) {
            return null;
        }

        $ch = curl_init(self::API . $percorso);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
        ]);

        $risposta = curl_exec($ch);
        $stato = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erroreRete = curl_error($ch);

        curl_close($ch);

        if ($risposta === false) {
            $this->errore = 'Google non raggiungibile.';

            Log::error('gcal', 'Chiamata non riuscita', [
                'percorso' => $percorso,
                'errore'   => $erroreRete,
            ]);

            return null;
        }

        return $stato;
    }

    /**
     * Traduce l'errore in qualcosa su cui si possa agire.
     *
     * "403 Forbidden" non dice a nessuno cosa fare; "condividi il
     * calendario con l'account di servizio" si'.
     */
    private function messaggioUtile(int $stato, string $originale): string
    {
        return match ($stato) {
            401 => 'Credenziali Google rifiutate: verifica il file dell\'account di servizio.',
            403 => 'Accesso negato al calendario: condividilo con l\'indirizzo '
                . 'dell\'account di servizio, con permesso di modifica.',
            404 => 'Risorsa non trovata: verifica l\'identificativo del calendario.',
            410 => 'La risorsa e\' gia\' stata eliminata.',
            default => 'Google ha risposto con un errore'
                . ($originale !== '' ? ': ' . mb_substr($originale, 0, 120) : '.'),
        };
    }
}
