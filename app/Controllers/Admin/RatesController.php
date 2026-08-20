<?php

/**
 * SW Booking - Gestione prezzi
 *
 * ==============================================================
 * UN PREZZO, PIU' PERIODI
 * ==============================================================
 *
 * L'amministratore pensa "80 euro, in questi tre periodi", non "tre
 * tariffe da 80 euro". Il pannello segue quel pensiero: il prezzo si
 * scrive una volta, i periodi si aggiungono sotto.
 *
 * Nel database ogni periodo resta una riga di rates, esattamente
 * come prima. group_id le tiene insieme, e PricingService continua a
 * leggerle una per una senza sapere che i gruppi esistono: la regola
 * di precedenza non e' cambiata.
 *
 * ==============================================================
 * FINESTRA DI MODIFICA
 * ==============================================================
 *
 * Da oggi a un anno, ricalcolata a ogni richiesta. Oltre non si
 * scrive: un listino a due anni si rifa' comunque prima di
 * pubblicarlo, e permetterlo riempirebbe il pannello di periodi che
 * nessuno rileggera'.
 *
 * @package SWB\Controllers\Admin
 */

declare(strict_types=1);

namespace SWB\Controllers\Admin;

use SWB\Controllers\Controller;
use SWB\Core\Db;
use SWB\Core\H;
use SWB\Core\Http;
use SWB\Core\Validator;
use SWB\Models\Apartment;
use SWB\Models\Rate;
use SWB\Services\CoverageService;
use Throwable;

defined('SWB') || exit;

final class RatesController extends Controller
{
    private const LIST = 'index.php?r=rates';

    private const PRIORITY_DEFAULT = 10;

    private const TINYINT_MAX = 255;

    /** Periodi accettati in un solo gruppo. */
    private const MAX_PERIODS = 40;

    protected bool $requiresAuth = true;

    protected string $layout = 'admin';

    private Rate $rates;
    private Apartment $apartments;

    public function __construct()
    {
        parent::__construct();

        $this->rates = new Rate();
        $this->apartments = new Apartment();
    }

    // ==========================================================
    // LETTURA
    // ==========================================================

    /**
     * Gruppi di prezzo di un appartamento.
     */
    public function index(): void
    {
        $appartamenti = $this->apartments->all([], 'sort_order ASC');

        if ($appartamenti === []) {
            $this->render('admin/rates/index', [
                'appartamenti' => [],
                'scelto'       => null,
                'gruppi'       => [],
                'vuoti'        => [],
            ]);

            return;
        }

        $scelto = $this->pickApartment($appartamenti, Http::int('apartment', 0));
        $id = (int) $scelto['id'];

        $this->render('admin/rates/index', [
            'appartamenti' => $appartamenti,
            'scelto'       => $scelto,
            'gruppi'       => $this->rates->groupsForApartment($id),
            // Informativo: non impedisce nulla, segnala soltanto.
            'vuoti'        => (new CoverageService())->gapsForApartment($id),
        ]);
    }

    /**
     * Modulo di un gruppo, nuovo o esistente.
     */
    public function form(): void
    {
        $appartamenti = $this->apartments->all([], 'sort_order ASC');

        if ($appartamenti === []) {
            $this->redirect(
                'index.php?r=apartments',
                'Crea prima un appartamento: un prezzo deve appartenere a un\'unita\'.',
                'warning'
            );
        }

        $apartmentId = $this->pickApartmentId($appartamenti, Http::int('apartment', 0));
        $groupId = Http::int('group', 0);

        $gruppo = null;

        if ($groupId > 0) {
            $gruppo = $this->findGroup($apartmentId, $groupId);

            if ($gruppo === null) {
                $this->redirect(self::LIST, 'Prezzo non trovato.', 'error');
            }
        }

        $this->render('admin/rates/form', [
            'appartamenti' => $appartamenti,
            'apartmentId'  => $apartmentId,
            'gruppo'       => $gruppo,
            'vecchi'       => [],
            'errori'       => [],
        ]);
    }

    // ==========================================================
    // SCRITTURA
    // ==========================================================

