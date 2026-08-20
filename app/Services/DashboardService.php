<?php

/**
 * SW Booking - Dati della dashboard
 *
 * In questa versione il software e' appena installato e non esistono
 * ancora prenotazioni. La domanda di chi apre il pannello non e'
 * "quante prenotazioni ho?" ma "posso andare online?".
 *
 * La dashboard e' quindi un controllo di preparazione: dice cosa
 * manca perche' il sito sia vendibile. I contatori di arrivi,
 * partenze e incassi arrivano nella versione 0.2 insieme alle
 * prenotazioni, quando avranno un significato: quattro zeri non
 * informano nessuno.
 *
 * ==============================================================
 * COMPOSITORE, CON UNA DOMANDA PROPRIA
 * ==============================================================
 *
 * Non decide nulla del dominio: non stabilisce se una data sia
 * prenotabile ne' quanto costi una notte. Chiede fatti a chi li
 * possiede e li accosta.
 *
 * Possiede pero' una domanda sua: "la configurazione e' completa?".
 * Non e' una regola del dominio delle prenotazioni, e' una regola di
 * prodotto - quali mancanze meritano un avviso e con quale urgenza -
 * e vive qui perche' non ha altro posto naturale.
 *
 * La distinzione conta: se un giorno comparisse qui un giudizio su
 * disponibilita' o prezzi, quello sarebbe uno sconfinamento.
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\Environment;
use SWB\Core\Log;
use SWB\Core\Setting;
use SWB\Models\Apartment;

defined('SWB') || exit;

final class DashboardService
{
    /** Impedisce di andare online: va risolto subito. */
    public const CRITICAL = 'critical';

    /** Il sito funziona, ma qualcosa non e' come dovrebbe. */
    public const WARNING = 'warning';

    /** Informazione utile, nessuna azione necessaria. */
    public const INFO = 'info';

    private Apartment $apartments;
    private PricingService $pricing;

    public function __construct()
    {
        $this->apartments = new Apartment();
        $this->pricing = new PricingService();
    }

    /**
     * Stato del sistema per la pagina iniziale del pannello.
     *
     *     [
     *       'ready'      => bool,   nessun avviso critico
     *       'apartments' => int,    unita' attive
     *       'checks'     => array,  avvisi, dal piu' urgente
     *     ]
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $attivi = $this->apartments->active();
        $avvisi = [];

        foreach ($this->installer() as $avviso) {
            $avvisi[] = $avviso;
        }

        foreach ($this->storage() as $avviso) {
            $avvisi[] = $avviso;
        }

        foreach ($this->apartmentChecks($attivi) as $avviso) {
            $avvisi[] = $avviso;
        }

        foreach ($this->settings() as $avviso) {
            $avvisi[] = $avviso;
        }

        foreach ($this->errors() as $avviso) {
            $avvisi[] = $avviso;
        }

        // I piu' urgenti in cima: chi apre il pannello deve vedere
        // subito cio' che impedisce di vendere.
        $ordine = [self::CRITICAL => 0, self::WARNING => 1, self::INFO => 2];

        usort(
            $avvisi,
            static fn (array $a, array $b): int => $ordine[$a['level']] <=> $ordine[$b['level']]
        );

        $critici = array_filter(
            $avvisi,
            static fn (array $a): bool => $a['level'] === self::CRITICAL
        );

        return [
            'ready'      => $critici === [] && $attivi !== [],
            'apartments' => count($attivi),
            'checks'     => $avvisi,
        ];
    }

    // ==========================================================
    // CONTROLLI
    // ==========================================================

    /**
     * L'installer deve sparire dopo l'installazione.
     *
     * Finche' resta, chiunque puo' eseguirlo. Si autoelimina da solo,
     * ma su alcuni hosting il permesso di scrittura manca e la
     * cancellazione fallisce senza che nessuno se ne accorga.
     *
     * @return array<int, array<string, string>>
     */
    private function installer(): array
    {
        if (!is_file(SWB_ROOT . '/install.php')) {
            return [];
        }

        return [[
            'level'   => self::CRITICAL,
            'message' => 'Il file install.php e\' ancora presente. '
                . 'Eliminalo via FTP: finche\' resta, chiunque puo\' eseguirlo.',
        ]];
    }

    /**
     * Le cartelle che il programma deve poter scrivere.
     *
     * L'elenco e le conseguenze vivono in Environment, che li
     * condivide con l'installer: prima esistevano due elenchi con
     * messaggi diversi per lo stesso problema.
     *
     * @return array<int, array<string, string>>
     */
    private function storage(): array
    {
        $avvisi = [];

        foreach (Environment::unwritableDirs() as $percorso => $conseguenza) {
            $avvisi[] = [
                'level'   => self::WARNING,
                'message' => 'La cartella ' . $percorso . ' non e\' scrivibile: '
                    . $conseguenza . '.',
            ];
        }

        return $avvisi;
    }

    /**
     * Stato degli appartamenti.
     *
     * "Senza prezzo" non viene dedotto qui: PricingService restituisce
     * i minimi solo per le unita' vendibili, e la differenza con
     * quelle attive e' esattamente l'elenco di chi non lo e'. La
     * regola su cosa renda vendibile un appartamento resta di chi la
     * possiede.
     *
     * @param  array<int, array<string, mixed>> $attivi
     * @return array<int, array<string, string>>
     */
    private function apartmentChecks(array $attivi): array
    {
        if ($attivi === []) {
            return [[
                'level'   => self::CRITICAL,
                'message' => 'Non hai ancora nessun appartamento attivo. '
                    . 'Creane uno per iniziare a ricevere richieste.',
            ]];
        }

        $avvisi = [];
        $vendibili = $this->pricing->minPriceByApartment();

        $senzaPrezzo = [];

        foreach ($attivi as $apartment) {
            $id = (int) $apartment['id'];

            if (!isset($vendibili[$id])) {
                $senzaPrezzo[] = (string) $apartment['name'];
            }
        }

        if ($senzaPrezzo !== []) {
            $avvisi[] = [
                'level'   => self::CRITICAL,
                'message' => 'Nessun prezzo definito per: ' . implode(', ', $senzaPrezzo)
                    . '. Il calendario mostrera\' tutte le date come non prenotabili.',
            ];
        }

        return $avvisi;
    }

    /**
     * Impostazioni indispensabili.
     *
     * @return array<int, array<string, string>>
     */
    private function settings(): array
    {
        $avvisi = [];

        if ((string) Setting::get('site_email', '') === '') {
            $avvisi[] = [
                'level'   => self::WARNING,
                'message' => 'Non hai indicato un indirizzo di posta della struttura: '
                    . 'non riceverai le notifiche delle richieste.',
            ];
        }

        if ((string) Setting::get('site_name', '') === '') {
            $avvisi[] = [
                'level'   => self::WARNING,
                'message' => 'Il nome della struttura non e\' stato impostato: '
                    . 'compare nelle pagine pubbliche.',
            ];
        }

        return $avvisi;
    }

    /**
     * Errori registrati di recente.
     *
     * @return array<int, array<string, string>>
     */
    private function errors(): array
    {
        $quanti = Log::countRecentErrors(7);

        if ($quanti === 0) {
            return [];
        }

        return [[
            'level'   => self::INFO,
            'message' => $quanti === 1
                ? 'E\' stato registrato 1 errore negli ultimi 7 giorni.'
                : 'Sono stati registrati ' . $quanti . ' errori negli ultimi 7 giorni.',
        ]];
    }
}
