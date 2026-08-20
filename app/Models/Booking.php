<?php

/**
 * SW Booking - Prenotazioni
 *
 * ==============================================================
 * checkout E' ESCLUSIVO
 * ==============================================================
 *
 * 10 -> 13 impegna le notti del 10, 11 e 12. Il 13 e' libero, e un
 * altro ospite puo' arrivare quel giorno. E' la stessa convenzione
 * di blocked_periods, e l'opposto di rates.date_end.
 *
 * ==============================================================
 * QUESTA CLASSE NON DECIDE
 * ==============================================================
 *
 * findOverlapping() restituisce le prenotazioni che si sovrappongono
 * a un intervallo: e' un filtro sulla propria tabella, non un
 * giudizio. Stabilire se un periodo sia prenotabile combina
 * prenotazioni, blocchi, stati e scadenze, e appartiene ad
 * AvailabilityService (SPECIFICHE.md par. 1.2 e 1.14).
 *
 * ==============================================================
 * QUALI PRENOTAZIONI OCCUPANO
 * ==============================================================
 *
 *   confirmed                        sempre
 *   pending con expires_at > adesso  finche' la riserva vale
 *   pending scaduta                  NO, anche se ancora marcata
 *                                    pending: un cron fermo non deve
 *                                    congelare il calendario
 *   cancelled, expired               NO
 *
 * @package SWB\Models
 */

declare(strict_types=1);

namespace SWB\Models;

use SWB\Core\Db;

defined('SWB') || exit;

final class Booking extends Model
{
    protected string $table = 'bookings';

    /**
     * Colonne scrivibili.
     *
     * I campi paypal_* sono entrati con il pagamento in linea, i
     * gcal_* con la sincronizzazione del calendario.
     *
     * @var array<int, string>
     */
    protected array $fillable = [
        'code',
        'apartment_id',
        'checkin',
        'checkout',
        'nights',
        'guests',
        'customer_first_name',
        'customer_last_name',
        'customer_email',
        'customer_phone',
        'customer_notes',
        'admin_notes',
        'price_breakdown',
        'subtotal',
        'cleaning_fee',
        'total',
        'deposit_amount',
        'balance_amount',
        'currency',
        'status',
        'payment_method',
        'payment_status',
        'paypal_order_id',
        'paypal_capture_id',
        'paid_at',
        'gcal_event_id',
        'gcal_synced_at',
        'gcal_error',
        'expires_at',
        'source',
        'ip_address',
    ];

    /**
     * Prenotazioni che occupano un intervallo.
     *
     * Forma canonica della sovrapposizione (SPECIFICHE.md par. 1.2):
     *
     *     inizio < :fine AND fine > :inizio
     *
     * Con entrambi gli estremi finali esclusivi, due soggiorni che si
     * toccano non si sovrappongono: chi parte il 13 e chi arriva il
     * 13 convivono.
     *
     * @param  int      $apartmentId
     * @param  string   $checkin   Incluso
     * @param  string   $checkout  Escluso
     * @param  int|null $exceptId  Prenotazione da ignorare, per le modifiche
     * @return array<int, array<string, mixed>>
     */
    public function findOverlapping(
        int $apartmentId,
        string $checkin,
        string $checkout,
        ?int $exceptId = null
    ): array {
        return Db::all(
            'SELECT id, code, checkin, checkout, status
             FROM {{bookings}}
             WHERE apartment_id = :apt
               AND checkin  < :fine
               AND checkout > :inizio
               AND (
                     status = :confermata
                  OR (status = :attesa AND expires_at > NOW())
                   )
               AND (:escludi IS NULL OR id <> :escludi2)
             ORDER BY checkin ASC',
            [
                'apt'        => $apartmentId,
                'fine'       => $checkout,
                'inizio'     => $checkin,
                'confermata' => 'confirmed',
                'attesa'     => 'pending',
                'escludi'    => $exceptId,
                'escludi2'   => $exceptId,
            ]
        );
    }

    /**
     * Come findOverlapping(), ma blocca le righe lette.
     *
     * Serve nell'istante in cui si crea una prenotazione. Senza,
     * fra la lettura e la scrittura resta una finestra di pochi
     * millisecondi in cui una seconda richiesta legge "libero" e
     * inserisce a sua volta: due famiglie allo stesso appartamento
     * di Ferragosto.
     *
     * DEVE essere chiamato dentro una transazione, altrimenti il
     * blocco viene rilasciato subito e non serve a nulla.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findOverlappingForUpdate(
        int $apartmentId,
        string $checkin,
        string $checkout
    ): array {
        return Db::all(
            'SELECT id, code, checkin, checkout, status
             FROM {{bookings}}
             WHERE apartment_id = :apt
               AND checkin  < :fine
               AND checkout > :inizio
               AND (
                     status = :confermata
                  OR (status = :attesa AND expires_at > NOW())
                   )
             FOR UPDATE',
            [
                'apt'        => $apartmentId,
                'fine'       => $checkout,
                'inizio'     => $checkin,
                'confermata' => 'confirmed',
                'attesa'     => 'pending',
            ]
        );
    }

    /**
     * Prenotazione con un certo codice.
     *
     * @return array<string, mixed>|null
     */
    public function findByCode(string $code): ?array
    {
        return $this->findBy(['code' => $code]);
    }

    /**
     * Indica se un codice e' gia' stato usato.
     */
    public function codeExists(string $code): bool
    {
        return $this->exists(['code' => $code]);
    }

    /**
     * Elenco per il pannello, dalla piu' recente.
     *
     * Le mostra TUTTE, compresi gli stati che non occupano piu':
     * l'amministratore deve vedere anche cio' che e' scaduto o
     * annullato, altrimenti non capisce perche' una data si e'
     * liberata.
     *
     * @param  string|null $status Filtro facoltativo
     * @return array<int, array<string, mixed>>
     */
    public function recent(?string $status = null, int $limit = 100): array
    {
        $limite = max(1, min($limit, 500));

        return Db::all(
            'SELECT * FROM {{bookings}}
             WHERE (:stato IS NULL OR status = :stato2)
             ORDER BY created_at DESC
             LIMIT ' . $limite,
            ['stato' => $status, 'stato2' => $status]
        );
    }

    /**
     * Marca come scadute le prenotazioni in attesa oltre il termine.
     *
     * Restituisce gli identificativi di quelle cambiate, cosi' che
     * il servizio possa avvisarne i clienti. Non decide quando
     * chiamarla: e' il servizio a stabilire la frequenza.
     *
     * @return array<int, int>
     */
    public function expireStale(): array
    {
        // Prima si leggono, poi si aggiornano: un UPDATE di massa
        // direbbe soltanto quante ne ha cambiate, e senza gli
        // identificativi non si potrebbe avvisare nessuno.
        $scadute = Db::all(
            'SELECT id FROM {{bookings}}
             WHERE status = :attesa
               AND expires_at IS NOT NULL
               AND expires_at < NOW()',
            ['attesa' => 'pending']
        );

        if ($scadute === []) {
            return [];
        }

        Db::execute(
            'UPDATE {{bookings}}
             SET status = :scaduta
             WHERE status = :attesa
               AND expires_at IS NOT NULL
               AND expires_at < NOW()',
            ['scaduta' => 'expired', 'attesa' => 'pending']
        );

        return array_map(static fn (array $r): int => (int) $r['id'], $scadute);
    }
}
