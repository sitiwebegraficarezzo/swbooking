<?php

/**
 * SW Booking - Chiusure
 *
 * Periodi in cui un appartamento non si vende: manutenzione, uso
 * personale, stagione chiusa.
 *
 * ==============================================================
 * UNA CHIUSURA NON E' UN PREZZO ZERO
 * ==============================================================
 *
 * Rappresentare una chiusura con una tariffa a zero funzionerebbe
 * per sbaglio - il calendario mostrerebbe comunque le date come non
 * prenotabili - ma confonderebbe due cose diverse: "non lo vendo" e
 * "non ho ancora deciso il prezzo".
 *
 * Le chiusure vivono in blocked_periods, che AvailabilityService
 * legge gia' fra le fonti di occupazione. Questo controller non
 * tocca la disponibilita': scrive righe, e la decisione resta di
 * chi la possiede (SPECIFICHE.md par. 1.2).
 *
 * ==============================================================
 * date_end E' ESCLUSIVO
 * ==============================================================
 *
 * Come il checkout. L'amministratore pero' pensa in giorni chiusi -
 * "dal 24 al 31 dicembre" - quindi il modulo mostra l'ultimo giorno
 * chiuso e la conversione avviene qui, in un punto solo.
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
use SWB\Models\BlockedPeriod;
use SWB\Services\CoverageService;
use Throwable;

defined('SWB') || exit;

final class BlockedController extends Controller
{
    private const LIST = 'index.php?r=blocked';

    /** Chiusure inviabili in una sola volta. */
    private const MAX_PERIODS = 40;

    protected bool $requiresAuth = true;

    protected string $layout = 'admin';

    private BlockedPeriod $blocked;
    private Apartment $apartments;

    public function __construct()
    {
        parent::__construct();

        $this->blocked = new BlockedPeriod();
        $this->apartments = new Apartment();
    }

    /**
     * Chiusure di un appartamento.
     */
    public function index(): void
    {
        $appartamenti = $this->apartments->all([], 'sort_order ASC');

        if ($appartamenti === []) {
            $this->render('admin/blocked/index', [
                'appartamenti' => [],
                'scelto'       => null,
                'chiusure'     => [],
            ]);

            return;
        }

        $scelto = $this->pickApartment($appartamenti, Http::int('apartment', 0));

        $this->render('admin/blocked/index', [
            'appartamenti' => $appartamenti,
            'scelto'       => $scelto,
            'chiusure'     => $this->blocked->forApartment((int) $scelto['id']),
        ]);
    }

    /**
     * Aggiunge una o piu' chiusure.
     *
     * Piu' periodi in un solo invio: chi chiude tre settimane sparse
     * nell'anno le scrive tutte insieme, come per i prezzi.
     */
    public function save(): void
    {
        $this->requirePost();

        $apartmentId = Http::int('apartment_id', 0);
        $apartamento = $apartmentId > 0 ? $this->apartments->find($apartmentId) : null;

        $motivo = trim(Http::str('reason'));

        $v = Validator::make(['reason' => $motivo], ['reason' => 'La nota'])
            ->maxLen('reason', 180);

        if ($apartamento === null) {
            $v->addFailure('apartment_id', 'Seleziona un appartamento esistente.');
        }

        [$periodi, $errori] = $this->readPeriods();

        foreach ($errori as $chiave => $messaggio) {
            $v->addFailure($chiave, $messaggio);
        }

        if ($v->fails()) {
            $this->redirect(
                self::LIST . '&apartment=' . $apartmentId,
                $v->firstError(),
                'error'
            );
        }

        try {
            Db::begin();

            foreach ($periodi as $p) {
                $this->blocked->insert([
                    'apartment_id' => $apartmentId,
                    'date_start'   => $p['date_start'],
                    // Da ultimo giorno chiuso a primo giorno libero:
                    // la conversione avviene solo qui.
                    'date_end'     => H::addDays($p['date_end'], 1),
                    'reason'       => $motivo,
                ]);
            }

            Db::commit();
        } catch (Throwable $e) {
            if (Db::inTransaction()) {
                Db::rollback();
            }

            $this->redirect(
                self::LIST . '&apartment=' . $apartmentId,
                'Salvataggio non riuscito: ' . $e->getMessage(),
                'error'
            );
        }

        $quanti = count($periodi);

        $this->redirect(
            self::LIST . '&apartment=' . $apartmentId,
            $quanti === 1
                ? 'Chiusura aggiunta: quelle date non sono piu\' prenotabili.'
                : $quanti . ' chiusure aggiunte: quelle date non sono piu\' prenotabili.'
        );
    }

    /**
     * Elimina una chiusura.
     *
     * Le date tornano prenotabili immediatamente, se hanno un prezzo.
     */
    public function delete(): void
    {
        $this->requirePost();

        $id = Http::int('id', 0);
        $chiusura = $this->blocked->find($id);

        if ($chiusura === null) {
            $this->redirect(self::LIST, 'Chiusura non trovata.', 'error');
        }

        // Le chiusure importate da Google non si eliminano da qui:
        // tornerebbero alla sincronizzazione successiva, e
        // l'amministratore le vedrebbe riapparire senza capire
        // perche'.
        if ((string) ($chiusura['source'] ?? 'manual') !== 'manual') {
            $this->redirect(
                self::LIST . '&apartment=' . (int) $chiusura['apartment_id'],
                'Questa chiusura arriva da Google Calendar: eliminala dall\'evento originale.',
                'warning'
            );
        }

        $this->blocked->delete($id);

        $this->redirect(
            self::LIST . '&apartment=' . (int) $chiusura['apartment_id'],
            'Chiusura rimossa: le date sono di nuovo prenotabili.'
        );
    }

    // ==========================================================
    // PERIODI
    // ==========================================================

    /**
     * Legge e verifica le chiusure inviate.
     *
     * Le date arrivano come giorni chiusi, estremi compresi: e' come
     * l'amministratore le pensa.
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

            if ($inizio === '' && $fine === '') {
                continue;
            }

            $n = count($periodi) + 1;

            if (!H::validDate($inizio) || !H::validDate($fine)) {
                $errori['periods'] = 'La chiusura ' . $n . ' ha date non valide.';

                continue;
            }

            if ($fine < $inizio) {
                $errori['periods'] = 'Nella chiusura ' . $n
                    . ' la data di fine precede quella di inizio.';

                continue;
            }

            if ($inizio < $daOggi || $fine > $aUnAnno) {
                $errori['periods'] = 'La chiusura ' . $n . ' e\' fuori dall\'intervallo '
                    . 'modificabile (' . H::formatDate($daOggi) . ' - '
                    . H::formatDate($aUnAnno) . ').';

                continue;
            }

            $periodi[] = ['date_start' => $inizio, 'date_end' => $fine];
        }

        if ($periodi === []) {
            $errori['periods'] = 'Indica almeno una chiusura.';
        }

        if (count($periodi) > self::MAX_PERIODS) {
            $errori['periods'] = 'Puoi aggiungere al massimo '
                . self::MAX_PERIODS . ' chiusure per volta.';
        }

        return [$periodi, $errori];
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
}
