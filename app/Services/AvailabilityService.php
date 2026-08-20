<?php

/**
 * SW Booking - Disponibilita'
 *
 * AUTORITA' UNICA sulla domanda "questo intervallo e' libero?".
 *
 * La usano il calendario pubblico, il preventivo, e dalla versione
 * 0.2 la creazione di una prenotazione, la prenotazione manuale e la
 * modifica delle date. Non esistono varianti ne' scorciatoie: una
 * seconda risposta alla stessa domanda e' il modo in cui nasce il
 * doppio booking (SPECIFICHE.md par. 1.2).
 *
 * ==============================================================
 * QUESTA CLASSE NON SCRIVE SQL
 * ==============================================================
 *
 * Chiede ai Model le righe che si sovrappongono e decide. I Model
 * filtrano la propria tabella, il servizio compone e giudica: e' la
 * separazione descritta in par. 1.13 e 1.14.
 *
 * ==============================================================
 * FONTI DI OCCUPAZIONE
 * ==============================================================
 *
 * Due: i periodi bloccati e le prenotazioni.
 *
 * Una prenotazione occupa quando e' confermata, oppure in attesa con
 * la riserva non ancora scaduta. Le pending scadute non bloccano
 * nulla, anche se il cleanup non le ha ancora marcate: un cron fermo
 * non deve congelare il calendario.
 *
 * Ogni intervallo dichiara la propria origine in 'type', cosi' chi
 * compone il calendario del pannello puo' distinguere una chiusura
 * da una prenotazione senza interrogare due volte.
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\H;
use SWB\Core\Setting;
use SWB\Models\BlockedPeriod;
use SWB\Models\Booking;

defined('SWB') || exit;

final class AvailabilityService
{
    /** La notte e' occupata e non e' utilizzabile in alcun modo. */
    public const BUSY = 'busy';

    /** La data e' gia' passata. */
    public const PAST = 'past';

    /** La data e' fuori dalla finestra in cui si accettano prenotazioni. */
    public const CLOSED = 'closed';

    /** Origine dell'occupazione: chiusura decisa dal proprietario. */
    public const BLOCKED = 'blocked';

    /** Origine dell'occupazione: prenotazione di un ospite. */
    public const BOOKED = 'booked';

    /**
     * La notte e' occupata, ma il giorno resta valido come data di
     * uscita per chi e' arrivato prima.
     *
     * E' il primo giorno di un'occupazione. Vedi UI.md.
     */
    public const CHECKOUT = 'checkout';

    private BlockedPeriod $blocked;
    private Booking $bookings;

    public function __construct()
    {
        $this->blocked = new BlockedPeriod();
        $this->bookings = new Booking();
    }

    /**
     * Indica se un soggiorno puo' essere accolto.
     *
     * Il check-out e' escluso: 10 -> 13 impegna le notti del 10, 11 e
     * 12, e non tocca il 13.
     *
     * @param int    $apartmentId
     * @param string $checkin  Giorno di arrivo, AAAA-MM-GG
     * @param string $checkout Giorno di partenza, escluso
     */
    public function isRangeAvailable(
        int $apartmentId,
        string $checkin,
        string $checkout,
        ?int $exceptBookingId = null
    ): bool {
        if (H::nights($checkin, $checkout) === 0) {
            return false;
        }

        return $this->collect($apartmentId, $checkin, $checkout, $exceptBookingId) === [];
    }

    /**
     * Stato di occupazione delle date di un periodo.
     *
     * Restituisce solo le date occupate: le altre sono libere, e
     * trasmettere anche quelle gonfierebbe inutilmente la risposta
     * del calendario, che copre fino a dodici mesi.
     *
     *     ['2026-08-10' => 'checkout', '2026-08-11' => 'busy', ...]
     *
     * @param  int    $apartmentId
     * @param  string $from Prima data del periodo, inclusa
     * @param  string $to   Ultima data del periodo, esclusa
     * @return array<string, string>
     */
    public function getBusyDates(int $apartmentId, string $from, string $to): array
    {
        $stati = [];

        foreach ($this->collect($apartmentId, $from, $to) as $intervallo) {
            $notti = H::range($intervallo['start'], $intervallo['end']);

            foreach ($notti as $indice => $data) {
                // Il primo giorno di un'occupazione resta valido come
                // data di uscita per chi e' arrivato prima: la notte
                // e' presa, il giorno no.
                $stato = $indice === 0 ? self::CHECKOUT : self::BUSY;

                // Se la stessa data risulta occupata da un intervallo
                // e di sola partenza da un altro, vince l'occupazione:
                // basta una notte impegnata perche' non ci si possa
                // dormire.
                if (($stati[$data] ?? null) === self::BUSY) {
                    continue;
                }

                $stati[$data] = $stato;
            }
        }

        ksort($stati);

        return $stati;
    }

    /**
     * Stato di ogni data non utilizzabile, per qualunque ragione.
     *
     * Unisce le due ragioni per cui una data non e' vendibile:
     * il tempo (passata, oppure fuori dalla finestra in cui si
     * accettano prenotazioni) e l'occupazione.
     *
     * E' la vista definitiva della prenotabilita': chi la riceve non
     * deve dedurre nulla, e in particolare non deve sapere che cosa
     * siano booking_advance_days o booking_window_days.
     *
     * Precedenza: una data passata resta 'past' anche se occupata.
     * L'informazione utile e' che non si puo' prenotare, e "passata"
     * la spiega meglio di "occupata".
     *
     * @param  int    $apartmentId
     * @param  string $from Prima data, inclusa
     * @param  string $to   Ultima data, esclusa
     * @return array<string, string>
     */
    public function getDateStates(int $apartmentId, string $from, string $to): array
    {
        $stati = $this->getBusyDates($apartmentId, $from, $to);

        [$primaVendibile, $ultimaVendibile] = $this->bookableWindow();

        foreach (H::range($from, $to) as $data) {
            if (H::isPast($data)) {
                $stati[$data] = self::PAST;

                continue;
            }

            if ($data < $primaVendibile || $data > $ultimaVendibile) {
                $stati[$data] = self::CLOSED;
            }
        }

        ksort($stati);

        return $stati;
    }

    /**
     * Prima e ultima data per cui si accettano prenotazioni.
     *
     * booking_advance_days e' il preavviso minimo: con 2, un ospite
     * non puo' arrivare ne' oggi ne' domani. Serve a chi deve
     * preparare l'alloggio e non vuole arrivi improvvisi.
     *
     * booking_window_days e' quanto avanti si puo' prenotare: oltre,
     * le tariffe non sono ancora state definite e si venderebbe a
     * prezzi vecchi.
     *
     * @return array{0: string, 1: string}
     */
    private function bookableWindow(): array
    {
        $preavviso = max(0, Setting::getInt('booking_advance_days', 0));
        $orizzonte = max(1, Setting::getInt('booking_window_days', 540));

        return [
            H::addDays(H::today(), $preavviso),
            H::addDays(H::today(), $orizzonte),
        ];
    }

    /**
     * Intervalli occupati che ricadono nel periodo richiesto.
     *
     * E' il solo punto in cui si dichiara che cosa occupa una data.
     * Aggiungere una fonte significa aggiungere qui una chiamata a un
     * Model: il resto della classe non cambia.
     *
     * Gli intervalli sono normalizzati in una forma unica, con la fine
     * sempre esclusiva, cosi' che chi li usa non debba sapere da quale
     * tabella provengano.
     *
     * @param  int    $apartmentId
     * @param  string $from Inclusa
     * @param  string $to   Esclusa
     * @return array<int, array{start: string, end: string}>
     */
    private function collect(
        int $apartmentId,
        string $from,
        string $to,
        ?int $exceptBookingId = null
    ): array
    {
        $intervalli = [];

        foreach ($this->blocked->overlapping($apartmentId, $from, $to) as $blocco) {
            $intervalli[] = [
                'start' => (string) $blocco['date_start'],
                'end'   => (string) $blocco['date_end'],
                'type'  => self::BLOCKED,
            ];
        }

        foreach ($this->bookings->findOverlapping($apartmentId, $from, $to, $exceptBookingId) as $p) {
            $intervalli[] = [
                'start' => (string) $p['checkin'],
                'end'   => (string) $p['checkout'],
                'type'  => self::BOOKED,
            ];
        }

        return $intervalli;
    }
}
