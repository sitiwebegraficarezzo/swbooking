<?php

/**
 * SW Booking - La richiesta in corso
 *
 * Media fra il protocollo HTTP e l'applicazione: legge l'ingresso in
 * forma tipizzata e scrive l'uscita.
 *
 * Riguarda la SINGOLA richiesta. Cio' che persiste fra una richiesta
 * e l'altra - sessione, messaggi temporanei, token CSRF - appartiene
 * a Session.
 *
 * REGOLA: nessun controller tocca mai $_GET, $_POST, $_FILES o
 * $_SERVER. Tutto passa da qui.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

defined('SWB') || exit;

final class Http
{
    // ==========================================================
    // LETTURA DELL'INGRESSO
    // ==========================================================

    /**
     * Legge un parametro come stringa ripulita.
     *
     * Gli spazi ai lati vengono rimossi e i byte non validi in UTF-8
     * scartati: una stringa malformata manderebbe in errore
     * json_encode molto piu' avanti, dove la causa non si trova piu'.
     */
    public static function str(string $key, string $default = ''): string
    {
        $valore = self::raw($key);

        if (!is_string($valore)) {
            return $default;
        }

        $valore = trim($valore);

        if (!mb_check_encoding($valore, 'UTF-8')) {
            $valore = (string) mb_convert_encoding($valore, 'UTF-8', 'UTF-8');
        }

        return $valore === '' ? $default : $valore;
    }

    /**
     * Legge un parametro come numero intero.
     */
    public static function int(string $key, int $default = 0): int
    {
        $valore = self::raw($key);

        return is_numeric($valore) ? (int) $valore : $default;
    }

    /**
     * Legge un parametro come numero decimale.
     *
     * Accetta anche la virgola come separatore: un utente italiano
     * scrive "120,50" e non deve vedersi rifiutare il valore.
     */
    public static function float(string $key, float $default = 0.0): float
    {
        $valore = self::raw($key);

        if (!is_string($valore) && !is_numeric($valore)) {
            return $default;
        }

        $valore = str_replace(',', '.', (string) $valore);

        return is_numeric($valore) ? (float) $valore : $default;
    }

    /**
     * Legge un parametro come valore logico.
     *
     * Una casella di spunta non selezionata non viene inviata dal
     * browser: l'assenza vale falso.
     */
    public static function bool(string $key): bool
    {
        $valore = self::raw($key);

        if ($valore === null) {
            return false;
        }

        return in_array((string) $valore, ['1', 'on', 'true', 'yes'], true);
    }

    /**
     * Legge un elenco di valori, scartando quelli non scalari.
     *
     * Serve alle selezioni multiple, come la duplicazione di un
     * periodo tariffario su piu' appartamenti.
     *
     * @return array<int, string>
     */
    public static function arr(string $key): array
    {
        $valore = self::raw($key);

        if (!is_array($valore)) {
            return [];
        }

        $pulito = [];

        foreach ($valore as $elemento) {
            if (is_scalar($elemento)) {
                $pulito[] = trim((string) $elemento);
            }
        }

        return $pulito;
    }

    /**
     * Restituisce un file caricato, oppure null.
     *
     * Null anche quando il campo esiste ma il caricamento e' fallito:
     * un file troncato o rifiutato dal server non e' un file.
     *
     * @return array{name: string, type: string, tmp_name: string, error: int, size: int}|null
     */
    public static function file(string $key): ?array
    {
        if (!isset($_FILES[$key]) || !is_array($_FILES[$key])) {
            return null;
        }

        $file = $_FILES[$key];

        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            return null;
        }

        if (!isset($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
            return null;
        }

        return [
            'name'     => basename((string) ($file['name'] ?? '')),
            'type'     => (string) ($file['type'] ?? ''),
            'tmp_name' => (string) $file['tmp_name'],
            'error'    => (int) $file['error'],
            'size'     => (int) ($file['size'] ?? 0),
        ];
    }

    /**
     * Indica se la richiesta e' di scrittura.
     */
    public static function isPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    /**
     * Indirizzo di chi ha inviato la richiesta.
     *
     * Gli header inoltrati NON vengono considerati: sono falsificabili
     * da chiunque, e un blocco per tentativi ripetuti basato su un
     * valore falsificabile non protegge nulla. Dietro a un proxy o a
     * Cloudflare l'indirizzo reale va ricavato con una configurazione
     * dedicata, non fidandosi ciecamente di un'intestazione.
     */
    public static function ip(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        return filter_var($ip, FILTER_VALIDATE_IP) === false ? '0.0.0.0' : $ip;
    }

    /**
     * Valore grezzo dalla richiesta: prima POST, poi GET.
     */
    private static function raw(string $key): mixed
    {
        return $_POST[$key] ?? $_GET[$key] ?? null;
    }

    // ==========================================================
    // SCRITTURA DELL'USCITA
    // ==========================================================

    /**
     * Invia una risposta JSON e termina.
     *
     * @param array<string, mixed> $data
     */
    public static function json(array $data, int $status = 200): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }

        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        exit;
    }

    /**
     * Risposta JSON di esito positivo.
     *
     * @param array<string, mixed> $data
     */
    public static function ok(array $data = []): never
    {
        self::json(['ok' => true, 'data' => $data]);
    }

    /**
     * Risposta JSON di esito negativo.
     *
     * Il messaggio deve essere comprensibile a un ospite: il dettaglio
     * tecnico va in Log, non nella risposta.
     */
    public static function fail(string $message, string $code = 'error', int $status = 400): never
    {
        self::json(['ok' => false, 'error' => $message, 'code' => $code], $status);
    }

    /**
     * Reindirizza e termina.
     *
     * Accetta solo percorsi interni: un indirizzo assoluto proveniente
     * anche indirettamente dalla richiesta trasformerebbe questo
     * metodo in un reindirizzamento aperto, usato per far atterrare le
     * vittime su un sito di copia partendo da un collegamento
     * apparentemente legittimo.
     */
    public static function redirect(string $path): never
    {
        if (str_contains($path, "\r") || str_contains($path, "\n")) {
            $path = 'index.php';
        }

        // Doppia barra iniziale: "//sito.esterno" e' un indirizzo
        // assoluto valido che il browser segue fuori dal sito.
        if (preg_match('#^(https?:)?//#i', $path) === 1) {
            $path = 'index.php';
        }

        if (!headers_sent()) {
            header('Location: ' . $path, true, 302);
        }

        exit;
    }

    /**
     * Interrompe la richiesta con un codice di errore.
     *
     * Risponde in JSON o in HTML a seconda di cosa il chiamante si
     * aspetta.
     *
     * L'HTML e' scritto qui dentro e non passa da View: questo metodo
     * viene invocato dall'handler delle eccezioni, e un errore durante
     * il rendering della pagina di errore produrrebbe un ciclo. E'
     * uno dei due soli punti del progetto con marcatura in linea,
     * insieme a Config::fail(), e per la stessa ragione: devono
     * funzionare quando non funziona nient'altro.
     */
    public static function abort(int $status, string $message = ''): never
    {
        $titoli = [
            403 => 'Accesso negato',
            404 => 'Pagina non trovata',
            419 => 'Sessione scaduta',
            429 => 'Troppe richieste',
            500 => 'Errore interno',
        ];

        $titolo = $titoli[$status] ?? 'Errore';
        $testo = $message === '' ? $titolo . '.' : $message;

        if (self::expectsJson()) {
            self::fail($testo, (string) $status, $status);
        }

        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=utf-8');
        }

        $e = static fn (string $s): string
            => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . $e($titolo) . '</title></head><body>'
            . '<div style="font:16px/1.6 system-ui,sans-serif;max-width:34rem;'
            . 'margin:3rem auto;padding:0 1rem">'
            . '<h1 style="font-size:1.4rem">' . $e($titolo) . '</h1>'
            . '<p>' . $e($testo) . '</p>'
            . '<p><a href="index.php">Torna alla pagina iniziale</a></p>'
            . '</div></body></html>';

        exit;
    }

    /**
     * Indica se il chiamante attende una risposta JSON.
     */
    private static function expectsJson(): bool
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');

        if (str_contains($accept, 'application/json')) {
            return true;
        }

        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

}
