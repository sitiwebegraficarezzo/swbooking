<?php

/**
 * SW Booking - Prezzi
 *
 * AUTORITA' UNICA sul prezzo. Il frontend non calcola mai: chiede.
 * Il totale mostrato all'ospite e quello addebitato dal pagamento
 * nascono dalla stessa chiamata (SPECIFICHE.md par. 1.3).
 *
 * ==============================================================
 * LE DUE CONVENZIONI SULLE DATE SI INCONTRANO QUI
 * ==============================================================
 *
 * Un soggiorno ha il CHECK-OUT ESCLUSIVO: 10 -> 13 sono le notti del
 * 10, 11 e 12.
 *
 * Una tariffa ha date_end INCLUSIVO: "dal 1 al 31 agosto" comprende
 * la notte del 31.
 *
 * Questa classe e' il punto in cui le due convenzioni si toccano, ed
 * e' per questo la piu' delicata della versione. La traduzione
 * avviene una volta sola, in nightlyPrices(): da li' in poi si
 * ragiona solo per notti.
 *
 * ==============================================================
 * NON VERIFICA LA DISPONIBILITA'
 * ==============================================================
 *
 * Il prezzo e la disponibilita' sono due autorita' distinte. Chi
 * chiede un preventivo interroga prima AvailabilityService: se le
 * date sono occupate non serve calcolare nulla.
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\H;
use SWB\Core\Setting;
use SWB\Models\Apartment;
use SWB\Models\Rate;

defined('SWB') || exit;

final class PricingService
{
    private Apartment $apartments;
    private Rate $rates;

    public function __construct()
    {
        $this->apartments = new Apartment();
        $this->rates = new Rate();
    }

    // ==========================================================
    // PREVENTIVO
    // ==========================================================

    /**
     * Calcola il costo di un soggiorno.
     *
     * Restituisce sempre una struttura completa, anche quando il
     * soggiorno non e' accettabile: chi chiama legge 'valid' e, se
     * falso, 'errors'.
     *
     * @param  int    $apartmentId
     * @param  string $checkin  Arrivo, AAAA-MM-GG
     * @param  string $checkout Partenza, esclusa
     * @param  int    $guests
     * @return array<string, mixed>
     */
    public function quote(int $apartmentId, string $checkin, string $checkout, int $guests = 1): array
    {
        $apartment = $this->apartments->find($apartmentId);

        if ($apartment === null || (int) $apartment['is_active'] !== 1) {
            return $this->invalid(['L\'appartamento richiesto non e\' disponibile.']);
        }

        $nights = H::nights($checkin, $checkout);

        if ($nights === 0) {
            return $this->invalid(['Le date selezionate non sono valide.']);
        }

        $errori = [];

        $maxGuests = (int) $apartment['max_guests'];

        if ($guests < 1 || $guests > $maxGuests) {
            $errori[] = $maxGuests === 1
                ? 'Questo appartamento ospita una sola persona.'
                : 'Questo appartamento ospita al massimo ' . $maxGuests . ' persone.';
        }

        $prezzi = $this->nightlyPrices($apartmentId, $checkin, H::addDays($checkout, -1));

        // Una notte senza prezzo rende il soggiorno non calcolabile:
        // meglio rifiutare che vendere a un importo inventato.
        $breakdown = [];
        $subtotal = 0.0;

        foreach (H::range($checkin, $checkout) as $data) {
            if (!isset($prezzi[$data])) {
                return $this->invalid([
                    'Per alcune delle date scelte non e\' stato definito un prezzo.',
                ]);
            }

            $breakdown[] = [
                'date'  => $data,
                'price' => $prezzi[$data]['price'],
                'label' => $prezzi[$data]['label'],
            ];

            $subtotal += $prezzi[$data]['price'];
        }

        // IL MINIMO NOTTI E' DETERMINATO ESCLUSIVAMENTE DALLA NOTTE
        // DI CHECK-IN.
        //
        // Le notti successive possono appartenere a periodi con
        // regole diverse senza modificare un soggiorno gia' iniziato:
        // una stagione determina le condizioni di INGRESSO, non
        // cambia le regole a meta' soggiorno.
        //
        // E' il motivo per cui qui si legge la prima notte e non il
        // massimo di tutto il soggiorno, che produrrebbe rifiuti
        // percepiti come arbitrari - dieci notti respinte per il
        // minimo di un ponte che il soggiorno attraversa.
        $minNights = $prezzi[$checkin]['min_nights'];

        if ($nights < $minNights) {
            $errori[] = 'Il soggiorno minimo per queste date e\' di ' . $minNights . ' notti.';
        }

        $maxNights = Setting::getInt('booking_max_nights', 30);

        if ($maxNights > 0 && $nights > $maxNights) {
            $errori[] = 'Il soggiorno massimo prenotabile online e\' di ' . $maxNights . ' notti.';
        }

        $subtotal = round($subtotal, 2);
        $cleaning = round((float) $apartment['cleaning_fee'], 2);
        $total = round($subtotal + $cleaning, 2);
        $deposit = $this->deposit($apartment, $total);

        return [
            'valid'           => $errori === [],
            'errors'          => $errori,
            'nights'          => $nights,
            'guests'          => $guests,
            'breakdown'       => $breakdown,
            'subtotal'        => $subtotal,
            'cleaning_fee'    => $cleaning,
            'total'           => $total,
            'deposit_amount'  => $deposit,
            'balance_amount'  => round($total - $deposit, 2),
            'min_nights'      => $minNights,
            'currency'        => (string) Setting::get('currency', 'EUR'),
            'currency_symbol' => (string) Setting::get('currency_symbol', '€'),
        ];
    }

    // ==========================================================
    // PREZZI PER NOTTE
    // ==========================================================

    /**
     * Prezzo e minimo notti di ogni notte di un periodo.
     *
     * Usato dal calendario, che mostra il prezzo su ogni cella, e dal
     * preventivo, che somma le notti del soggiorno.
     *
     * Entrambi gli estremi sono NOTTI, quindi inclusi: chi parte da
     * un soggiorno passa H::addDays($checkout, -1) come ultima notte.
     *
     * UNA SOLA query sulle tariffe per l'intero periodo.
     *
     *     ['2026-08-10' => ['price' => 120.0, 'min_nights' => 3,
     *                       'label' => 'Alta stagione']]
     *
     * Le notti senza prezzo sono assenti: un appartamento senza
     * prezzo base e senza tariffe non e' vendibile, e il calendario
     * le mostra come non prenotabili.
     *
     * @param  int    $apartmentId
     * @param  string $firstNight
     * @param  string $lastNight
     * @return array<string, array{price: float, min_nights: int, label: string}>
     */
    public function nightlyPrices(int $apartmentId, string $firstNight, string $lastNight): array
    {
        $apartment = $this->apartments->find($apartmentId);

        if ($apartment === null) {
            return [];
        }

        // La fine e' esclusiva in H::range, mentre qui l'ultima notte
        // e' inclusa: si chiede quindi il giorno successivo.
        $notti = H::range($firstNight, H::addDays($lastNight, 1));

        if ($notti === []) {
            return [];
        }

        $tariffe = $this->rates->forRange($apartmentId, $firstNight, $lastNight);

        $base = round((float) $apartment['base_price'], 2);
        $minBase = max(
            (int) $apartment['min_nights'],
            Setting::getInt('booking_min_nights', 1)
        );

        $prezzi = [];

        foreach ($notti as $data) {
            $tariffa = $this->resolve($tariffe, $data);

            if ($tariffa !== null) {
                $prezzi[$data] = [
                    'price'      => round((float) $tariffa['price'], 2),
                    // minimo = max(globale, tariffa ?? appartamento)
                    //
                    // Una tariffa che dichiara un minimo SOSTITUISCE
                    // quello dell'appartamento: e' un'eccezione
                    // voluta su un periodo, e deve poter allentare
                    // oltre che irrigidire. Il minimo generale resta
                    // un pavimento.
                    'min_nights' => max(
                        (int) ($tariffa['min_nights'] ?? 0) ?: $minBase,
                        Setting::getInt('booking_min_nights', 1)
                    ),
                    'label'      => (string) $tariffa['label'],
                ];

                continue;
            }

            // Nessuna tariffa: vale il prezzo base. Se e' zero
            // l'appartamento non e' vendibile in quelle date, e la
            // notte resta fuori dall'elenco.
            if ($base > 0) {
                $prezzi[$data] = [
                    'price'      => $base,
                    'min_nights' => $minBase,
                    'label'      => '',
                ];
            }
        }

        return $prezzi;
    }

    /**
     * Prezzo piu' basso proponibile per ogni appartamento attivo.
     *
     * Alimenta il "da EUR X/notte" della prima pagina.
     *
     * Compone due fonti senza unirle in SQL: gli appartamenti attivi
     * e i minimi delle tariffe future, ciascuno chiesto al proprio
     * Model (SPECIFICHE.md par. 1.13). Due query invece di una, e
     * nessun Model che sconfina.
     *
     * @return array<int, float> Identificativo => prezzo
     */
    public function minPriceByApartment(): array
    {
        $minimiTariffe = $this->rates->minFuturePriceByApartment();

        $minimi = [];

        foreach ($this->apartments->active() as $apartment) {
            $id = (int) $apartment['id'];
            $base = round((float) $apartment['base_price'], 2);
            $tariffa = $minimiTariffe[$id] ?? null;

            $candidati = [];

            if ($base > 0) {
                $candidati[] = $base;
            }

            if ($tariffa !== null && $tariffa > 0) {
                $candidati[] = round($tariffa, 2);
            }

            if ($candidati !== []) {
                $minimi[$id] = min($candidati);
            }
        }

        return $minimi;
    }

    // ==========================================================
    // REGOLE
    // ==========================================================

    /**
     * Tariffa applicabile a una notte, oppure null.
     *
     * Le candidate arrivano gia' ordinate da Rate::forRange() secondo
     * la precedenza: priorita' piu' alta, poi intervallo piu' breve
     * perche' piu' specifico, poi la piu' recente. Qui si applica la
     * regola scorrendo l'elenco e fermandosi alla prima che copre la
     * data.
     *
     * ATTENZIONE: date_end delle tariffe e' INCLUSIVO, a differenza
     * di ogni altra data del progetto.
     *
     * @param  array<int, array<string, mixed>> $rates
     * @return array<string, mixed>|null
     */
    private function resolve(array $rates, string $date): ?array
    {
        foreach ($rates as $rate) {
            if ($date >= (string) $rate['date_start'] && $date <= (string) $rate['date_end']) {
                return $rate;
            }
        }

        return null;
    }

    /**
     * Caparra da versare, arrotondata al centesimo.
     *
     * I valori dell'appartamento hanno la precedenza su quelli
     * generali. Una caparra superiore al totale viene ridotta al
     * totale: chiedere piu' del dovuto sarebbe un errore visibile.
     *
     * @param array<string, mixed> $apartment
     */
    private function deposit(array $apartment, float $total): float
    {
        $tipo = (string) ($apartment['deposit_type'] ?? '');
        $valore = (float) ($apartment['deposit_value'] ?? 0);

        if ($tipo === '') {
            $tipo = (string) Setting::get('deposit_type', 'percent');
            $valore = Setting::getFloat('deposit_value', 30.0);
        }

        $caparra = match ($tipo) {
            'percent' => $total * $valore / 100,
            'fixed'   => $valore,
            default   => 0.0,
        };

        return round(min(max($caparra, 0.0), $total), 2);
    }

    /**
     * Preventivo non calcolabile.
     *
     * @param  array<int, string> $errors
     * @return array<string, mixed>
     */
    private function invalid(array $errors): array
    {
        return [
            'valid'           => false,
            'errors'          => $errors,
            'nights'          => 0,
            'guests'          => 0,
            'breakdown'       => [],
            'subtotal'        => 0.0,
            'cleaning_fee'    => 0.0,
            'total'           => 0.0,
            'deposit_amount'  => 0.0,
            'balance_amount'  => 0.0,
            'min_nights'      => 0,
            'currency'        => (string) Setting::get('currency', 'EUR'),
            'currency_symbol' => (string) Setting::get('currency_symbol', '€'),
        ];
    }
}
