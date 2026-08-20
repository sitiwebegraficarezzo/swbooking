<?php

/**
 * SW Booking - Periodi tariffari
 *
 * Un periodo tariffario dice quanto costa una notte in un intervallo
 * di date, per un appartamento.
 *
 * ==============================================================
 * ATTENZIONE: date_end E' INCLUSIVO
 * ==============================================================
 *
 * E' l'unica eccezione dello schema, ed e' voluta.
 *
 * Un soggiorno ha un check-out esclusivo perche' il giorno della
 * partenza non e' una notte occupata. Una tariffa descrive invece un
 * insieme di NOTTI: "alta stagione dal 1 al 31 agosto" comprende la
 * notte del 31. Se date_end fosse esclusivo, ogni configurazione
 * richiederebbe di scrivere il 1 settembre, e ogni utente
 * sbaglierebbe.
 *
 * Vedi DATABASE.md par. 3.3.
 *
 * ==============================================================
 * QUESTA CLASSE NON DECIDE IL PREZZO
 * ==============================================================
 *
 * Restituisce le tariffe che esistono. Quale si applichi a una certa
 * notte, come si combini con il prezzo base, quale minimo di notti
 * ne consegua: sono decisioni di PricingService, che e' l'autorita'
 * unica sul prezzo.
 *
 * Se in questa classe comparisse un metodo che risponde a "qual e' il
 * prezzo finale?" oppure "questa tariffa e' prenotabile?", quel
 * metodo sarebbe nel posto sbagliato.
 *
 * @package SWB\Models
 */

declare(strict_types=1);

namespace SWB\Models;

use SWB\Core\Db;
use SWB\Core\H;

defined('SWB') || exit;

final class Rate extends Model
{
    protected string $table = 'rates';

    /**
     * @var array<int, string>
     */
    protected array $fillable = [
        'apartment_id',
        'group_id',
        'label',
        'date_start',
        'date_end',
        'price',
        'min_nights',
        'priority',
        'is_active',
    ];

    /**
     * Tutte le tariffe di un appartamento.
     *
     * Ordinate per data di inizio: e' l'ordine in cui il pannello le
     * elenca, perche' rende immediato vedere buchi e sovrapposizioni.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forApartment(int $apartmentId): array
    {
        return Db::all(
            'SELECT * FROM {{rates}}
             WHERE apartment_id = :apt
             ORDER BY date_start ASC, priority DESC',
            ['apt' => $apartmentId]
        );
    }

    /**
     * Tariffe che coprono almeno una notte di un intervallo.
     *
     * UNA SOLA query per l'intero soggiorno, mai una per notte.
     *
     * L'ordinamento riflette la regola di precedenza applicata da
     * PricingService: priorita' piu' alta, poi intervallo piu' breve
     * perche' piu' specifico, poi la piu' recente. Ordinare qui evita
     * che il servizio debba riordinare in PHP, ma la SCELTA resta
     * sua: questa classe si limita a presentare le candidate
     * nell'ordine giusto.
     *
     * Gli estremi sono entrambi inclusivi: $lastNight e' l'ultima
     * notte del soggiorno, non il giorno di partenza.
     *
     * @param  int    $apartmentId
     * @param  string $firstNight Prima notte, AAAA-MM-GG
     * @param  string $lastNight  Ultima notte, AAAA-MM-GG
     * @return array<int, array<string, mixed>>
     *
     * Solo le tariffe ATTIVE: una disattivata resta scritta ma
     * non partecipa al calcolo del prezzo. E' la differenza con
     * forApartment(), che le elenca tutte perche' serve al
     * pannello, dove anche cio' che e' sospeso va visto.
     */
    public function forRange(int $apartmentId, string $firstNight, string $lastNight): array
    {
        return Db::all(
            'SELECT id, label, date_start, date_end, price, min_nights, priority
             FROM {{rates}}
             WHERE apartment_id = :apt
               AND is_active = 1
               AND date_start <= :ultima
               AND date_end   >= :prima
             ORDER BY priority DESC, DATEDIFF(date_end, date_start) ASC, id DESC',
            [
                'apt'    => $apartmentId,
                'ultima' => $lastNight,
                'prima'  => $firstNight,
            ]
        );
    }