    /**
     * Salva un gruppo con tutti i suoi periodi.
     *
     * I periodi arrivano come due elenchi paralleli, date_start[] e
     * date_end[]: e' la forma piu' semplice che un modulo possa
     * produrre per un numero variabile di righe.
     */
    public function save(): void
    {
        $this->requirePost();

        $apartmentId = Http::int('apartment_id', 0);
        $groupId = Http::int('group_id', 0);

        $apartamento = $apartmentId > 0 ? $this->apartments->find($apartmentId) : null;

        $campi = [
            'label'      => trim(Http::str('label')),
            'price'      => Http::float('price', 0.0),
            'min_nights' => Http::int('min_nights', 0),
            'priority'   => Http::int('priority', self::PRIORITY_DEFAULT),
            'is_active'  => Http::bool('is_active') ? 1 : 0,
        ];

        $v = Validator::make($campi, [
            'label'      => 'Il nome del prezzo',
            'price'      => 'Il prezzo',
            'min_nights' => 'Il soggiorno minimo',
            'priority'   => 'La priorita\'',
        ])
            ->required('label')->minLen('label', 2)->maxLen('label', 80)
            ->numeric('price')
            ->intBetween('priority', 0, self::TINYINT_MAX);

        if ($apartamento === null) {
            $v->addFailure('apartment_id', 'Seleziona un appartamento esistente.');
        }

        if ($campi['price'] <= 0) {
            $v->addFailure('price', 'Il prezzo deve essere maggiore di zero.');
        }

        if ($campi['min_nights'] < 0 || $campi['min_nights'] > self::TINYINT_MAX) {
            $v->addFailure('min_nights', 'Il soggiorno minimo non e\' valido.');
        }

        [$periodi, $erroriPeriodi] = $this->readPeriods();

        foreach ($erroriPeriodi as $chiave => $messaggio) {
            $v->addFailure($chiave, $messaggio);
        }

        if ($v->fails()) {
            $this->render('admin/rates/form', [
                'appartamenti' => $this->apartments->all([], 'sort_order ASC'),
                'apartmentId'  => $apartmentId,
                'gruppo'       => $groupId > 0 ? $this->findGroup($apartmentId, $groupId) : null,
                'vecchi'       => $campi + ['periods' => $periodi, 'group_id' => $groupId],
                'errori'       => $v->errors(),
            ]);

            return;
        }

        // Zero significa "nessun minimo proprio": la colonna resta
        // NULL, che e' come PricingService distingue i due casi.
        $campi['min_nights'] = $campi['min_nights'] > 0 ? $campi['min_nights'] : null;

        try {
            $this->writeGroup($apartmentId, $groupId, $campi, $periodi);
        } catch (Throwable $e) {
            $this->render('admin/rates/form', [
                'appartamenti' => $this->apartments->all([], 'sort_order ASC'),
                'apartmentId'  => $apartmentId,
                'gruppo'       => null,
                'vecchi'       => $campi + ['periods' => $periodi, 'group_id' => $groupId],
                'errori'       => ['label' => 'Salvataggio non riuscito: ' . $e->getMessage()],
            ]);

            return;
        }

        $quanti = count($periodi);

        $this->redirect(
            self::LIST . '&apartment=' . $apartmentId,
            ($groupId > 0 ? 'Prezzo aggiornato' : 'Prezzo creato')
            . ': ' . $quanti . ($quanti === 1 ? ' periodo.' : ' periodi.')
        );
    }

    /**
     * Inverte lo stato di pubblicazione di un gruppo.
     */
    public function toggle(): void
    {
        $this->requirePost();

        $apartmentId = Http::int('apartment', 0);
        $groupId = Http::int('group', 0);

        $gruppo = $this->findGroup($apartmentId, $groupId);

        if ($gruppo === null) {
            $this->redirect(self::LIST, 'Prezzo non trovato.', 'error');
        }

        $attivo = (int) $gruppo['is_active'] === 1;

        $this->rates->updateGroup($apartmentId, $groupId, [
            'label'      => $gruppo['label'],
            'price'      => $gruppo['price'],
            'min_nights' => $gruppo['min_nights'],
            'priority'   => $gruppo['priority'],
            'is_active'  => $attivo ? 0 : 1,
        ]);

        $this->redirect(
            self::LIST . '&apartment=' . $apartmentId,
            $attivo
                ? 'Prezzo sospeso: non viene piu\' applicato ai preventivi.'
                : 'Prezzo riattivato.'
        );
    }

    /**
     * Elimina un gruppo e tutti i suoi periodi.
     */
    public function delete(): void
    {
        $this->requirePost();

        $apartmentId = Http::int('apartment', 0);
        $groupId = Http::int('group', 0);

        $gruppo = $this->findGroup($apartmentId, $groupId);

        if ($gruppo === null) {
            $this->redirect(self::LIST, 'Prezzo non trovato.', 'error');
        }

        $this->rates->deleteGroup($apartmentId, $groupId);

        $this->redirect(
            self::LIST . '&apartment=' . $apartmentId,
            'Prezzo "' . $gruppo['label'] . '" eliminato con tutti i suoi periodi.'
        );
    }

    // ==========================================================
    // PERIODI
    // ==========================================================

