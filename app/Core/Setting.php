<?php

/**
 * SW Booking - Impostazioni dell'applicazione
 *
 * Tutte le impostazioni configurabili dal pannello vivono qui.
 * Vengono caricate una sola volta per richiesta e tenute in memoria
 * (SPECIFICHE.md par. 1.4): nessuna query ripetuta.
 *
 * Vive nel Core e non fra i Model, per due ragioni.
 *
 * La prima e' che non e' un'entita' del dominio: non estende Model,
 * usa direttamente Db, e' una cache statica e cifra i valori
 * riservati. Un Model rappresenta appartamenti, tariffe,
 * prenotazioni; questa classe rappresenta la configurazione del
 * programma.
 *
 * La seconda e' il test dell'officina (SPECIFICHE.md par. 1.12):
 * copiando app/Core in un gestionale di magazzino servirebbe anche
 * questa classe, e non cambierebbe una riga. Cambierebbero solo i
 * valori nella tabella.
 *
 * Tenerla fra i Model creava inoltre una dipendenza ad U:
 * Core -> Models -> Core. Ora il Core e' autosufficiente.
 *
 * La tabella settings ha come chiave primaria setting_key e non una
 * colonna id autoincrementale, quindi find(), insert(), update() e
 * delete() del Model base non sarebbero comunque utilizzabili.
 *
 * ==============================================================
 * CIFRATURA
 * ==============================================================
 *
 * Alcuni valori sono riservati: password SMTP, segreto PayPal,
 * credenziali Google. Vengono cifrati con AES-256-CBC e autenticati
 * con HMAC-SHA256, usando chiavi derivate da app_salt.
 *
 * La cifratura e' interamente interna a questa classe. Il resto
 * dell'applicazione scrive e legge senza sapere che accade:
 *
 *     Setting::set('smtp_pass', $password);
 *     Setting::get('smtp_pass');
 *
 * Non esistono, e non devono esistere, metodi come setEncrypted() o
 * decrypt() esposti all'esterno, ne' flag passati dal chiamante.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

defined('SWB') || exit;

final class Setting
{
    /**
     * Chiavi il cui valore viene sempre cifrato.
     *
     * In SCRITTURA decide questo elenco: una chiave riservata viene
     * cifrata anche quando la riga non esiste ancora, cosa che accade
     * su un'installazione aggiornata da una versione precedente in
     * cui quella chiave non era prevista.
     *
     * In LETTURA decide invece il campo is_encrypted della riga, cosi'
     * un valore salvato in chiaro da una versione piu' vecchia resta
     * leggibile.
     *
     * @var array<int, string>
     */
    private const ENCRYPTED_KEYS = [
        'smtp_pass',
        'paypal_secret',
        'gcal_service_account',
    ];

    /** Algoritmo di cifratura. */
    private const CIPHER = 'aes-256-cbc';

    /** Lunghezza del vettore di inizializzazione, in byte. */
    private const IV_LEN = 16;

    /** Lunghezza dell'HMAC, in byte. */
    private const MAC_LEN = 32;

    /**
     * Valori grezzi come sono sulla tabella, con il proprio metadata.
     *
     * I valori cifrati restano cifrati qui dentro e vengono decifrati
     * solo quando qualcuno li chiede: una password non deve stare in
     * chiaro in memoria per tutta la durata della richiesta.
     *
     * @var array<string, array{value: string|null, encrypted: bool, group: string}>
     */
    private static array $cache = [];

    private static bool $loaded = false;

    // ==========================================================
    // LETTURA
    // ==========================================================

    /**
     * Legge un'impostazione.
     *
     * @param  string $key
     * @param  mixed  $default Restituito se la chiave non esiste
     * @return mixed
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();

        if (!isset(self::$cache[$key])) {
            return $default;
        }

        $riga = self::$cache[$key];

        if ($riga['value'] === null) {
            return $default;
        }

        if (!$riga['encrypted']) {
            return $riga['value'];
        }

        $chiaro = self::decrypt($riga['value']);

        // Una decifratura fallita significa quasi sempre che app_salt
        // e' stato cambiato dopo l'installazione. Il valore va
        // reinserito dal pannello: restituire il default e segnalare
        // e' preferibile a restituire caratteri illeggibili che
        // finirebbero in una connessione SMTP o in una chiamata API.
        if ($chiaro === null) {
            Log::warning('app', 'Impostazione cifrata non leggibile', ['chiave' => $key]);

            return $default;
        }

        return $chiaro;
    }

    /**
     * Legge un'impostazione come numero intero.
     */
    public static function getInt(string $key, int $default = 0): int
    {
        $valore = self::get($key);

        return $valore === null || $valore === '' ? $default : (int) $valore;
    }

    /**
     * Legge un'impostazione come numero decimale.
     */
    public static function getFloat(string $key, float $default = 0.0): float
    {
        $valore = self::get($key);

        return $valore === null || $valore === '' ? $default : (float) $valore;
    }

    /**
     * Legge un'impostazione come valore logico.
     *
     * Nel database i flag sono salvati come "1" e "0": qualunque cosa
     * diversa da "1" vale falso.
     */
    public static function getBool(string $key, bool $default = false): bool
    {
        $valore = self::get($key);

        return $valore === null || $valore === '' ? $default : $valore === '1';
    }

    /**
     * Restituisce tutte le impostazioni di un gruppo.
     *
     * Usato dal pannello per comporre le schede delle impostazioni.
     * I valori cifrati vengono restituiti in chiaro: e' il modulo che
     * decide se mostrarli.
     *
     * @param  string $group
     * @return array<string, mixed>
     */
    public static function group(string $group): array
    {
        self::load();

        $valori = [];

        foreach (self::$cache as $chiave => $riga) {
            if ($riga['group'] === $group) {
                $valori[$chiave] = self::get($chiave);
            }
        }

        ksort($valori);

        return $valori;
    }

    // ==========================================================
    // SCRITTURA
    // ==========================================================

    /**
     * Salva un'impostazione.
     *
     * Inserisce la riga se non esiste, altrimenti ne aggiorna il
     * valore. Il gruppo viene assegnato solo alla creazione: una
     * chiave gia' presente resta nel proprio gruppo.
     *
     * @param string $key
     * @param mixed  $value
     * @param string $group Usato solo se la chiave non esiste ancora
     */
    public static function set(string $key, mixed $value, string $group = 'general'): void
    {
        self::load();

        $daCifrare = in_array($key, self::ENCRYPTED_KEYS, true);
        $valore = self::toStorage($value);

        if ($valore !== null && $daCifrare) {
            $valore = self::encrypt($valore);
        }

        Db::execute(
            'INSERT INTO {{settings}} (setting_key, setting_value, setting_group, is_encrypted)
             VALUES (:k, :v, :g, :e)
             ON DUPLICATE KEY UPDATE setting_value = :v2, is_encrypted = :e2',
            [
                'k'  => $key,
                'v'  => $valore,
                'g'  => $group,
                'e'  => $daCifrare ? 1 : 0,
                'v2' => $valore,
                'e2' => $daCifrare ? 1 : 0,
            ]
        );

        // Una chiave gia' presente conserva il proprio gruppo, come
        // fa la query qui sopra.
        self::$cache[$key] = [
            'value'     => $valore,
            'encrypted' => $daCifrare,
            'group'     => self::$cache[$key]['group'] ?? $group,
        ];
    }

    /**
     * Salva piu' impostazioni in una sola volta.
     *
     * Usato dal pannello, dove ogni scheda salva un gruppo intero.
     *
     * @param array<string, mixed> $values Chiave => valore
     * @param string               $group  Usato solo per le chiavi nuove
     */
    public static function setMany(array $values, string $group = 'general'): void
    {
        foreach ($values as $key => $value) {
            self::set((string) $key, $value, $group);
        }
    }

    /**
     * Svuota la memoria delle impostazioni.
     *
     * Serve all'installer, che popola la tabella dopo che la classe
     * potrebbe averla gia' letta vuota.
     */
    public static function flush(): void
    {
        self::$cache = [];
        self::$loaded = false;
    }

    // ==========================================================
    // CARICAMENTO
    // ==========================================================

    /**
     * Carica tutte le impostazioni, una sola volta per richiesta.
     *
     * Su una tabella di poche decine di righe una query sola costa
     * meno di dieci query mirate, e rende gratuito ogni accesso
     * successivo.
     */
    private static function load(): void
    {
        if (self::$loaded) {
            return;
        }

        // Impostato prima della query: se il caricamento fallisce non
        // si ritenta a ogni chiamata successiva.
        self::$loaded = true;

        $righe = Db::all(
            'SELECT setting_key, setting_value, setting_group, is_encrypted FROM {{settings}}'
        );

        foreach ($righe as $riga) {
            self::$cache[(string) $riga['setting_key']] = [
                'value'     => $riga['setting_value'] === null ? null : (string) $riga['setting_value'],
                'encrypted' => (bool) $riga['is_encrypted'],
                'group'     => (string) $riga['setting_group'],
            ];
        }
    }

    /**
     * Converte un valore nella forma con cui viene salvato.
     *
     * I valori logici diventano "1" e "0", coerentemente con quanto
     * si aspetta getBool().
     */
    private static function toStorage(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return (string) $value;
    }

    // ==========================================================
    // CIFRATURA
    // ==========================================================

    /**
     * Cifra un valore.
     *
     * Formato del risultato, codificato in base64:
     *     [ IV 16 byte ][ HMAC 32 byte ][ testo cifrato ]
     *
     * L'HMAC copre IV e testo cifrato e viene verificato prima di
     * decifrare: senza, un valore alterato nel database verrebbe
     * decifrato in dati arbitrari senza che nulla lo segnali.
     */
    private static function encrypt(string $plain): string
    {
        $iv = random_bytes(self::IV_LEN);

        $cifrato = openssl_encrypt(
            $plain,
            self::CIPHER,
            self::key('enc'),
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($cifrato === false) {
            // Non puo' accadere con un algoritmo supportato e una
            // chiave della lunghezza corretta. Se accade, salvare il
            // valore in chiaro sarebbe peggio che non salvarlo.
            throw new \RuntimeException('Cifratura non riuscita.');
        }

        $mac = hash_hmac('sha256', $iv . $cifrato, self::key('mac'), true);

        return base64_encode($iv . $mac . $cifrato);
    }

    /**
     * Decifra un valore, oppure null se non e' leggibile.
     */
    private static function decrypt(string $payload): ?string
    {
        $dati = base64_decode($payload, true);

        if ($dati === false || strlen($dati) <= self::IV_LEN + self::MAC_LEN) {
            return null;
        }

        $iv      = substr($dati, 0, self::IV_LEN);
        $mac     = substr($dati, self::IV_LEN, self::MAC_LEN);
        $cifrato = substr($dati, self::IV_LEN + self::MAC_LEN);

        $atteso = hash_hmac('sha256', $iv . $cifrato, self::key('mac'), true);

        // Confronto a tempo costante: un confronto normale rivela
        // quanti byte iniziali coincidono.
        if (!hash_equals($atteso, $mac)) {
            return null;
        }

        $chiaro = openssl_decrypt($cifrato, self::CIPHER, self::key('enc'), OPENSSL_RAW_DATA, $iv);

        return $chiaro === false ? null : $chiaro;
    }

    /**
     * Deriva una chiave da app_salt.
     *
     * Cifratura e autenticazione usano chiavi distinte derivate dallo
     * stesso segreto: riutilizzare la stessa chiave per due scopi
     * diversi indebolisce entrambi.
     *
     * @param string $purpose 'enc' oppure 'mac'
     */
    private static function key(string $purpose): string
    {
        return hash('sha256', (string) Config::get('app_salt') . '|' . $purpose, true);
    }
}