    /**
     * Periodi di un appartamento raggruppati per prezzo.
     *
     * Restituisce cio' che il pannello mostra: un prezzo, e sotto i
     * suoi intervalli. Il calcolo continua a usare forRange(), che
     * legge le righe una per una e non sa nulla dei gruppi.
     *
     * @return array<int, array<string, mixed>>
     */
    public function groupsForApartment(int $apartmentId): array
    {
        $righe = Db::all(
            'SELECT * FROM {{rates}}
             WHERE apartment_id = :apt
             ORDER BY priority DESC, price ASC, date_start ASC',
            ['apt' => $apartmentId]
        );

        $gruppi = [];

        foreach ($righe as $r) {
            // Le righe create prima dei gruppi non ne hanno uno:
            // ognuna vale come gruppo di un periodo solo.
            $chiave = $r['group_id'] !== null
                ? 'g' . (int) $r['group_id']
                : 'r' . (int) $r['id'];

            if (!isset($gruppi[$chiave])) {
                $gruppi[$chiave] = [
                    'group_id'   => $r['group_id'] !== null ? (int) $r['group_id'] : null,
                    'rate_id'    => (int) $r['id'],
                    'label'      => (string) $r['label'],
                    'price'      => (float) $r['price'],
                    'min_nights' => $r['min_nights'] === null ? null : (int) $r['min_nights'],
                    'priority'   => (int) $r['priority'],
                    'is_active'  => (int) $r['is_active'],
                    'periods'    => [],
                ];
            }

            $gruppi[$chiave]['periods'][] = [
                'id'         => (int) $r['id'],
                'date_start' => (string) $r['date_start'],
                'date_end'   => (string) $r['date_end'],
            ];
        }

        return array_values($gruppi);
    }

    /**
     * Righe di un gruppo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function periodsOfGroup(int $apartmentId, int $groupId): array
    {
        return Db::all(
            'SELECT * FROM {{rates}}
             WHERE apartment_id = :apt AND group_id = :grp
             ORDER BY date_start ASC',
            ['apt' => $apartmentId, 'grp' => $groupId]
        );
    }

    /**
     * Identificativo per un gruppo nuovo.
     *
     * Un progressivo per appartamento, letto dal massimo esistente:
     * non serve una tabella per contarli.
     */
    public function nextGroupId(int $apartmentId): int
    {
        $riga = Db::one(
            'SELECT MAX(group_id) AS massimo FROM {{rates}} WHERE apartment_id = :apt',
            ['apt' => $apartmentId]
        );

        return (int) ($riga['massimo'] ?? 0) + 1;
    }

    /**
     * Elimina un intero gruppo.
     *
     * Una sola istruzione: un gruppo cancellato a meta' lascerebbe
     * periodi orfani con un prezzo che l'amministratore crede
     * rimosso.
     */
    public function deleteGroup(int $apartmentId, int $groupId): int
    {
        return Db::execute(
            'DELETE FROM {{rates}} WHERE apartment_id = :apt AND group_id = :grp',
            ['apt' => $apartmentId, 'grp' => $groupId]
        );
    }

    /**
     * Aggiorna le proprieta' comuni di un gruppo.
     *
     * Il prezzo si scrive una volta e vale per tutti i suoi periodi:
     * e' la ragione per cui i gruppi esistono.
     *
     * @param array<string, mixed> $dati
     */
    public function updateGroup(int $apartmentId, int $groupId, array $dati): int
    {
        return Db::execute(
            'UPDATE {{rates}}
             SET label = :label, price = :price, min_nights = :min,
                 priority = :pri, is_active = :attiva
             WHERE apartment_id = :apt AND group_id = :grp',
            [
                'label'  => (string) $dati['label'],
                'price'  => (float) $dati['price'],
                'min'    => $dati['min_nights'],
                'pri'    => (int) $dati['priority'],
                'attiva' => (int) $dati['is_active'],
                'apt'    => $apartmentId,
                'grp'    => $groupId,
            ]
        );
    }

