<?php

/**
 * SW Booking - Base dei controller
 *
 * Un controller traduce: richiesta HTTP -> chiamata a un servizio ->
 * risposta. Non contiene regole di dominio e non contiene SQL.
 *
 * ==============================================================
 * COSA FA UN CONTROLLER
 * ==============================================================
 *
 *   1. legge l'ingresso con Http
 *   2. lo verifica con Validator
 *   3. chiama un Service o un Model
 *   4. sceglie cosa mostrare
 *
 * Se in un controller compare un calcolo di prezzo, una condizione
 * sulla disponibilita' o una query, quel codice appartiene a un
 * Service o a un Model.
 *
 * ==============================================================
 * IL CONTESTO COMUNE
 * ==============================================================
 *
 * View non legge Setting (SPECIFICHE.md par. 5): riceve solo dati.
 * E' questa classe a comporre, una volta sola, cio' che serve a ogni
 * pagina - nome della struttura, valuta, formato delle date, messaggi
 * temporanei, token CSRF - cosi' che nessun controller debba
 * ripeterlo e nessun template debba andarselo a cercare.
 *
 * @package SWB\Controllers
 */

declare(strict_types=1);

namespace SWB\Controllers;

use SWB\Core\Auth;
use SWB\Core\Http;
use SWB\Core\Session;
use SWB\Core\Setting;
use SWB\Core\View;

defined('SWB') || exit;

abstract class Controller
{
    /**
     * Se vero, l'accesso al pannello e' obbligatorio.
     *
     * Verificato nel costruttore, quindi prima di qualunque metodo:
     * il router istanzia e poi chiama, e non esiste modo di
     * raggiungere un'azione saltando questo controllo.
     *
     * Un valore booleano invece di una classe AdminController
     * intermedia: eviterebbe otto ripetizioni, ma al prezzo di un
     * livello di ereditarieta' per una riga di codice.
     */
    protected bool $requiresAuth = false;

    /** Layout predefinito delle pagine di questo controller. */
    protected string $layout = 'front';

    public function __construct()
    {
        if ($this->requiresAuth) {
            Auth::requireLogin();
        }
    }

    // ==========================================================
    // RISPOSTE
    // ==========================================================

    /**
     * Mostra una pagina.
     *
     * Al contesto della pagina si aggiunge quello comune, che il
     * template puo' usare senza saperne l'origine.
     *
     * @param string               $template Percorso relativo a app/Views
     * @param array<string, mixed> $data
     * @param string|null          $layout   Null usa quello del controller
     */
    protected function render(string $template, array $data = [], ?string $layout = null): void
    {
        View::render($template, array_merge($this->context(), $data), $layout ?? $this->layout);
    }

    /**
     * Rimanda a un'altra pagina, con un messaggio da mostrare li'.
     *
     * E' la conclusione naturale di ogni scrittura andata a buon
     * fine: rimandare invece di disegnare impedisce che un
     * aggiornamento della pagina ripeta l'operazione.
     *
     * @param string      $path
     * @param string|null $message
     * @param string      $type    success|error|warning|info
     */
    protected function redirect(string $path, ?string $message = null, string $type = 'success'): never
    {
        if ($message !== null) {
            Session::flash($type, $message);
        }

        Http::redirect($path);
    }

    /**
     * Rimanda alla pagina da cui e' arrivata la richiesta.
     *
     * Usato quando un modulo non supera la verifica: l'utente
     * ritrova la pagina con il messaggio, senza perdere il contesto.
     *
     * @param array<string, string> $errors
     */
    protected function back(string $path, array $errors): never
    {
        foreach ($errors as $messaggio) {
            Session::flash('error', $messaggio);
        }

        Http::redirect($path);
    }

    // ==========================================================
    // INGRESSO
    // ==========================================================

    /**
     * Rifiuta la richiesta se non e' una scrittura valida.
     *
     * Da chiamare all'inizio di ogni azione che modifica dati: il
     * metodo deve essere POST e il token CSRF valido.
     */
    protected function requirePost(): void
    {
        if (!Http::isPost()) {
            Http::abort(405, 'Metodo non consentito.');
        }

        Session::checkToken();
    }

    // ==========================================================
    // CONTESTO
    // ==========================================================

    /**
     * Dati disponibili in ogni pagina.
     *
     * I messaggi temporanei vengono prelevati qui, quindi consumati:
     * una pagina che non li mostra li perde, ed e' il comportamento
     * voluto - un messaggio che sopravvive a piu' pagine confonde.
     *
     * @return array<string, mixed>
     */
    private function context(): array
    {
        return [
            'siteName'   => (string) Setting::get('site_name', 'SW Booking'),
            'siteEmail'  => (string) Setting::get('site_email', ''),
            'sitePhone'  => (string) Setting::get('site_phone', ''),
            'currency'   => (string) Setting::get('currency_symbol', '€'),
            'dateFormat' => (string) Setting::get('date_format', 'd/m/Y'),
            'flashes'    => Session::flashes(),
            'csrfField'  => Session::tokenField(),
            'action'     => Http::str('r', ''),
            'version'    => SWB_VERSION,
        ];
    }
}
