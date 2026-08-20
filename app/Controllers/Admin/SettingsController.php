<?php

/**
 * SW Booking - Impostazioni
 *
 * Tre schede, una alla volta, ciascuna con il proprio pulsante di
 * salvataggio. Salvare una scheda non tocca le altre: un modulo
 * unico con trenta campi rende ogni salvataggio un rischio, e
 * costringe a ricompilare tutto per correggere un IBAN.
 *
 * ==============================================================
 * NON SI CREANO IMPOSTAZIONI NUOVE
 * ==============================================================
 *
 * Ogni chiave scritta qui esiste gia' nel seed della migrazione
 * (DATABASE.md par. 7). Il controller espone cio' che c'e', non
 * inventa configurazione: un'impostazione senza codice che la legge
 * confonde chi apre il pannello e cerca cosa faccia.
 *
 * Per la stessa ragione manca la scheda Aspetto, prevista dalla
 * documentazione: i colori del calendario non hanno ancora un
 * calendario pubblico che li usi.
 *
 * ==============================================================
 * IL GRUPPO CONTA
 * ==============================================================
 *
 * Setting::set() vuole il gruppo di appartenenza, che e' quello
 * assegnato nel seed. Scriverne uno diverso creerebbe un duplicato
 * logico: la stessa chiave classificata in due modi, e la scheda
 * Impostazioni che non la ritrova piu'.
 *
 * @package SWB\Controllers\Admin
 */

declare(strict_types=1);

namespace SWB\Controllers\Admin;

use SWB\Controllers\Controller;
use SWB\Core\Http;
use SWB\Core\Setting;
use SWB\Core\Validator;

defined('SWB') || exit;

final class SettingsController extends Controller
{
    /** Schede disponibili, nell'ordine in cui compaiono. */
    private const TABS = [
        'general' => 'Generale',
        'booking' => 'Prenotazioni',
        'calendar' => 'Calendario',
        'payment' => 'Pagamenti',
        'google'  => 'Google Calendar',
    ];

    protected bool $requiresAuth = true;

    protected string $layout = 'admin';

    /**
     * Mostra una scheda.
     */
    public function index(): void
    {
        $scheda = $this->pickTab(Http::str('tab', 'general'));

        $this->render('admin/settings/index', [
            'schede'  => self::TABS,
            'scheda'  => $scheda,
            'valori'  => $this->currentValues(),
            'errori'  => [],
            'cronUrl' => $this->cronUrl(),
        ]);
    }

    /**
     * Salva la scheda inviata.
     */
    public function save(): void
    {
        $this->requirePost();

        $scheda = $this->pickTab(Http::str('tab', 'general'));

        [$valori, $v] = match ($scheda) {
            'booking' => $this->collectBooking(),
            'payment' => $this->collectPayment(),
            'calendar' => $this->collectCalendar(),
            'google'  => $this->collectGoogle(),
            default   => $this->collectGeneral(),
        };

        if ($v->fails()) {
            $this->render('admin/settings/index', [
                'schede' => self::TABS,
                'scheda' => $scheda,
                'cronUrl' => $this->cronUrl(),
                // I valori appena inviati sostituiscono quelli salvati,
                // cosi' chi ha sbagliato un campo non perde gli altri.
                'valori' => array_merge($this->currentValues(), $valori),
                'errori' => $v->errors(),
            ]);

            return;
        }

        foreach ($valori as $chiave => $valore) {
            Setting::set($chiave, $valore, $this->groupOf($chiave));
        }

        $this->redirect(
            'index.php?r=settings&tab=' . $scheda,
            'Impostazioni salvate.'
        );
    }

    // ==========================================================
    // RACCOLTA E VERIFICA
    // ==========================================================

