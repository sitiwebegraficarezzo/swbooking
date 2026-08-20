<?php

/**
 * SW Booking - Registro degli eventi
 *
 * Scrive su due destinazioni con scopi diversi:
 *
 *   file    storage/logs/swb-AAAA-MM-GG.log
 *           tutti i livelli, per chi ha accesso ai file
 *
 *   tabella logs
 *           solo warning ed error, per il pannello: un cliente non
 *           tecnico non aprira' mai un FTP, ma un elenco "Ultimi
 *           errori" lo guarda. Per l'assistenza la differenza e'
 *           enorme.
 *
 * ==============================================================
 * LOG NON RILANCIA MAI
 * ==============================================================
 *
 * Nessun metodo di questa classe solleva eccezioni. Se la cartella
 * non e' scrivibile, se il database non risponde o se la tabella non
 * esiste ancora, la registrazione degrada silenziosamente sulla
 * destinazione che funziona.
 *
 * Il motivo non e' comodita': Log scrive nella tabella logs, quindi
 * passa da Db. Se una scrittura fallita rilanciasse, l'handler degli
 * errori chiamerebbe di nuovo Log, che fallirebbe di nuovo. Db evita
 * il problema non usando Log; Log lo evita non propagando nulla.
 *
 * Un errore non registrato e' un fastidio. Un errore che manda in
 * ricorsione l'applicazione e' un guasto.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

use Throwable;

defined('SWB') || exit;

final class Log
{
    /**
     * Canali previsti.
     *
     * Servono a filtrare l'elenco nel pannello. Un canale non
     * compreso viene comunque accettato: perdere la registrazione di
     * un errore per un refuso sarebbe peggio del refuso.
     */
    private const CHANNELS = ['app', 'auth', 'install', 'mail', 'paypal', 'gcal'];

    /** Giorni di conservazione, per file e per righe. */
    private const RETENTION_DAYS = 30;

    /**
     * Una scrittura su duecento innesca la pulizia.
     *
     * Serve finche' il cron non esiste (release 0.5). Da quel momento
     * la pulizia e' pianificata e questo meccanismo diventa una rete
     * di sicurezza per chi non ha il cron disponibile.
     */
    private const PURGE_CHANCE = 200;

    /**
     * Chiavi il cui valore non viene mai scritto nel registro.
     *
     * Il confronto e' su sottostringa e senza distinzione di maiuscole:
     * "smtp_password", "SMTP_PASS" e "paypal_client_secret" ricadono
     * tutte nell'elenco.
     *
     * @var array<int, string>
     */
    private const SECRET_KEYS = [
        'password',
        'passwd',
        'pass',
        'secret',
        'private_key',
        'privatekey',
        'assertion',
        'token',
        'salt',
        'authorization',
        'credentials',
    ];

    /** Lunghezza massima del messaggio, come la colonna message. */
    private const MESSAGE_MAX = 500;

    /**
     * Cartella dei registri, risolta una sola volta.
     * Vale null quando non e' utilizzabile.
     */
    private static ?string $dir = null;

    private static bool $dirChecked = false;

    // ==========================================================
    // LIVELLI
    // ==========================================================

    /**
     * Errore: qualcosa non ha funzionato e qualcuno deve saperlo.
     *
     * @param string               $channel Vedi CHANNELS
     * @param string               $message
     * @param array<string, mixed> $context Dati di contesto
     */
    public static function error(string $channel, string $message, array $context = []): void
    {
        self::write('error', $channel, $message, $context);
    }

    /**
     * Anomalia: l'applicazione ha proseguito, ma in modo degradato.
     *
     * @param string               $channel
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public static function warning(string $channel, string $message, array $context = []): void
    {
        self::write('warning', $channel, $message, $context);
    }

    /**
     * Evento degno di nota in condizioni normali.
     *
     * Va solo su file: la tabella accoglie unicamente warning ed
     * error, altrimenti l'elenco del pannello diventerebbe
     * inutilizzabile e la tabella crescerebbe senza motivo.
     *
     * @param string               $channel
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public static function info(string $channel, string $message, array $context = []): void
    {
        self::write('info', $channel, $message, $context);
    }

    /**
     * Dettaglio diagnostico.
     *
     * Registrato solo con debug attivo in config.php, e solo su file.
     * E' il livello che accoglie il dialogo con il server di posta e
     * le risposte delle API esterne.
     *
     * @param string               $channel
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public static function debug(string $channel, string $message, array $context = []): void
    {
        if (!Config::isDebug()) {
            return;
        }

        self::write('debug', $channel, $message, $context);
    }

    // ==========================================================
    // SCRITTURA
    // ==========================================================

    /**
     * Registra una riga su tutte le destinazioni competenti.
     *
     * @param string               $level   debug|info|warning|error
     * @param string               $channel
     * @param string               $message
     * @param array<string, mixed> $context
     */
    private static function write(string $level, string $channel, string $message, array $context): void
    {
        $channel = self::normalizeChannel($channel);
        $message = self::normalizeMessage($message);
        $context = self::redact($context);

        self::writeToFile($level, $channel, $message, $context);

        if ($level === 'warning' || $level === 'error') {
            self::writeToDb($level, $channel, $message, $context);
        }

        // mt_rand e non random_int: qui non serve alcuna proprieta'
        // crittografica, e il generatore sicuro costa sensibilmente
        // di piu' per una decisione che non protegge nulla.
        if (mt_rand(1, self::PURGE_CHANCE) === 1) {
            self::purge();
        }
    }

    /**
     * Aggiunge una riga al file del giorno.
     *
     * Formato:
     *   [2026-07-23 14:32:11] [ERROR] [gcal] messaggio {"chiave":"valore"}
     *
     * @param array<string, mixed> $context
     */
    private static function writeToFile(string $level, string $channel, string $message, array $context): void
    {
        $riga = sprintf(
            "[%s] [%s] [%s] %s%s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $channel,
            $message,
            $context === [] ? '' : ' ' . self::encodeContext($context)
        );

        $dir = self::dir();

        if ($dir === null) {
            // Nessuna cartella utilizzabile: resta il registro di PHP,
            // che finisce dove ha deciso l'hosting.
            error_log('[SW Booking] ' . rtrim($riga));

            return;
        }

        $file = $dir . '/swb-' . date('Y-m-d') . '.log';

        if (@file_put_contents($file, $riga, FILE_APPEND | LOCK_EX) === false) {
            error_log('[SW Booking] ' . rtrim($riga));
        }
    }

    /**
     * Inserisce la riga nella tabella logs.
     *
     * Ingoia qualunque errore: la tabella potrebbe non esistere
     * ancora durante l'installazione, il database potrebbe non
     * rispondere, e la registrazione di un problema non deve mai
     * diventare essa stessa un problema.
     *
     * @param array<string, mixed> $context
     */
    private static function writeToDb(string $level, string $channel, string $message, array $context): void
    {
        // Un identificativo di riferimento nel contesto finisce nella
        // colonna dedicata, cosi' il pannello puo' filtrare senza
        // analizzare il JSON.
        //
        // Il nome e' volutamente generico: Log appartiene al Core e
        // non conosce prenotazioni ne' alcun altro concetto del
        // dominio. Chi registra decide a cosa il riferimento punta.
        $refId = null;

        if (isset($context['ref_id']) && is_numeric($context['ref_id'])) {
            $refId = (int) $context['ref_id'];
        }

        try {
            Db::execute(
                'INSERT INTO {{logs}} (level, channel, message, context, ref_id)
                 VALUES (:level, :channel, :message, :context, :ref_id)',
                [
                    'level'   => $level,
                    'channel' => $channel,
                    'message' => $message,
                    'context' => $context === [] ? null : self::encodeContext($context),
                    'ref_id'  => $refId,
                ]
            );
        } catch (Throwable) {
            // Il file ha gia' ricevuto la riga: non si perde nulla.
        }
    }

    // ==========================================================
    // LETTURA
    // ==========================================================

    /**
     * Quanti errori sono stati registrati negli ultimi giorni.
     *
     * Alimenta l'avviso del pannello: chi amministra deve accorgersi
     * che qualcosa non va senza aprire un client FTP.
     *
     * Restituisce zero se la tabella non e' raggiungibile: un guasto
     * del registro non deve impedire di aprire il pannello, che e'
     * proprio il posto da cui lo si diagnostica.
     */
    public static function countRecentErrors(int $days = 7): int
    {
        try {
            $riga = Db::one(
                'SELECT COUNT(*) AS totale
                 FROM {{logs}}
                 WHERE level = :livello
                   AND created_at > :da',
                [
                    'livello' => 'error',
                    'da'      => date('Y-m-d H:i:s', time() - ($days * 86400)),
                ]
            );

            return (int) ($riga['totale'] ?? 0);
        } catch (Throwable) {
            return 0;
        }
    }

    // ==========================================================
    // PULIZIA
    // ==========================================================

    /**
     * Elimina file e righe piu' vecchi del periodo di conservazione.
     *
     * Pubblico perche' dalla release 0.5 lo chiama il cron.
     */
    public static function purge(): void
    {
        $limite = time() - (self::RETENTION_DAYS * 86400);

        $dir = self::dir();

        if ($dir !== null) {
            foreach ((array) glob($dir . '/swb-*.log') as $file) {
                if (is_string($file) && @filemtime($file) < $limite) {
                    @unlink($file);
                }
            }
        }

        try {
            Db::execute(
                'DELETE FROM {{logs}} WHERE created_at < :limite',
                ['limite' => date('Y-m-d H:i:s', $limite)]
            );
        } catch (Throwable) {
            // Nulla da fare: si ritentera' alla prossima occasione.
        }
    }

    // ==========================================================
    // NORMALIZZAZIONE
    // ==========================================================

    /**
     * Sostituisce i valori riservati con una maschera.
     *
     * Opera anche sugli array annidati: le risposte delle API
     * esterne, che finiscono spesso nel contesto, contengono
     * strutture profonde.
     *
     * @param  array<string, mixed> $context
     * @param  int                  $depth   Protezione contro cicli
     * @return array<string, mixed>
     */
    private static function redact(array $context, int $depth = 0): array
    {
        if ($depth > 5) {
            return ['...' => 'struttura troppo profonda'];
        }

        $pulito = [];

        foreach ($context as $chiave => $valore) {
            $nome = (string) $chiave;

            if (self::isSecret($nome)) {
                $pulito[$nome] = '***';
                continue;
            }

            if (is_array($valore)) {
                $pulito[$nome] = self::redact($valore, $depth + 1);
                continue;
            }

            if (is_scalar($valore) || $valore === null) {
                $pulito[$nome] = $valore;
                continue;
            }

            // Oggetti e risorse non sono rappresentabili in modo
            // affidabile: si registra solo di che tipo si tratta.
            $pulito[$nome] = is_object($valore) ? $valore::class : get_debug_type($valore);
        }

        return $pulito;
    }

    /**
     * Indica se il nome di una chiave denota un valore riservato.
     */
    private static function isSecret(string $key): bool
    {
        $key = strtolower($key);

        foreach (self::SECRET_KEYS as $riservata) {
            if (str_contains($key, $riservata)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Converte il contesto in JSON leggibile.
     *
     * @param array<string, mixed> $context
     */
    private static function encodeContext(array $context): string
    {
        $json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? '{"errore":"contesto non codificabile"}' : $json;
    }

    /**
     * Riduce il canale alla forma ammessa dalla colonna.
     */
    private static function normalizeChannel(string $channel): string
    {
        $channel = strtolower(trim($channel));
        $channel = (string) preg_replace('/[^a-z0-9_]/', '', $channel);

        return $channel === '' ? 'app' : substr($channel, 0, 24);
    }

    /**
     * Riduce il messaggio a una riga della lunghezza consentita.
     *
     * Gli a capo diventano spazi: una riga di registro che ne
     * contiene non e' piu' analizzabile con grep, che e' il modo in
     * cui questi file vengono letti.
     */
    private static function normalizeMessage(string $message): string
    {
        $message = trim((string) preg_replace('/\s+/', ' ', $message));

        if ($message === '') {
            return '(messaggio vuoto)';
        }

        return mb_substr($message, 0, self::MESSAGE_MAX);
    }

    // ==========================================================
    // CARTELLA
    // ==========================================================

    /**
     * Cartella dei registri, oppure null se non utilizzabile.
     *
     * La verifica avviene una sola volta: ripeterla a ogni riga
     * significherebbe un accesso al disco per ogni registrazione.
     */
    private static function dir(): ?string
    {
        if (self::$dirChecked) {
            return self::$dir;
        }

        self::$dirChecked = true;

        $dir = SWB_ROOT . '/storage/logs';

        if (is_dir($dir) && is_writable($dir)) {
            self::$dir = $dir;
        }

        return self::$dir;
    }
}
