<?php

/**
 * SW Booking - Base dei Model
 *
 * Contiene le sole operazioni che si ripetono identiche su ogni
 * tabella. Non e' un ORM e non deve diventarlo.
 *
 * NON contiene, e non deve mai contenere:
 *   save() che decide da solo se inserire o aggiornare
 *   hydrate() e toArray()
 *   __get() e __set()
 *   relazioni, caricamento differito, Active Record
 *
 * Sono comodi il primo giorno e nascondono cosa sta succedendo per
 * tutti quelli dopo. I risultati sono array associativi, non oggetti:
 * quello che si legge e' quello che c'e' nella tabella.
 *
 * Quando un Model ha una query particolare la scrive per esteso, in
 * SQL leggibile, con i segnaposto {{tabella}} (SPECIFICHE.md par. 10).
 *
 * @package SWB\Models
 */

declare(strict_types=1);

namespace SWB\Models;

use LogicException;
use SWB\Core\Db;

defined('SWB') || exit;

abstract class Model
{
    /**
     * Nome della tabella senza prefisso.
     *
     * Viene usato dentro il segnaposto {{...}}, quindi rispetta le
     * stesse regole: sole lettere minuscole, cifre e trattini bassi.
     */
    protected string $table = '';

    /**
     * Colonne che possono essere scritte da insert() e update().
     *
     * OBBLIGATORIO. Una classe che lo dimentica non parte: meglio
     * un'eccezione all'avvio che un inserimento permissivo che passa
     * inosservato per mesi.
     *
     * E' la protezione contro l'assegnazione di massa: se un form
     * invia un campo non previsto, quel campo non raggiunge la
     * tabella.
     *
     * @var array<int, string>
     */
    protected array $fillable = [];

    /**
     * @throws LogicException Se la classe figlia e' incompleta
     */
    public function __construct()
    {
        if ($this->table === '') {
            throw new LogicException(
                static::class . ': la proprieta $table non e stata definita.'
            );
        }

        if (preg_match('/^[a-z0-9_]+$/', $this->table) !== 1) {
            throw new LogicException(
                static::class . ': $table contiene caratteri non ammessi.'
            );
        }

        if ($this->fillable === []) {
            throw new LogicException(
                static::class . ': la proprieta $fillable non e stata definita. '
                . 'Elenca le colonne scrivibili.'
            );
        }
    }

    // ==========================================================
    // LETTURA
    // ==========================================================

    /**
     * Restituisce una riga dal suo identificativo.
     *
     * @param  int $id
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return Db::one(
            'SELECT * FROM {{' . $this->table . '}} WHERE id = :id',
            ['id' => $id]
        );
    }

    /**
     * Restituisce la prima riga che soddisfa le condizioni.
     *
     *     $apt = (new Apartment())->findBy(['slug' => 'casa-ulivi']);
     *
     * Solo uguaglianze. Per confronti diversi il Model concreto
     * scrive la propria query.
     *
     * @param  array<string, mixed> $where Colonna => valore
     * @return array<string, mixed>|null
     */
    public function findBy(array $where): ?array
    {
        [$sql, $params] = $this->buildWhere($where);

        return Db::one(
            'SELECT * FROM {{' . $this->table . '}}' . $sql . ' LIMIT 1',
            $params
        );
    }

    /**
     * Restituisce tutte le righe che soddisfano le condizioni.
     *
     *     $tutti = (new Apartment())->all(['is_active' => 1], 'sort_order ASC');
     *
     * @param  array<string, mixed> $where   Colonna => valore
     * @param  string|null          $orderBy Nome colonna seguito da ASC o DESC
     * @return array<int, array<string, mixed>>
     */
    public function all(array $where = [], ?string $orderBy = null): array
    {
        [$sql, $params] = $this->buildWhere($where);

        return Db::all(
            'SELECT * FROM {{' . $this->table . '}}' . $sql . $this->buildOrder($orderBy),
            $params
        );
    }

    /**
     * Indica se esiste almeno una riga che soddisfa le condizioni.
     *
     * @param  array<string, mixed> $where
     * @return bool
     */
    public function exists(array $where): bool
    {
        [$sql, $params] = $this->buildWhere($where);

        $riga = Db::one(
            'SELECT 1 AS presente FROM {{' . $this->table . '}}' . $sql . ' LIMIT 1',
            $params
        );

        return $riga !== null;
    }

    /**
     * Conta le righe che soddisfano le condizioni.
     *
     * @param  array<string, mixed> $where
     * @return int
     */
    public function count(array $where = []): int
    {
        [$sql, $params] = $this->buildWhere($where);

        $riga = Db::one(
            'SELECT COUNT(*) AS totale FROM {{' . $this->table . '}}' . $sql,
            $params
        );

        return (int) ($riga['totale'] ?? 0);
    }

    // ==========================================================
    // SCRITTURA
    // ==========================================================
    //
    // Le transazioni NON si aprono qui: appartengono ai Service, che
    // conoscono il flusso applicativo (SPECIFICHE.md par. 10).