    /**
     * Legge e verifica i periodi inviati.
     *
     * @return array{0: array<int, array<string, string>>, 1: array<string, string>}
     */
    private function readPeriods(): array
    {
        $inizi = Http::arr('date_start');
        $fini = Http::arr('date_end');

        $periodi = [];
        $errori = [];

        $daOggi = CoverageService::windowStart();
        $aUnAnno = CoverageService::windowEnd();

        foreach ($inizi as $i => $inizio) {
            $inizio = trim((string) $inizio);
            $fine = trim((string) ($fini[$i] ?? ''));

            // Una riga lasciata vuota non e' un errore: e' una riga
            // aggiunta e poi non compilata.
            if ($inizio === '' && $fine === '') {
                continue;
            }

            $n = count($periodi) + 1;

            if (!H::validDate($inizio) || !H::validDate($fine)) {
                $errori['periods'] = 'Il periodo ' . $n . ' ha date non valide.';

                continue;
            }

            if ($fine < $inizio) {
                $errori['periods'] = 'Nel periodo ' . $n
                    . ' la data di fine precede quella di inizio.';

                continue;
            }

            if ($inizio < $daOggi || $fine > $aUnAnno) {
                $errori['periods'] = 'Il periodo ' . $n . ' e\' fuori dall\'intervallo '
                    . 'modificabile (' . H::formatDate($daOggi) . ' - '
                    . H::formatDate($aUnAnno) . ').';

                continue;
            }

            $periodi[] = ['date_start' => $inizio, 'date_end' => $fine];
        }

        if ($periodi === []) {
            $errori['periods'] = 'Indica almeno un periodo per questo prezzo.';
        }

        if (count($periodi) > self::MAX_PERIODS) {
            $errori['periods'] = 'Un prezzo puo\' avere al massimo '
                . self::MAX_PERIODS . ' periodi.';
        }

        // Due periodi dello stesso prezzo che si sovrappongono sono
        // una svista: darebbero righe identiche sulle stesse notti.
        foreach ($periodi as $i => $a) {
            foreach (array_slice($periodi, $i + 1) as $b) {
                if ($a['date_start'] <= $b['date_end'] && $a['date_end'] >= $b['date_start']) {
                    $errori['periods'] = 'Due periodi di questo prezzo si sovrappongono: '
                        . H::formatDate($a['date_start']) . ' - ' . H::formatDate($a['date_end'])
                        . ' e ' . H::formatDate($b['date_start']) . ' - '
                        . H::formatDate($b['date_end']) . '.';

                    break 2;
                }
            }
        }

        return [$periodi, $errori];
    }

    /**
     * Scrive un gruppo: proprieta' comuni e periodi.
     *
     * I periodi vengono riscritti da capo dentro una transazione.
     * Confrontare gli esistenti con gli inviati per capire quali
     * aggiornare richiederebbe piu' codice di quello che risparmia,
     * e un aggiornamento a meta' lascerebbe un listino incoerente.
     *
     * @param  array<string, mixed>              $campi
     * @param  array<int, array<string, string>> $periodi
     * @return int Identificativo del gruppo
     */
    private function writeGroup(int $apartmentId, int $groupId, array $campi, array $periodi): int
    {
        Db::begin();

        try {
            if ($groupId > 0) {
                $this->rates->deleteGroup($apartmentId, $groupId);
            } else {
                $groupId = $this->rates->nextGroupId($apartmentId);
            }

            foreach ($periodi as $p) {
                $this->rates->insert([
                    'apartment_id' => $apartmentId,
                    'group_id'     => $groupId,
                    'label'        => $campi['label'],
                    'date_start'   => $p['date_start'],
                    'date_end'     => $p['date_end'],
                    'price'        => $campi['price'],
                    'min_nights'   => $campi['min_nights'],
                    'priority'     => $campi['priority'],
                    'is_active'    => $campi['is_active'],
                ]);
            }

            Db::commit();
        } catch (Throwable $e) {
            if (Db::inTransaction()) {
                Db::rollback();
            }

            throw $e;
        }

        return $groupId;
    }

    // ==========================================================
    // SUPPORTO
    // ==========================================================

    /**
     * @return array<string, mixed>|null
     */
    private function findGroup(int $apartmentId, int $groupId): ?array
    {
        foreach ($this->rates->groupsForApartment($apartmentId) as $g) {
            if ($g['group_id'] === $groupId) {
                return $g;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>> $appartamenti
     * @return array<string, mixed>
     */
    private function pickApartment(array $appartamenti, int $richiesto): array
    {
        foreach ($appartamenti as $a) {
            if ((int) $a['id'] === $richiesto) {
                return $a;
            }
        }

        return $appartamenti[0];
    }

    /**
     * @param array<int, array<string, mixed>> $appartamenti
     */
    private function pickApartmentId(array $appartamenti, int $richiesto): int
    {
        return (int) $this->pickApartment($appartamenti, $richiesto)['id'];
    }
}
