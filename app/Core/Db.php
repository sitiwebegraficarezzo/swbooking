<?php

/**
 * SW Booking - Accesso al database
 *
 * Libreria generica: non conosce prenotazioni, appartamenti, tariffe
 * ne' alcun altro concetto del dominio. Non contiene query. Puo'
 * essere copiata in un altro progetto senza modificare una riga.
 *
 * Non contiene, e non deve mai contenere, metodi come
 * Db::bookingQuery() oppure Db::isAvailable(): quel codice appartiene
 * ai Model e ai Service.
 *
 * REGOLA: ogni query del progetto passa da qui. Non esiste
 * $pdo->prepare() da nessun'altra parte e l'oggetto PDO non viene mai
 * esposto. Il giorno in cui servira' registrare le query lente,
 * profilare o ritentare dopo una disconnessione, si interviene in un
 * punto solo (SPECIFICHE.md par. 10).
 *
 * NOTA: Db non usa Log. Log scrive gli errori nella tabella logs,
 * quindi passa da Db: se Db registrasse i propri errori tramite Log,
 * un guasto di connessione produrrebbe una ricorsione infinita. Db
 * lancia DbException con un messaggio ripulito e lascia decidere a
 * chi la cattura.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

use PDO;
use PDOException;
use PDOStatement;

defined('SWB') || exit;

final class Db
{
    /** Secondi di attesa per stabilire la connessione. */
    private const TIMEOUT = 10;

    private static ?PDO $pdo = null;

    /** Prefisso delle tabelle, letto una sola volta alla connessione. */
    private static string $prefix = '';

    // ==========================================================
    // INTERROGAZIONI
    // ==========================================================

    /**
     * Esegue una query e restituisce lo statement.
     *
     * Metodo di base: gli altri passano tutti da qui.
     *
     * @param  string               $sql    SQL con segnaposto {{tabella}}
     * @param  array<string, mixed> $params Valori per i segnaposto nominati
     * @return PDOStatement
     *
     * @throws DbException Se la query fallisce
     */
    public static function query(string $sql, array $params = []): PDOStatement
    {
        $sql = self::replaceTables($sql);

        try {
            $stmt = self::pdo()->prepare($sql);
            $stmt->execute($params);

            return $stmt;
        } catch (PDOException $e) {
            throw new DbException(
                'Errore nell\'esecuzione della query: ' . $e->getMessage()
            );
        }
    }

    /**
     * Restituisce la prima riga, oppure null se non ce ne sono.
     *
     * @param  string               $sql
     * @param  array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    public static function one(string $sql, array $params = []): ?array
    {
        $riga = self::query($sql, $params)->fetch();

        return $riga === false ? null : $riga;
    }

    /**
     * Restituisce tutte le righe.
     *
     * @param  string               $sql
     * @param  array<string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    public static function all(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /**
     * Esegue una scrittura e restituisce il numero di righe toccate.
     *
     * Per INSERT, UPDATE e DELETE, dove lo statement non serve.
     *
     * @param  string               $sql
     * @param  array<string, mixed> $params
     * @return int Righe interessate
     */
    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    /**
     * Identificativo dell'ultima riga inserita.
     */
    public static function lastInsertId(): int
    {
        return (int) self::pdo()->lastInsertId();
    }

    // ==========================================================
    // TRANSAZIONI
    // ==========================================================
    //
    // Le transazioni appartengono ai Service, mai ai Model: un Model
    // non sa in quale flusso e' inserito, quindi non puo' decidere
    // quando confermare (SPECIFICHE.md par. 10).

    /**
     * Apre una transazione.
     *
     * Se una transazione e' gia' aperta non ne apre una seconda:
     * MySQL non supporta le transazioni annidate e il tentativo
     * produrrebbe una conferma implicita di quella in corso.
     */
    public static function begin(): void
    {
        if (self::pdo()->inTransaction()) {
            return;
        }

        self::pdo()->beginTransaction();
    }

    /**
     * Conferma la transazione in corso.
     */
    public static function commit(): void
    {
        if (!self::pdo()->inTransaction()) {
            return;
        }

        self::pdo()->commit();
    }

    /**
     * Annulla la transazione in corso.
     *
     * Non solleva eccezioni: viene chiamato quasi sempre da un blocco
     * catch, dove un secondo errore nasconderebbe il primo.
     */
    public static function rollback(): void
    {
        if (self::$pdo === null || !self::$pdo->inTransaction()) {
            return;
        }

        try {
            self::$pdo->rollBack();
        } catch (PDOException) {
            // La connessione e' caduta: la transazione e' gia'
            // annullata dal server. Non c'e' altro da fare.
        }
    }

    /**
     * Indica se una transazione e' aperta.
     */
    public static function inTransaction(): bool
    {
        return self::$pdo !== null && self::$pdo->inTransaction();
    }

    // ==========================================================
    // PREFISSO DELLE TABELLE
    // ==========================================================

    /**
     * Sostituisce i segnaposto {{tabella}} con il nome reale.
     *
     *     SELECT * FROM {{bookings}}   ->   SELECT * FROM swb_bookings
     *
     * ATTENZIONE: la sostituzione avviene PRIMA della preparazione
     * dello statement, quindi non passa da un prepared statement. Il
     * segnaposto sostituisce ESCLUSIVAMENTE nomi di tabella: mai
     * colonne, alias, ordinamenti o frammenti di query.
     *
     * Il pattern accetta solo lettere minuscole, cifre e trattini
     * bassi: un nome di tabella valido non contiene altro, e la
     * restrizione rifiuta per costruzione qualunque tentativo di
     * iniettare SQL.
     *
     * Pubblico perche' serve anche all'installer, che deve applicare
     * il prefisso allo schema letto da file prima di eseguirlo.
     *
     * @param  string $sql
     * @return string
     */
    public static function replaceTables(string $sql): string
    {
        $prefix = self::prefix();

        return (string) preg_replace_callback(
            '/\{\{([a-z0-9_]+)\}\}/',
            static fn (array $m): string => $prefix . $m[1],
            $sql
        );
    }

    /**
     * Prefisso configurato per le tabelle.
     */
    public static function prefix(): string
    {
        if (self::$prefix === '') {
            self::$prefix = (string) Config::get('db_prefix', 'swb_');
        }

        return self::$prefix;
    }

    // ==========================================================
    // CONNESSIONE
    // ==========================================================

    /**
     * Connessione PDO, aperta alla prima richiesta.
     *
     * Il collegamento e' differito: una pagina che non interroga il
     * database non apre alcuna connessione.
     *
     * @throws DbException Se la connessione non riesce
     */
    private static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $host    = (string) Config::get('db_host');
        $name    = (string) Config::get('db_name');
        $charset = (string) Config::get('db_charset', 'utf8mb4');

        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $host, $name, $charset);

        try {
            self::$pdo = new PDO(
                $dsn,
                (string) Config::get('db_user'),
                (string) Config::get('db_pass', ''),
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

                    // Prepared statement reali, non emulati: e' la
                    // differenza fra una protezione vera dalle
                    // iniezioni e una simulata lato client.
                    //
                    // Conseguenza da ricordare: un segnaposto
                    // nominato non puo' comparire due volte nella
                    // stessa query. Se serve, si usano due nomi
                    // distinti.
                    PDO::ATTR_EMULATE_PREPARES   => false,

                    // I numeri restano numeri: senza questa opzione
                    // MySQL restituisce ogni valore come stringa e i
                    // confronti stretti sui prezzi falliscono.
                    PDO::ATTR_STRINGIFY_FETCHES  => false,

                    PDO::ATTR_TIMEOUT            => self::TIMEOUT,
                ]
            );
        } catch (PDOException $e) {
            // Il messaggio originale di PDO puo' contenere host e
            // nome utente: non deve raggiungere il browser ne'
            // finire in un registro condiviso.
            throw new DbException(
                'Impossibile connettersi al database. '
                . 'Verifica i dati di connessione in config.php.'
            );
        }

        return self::$pdo;
    }

    /**
     * Chiude la connessione.
     *
     * Serve agli script di lunga durata, come l'installer fra un
     * passo e l'altro. Nel ciclo normale di una richiesta web non e'
     * necessario: PHP chiude tutto al termine.
     */
    public static function disconnect(): void
    {
        self::rollback();

        self::$pdo = null;
        self::$prefix = '';
    }
}