    /**
     * Inserisce una riga e restituisce l'identificativo generato.
     *
     * I campi non elencati in $fillable vengono scartati senza
     * segnalazione: e' il comportamento voluto, un form che invia
     * campi in piu' non deve poterli scrivere.
     *
     * created_at e updated_at non vengono toccati: li gestisce il
     * database con i valori predefiniti della tabella.
     *
     * @param  array<string, mixed> $data
     * @return int
     *
     * @throws LogicException Se nessun campo valido e' stato passato
     */
    public function insert(array $data): int
    {
        $data = $this->filter($data);

        if ($data === []) {
            throw new LogicException(
                static::class . '::insert() chiamato senza campi validi.'
            );
        }

        $colonne = array_keys($data);

        $sql = 'INSERT INTO {{' . $this->table . '}} ('
            . implode(', ', $colonne)
            . ') VALUES (:'
            . implode(', :', $colonne)
            . ')';

        Db::execute($sql, $data);

        return Db::lastInsertId();
    }

    /**
     * Aggiorna una riga e restituisce il numero di righe modificate.
     *
     * Il valore di ritorno e' 0 anche quando la riga esiste ma i dati
     * sono identici a quelli gia' presenti: MySQL non conta come
     * modificata una riga che non cambia. Non va quindi usato per
     * dedurre se la riga esiste.
     *
     * @param  int                  $id
     * @param  array<string, mixed> $data
     * @return int
     *
     * @throws LogicException Se nessun campo valido e' stato passato
     */
    public function update(int $id, array $data): int
    {
        $data = $this->filter($data);

        if ($data === []) {
            throw new LogicException(
                static::class . '::update() chiamato senza campi validi.'
            );
        }

        $assegnazioni = [];

        foreach (array_keys($data) as $colonna) {
            $assegnazioni[] = $colonna . ' = :' . $colonna;
        }

        $data['id'] = $id;

        return Db::execute(
            'UPDATE {{' . $this->table . '}} SET '
            . implode(', ', $assegnazioni)
            . ' WHERE id = :id',
            $data
        );
    }

    /**
     * Elimina una riga e restituisce il numero di righe eliminate.
     *
     * @param  int $id
     * @return int
     */
    public function delete(int $id): int
    {
        return Db::execute(
            'DELETE FROM {{' . $this->table . '}} WHERE id = :id',
            ['id' => $id]
        );
    }

    // ==========================================================
    // COSTRUZIONE DELLE QUERY
    // ==========================================================

    /**
     * Trattiene solo le colonne dichiarate in $fillable.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function filter(array $data): array
    {
        return array_intersect_key($data, array_flip($this->fillable));
    }

    /**
     * Compone la clausola WHERE a partire da una mappa di uguaglianze.
     *
     * Un valore null diventa "IS NULL": scriverlo come "= NULL"
     * darebbe sempre esito negativo, che non e' mai quello che si
     * intende.
     *
     * @param  array<string, mixed> $where
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildWhere(array $where): array
    {
        if ($where === []) {
            return ['', []];
        }

        $condizioni = [];
        $params = [];

        foreach ($where as $colonna => $valore) {
            $this->assertColumn($colonna);

            if ($valore === null) {
                $condizioni[] = $colonna . ' IS NULL';
                continue;
            }

            $condizioni[] = $colonna . ' = :' . $colonna;
            $params[$colonna] = $valore;
        }

        return [' WHERE ' . implode(' AND ', $condizioni), $params];
    }

    /**
     * Compone la clausola ORDER BY.
     *
     * Accetta un solo criterio, nella forma "colonna ASC" oppure
     * "colonna DESC". Il formato e' verificato con un'espressione
     * chiusa che non ammette virgole, parentesi, spazi multipli ne'
     * funzioni: un ordinamento su piu' colonne o con espressioni
     * appartiene a una query scritta per esteso nel Model concreto.
     *
     * @param  string|null $orderBy
     * @return string
     *
     * @throws LogicException Se il formato non e' riconosciuto
     */
    private function buildOrder(?string $orderBy): string
    {
        if ($orderBy === null || $orderBy === '') {
            return '';
        }

        if (preg_match('/^[a-z_][a-z0-9_]* (ASC|DESC)$/i', $orderBy) !== 1) {
            throw new LogicException(
                static::class . ': ordinamento non valido "' . $orderBy . '". '
                . 'Formato atteso: "colonna ASC" oppure "colonna DESC".'
            );
        }

        return ' ORDER BY ' . $orderBy;
    }

    /**
     * Verifica che un nome di colonna sia utilizzabile in una query.
     *
     * I nomi delle colonne finiscono nell'SQL senza passare da un
     * prepared statement, esattamente come i nomi di tabella: solo i
     * valori sono parametrizzati. Finche' le chiavi arrivano dal
     * codice sorgente il rischio e' nullo, ma un findBy($_POST)
     * scritto per distrazione diventerebbe un'iniezione. Il controllo
     * costa nulla e chiude la porta.
     *
     * @param  string $colonna
     * @return void
     *
     * @throws LogicException Se il nome non e' ammissibile
     */
    private function assertColumn(string $colonna): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $colonna) !== 1) {
            throw new LogicException(
                static::class . ': nome di colonna non ammesso "' . $colonna . '".'
            );
        }
    }
}
