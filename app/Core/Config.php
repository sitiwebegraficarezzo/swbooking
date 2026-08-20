<?php

/**
 * SW Booking - Gestore della configurazione
 *
 * Proprietario unico di config.php: nessun altro punto del progetto
 * legge direttamente quell'array (SPECIFICHE.md par. 1.4).
 *
 * Due ingressi:
 *   Config::load()               legge config.php dal disco
 *   Config::loadFrom(array $c)   riceve la configurazione in memoria
 *
 * Il secondo serve all'installer, che allo step del database ha i
 * valori nel form ma non ancora un file su disco. load() delega a
 * loadFrom(): la validazione vive in un punto solo ed e' attraversata
 * da entrambi i percorsi.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

defined('SWB') || exit;

final class Config
{
    /**
     * Configurazione validata.
     *
     * @var array<string, mixed>
     */
    private static array $data = [];

    /** Impedisce un secondo caricamento nella stessa richiesta. */
    private static bool $loaded = false;

    // ==========================================================
    // CARICAMENTO
    // ==========================================================

    /**
     * Legge config.php dalla radice del progetto e lo valida.
     */
    public static function load(): void
    {
        if (self::$loaded) {
            return;
        }

        $file = SWB_ROOT . '/config.php';

        if (!is_file($file)) {
            self::fail(
                "Configurazione assente.\n\n"
                . "Il file config.php non esiste.\n\n"
                . 'Esegui install.php per creare la configurazione.',
                'config.php non trovato in ' . SWB_ROOT
            );
        }

        $data = require $file;

        if (!is_array($data)) {
            self::fail(
                "Configurazione non valida.\n\n"
                . "Il file config.php non restituisce un elenco di impostazioni.\n\n"
                . 'Rigenera il file tramite l\'installer.',
                'config.php non restituisce un array'
            );
        }

        self::loadFrom($data);
    }

    /**
     * Registra e valida una configurazione gia' presente in memoria.
     *
     * Usato dall'installer. Non tocca il disco.
     *
     * @param array<string, mixed> $data
     */
    public static function loadFrom(array $data): void
    {
        if (self::$loaded) {
            return;
        }

        self::$data = self::validate($data);
        self::$loaded = true;
    }

    // ==========================================================
    // LETTURA
    // ==========================================================

    /**
     * Legge un valore di configurazione.
     *
     * Unico modo ammesso di accedere alla configurazione in tutto il
     * progetto.
     *
     * @param  string $key     Chiave da leggere
     * @param  mixed  $default Valore se la chiave manca. Con null la
     *                         chiave e' considerata obbligatoria.
     * @return mixed
     *
     * @throws ConfigException Se la chiave manca e non c'e' default
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, self::$data)) {
            return self::$data[$key];
        }

        if ($default !== null) {
            return $default;
        }

        throw new ConfigException('Chiave di configurazione mancante: ' . $key);
    }

    /**
     * Scorciatoia per il flag di diagnostica, letto in molti punti.
     */
    public static function isDebug(): bool
    {
        return self::$data['debug'] ?? false;
    }

    /**
     * Indica se la configurazione e' gia' stata caricata.
     *
     * Usato dall'installer per rifiutare l'esecuzione su
     * un'installazione gia' completata.
     */
    public static function isLoaded(): bool
    {
        return self::$loaded;
    }

    // ==========================================================
    // VALIDAZIONE
    // ==========================================================

    /**
     * Valida la configurazione e applica i valori predefiniti.
     *
     * Un valore non conforme ferma subito l'applicazione: il problema
     * emerge all'avvio e non dopo mesi (SPECIFICHE.md par. 1.4).
     *
     * @param  array<string, mixed> $c
     * @return array<string, mixed>
     */
    private static function validate(array $c): array
    {
        // --- Connessione: obbligatori --------------------------
        foreach (['db_host', 'db_name', 'db_user'] as $key) {
            $valore = $c[$key] ?? null;

            if (!is_string($valore) || trim($valore) === '') {
                self::fail(
                    "Configurazione non valida.\n\n"
                    . $key . " e' mancante o vuoto.\n\n"
                    . 'Rigenera il file config.php tramite l\'installer, oppure '
                    . 'inserisci i dati di connessione forniti dal tuo hosting.',
                    'Configurazione: ' . $key . ' mancante o vuoto'
                );
            }
        }

        // La password puo' essere vuota solo su installazioni locali.
        if (!isset($c['db_pass']) || !is_string($c['db_pass'])) {
            $c['db_pass'] = '';
        }

        // --- Prefisso tabelle ----------------------------------
        //
        // Viene inserito nelle query da Db::replaceTables() PRIMA
        // della preparazione dello statement, quindi non passa da un
        // prepared statement. Un valore malformato non e' un errore
        // di sintassi: e' SQL arbitrario in ogni interrogazione del
        // programma. Vedi SPECIFICHE.md par. 10.
        $prefix = $c['db_prefix'] ?? 'swb_';

        if (!is_string($prefix) || preg_match('/^[a-z0-9_]*$/', $prefix) !== 1) {
            self::fail(
                "Configurazione non valida.\n\n"
                . "db_prefix contiene caratteri non ammessi.\n\n"
                . 'Sono consentite solo lettere minuscole, cifre e trattini bassi.',
                'Configurazione: db_prefix non conforme a /^[a-z0-9_]*$/'
            );
        }

        $c['db_prefix'] = $prefix;

        // --- Chiave applicativa --------------------------------
        //
        // Cifra i dati riservati salvati nel database: password SMTP,
        // segreto PayPal, credenziali Google. Una chiave assente o
        // debole vanifica la cifratura su tutte le installazioni.
        $salt = $c['app_salt'] ?? '';

        $saltValido = is_string($salt)
            && strlen($salt) >= 64
            && preg_match('/^[\x20-\x7E]+$/', $salt) === 1;

        if (!$saltValido) {
            self::fail(
                "Configurazione non valida.\n\n"
                . "app_salt e' mancante o non valido.\n\n"
                . 'Rigenera il file config.php tramite l\'installer, oppure '
                . 'inserisci una chiave casuale di almeno 64 caratteri.',
                'Configurazione: app_salt assente, troppo corto o con caratteri non ASCII'
            );
        }

        // --- Valori con predefinito ----------------------------
        $charset = $c['db_charset'] ?? '';

        if (!is_string($charset) || $charset === '') {
            $c['db_charset'] = 'utf8mb4';
        }

        $c['debug'] = isset($c['debug']) && $c['debug'] === true;

        return $c;
    }

    // ==========================================================
    // ARRESTO
    // ==========================================================

    /**
     * Ferma l'applicazione con un messaggio comprensibile.
     *
     * Non usa Log ne' Http: viene invocato quando la configurazione
     * non e' utilizzabile, quindi il database potrebbe non essere
     * raggiungibile e Log non avrebbe dove scrivere. Nemmeno View e'
     * disponibile, per questo l'HTML e' inline: e' l'unica eccezione
     * del progetto alla regola sugli stili in linea.
     *
     * Il messaggio a video dice cosa fare e non contiene percorsi ne'
     * valori letti: il dettaglio va solo nel registro di PHP.
     *
     * Risponde 503 e non 500: il servizio non e' rotto, non e'
     * configurato.
     *
     * @param string $utente    Testo mostrato a chi visita il sito
     * @param string $dettaglio Testo tecnico destinato al log
     */
    private static function fail(string $utente, string $dettaglio): never
    {
        error_log('[SW Booking] ' . $dettaglio);

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $utente . PHP_EOL);
            exit(1);
        }

        if (!headers_sent()) {
            header('HTTP/1.1 503 Service Unavailable');
            header('Content-Type: text/html; charset=utf-8');
        }

        echo '<!DOCTYPE html><html lang="it"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Configurazione</title></head><body>'
            . '<pre style="font:16px/1.6 system-ui,sans-serif;white-space:pre-wrap;'
            . 'max-width:34rem;margin:3rem auto;padding:0 1rem">'
            . htmlspecialchars($utente, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</pre></body></html>';

        exit(1);
    }
}
