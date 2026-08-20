<?php

/**
 * SW Booking - Validazione
 *
 * Lavora esclusivamente sui dati che riceve. Non conosce HTTP, non
 * conosce la sessione, non conosce il database, non conosce il
 * dominio delle prenotazioni.
 *
 * Non esistono, e non devono esistere, metodi come Validator::post(),
 * Validator::request() o Validator::csrf(): quei dati li legge Http e
 * li passa a questa classe.
 *
 * Lo stesso codice vale quindi per un modulo HTML, un endpoint JSON,
 * un'importazione da file o una verifica da riga di comando.
 *
 *     $v = Validator::make($_dati, ['checkin' => 'Data di arrivo'])
 *         ->required('customer_name')->maxLen('customer_name', 120)
 *         ->required('customer_email')->email('customer_email')
 *         ->required('checkin')->date('checkin')->notPast('checkin')
 *         ->required('checkout')->date('checkout')
 *         ->after('checkout', 'checkin')
 *         ->intBetween('guests', 1, 6);
 *
 *     if ($v->fails()) {
 *         return $v->errors();
 *     }
 *
 * ==============================================================
 * DUE COMPORTAMENTI DA CONOSCERE
 * ==============================================================
 *
 * 1. Un campo che ha gia' un errore viene saltato dalle regole
 *    successive. Senza, un indirizzo di posta vuoto produrrebbe sia
 *    "obbligatorio" sia "non valido", e l'utente leggerebbe due
 *    messaggi per un solo problema.
 *
 * 2. Un campo assente o vuoto supera tutte le regole tranne
 *    required(). Un campo facoltativo lasciato in bianco e' valido:
 *    e' required() a decidere se puo' mancare, non le altre regole.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

defined('SWB') || exit;

final class Validator
{
    /**
     * Dati da verificare.
     *
     * @var array<string, mixed>
     */
    private array $data;

    /**
     * Nomi leggibili dei campi, usati nei messaggi.
     *
     * @var array<string, string>
     */
    private array $labels;

    /**
     * Errori raccolti, nell'ordine in cui si sono presentati.
     *
     * @var array<string, string>
     */
    private array $errors = [];

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $labels Campo => nome leggibile
     */
    private function __construct(array $data, array $labels)
    {
        $this->data = $data;
        $this->labels = $labels;
    }

    /**
     * Crea una verifica.
     *
     * Metodo statico e non costruttore pubblico perche' permette di
     * concatenare senza parentesi aggiuntive:
     *
     *     Validator::make($d)->required('x')      invece di
     *     (new Validator($d))->required('x')
     *
     * @param array<string, mixed>  $data
     * @param array<string, string> $labels
     */
    public static function make(array $data, array $labels = []): self
    {
        return new self($data, $labels);
    }

    // ==========================================================
    // ESITO
    // ==========================================================

    /**
     * Indica se almeno una regola non e' stata rispettata.
     */
    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /**
     * Errori raccolti: un solo messaggio per campo.
     *
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Primo errore, oppure null.
     *
     * Serve dove c'e' spazio per un solo messaggio, come nelle
     * risposte JSON.
     */
    public function firstError(): ?string
    {
        foreach ($this->errors as $messaggio) {
            return $messaggio;
        }

        return null;
    }

    // ==========================================================
    // REGOLE
    // ==========================================================

    /**
     * Il campo deve essere presente e non vuoto.
     *
     * Lo zero e' un valore valido: "0" e 0 non sono "vuoto".
     */
    public function required(string $field): self
    {
        if ($this->skip($field)) {
            return $this;
        }

        $valore = $this->data[$field] ?? null;

        if ($valore === null || $valore === '' || $valore === []) {
            return $this->addError($field, 'e\' obbligatorio');
        }

        return $this;
    }

    /**
     * Lunghezza minima, in caratteri.
     */
    public function minLen(string $field, int $length): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        if (mb_strlen($this->text($field)) < $length) {
            return $this->addError($field, 'deve contenere almeno ' . $length . ' caratteri');
        }

        return $this;
    }

    /**
     * Lunghezza massima, in caratteri.
     */
    public function maxLen(string $field, int $length): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        if (mb_strlen($this->text($field)) > $length) {
            return $this->addError($field, 'non puo\' superare ' . $length . ' caratteri');
        }

        return $this;
    }

    /**
     * Indirizzo di posta elettronica valido.
     */
    public function email(string $field): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        if (filter_var($this->text($field), FILTER_VALIDATE_EMAIL) === false) {
            return $this->addError($field, 'non e\' un indirizzo valido');
        }

        return $this;
    }

    /**
     * Numero intero.
     */
    public function integer(string $field): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        if (filter_var($this->text($field), FILTER_VALIDATE_INT) === false) {
            return $this->addError($field, 'deve essere un numero intero');
        }

        return $this;
    }

    /**
     * Numero, anche con decimali.
     */
    public function numeric(string $field): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        if (!is_numeric(str_replace(',', '.', $this->text($field)))) {
            return $this->addError($field, 'deve essere un numero');
        }

        return $this;
    }

    /**
     * Numero intero compreso fra due estremi, inclusi.
     */
    public function intBetween(string $field, int $min, int $max): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        $this->integer($field);

        if (isset($this->errors[$field])) {
            return $this;
        }

        $valore = (int) $this->text($field);

        if ($valore < $min || $valore > $max) {
            return $this->addError($field, 'deve essere compreso fra ' . $min . ' e ' . $max);
        }

        return $this;
    }

    /**
     * Numero non negativo, anche con decimali.
     */
    public function notNegative(string $field): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        $this->numeric($field);

        if (isset($this->errors[$field])) {
            return $this;
        }

        if ((float) str_replace(',', '.', $this->text($field)) < 0) {
            return $this->addError($field, 'non puo\' essere negativo');
        }

        return $this;
    }

    /**
     * Data reale in formato AAAA-MM-GG.
     */
    public function date(string $field): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        if (!H::validDate($this->text($field))) {
            return $this->addError($field, 'non e\' una data valida');
        }

        return $this;
    }

    /**
     * Orario in formato HH:MM.
     */
    public function time(string $field): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        if (preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $this->text($field)) !== 1) {
            return $this->addError($field, 'non e\' un orario valido (formato 14:30)');
        }

        return $this;
    }

    /**
     * La data deve essere successiva a quella di un altro campo.
     *
     * Il confronto e' fra stringhe: nel formato AAAA-MM-GG l'ordine
     * alfabetico coincide con quello cronologico.
     */
    public function after(string $field, string $otherField): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        $valore = $this->text($field);
        $altro = $this->text($otherField);

        if (!H::validDate($valore) || !H::validDate($altro)) {
            return $this;
        }

        if ($valore <= $altro) {
            return $this->addError(
                $field,
                'deve essere successiva a ' . $this->label($otherField)
            );
        }

        return $this;
    }

    /**
     * La data non deve essere anteriore a oggi.
     *
     * Oggi e' ammesso: un arrivo in giornata deve restare possibile.
     */
    public function notPast(string $field): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        $valore = $this->text($field);

        if (H::validDate($valore) && H::isPast($valore)) {
            return $this->addError($field, 'non puo\' essere una data passata');
        }

        return $this;
    }

    /**
     * Il valore deve appartenere a un elenco chiuso.
     *
     * @param array<int, string> $allowed
     */
    public function in(string $field, array $allowed): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        if (!in_array($this->text($field), $allowed, true)) {
            return $this->addError($field, 'contiene un valore non ammesso');
        }

        return $this;
    }

    /**
     * Forma utilizzabile in un indirizzo: minuscole, cifre, trattini.
     */
    public function slug(string $field): self
    {
        if ($this->skipEmpty($field)) {
            return $this;
        }

        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $this->text($field)) !== 1) {
            return $this->addError(
                $field,
                'puo\' contenere solo lettere minuscole, cifre e trattini'
            );
        }

        return $this;
    }

    /**
     * Registra un errore deciso da chi chiama.
     *
     * Serve alle verifiche che questa classe non puo' conoscere,
     * come l'unicita' di un valore nel database: il controllo lo fa
     * il chiamante, l'errore si raccoglie qui insieme agli altri.
     */
    public function addFailure(string $field, string $message): self
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }

        return $this;
    }

    // ==========================================================
    // SUPPORTO
    // ==========================================================

    /**
     * Indica se il campo ha gia' un errore.
     */
    private function skip(string $field): bool
    {
        return isset($this->errors[$field]);
    }

    /**
     * Indica se la regola va saltata: campo gia' in errore, oppure
     * assente o vuoto.
     *
     * Un campo facoltativo lasciato in bianco e' valido: e' required()
     * a stabilire se puo' mancare.
     */
    private function skipEmpty(string $field): bool
    {
        if ($this->skip($field)) {
            return true;
        }

        $valore = $this->data[$field] ?? null;

        return $valore === null || $valore === '' || $valore === [];
    }

    /**
     * Valore del campo come stringa.
     */
    private function text(string $field): string
    {
        $valore = $this->data[$field] ?? '';

        return is_scalar($valore) ? trim((string) $valore) : '';
    }

    /**
     * Nome leggibile del campo.
     *
     * Senza un'etichetta esplicita si usa il nome della colonna con i
     * trattini bassi sostituiti da spazi: "customer_name" diventa
     * "Customer name", che non e' bello ma resta comprensibile e
     * segnala che manca un'etichetta.
     */
    private function label(string $field): string
    {
        if (isset($this->labels[$field])) {
            return $this->labels[$field];
        }

        return ucfirst(str_replace('_', ' ', $field));
    }

    /**
     * Registra un errore componendo il messaggio.
     *
     * I messaggi sono in italiano dentro questa classe. Quando
     * arrivera' il supporto multilingua, che e' una delle decisioni
     * ancora aperte, verranno spostati in Lang/ e le regole non
     * cambieranno.
     */
    private function addError(string $field, string $problem): self
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $this->label($field) . ' ' . $problem . '.';
        }

        return $this;
    }
}