    /**
     * Scheda Generale.
     *
     * @return array{0: array<string, string>, 1: Validator}
     */
    private function collectGeneral(): array
    {
        $valori = [
            'site_name'       => trim(Http::str('site_name')),
            'site_email'      => trim(Http::str('site_email')),
            'site_phone'      => trim(Http::str('site_phone')),
            'admin_email'     => trim(Http::str('admin_email')),
            'timezone'        => Http::str('timezone', 'Europe/Rome'),
            'currency_symbol' => trim(Http::str('currency_symbol', '€')),
            'date_format'     => Http::str('date_format', 'd/m/Y'),
        ];

        $v = Validator::make($valori, [
            'site_name'       => 'Il nome della struttura',
            'site_email'      => 'L\'indirizzo di posta della struttura',
            'site_phone'      => 'Il telefono',
            'admin_email'     => 'L\'indirizzo dell\'amministratore',
            'currency_symbol' => 'Il simbolo di valuta',
        ])
            ->required('site_name')->maxLen('site_name', 120)
            ->required('site_email')->email('site_email')
            ->maxLen('site_phone', 40)
            ->required('currency_symbol')->maxLen('currency_symbol', 8);

        // Facoltativo, ma se compilato deve essere valido: una
        // notifica inviata a un indirizzo scorretto si perde in
        // silenzio.
        if ($valori['admin_email'] !== '') {
            $v->email('admin_email');
        }

        if (!in_array($valori['timezone'], timezone_identifiers_list(), true)) {
            $v->addFailure('timezone', 'Il fuso orario indicato non e\' riconosciuto.');
        }

        if (!in_array($valori['date_format'], self::dateFormats(), true)) {
            $v->addFailure('date_format', 'Il formato di data indicato non e\' previsto.');
        }

        return [$valori, $v];
    }

    /**
     * Scheda Prenotazioni.
     *
     * @return array{0: array<string, string>, 1: Validator}
     */
    private function collectBooking(): array
    {
        $valori = [
            'booking_min_nights'   => (string) Http::int('booking_min_nights', 1),
            'booking_max_nights'   => (string) Http::int('booking_max_nights', 30),
            'booking_advance_days' => (string) Http::int('booking_advance_days', 0),
            'booking_window_days'  => (string) Http::int('booking_window_days', 540),
            'deposit_type'         => Http::str('deposit_type', 'percent'),
            'deposit_value'        => (string) Http::float('deposit_value', 30.0),
        ];

        $v = Validator::make($valori, [
            'booking_min_nights'   => 'Il soggiorno minimo generale',
            'booking_max_nights'   => 'Il soggiorno massimo',
            'booking_advance_days' => 'Il preavviso minimo',
            'booking_window_days'  => 'La finestra di prenotazione',
            'deposit_type'         => 'Il tipo di caparra',
            'deposit_value'        => 'Il valore della caparra',
        ])
            ->intBetween('booking_min_nights', 1, 365)
            ->intBetween('booking_max_nights', 1, 365)
            ->intBetween('booking_advance_days', 0, 365)
            ->intBetween('booking_window_days', 1, 1095)
            ->in('deposit_type', ['percent', 'fixed', 'none'])
            ->notNegative('deposit_value');

        if ((int) $valori['booking_max_nights'] < (int) $valori['booking_min_nights']) {
            $v->addFailure(
                'booking_max_nights',
                'Il soggiorno massimo non puo\' essere inferiore al minimo.'
            );
        }

        // Una percentuale oltre il cento per cento chiederebbe piu'
        // del totale. PricingService la ridurrebbe comunque, ma un
        // valore impossibile va rifiutato dove viene scritto.
        if ($valori['deposit_type'] === 'percent' && (float) $valori['deposit_value'] > 100) {
            $v->addFailure('deposit_value', 'Una caparra in percentuale non puo\' superare il 100%.');
        }

        return [$valori, $v];
    }

