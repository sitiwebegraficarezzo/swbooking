<?php

/**
 * SW Booking - Gestione appartamenti
 *
 * Elenco, creazione, modifica, attivazione, ordinamento ed
 * eliminazione delle unita' prenotabili.
 *
 * ==============================================================
 * L'IDENTIFICATIVO E' IL CONTRATTO CON L'EMBED
 * ==============================================================
 *
 * L'id di ogni appartamento e' cio' che la pagina ospite passa a
 * embed.php per mostrare il calendario di quella sola unita'.
 * L'elenco lo mostra in chiaro accanto a ogni riga, con la riga di
 * codice pronta da copiare: e' l'informazione che serve a chi
 * costruisce il sito, e cercarla nel database non e' accettabile
 * (SPECIFICHE.md par. 3.6).
 *
 * ==============================================================
 * IL SOGGIORNO MINIMO
 * ==============================================================
 *
 * min_nights e' configurabile per appartamento. PricingService lo
 * legge gia' e lo compone con il minimo generale e con quello di
 * un'eventuale tariffa, secondo la regola documentata in
 * SPECIFICHE.md par. 6.2:
 *
 *     minimo = max(globale, tariffa ?? appartamento)
 *
 * Qui si scrive soltanto il valore dell'unita': la regola di
 * composizione resta di chi la possiede.
 *
 * ==============================================================
 * LO SLUG
 * ==============================================================
 *
 * Generato dal nome quando l'amministratore lo lascia vuoto,
 * normalizzato in ogni caso, e reso univoco aggiungendo un suffisso
 * numerico. Resta modificabile a mano: chi ha un indirizzo gia'
 * indicizzato non deve perderlo perche' ha corretto un nome.
 *
 * @package SWB\Controllers\Admin
 */

declare(strict_types=1);

namespace SWB\Controllers\Admin;

use SWB\Controllers\Controller;
use SWB\Core\H;
use SWB\Core\Http;
use SWB\Core\Validator;
use SWB\Models\Apartment;
use SWB\Services\GoogleClient;

defined('SWB') || exit;

final class ApartmentsController extends Controller
{
    /** Pagina a cui si torna dopo ogni scrittura. */
    private const LIST = 'index.php?r=apartments';

    /** Oltre questa soglia lo slug generato smette di cercare. */
    private const SLUG_MAX_TRIES = 100;

    /**
     * Notti minime proposte a un appartamento nuovo.
     *
     * Tre e' il valore che copre la maggior parte delle strutture
     * ricettive brevi: chi vuole accettare anche una notte lo abbassa,
     * ma il caso frequente non deve richiedere una modifica.
     */
    private const MIN_NIGHTS_DEFAULT = 3;

    /**
     * Tetto del soggiorno minimo.
     *
     * Non e' una regola di prodotto ma il limite della colonna, che e'
     * TINYINT UNSIGNED: oltre 255 il valore verrebbe troncato dal
     * database senza avvisare. Meglio rifiutarlo con un messaggio.
     */
    private const MIN_NIGHTS_MAX = 255;

    protected bool $requiresAuth = true;

    protected string $layout = 'admin';

    private Apartment $apartments;

    public function __construct()
    {
        parent::__construct();

        $this->apartments = new Apartment();
    }

    // ==========================================================
    // LETTURA
    // ==========================================================

    /**
     * Elenco completo, attivi e non, nell'ordine scelto.
     */
    public function index(): void
    {
        $this->render('admin/apartments/index', [
            'apartments' => $this->apartments->all([], 'sort_order ASC'),
            'gcalAttivo' => GoogleClient::isUsable(),
        ]);
    }

    /**
     * Modulo di creazione o di modifica.
     *
     * Un identificativo assente significa "nuovo": e' la stessa
     * pagina, con gli stessi campi e le stesse regole. Separarle
     * produrrebbe due moduli da tenere allineati a mano.
     */
    public function form(): void
    {
        $id = Http::int('id', 0);
        $apartment = null;

        if ($id > 0) {
            $apartment = $this->apartments->find($id);

            if ($apartment === null) {
                $this->redirect(self::LIST, 'Appartamento non trovato.', 'error');
            }
        }

        $this->render('admin/apartments/form', [
            'apartment'  => $apartment,
            'vecchi'     => [],
            'errori'     => [],
            'gcalAttivo' => GoogleClient::isUsable(),
        ]);
    }

    // ==========================================================
    // SCRITTURA
    // ==========================================================

