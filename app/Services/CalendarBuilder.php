<?php

/**
 * SW Booking - Dati del calendario
 *
 * COMPOSITORE, non autorita'.
 *
 * Non decide nulla e non conosce nessuna regola di dominio. Chiede a
 * due autorita' due viste gia' definitive e le fonde in una struttura
 * pronta da disegnare:
 *
 *     AvailabilityService::getDateStates()   quali date non sono vendibili
 *     PricingService::nightlyPrices()        quanto costa ogni notte
 *
 * ==============================================================
 * COSA NON DEVE MAI COMPARIRE QUI
 * ==============================================================
 *
 *     if ($price === 0) { $stato = 'busy'; }
 *     if ($minNights > 3) { ... }
 *     if (H::isPast($data)) { $stato = 'past'; }
 *
 * Sono regole di dominio. Se una nuova condizione serve, va aggiunta
 * all'autorita' che la possiede, non qui.
 *
 * L'unica composizione ammessa e' documentata in build(): una notte
 * senza prezzo non e' prenotabile. Non e' una regola nuova, e' la
 * definizione dell'uscita di nightlyPrices(), che omette le notti non
 * vendibili.
 *
 * ==============================================================
 * PERCHE' LE CHIAVI SONO ABBREVIATE
 * ==============================================================
 *
 * Questa struttura viaggia in JSON e per dodici mesi contiene oltre
 * trecento voci. Nomi brevi riducono la risposta di circa il quaranta
 * per cento, da ~28 KB a ~17 KB. E' l'unico punto del progetto in cui
 * si sacrifica la leggibilita' alla dimensione, ed e' documentato in
 * API.md.
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\H;

defined('SWB') || exit;

final class CalendarBuilder
{
    /** Stato di una data libera e prenotabile. */
    private const FREE = 'free';

    /** Stato di una data non vendibile per mancanza di prezzo. */
    private const CLOSED = 'closed';

    private AvailabilityService $availability;
    private PricingService $pricing;

    public function __construct()
    {
        $this->availability = new AvailabilityService();
        $this->pricing = new PricingService();
    }

    /**
     * Compone le celle di un periodo.
     *
     * Ogni voce:
     *     s  stato       free | busy | checkout | past | closed
     *     p  prezzo      della notte, null se non vendibile
     *     m  minimo      notti richieste arrivando quel giorno, null
     *                    se la data non e' prenotabile
     *
     *     ['2026-08-12' => ['s' => 'free', 'p' => 120.0, 'm' => 3]]
     *
     * Le due viste arrivano gia' complete: qui si scorre l'intervallo
     * UNA sola volta e si accosta quello che le autorita' hanno
     * deciso.
     *
     * @param  int    $apartmentId
     * @param  string $from Prima data, inclusa
     * @param  string $to   Ultima data, esclusa
     * @return array<string, array{s: string, p: float|null, m: int|null}>
     */
    public function build(int $apartmentId, string $from, string $to): array
    {
        $giorni = H::range($from, $to);

        if ($giorni === []) {
            return [];
        }

        $stati = $this->availability->getDateStates($apartmentId, $from, $to);
        $prezzi = $this->pricing->nightlyPrices($apartmentId, $from, H::addDays($to, -1));

        $celle = [];

        foreach ($giorni as $data) {
            $prezzo = $prezzi[$data] ?? null;

            // Unica composizione di questa classe: una notte senza
            // prezzo non e' prenotabile. Non e' una regola nuova, e'
            // la definizione dell'uscita di nightlyPrices(), che
            // omette le notti prive di tariffa e di prezzo base.
            //
            // Uno stato gia' assegnato da AvailabilityService ha la
            // precedenza: "occupata" e "passata" dicono all'ospite
            // qualcosa di piu' utile di "chiusa".
            $stato = $stati[$data] ?? ($prezzo === null ? self::CLOSED : self::FREE);

            $celle[$data] = [
                's' => $stato,
                'p' => $prezzo === null ? null : $prezzo['price'],
                'm' => $stato === self::FREE && $prezzo !== null ? $prezzo['min_nights'] : null,
            ];
        }

        return $celle;
    }
}
