<?php

/**
 * SW Booking - Periodi bloccati
 *
 * Chiusure di un appartamento: manutenzione, uso personale, ferie del
 * proprietario. Dalla versione 0.5 anche gli eventi importati da
 * Google Calendar.
 *
 * ==============================================================
 * ATTENZIONE: date_end E' ESCLUSIVO
 * ==============================================================
 *
 * Un blocco 10 -> 13 occupa le notti del 10, 11 e 12. Il 13 e'
 * libero, esattamente come il giorno di partenza di un soggiorno.
 *
 * E' la convenzione opposta a quella di rates, dove date_end e'
 * inclusivo. Non e' una svista: una tariffa descrive un insieme di
 * notti, un blocco descrive un intervallo di occupazione come una
 * prenotazione. Vedi DATABASE.md par. 2 e 3.3.
 *
 * ==============================================================
 * QUESTA CLASSE NON DECIDE LA DISPONIBILITA'
 * ==============================================================
 *
 * overlapping() restituisce i blocchi che si sovrappongono a un
 * intervallo: e' un filtro sulla propria tabella.
 *
 * Stabilire se un intervallo sia prenotabile richiede di combinare
 * blocchi, prenotazioni, stati e scadenze degli hold, ed e' una
 * decisione che appartiene ad AvailabilityService (SPECIFICHE.md
 * par. 1.2).
 *
 * Se qui comparisse un metodo isAvailable() o isFree(), sarebbe nel
 * posto sbagliato.
 *
 * @package SWB\Models
 */

declare(strict_types=1);

namespace SWB\Models;

use SWB\Core\Db;

defined('SWB') || exit;

final class BlockedPeriod extends Model
{
    protected string $table = 'blocked_periods';

    /**
     * Colonne scrivibili dal pannello.
     *
     * source e gcal_event_id sono esclusi: i blocchi creati a mano
     * usano il valore predefinito della tabella, e quelli importati
     * arrivano dalla sincronizzazione con Google, che e' della
     * versione 0.5.
     *
     * @var array<int, string>
     */
    protected array $fillable = [
        'apartment_id',
        'date_start',
        'date_end',
        'reason',
    ];

    /**
     * Blocchi di un appartamento, dal piu' recente.
     *
     * Il pannello elenca prima i blocchi futuri perche' sono quelli
     * su cui si interviene; quelli passati restano consultabili in
     * fondo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forApartment(int $apartmentId): array
    {
        return Db::all(
            'SELECT * FROM {{blocked_periods}}
             WHERE apartment_id = :apt
             ORDER BY date_start DESC',
            ['apt' => $apartmentId]
        );
    }

    /**
     * Blocchi che si sovrappongono a un intervallo.
     *
     * Forma canonica della sovrapposizione (SPECIFICHE.md par. 1.2):
     *
     *     inizio < :fine_richiesta AND fine > :inizio_richiesta
     *
     * Con entrambi gli estremi finali esclusivi, due intervalli che
     * si toccano - uno finisce il giorno in cui l'altro inizia - non
     * si sovrappongono. E' il comportamento voluto: la partenza di un
     * ospite e l'arrivo del successivo cadono lo stesso giorno.
     *
     * Restituisce i blocchi, non un giudizio: chi decide se
     * l'intervallo sia prenotabile e' AvailabilityService.
     *
     * @param  int    $apartmentId
     * @param  string $from Inizio dell'intervallo, incluso
     * @param  string $to   Fine dell'intervallo, esclusa
     * @return array<int, array<string, mixed>>
     */
    public function overlapping(int $apartmentId, string $from, string $to): array
    {
        return Db::all(
            'SELECT id, date_start, date_end, reason, source
             FROM {{blocked_periods}}
             WHERE apartment_id = :apt
               AND date_start < :fine
               AND date_end   > :inizio
             ORDER BY date_start ASC',
            [
                'apt'    => $apartmentId,
                'fine'   => $to,
                'inizio' => $from,
            ]
        );
    }
}