    /**
     * Intervalli coperti da una tariffa attiva.
     *
     * Alimenta l'analisi dei buchi di listino: restituisce le date
     * coperte, non decide se l'assenza sia un problema.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeRangesForApartment(int $apartmentId, string $from, string $to): array
    {
        return Db::all(
            'SELECT date_start, date_end
             FROM {{rates}}
             WHERE apartment_id = :apt
               AND is_active = 1
               AND date_start <= :fine
               AND date_end   >= :inizio
             ORDER BY date_start ASC',
            ['apt' => $apartmentId, 'fine' => $to, 'inizio' => $from]
        );
    }

    /**
     * Prezzo piu' basso ancora applicabile, per appartamento.
     *
     * Serve alla prima pagina, che mostra "da EUR X/notte". Le
     * tariffe gia' concluse sono escluse: un prezzo di due anni fa
     * non e' piu' proponibile.
     *
     * Restituisce una mappa identificativo => prezzo. Il confronto
     * con il prezzo base dell'appartamento NON avviene qui: sarebbe
     * un'unione fra due entita' diverse, e appartiene a
     * PricingService (SPECIFICHE.md par. 1.13).
     *
     * @return array<int, float>
     *
     * Solo le tariffe attive: il "da EUR X" non deve annunciare
     * un prezzo che nessuno puo' ottenere.
     */
    public function minFuturePriceByApartment(): array
    {
        $righe = Db::all(
            'SELECT apartment_id, MIN(price) AS minimo
             FROM {{rates}}
             WHERE is_active = 1
               AND date_end >= :oggi
             GROUP BY apartment_id',
            ['oggi' => H::today()]
        );

        $minimi = [];

        foreach ($righe as $riga) {
            $minimi[(int) $riga['apartment_id']] = (float) $riga['minimo'];
        }

        return $minimi;
    }

    /**
     * Copia una tariffa su altri appartamenti.
     *
     * E' la funzione che rende sopportabile la configurazione
     * iniziale: con dieci unita' che condividono lo stesso calendario
     * stagionale, evita di reinserire dieci volte gli stessi periodi.
     *
     * Un solo INSERT con piu' righe, non un ciclo di inserimenti:
     * e' atomico per costruzione, e le transazioni appartengono ai
     * Service (par. 10). Una copia interrotta a meta' lascerebbe
     * alcuni appartamenti con la tariffa e altri senza, senza che
     * nulla lo segnali.
     *
     * L'appartamento di origine viene escluso: duplicare una tariffa
     * su se' stessa creerebbe due periodi identici in conflitto.
     *
     * @param  int              $rateId       Tariffa da copiare
     * @param  array<int, int>  $apartmentIds Destinazioni
     * @return int                            Copie create
     */
    public function duplicateTo(int $rateId, array $apartmentIds): int
    {
        $origine = $this->find($rateId);

        if ($origine === null) {
            return 0;
        }

        $destinazioni = array_values(array_unique(array_map('intval', $apartmentIds)));
        $destinazioni = array_filter(
            $destinazioni,
            static fn (int $id): bool => $id > 0 && $id !== (int) $origine['apartment_id']
        );

        if ($destinazioni === []) {
            return 0;
        }

        $gruppi = [];
        $params = [];

        foreach (array_values($destinazioni) as $i => $apartmentId) {
            $gruppi[] = sprintf(
                '(:apt%d, :label%d, :inizio%d, :fine%d, :prezzo%d, :notti%d, :priorita%d)',
                $i, $i, $i, $i, $i, $i, $i
            );

            $params['apt' . $i]      = $apartmentId;
            $params['label' . $i]    = $origine['label'];
            $params['inizio' . $i]   = $origine['date_start'];
            $params['fine' . $i]     = $origine['date_end'];
            $params['prezzo' . $i]   = $origine['price'];
            $params['notti' . $i]    = $origine['min_nights'];
            $params['priorita' . $i] = $origine['priority'];
        }

        return Db::execute(
            'INSERT INTO {{rates}}
                (apartment_id, label, date_start, date_end, price, min_nights, priority)
             VALUES ' . implode(', ', $gruppi),
            $params
        );
    }
}