    /**
     * Salva un appartamento, nuovo o esistente.
     */
    public function save(): void
    {
        $this->requirePost();

        $id = Http::int('id', 0);
        $esistente = $id > 0 ? $this->apartments->find($id) : null;

        if ($id > 0 && $esistente === null) {
            $this->redirect(self::LIST, 'Appartamento non trovato.', 'error');
        }

        $campi = [
            'name'       => trim(Http::str('name')),
            'slug'       => trim(Http::str('slug')),
            'max_guests' => Http::int('max_guests', 0),
            'min_nights' => Http::int('min_nights', self::MIN_NIGHTS_DEFAULT),
            'base_price' => Http::float('base_price', 0.0),
            'gcal_id'    => trim(Http::str('gcal_id')),
            'is_active'  => Http::bool('is_active') ? 1 : 0,
        ];

        $v = Validator::make($campi, [
            'name'       => 'Il nome',
            'slug'       => 'L\'indirizzo',
            'max_guests' => 'Il numero massimo di ospiti',
            'min_nights' => 'Il soggiorno minimo',
            'base_price' => 'Il prezzo base',
            'gcal_id'    => 'L\'identificativo del calendario',
        ])
            ->required('name')->minLen('name', 2)->maxLen('name', 120)
            ->intBetween('max_guests', 1, 50)
            ->intBetween('min_nights', 1, self::MIN_NIGHTS_MAX)
            ->notNegative('base_price')
            ->maxLen('gcal_id', 190);

        // Lo slug si normalizza sempre, anche quando l'amministratore
        // lo ha scritto a mano: un indirizzo con spazi o accenti non
        // e' utilizzabile, e correggerlo in silenzio e' preferibile a
        // rifiutare il salvataggio per un dettaglio tecnico.
        $campi['slug'] = $this->resolveSlug($campi['slug'], $campi['name'], $id ?: null);

        if ($campi['slug'] === '') {
            $v->addFailure('slug', 'Non e\' stato possibile ricavare un indirizzo dal nome.');
        }

        if ($v->fails()) {
            $this->render('admin/apartments/form', [
                'apartment'  => $esistente,
                'vecchi'     => $campi,
                'errori'     => $v->errors(),
                'gcalAttivo' => GoogleClient::isUsable(),
            ]);

            return;
        }

        if ($esistente !== null) {
            $this->apartments->update($id, $campi);

            $this->redirect(self::LIST, 'Appartamento aggiornato.');
        }

        // Un nuovo appartamento va in fondo all'elenco: chi lo crea
        // decidera' dove spostarlo, ma non deve trovarselo in cima
        // senza averlo chiesto.
        $campi['sort_order'] = $this->apartments->nextSortOrder();

        $nuovo = $this->apartments->insert($campi);

        $this->redirect(
            self::LIST,
            'Appartamento creato. Il suo identificativo per l\'embed e\' ' . $nuovo . '.'
        );
    }

    /**
     * Inverte lo stato di pubblicazione.
     *
     * Disattivare e' l'alternativa non distruttiva all'eliminazione:
     * l'unita' sparisce dal pubblico e dall'embed, ma resta con i
     * suoi prezzi e la sua storia.
     */
    public function toggle(): void
    {
        $this->requirePost();

        $id = Http::int('id', 0);
        $apartment = $this->apartments->find($id);

        if ($apartment === null) {
            $this->redirect(self::LIST, 'Appartamento non trovato.', 'error');
        }

        $attivo = (int) $apartment['is_active'] === 1;

        $this->apartments->update($id, ['is_active' => $attivo ? 0 : 1]);

        $this->redirect(
            self::LIST,
            $attivo
                ? 'Appartamento disattivato: non e\' piu\' visibile al pubblico.'
                : 'Appartamento attivato.'
        );
    }

    /**
     * Elimina un appartamento.
     *
     * NELLA 0.1 l'eliminazione e' sempre consentita, perche' non
     * esistono ancora prenotazioni. Dalla 0.2 va rifiutata quando
     * l'unita' ne ha: lo schema lo impedisce gia' con ON DELETE
     * RESTRICT, ma un errore SQL non e' un messaggio utile, e il
     * controllo va fatto prima - dove nascera' il modello Booking.
     * Vedi i vincoli della 0.2 nelle note di progetto.
     *
     * Prezzi e blocchi collegati vengono rimossi dal database con
     * ON DELETE CASCADE: appartengono all'unita' e senza di essa non
     * significano nulla.
     */
    public function delete(): void
    {
        $this->requirePost();

        $id = Http::int('id', 0);
        $apartment = $this->apartments->find($id);

        if ($apartment === null) {
            $this->redirect(self::LIST, 'Appartamento non trovato.', 'error');
        }

        $this->apartments->delete($id);

        $this->redirect(
            self::LIST,
            'Appartamento "' . $apartment['name'] . '" eliminato, con i suoi prezzi e blocchi.'
        );
    }

    /**
     * Riordina l'elenco.
     *
     * Riceve gli identificativi nell'ordine voluto. Il modello li
     * applica con una sola istruzione: un ordinamento a meta' non
     * puo' esistere.
     */
    public function sort(): void
    {
        $this->requirePost();

        $ids = Http::arr('ids');

        if ($ids === []) {
            $this->redirect(self::LIST, 'Nessun ordine da applicare.', 'warning');
        }

        $this->apartments->reorder($ids);

        $this->redirect(self::LIST, 'Ordine aggiornato.');
    }

    // ==========================================================
    // SLUG
    // ==========================================================

    /**
     * Ricava uno slug valido e non ancora usato.
     *
     * Vuoto  -> generato dal nome
     * Scritto -> normalizzato comunque
     * Occupato -> suffisso numerico progressivo
     *
     * Compone due pezzi che gia' esistono e che da soli non bastano:
     * H::slug() normalizza ma non conosce il database, slugExists()
     * verifica ma non risolve il conflitto. La composizione sta qui
     * perche' e' il controller a conoscere l'intento dell'utente -
     * quale nome ha scritto, e se sta creando o modificando.
     */
    private function resolveSlug(string $richiesto, string $nome, ?int $exceptId): string
    {
        $base = H::slug($richiesto !== '' ? $richiesto : $nome);

        if ($base === '') {
            return '';
        }

        if (!$this->apartments->slugExists($base, $exceptId)) {
            return $base;
        }

        for ($n = 2; $n <= self::SLUG_MAX_TRIES; $n++) {
            $candidato = $base . '-' . $n;

            if (!$this->apartments->slugExists($candidato, $exceptId)) {
                return $candidato;
            }
        }

        // Cento omonimi sono un caso che nella pratica non si
        // verifica; se accade, un suffisso casuale evita comunque il
        // salvataggio fallito.
        return $base . '-' . bin2hex(random_bytes(3));
    }
}
