<?php

/**
 * SW Booking - Copertura del listino
 *
 * Trova gli intervalli in cui un appartamento non ha ne' una tariffa
 * attiva ne' una chiusura: date su cui nessuno ha deciso un prezzo.
 *
 * Il prezzo base NON conta come copertura. Con base_price a 80 quelle
 * notti si vendono comunque, ma all'importo predefinito invece che a
 * quello della stagione: e' un ripiego, non una scelta, ed e'
 * esattamente il caso che serve vedere - agosto venduto a tariffa di
 * bassa stagione perche' nessuno ha impostato il periodo.
 *
 * ==============================================================
 * E' SOLO INFORMATIVO
 * ==============================================================
 *
 * Non impedisce di salvare, di pubblicare, di mostrare il calendario
 * ne' di prenotare. Segnala e basta.
 *
 * La ragione: un buco di listino puo' essere voluto - un periodo che
 * il proprietario non ha ancora deciso come vendere - e trasformarlo
 * in un errore bloccante costringerebbe a riempire il calendario per
 * poter salvare una modifica che non c'entra nulla.
 *
 * ==============================================================
 * UN PERIODO CHIUSO NON E' UN PERIODO SENZA PREZZO
 * ==============================================================
 *
 * Chi chiude dal 15 al 30 novembre ha gia' deciso: quelle date non
 * si vendono, e chiedergli anche un prezzo sarebbe un avviso su un
 * problema che non esiste.
 *
 * ==============================================================
 * NON DECIDE LA DISPONIBILITA'
 * ==============================================================
 *
 * Legge le tariffe e le chiusure per confrontarle, ma non stabilisce
 * se una data sia prenotabile: quella domanda resta di
 * AvailabilityService (SPECIFICHE.md par. 1.15).
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\H;
use SWB\Models\Apartment;
use SWB\Models\BlockedPeriod;
use SWB\Models\Rate;

defined('SWB') || exit;

final class CoverageService
{
    /**
     * Quanto avanti si guarda, in giorni.
     *
     * E' la stessa finestra entro cui prezzi e chiusure possono
     * essere modificati: segnalare un buco oltre il limite in cui si
     * puo' intervenire sarebbe un avviso su cui non si puo' agire.
     */
    public const WINDOW_DAYS = 365;

    private Rate $rates;
    private BlockedPeriod $blocked;
    private Apartment $apartments;

    public function __construct()
    {
        $this->rates = new Rate();
        $this->blocked = new BlockedPeriod();
        $this->apartments = new Apartment();
    }

    /**
     * Prima data modificabile: oggi.
     */
    public static function windowStart(): string
    {
        return H::today();
    }

    /**
     * Ultima data modificabile: fra un anno.
     *
     * Calcolata a ogni chiamata, mai scritta nel codice: un limite
     * fisso diventerebbe sbagliato il giorno dopo.
     */
    public static function windowEnd(): string
    {
        return H::addDays(H::today(), self::WINDOW_DAYS);
    }

    /**
     * Indica se una data ricade nella finestra modificabile.
     */
    public static function inWindow(string $date): bool
    {
        return $date >= self::windowStart() && $date <= self::windowEnd();
    }

    /**
     * Intervalli senza prezzo di un appartamento.
     *
     *     [ ['from' => '2027-09-12', 'to' => '2027-09-29', 'nights' => 18] ]
     *
     * @return array<int, array<string, mixed>>
     */
    public function gapsForApartment(int $apartmentId): array
    {
        if ($this->apartments->find($apartmentId) === null) {
            return [];
        }

        // ==========================================================
        // IL PREZZO BASE NON COPRE UN BUCO DI LISTINO
        // ==========================================================
        //
        // Con base_price a 80 quelle notti si vendono comunque, ma
        // all'importo predefinito invece che a quello della stagione:
        // e' un ripiego, non una scelta. Chi guarda il pannello sta
        // chiedendo "il listino e' completo?", non "l'appartamento e'
        // vendibile?" - due domande diverse, e questa e' la seconda.
        //
        // Restituire un elenco vuoto perche' esiste un prezzo base
        // nasconderebbe proprio il caso che serve vedere: agosto
        // venduto a tariffa di bassa stagione perche' nessuno ha
        // impostato il periodo.

        $da = self::windowStart();
        $a = self::windowEnd();

        $coperte = $this->coveredDates($apartmentId, $da, $a);

        $vuoti = [];
        $inizio = null;
        $ultima = null;

        foreach (H::range($da, H::addDays($a, 1)) as $giorno) {
            if (isset($coperte[$giorno])) {
                if ($inizio !== null) {
                    $vuoti[] = $this->intervallo($inizio, $ultima);
                    $inizio = null;
                }

                continue;
            }

            if ($inizio === null) {
                $inizio = $giorno;
            }

            $ultima = $giorno;
        }

        if ($inizio !== null) {
            $vuoti[] = $this->intervallo($inizio, $ultima);
        }

        return $vuoti;
    }

    /**
     * Buchi di tutti gli appartamenti attivi.
     *
     *     [ ['apartment' => 'Bilocale Mare', 'gaps' => [...]] ]
     *
     * @return array<int, array<string, mixed>>
     */
    public function gapsForAll(): array
    {
        $esito = [];

        foreach ($this->apartments->active() as $a) {
            $vuoti = $this->gapsForApartment((int) $a['id']);

            if ($vuoti !== []) {
                $esito[] = [
                    'apartment_id' => (int) $a['id'],
                    'apartment'    => (string) $a['name'],
                    'gaps'         => $vuoti,
                ];
            }
        }

        return $esito;
    }

    // ==========================================================
    // SUPPORTO
    // ==========================================================

    /**
     * Date coperte da una tariffa attiva o da una chiusura.
     *
     * Una chiusura copre quanto una tariffa: in entrambi i casi
     * qualcuno ha deciso cosa fare di quelle date. Il prezzo base
     * no: non e' una decisione su un periodo, e' cio' che resta
     * quando non se ne e' presa nessuna.
     *
     * @return array<string, bool>
     */
    private function coveredDates(int $apartmentId, string $da, string $a): array
    {
        $coperte = [];

        foreach ($this->rates->activeRangesForApartment($apartmentId, $da, $a) as $r) {
            // date_end delle tariffe e' INCLUSIVO: si aggiunge un
            // giorno per usare H::range, che esclude la fine.
            foreach (H::range((string) $r['date_start'], H::addDays((string) $r['date_end'], 1)) as $g) {
                $coperte[$g] = true;
            }
        }

        // date_end dei blocchi e' ESCLUSIVO, come il checkout: passa
        // a H::range cosi' com'e'.
        foreach ($this->blocked->overlapping($apartmentId, $da, H::addDays($a, 1)) as $b) {
            foreach (H::range((string) $b['date_start'], (string) $b['date_end']) as $g) {
                $coperte[$g] = true;
            }
        }

        return $coperte;
    }

    /**
     * @return array<string, mixed>
     */
    private function intervallo(string $da, string $a): array
    {
        return [
            'from'   => $da,
            'to'     => $a,
            'nights' => H::nights($da, H::addDays($a, 1)),
        ];
    }
}
