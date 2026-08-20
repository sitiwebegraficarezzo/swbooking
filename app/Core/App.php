<?php

/**
 * SW Booking - Avvio dell'applicazione
 *
 * Prepara l'ambiente di esecuzione e passa la mano al router.
 *
 * Non conosce la configurazione (Config), non conosce le rotte
 * (Router), non produce output (View, Http). Fa una cosa sola:
 * mettere l'applicazione nelle condizioni di funzionare.
 *
 * Aprendo questo file si deve capire l'intero avvio in meno di un
 * minuto. Se in futuro serve aggiungere un passo, prima ci si chiede
 * se appartiene davvero all'avvio.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

use Throwable;

defined('SWB') || exit;

final class App
{
    /** Fuso usato quando quello configurato non e' utilizzabile. */
    private const FALLBACK_TIMEZONE = 'Europe/Rome';

    /**
     * Prepara l'ambiente di esecuzione.
     *
     * L'ordine non e' arbitrario:
     *   1. senza configurazione non si fa nulla
     *   2. gli handler vanno installati prima di codice che puo'
     *      fallire, cosi' anche un errore nei passi successivi
     *      finisce nel registro
     *   3. la sessione va aperta prima che un controller la usi
     *   4. il fuso richiede il database, quindi viene per ultimo
     */
    public static function boot(): void
    {
        Config::load();
        self::registerHandlers();
        Session::start();
        self::applyTimezone();
    }

    /**
     * Serve una richiesta pubblica.
     */
    public static function runFront(): void
    {
        Router::dispatch('front', 'home');
    }

    /**
     * Serve una richiesta amministrativa.
     *
     * L'autenticazione e' verificata dai controller: il router
     * instrada e basta.
     */
    public static function runAdmin(): void
    {
        Router::dispatch('admin', 'dashboard');
    }

    // ==========================================================
    // AMBIENTE DI ESECUZIONE
    // ==========================================================

    /**
     * Sostituisce gli handler di emergenza di bootstrap.php con
     * quelli definitivi, basati su Log.
     *
     * Da questo momento ogni errore non gestito finisce nel registro
     * ed e' consultabile dal pannello, senza bisogno di un accesso
     * FTP.
     */
    private static function registerHandlers(): void
    {
        $debug = Config::isDebug();

        ini_set('display_errors', $debug ? '1' : '0');

        set_exception_handler(static function (Throwable $e) use ($debug): void {
            Log::error('app', $e->getMessage(), [
                'tipo' => $e::class,
                'file' => $e->getFile(),
                'riga' => $e->getLine(),
            ]);

            // Il dettaglio tecnico raggiunge il browser solo in
            // diagnostica: percorsi e numeri di riga sono utili a chi
            // attacca e inutili a chi visita il sito.
            if ($debug) {
                Http::abort(500, sprintf(
                    '%s: %s in %s:%d',
                    $e::class,
                    $e->getMessage(),
                    $e->getFile(),
                    $e->getLine()
                ));
            }

            Http::abort(500, 'Si e\' verificato un errore.');
        });
    }

    /**
     * Applica il fuso orario salvato nelle impostazioni.
     *
     * Un valore non riconosciuto viene registrato e sostituito dal
     * predefinito, senza fermare l'applicazione: un fuso sbagliato
     * sposta gli arrivi di un giorno, ma un'eccezione qui renderebbe
     * irraggiungibile il pannello dal quale correggerlo.
     */
    private static function applyTimezone(): void
    {
        $tz = Setting::get('timezone', self::FALLBACK_TIMEZONE);

        if (!is_string($tz) || !in_array($tz, timezone_identifiers_list(), true)) {
            Log::warning('app', 'Fuso orario non riconosciuto', ['valore' => $tz]);
            $tz = self::FALLBACK_TIMEZONE;
        }

        date_default_timezone_set($tz);
    }
}
