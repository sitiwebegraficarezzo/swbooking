<?php

/**
 * SW Booking - Appartamenti
 *
 * Le unita' prenotabili. Primo file del progetto che parla di
 * prenotazioni: da qui in avanti si progetta intorno a
 * responsabilita' di dominio, non piu' tecniche.
 *
 * ==============================================================
 * UN MODEL CONOSCE SOLO LA PROPRIA TABELLA
 * ==============================================================
 *
 * Questa classe interroga apartments e nient'altro. Non conosce
 * rates, blocked_periods ne' bookings.
 *
 * Non esistono, e non devono esistere, metodi come availability() o
 * quote(): coinvolgono altre tabelle e altre regole, e appartengono
 * ai Service. Appena un Model inizia a fare JOIN con altre entita',
 * il confine fra Model e Service si assottiglia e nessuno sa piu'
 * dove cercare una regola.
 *
 * Il prezzo minimo mostrato in prima pagina, per esempio, nasce
 * dall'unione fra le tariffe e il prezzo base: e' PricingService a
 * comporlo, chiedendo a questa classe gli appartamenti attivi e a
 * Rate i minimi per appartamento.
 *
 * @package SWB\Models
 */

declare(strict_types=1);

namespace SWB\Models;

use SWB\Core\Db;

defined('SWB') || exit;

final class Apartment extends Model
{
    protected string $table = 'apartments';

    /**
     * Colonne scrivibili dal pannello.
     *
     * gcal_id e' scrivibile: ogni unita' ha il proprio calendario
     * Google, e l'amministratore lo indica dalla sua scheda.
     *
     * gcal_sync_token e gcal_last_sync restano esclusi: li scrivera'
     * la sincronizzazione in lettura, che non esiste ancora.
     *
     * @var array<int, string>
     */
    protected array $fillable = [
        'name',
        'slug',
        'short_desc',
        'description',
        'max_guests',
        'base_price',
        'min_nights',
        'checkin_from',
        'checkout_until',
        'cleaning_fee',
        'deposit_type',
        'deposit_value',
        'gcal_id',
        'sort_order',
        'is_active',
    ];

    /**
     * Appartamenti visibili al pubblico, nell'ordine scelto.
     *
     * Incapsula il significato di "attivo": la condizione sta qui e
     * non ripetuta in ogni punto che elenca le unita'.
     *
     * @return array<int, array<string, mixed>>
     */
    public function active(): array
    {
        return Db::all(
            'SELECT * FROM {{apartments}}
             WHERE is_active = 1
             ORDER BY sort_order ASC, name ASC'
        );
    }

    /**
     * Appartamento pubblico dal suo indirizzo.
     *
     * Restituisce null anche quando l'appartamento esiste ma e'
     * disattivato: dal frontend un'unita' non attiva non esiste, e
     * mostrarla porterebbe a un calendario prenotabile per qualcosa
     * che non e' in vendita.
     *
     * Il pannello carica per identificativo, non da qui.
     *
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        return Db::one(
            'SELECT * FROM {{apartments}} WHERE slug = :slug AND is_active = 1',
            ['slug' => $slug]
        );
    }

    /**
     * Indica se un indirizzo e' gia' usato da un altro appartamento.
     *
     * L'esclusione serve in modifica: un appartamento non deve
     * risultare in conflitto con se' stesso.
     *
     * Model::exists() non basta perche' non prevede l'esclusione di
     * una riga.
     */
    public function slugExists(string $slug, ?int $exceptId = null): bool
    {
        $riga = Db::one(
            'SELECT 1 AS presente FROM {{apartments}}
             WHERE slug = :slug
               AND (:except IS NULL OR id <> :except2)
             LIMIT 1',
            [
                'slug'    => $slug,
                'except'  => $exceptId,
                'except2' => $exceptId,
            ]
        );

        return $riga !== null;
    }

    /**
     * Posizione da assegnare a un nuovo appartamento.
     *
     * I nuovi arrivi si mettono in fondo: chi ha gia' sistemato
     * l'ordine non se lo vede sconvolto da un inserimento.
     */
    public function nextSortOrder(): int
    {
        $riga = Db::one('SELECT MAX(sort_order) AS massimo FROM {{apartments}}');

        return (int) ($riga['massimo'] ?? 0) + 1;
    }

    /**
     * Riordina gli appartamenti secondo la sequenza ricevuta.
     *
     * La posizione di ciascuno e' il suo indice nell'elenco.
     *
     * Aggiornamento in UNA SOLA query con CASE, e non un ciclo di
     * UPDATE, per due motivi: e' atomica per costruzione, e le
     * transazioni appartengono ai Service (SPECIFICHE.md par. 10).
     * Un ciclo interrotto a meta' lascerebbe un ordine incoerente.
     *
     * Gli identificativi sono numeri interi e viaggiano comunque come
     * segnaposto: nessun valore raggiunge l'SQL per concatenazione.
     *
     * @param array<int, int> $ids Identificativi nell'ordine voluto
     */
    public function reorder(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return;
        }

        $casi = [];
        $elenco = [];
        $params = [];

        foreach ($ids as $posizione => $id) {
            $casi[] = 'WHEN :id' . $posizione . ' THEN :pos' . $posizione;
            $elenco[] = ':lista' . $posizione;

            $params['id' . $posizione] = $id;
            $params['pos' . $posizione] = $posizione;
            $params['lista' . $posizione] = $id;
        }

        Db::execute(
            'UPDATE {{apartments}}
             SET sort_order = CASE id ' . implode(' ', $casi) . ' END
             WHERE id IN (' . implode(', ', $elenco) . ')',
            $params
        );
    }
}