    /**
     * Scheda Pagamenti.
     *
     * Solo configurazione: il flusso di pagamento arriva con la 0.2
     * per il bonifico e con la 0.4 per PayPal. Qui si raccolgono i
     * dati da mostrare al cliente.
     *
     * @return array{0: array<string, string>, 1: Validator}
     */
    private function collectPayment(): array
    {
        $valori = [
            'payment_bank_enabled'   => Http::bool('payment_bank_enabled') ? '1' : '0',
            'payment_paypal_enabled' => Http::bool('payment_paypal_enabled') ? '1' : '0',
            'paypal_mode'            => Http::str('paypal_mode', 'sandbox'),
            'paypal_client_id'       => trim(Http::str('paypal_client_id')),
            'bank_account_holder'    => trim(Http::str('bank_account_holder')),
            'bank_name'              => trim(Http::str('bank_name')),
            'bank_iban'              => strtoupper(
                str_replace(' ', '', trim(Http::str('bank_iban')))
            ),
            'bank_bic'               => strtoupper(trim(Http::str('bank_bic'))),
            'bank_instructions'      => trim(Http::str('bank_instructions')),
        ];

        // Il segreto si riscrive solo se il campo e' stato compilato:
        // il modulo non lo ripropone mai, e un invio a vuoto
        // cancellerebbe una credenziale funzionante.
        $segreto = trim(Http::str('paypal_secret'));

        if ($segreto !== '') {
            $valori['paypal_secret'] = $segreto;
        }

        $v = Validator::make($valori, [
            'paypal_client_id'    => 'L\'identificativo PayPal',
            'bank_account_holder' => 'L\'intestatario del conto',
            'bank_name'           => 'Il nome della banca',
            'bank_iban'           => 'L\'IBAN',
            'bank_bic'            => 'Il BIC',
            'bank_instructions'   => 'Le istruzioni',
        ])
            ->maxLen('bank_account_holder', 120)
            ->maxLen('bank_name', 120)
            ->maxLen('bank_instructions', 1000)
            ->maxLen('paypal_client_id', 120)
            ->in('paypal_mode', ['sandbox', 'live']);

        // PayPal attivo senza credenziali non e' utilizzabile: il
        // metodo non comparirebbe comunque all'ospite, e dirlo qui
        // evita di credere che sia in funzione.
        if ($valori['payment_paypal_enabled'] === '1') {
            $configurato = $valori['paypal_client_id'] !== ''
                && ($segreto !== '' || trim((string) Setting::get('paypal_secret', '')) !== '');

            if (!$configurato) {
                $v->addFailure(
                    'paypal_client_id',
                    'Con PayPal attivo servono identificativo e segreto, '
                    . 'altrimenti il metodo non viene mostrato ai clienti.'
                );
            }
        }

        // Il bonifico attivo senza IBAN e senza intestatario non e'
        // pagabile: il cliente vedrebbe una schermata vuota al
        // momento peggiore.
        if ($valori['payment_bank_enabled'] === '1') {
            if ($valori['bank_iban'] === '') {
                $v->addFailure('bank_iban', 'Con il bonifico attivo l\'IBAN e\' obbligatorio.');
            }

            if ($valori['bank_account_holder'] === '') {
                $v->addFailure(
                    'bank_account_holder',
                    'Con il bonifico attivo l\'intestatario e\' obbligatorio.'
                );
            }
        }

        // Verifica di forma, non di esistenza: due lettere di paese,
        // due cifre di controllo, poi da 11 a 30 caratteri. Un IBAN
        // formalmente valido puo' comunque non esistere, e non e'
        // compito di questo software accertarlo.
        if (
            $valori['bank_iban'] !== ''
            && preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $valori['bank_iban']) !== 1
        ) {
            $v->addFailure('bank_iban', 'L\'IBAN non ha un formato valido.');
        }

        if (
            $valori['bank_bic'] !== ''
            && preg_match('/^[A-Z0-9]{8}([A-Z0-9]{3})?$/', $valori['bank_bic']) !== 1
        ) {
            $v->addFailure('bank_bic', 'Il BIC deve avere 8 oppure 11 caratteri.');
        }

        return [$valori, $v];
    }

    /**
     * Scheda Calendario.
     *
     * Righe e colonne, distinte fra schermo largo e telefono: tre
     * mesi affiancati sono la forma con cui si vede una stagione
     * intera, ma su un telefono due non ci starebbero leggibili.
     *
     * I limiti non sono arbitrari: oltre tre righe il calendario
     * diventa piu' alto dello schermo e si perde il senso di
     * "vedere tutto insieme", oltre quattro colonne le celle
     * scendono sotto la dimensione minima toccabile.
     *
     * @return array{0: array<string, string>, 1: Validator}
     */
    private function collectCalendar(): array
    {
        $valori = [
            'calendar_desktop_rows' => (string) Http::int('calendar_desktop_rows', 1),
            'calendar_desktop_cols' => (string) Http::int('calendar_desktop_cols', 3),
            'calendar_mobile_rows'  => (string) Http::int('calendar_mobile_rows', 1),
            'calendar_mobile_cols'  => (string) Http::int('calendar_mobile_cols', 1),
            'calendar_show_prices'  => Http::bool('calendar_show_prices') ? '1' : '0',
            'calendar_months_ahead' => (string) Http::int('calendar_months_ahead', 12),
        ];

        $v = Validator::make($valori, [
            'calendar_desktop_rows' => 'Le righe su schermo largo',
            'calendar_desktop_cols' => 'Le colonne su schermo largo',
            'calendar_mobile_rows'  => 'Le righe su telefono',
            'calendar_mobile_cols'  => 'Le colonne su telefono',
            'calendar_months_ahead' => 'I mesi consultabili',
        ])
            ->intBetween('calendar_desktop_rows', 1, 3)
            ->intBetween('calendar_desktop_cols', 1, 4)
            ->intBetween('calendar_mobile_rows', 1, 3)
            ->intBetween('calendar_mobile_cols', 1, 2)
            ->intBetween('calendar_months_ahead', 1, 24);

        return [$valori, $v];
    }

    /**
     * Scheda Google Calendar.
     *
     * @return array{0: array<string, string>, 1: Validator}
     */
    private function collectGoogle(): array
    {
        // Nessun calendario qui: e' di ogni appartamento, e si
        // imposta dalla sua scheda. Qui restano solo le credenziali,
        // che sono dell'installazione.
        $valori = [
            'gcal_enabled'     => Http::bool('gcal_enabled') ? '1' : '0',
            'gcal_event_title' => trim(Http::str('gcal_event_title', '{apartment} - {customer}')),
        ];

        // Come per il segreto di PayPal: il file delle credenziali
        // non viene mai rimostrato, e un invio a vuoto non lo
        // cancella.
        $credenziali = trim(Http::str('gcal_service_account'));

        if ($credenziali !== '') {
            $valori['gcal_service_account'] = $credenziali;
        }

        $v = Validator::make($valori, [
            'gcal_event_title' => 'Il titolo degli eventi',
        ])
            ->required('gcal_event_title')->maxLen('gcal_event_title', 190);

        // Un file che non e' un JSON valido, o a cui mancano i due
        // campi che servono, verrebbe scoperto solo alla prima
        // prenotazione confermata.
        if ($credenziali !== '') {
            $dati = json_decode($credenziali, true);

            if (!is_array($dati) || !isset($dati['client_email'], $dati['private_key'])) {
                $v->addFailure(
                    'gcal_service_account',
                    'Il file non e\' valido: deve essere il JSON dell\'account di servizio, '
                    . 'con client_email e private_key.'
                );
            }
        }

        if ($valori['gcal_enabled'] === '1') {
            $haCredenziali = $credenziali !== ''
                || trim((string) Setting::get('gcal_service_account', '')) !== '';

            if (!$haCredenziali) {
                $v->addFailure(
                    'gcal_service_account',
                    'Con la sincronizzazione attiva servono le credenziali '
                    . 'dell\'account di servizio.'
                );
            }
        }

        return [$valori, $v];
    }

    // ==========================================================
    // SUPPORTO
    // ==========================================================

    /**
     * Indirizzo completo per avviare la manutenzione via HTTP.
     *
     * Mostrato nel pannello perche' altrimenti la chiave, generata a
     * caso all'installazione, resterebbe introvabile.
     */
    private function cronUrl(): string
    {
        $chiave = trim((string) Setting::get('cron_key', ''));

        if ($chiave === '') {
            return '';
        }

        $base = rtrim((string) Setting::get('site_url', ''), '/');

        return ($base !== '' ? $base : '') . '/cron.php?key=' . $chiave;
    }

    /**
     * Valori attualmente salvati, per tutte le schede.
     *
     * @return array<string, string>
     */
    private function currentValues(): array
    {
        return array_merge(
            Setting::group('general'),
            Setting::group('booking'),
            Setting::group('payment'),
            Setting::group('google'),
            Setting::group('calendar'),
            ['admin_email' => (string) Setting::get('admin_email', '')]
        );
    }

    /**
     * Gruppo di appartenenza di una chiave.
     *
     * Deve corrispondere a quello del seed: la stessa chiave
     * classificata in due gruppi diversi sparirebbe dalla scheda che
     * la legge.
     */
    private function groupOf(string $chiave): string
    {
        if ($chiave === 'admin_email') {
            return 'admin';
        }

        if (str_starts_with($chiave, 'paypal_')) {
            return 'payment';
        }

        if (str_starts_with($chiave, 'booking_') || str_starts_with($chiave, 'deposit_')) {
            return 'booking';
        }

        if (str_starts_with($chiave, 'payment_') || str_starts_with($chiave, 'bank_')) {
            return 'payment';
        }

        if (str_starts_with($chiave, 'gcal_')) {
            return 'google';
        }

        if (str_starts_with($chiave, 'calendar_')) {
            return 'calendar';
        }

        return 'general';
    }

    /**
     * Scheda richiesta, con ripiego sulla prima.
     */
    private function pickTab(string $richiesta): string
    {
        return array_key_exists($richiesta, self::TABS) ? $richiesta : 'general';
    }

    /**
     * Formati di data proposti.
     *
     * @return array<int, string>
     */
    public static function dateFormats(): array
    {
        return ['d/m/Y', 'd-m-Y', 'Y-m-d', 'm/d/Y', 'd.m.Y'];
    }
}
