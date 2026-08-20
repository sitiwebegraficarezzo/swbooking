<?php

/**
 * SW Booking - Installazione guidata
 *
 * Sei passi: benvenuto, requisiti, database, amministratore,
 * struttura, fine.
 *
 * ==============================================================
 * NON ESTENDE Controller
 * ==============================================================
 *
 * Controller::render() compone il contesto leggendo Setting, quindi
 * il database. Nei primi tre passi il database non esiste ancora.
 *
 * Questa classe usa View direttamente e compone un contesto proprio,
 * ridotto: nome del passo, errori, valori gia' inseriti.
 *
 * ==============================================================
 * IL PASSO NON E' UNO STATO SALVATO
 * ==============================================================
 *
 * Ogni passo riceve dal precedente cio' che gli serve tramite la
 * sessione, e verifica di nuovo le proprie condizioni. Non esiste
 * una macchina a stati da mantenere coerente: chi ricarica una
 * pagina o torna indietro non rompe nulla.
 *
 * @package SWB\Controllers
 */

declare(strict_types=1);

namespace SWB\Controllers;

use SWB\Core\Config;
use SWB\Core\Db;
use SWB\Core\Environment;
use SWB\Core\H;
use SWB\Core\Http;
use SWB\Core\Migrations;
use SWB\Core\Session;
use SWB\Core\Setting;
use SWB\Core\Validator;
use SWB\Core\View;
use Throwable;

defined('SWB') || exit;

final class InstallController
{
    /** Passi nell'ordine in cui si attraversano. */
    private const STEPS = ['welcome', 'requirements', 'database', 'admin', 'site', 'done'];

    /** Chiave di sessione con i dati raccolti. */
    private const DATA_KEY = '_install';

    /**
     * Esegue il passo richiesto.
     */
    public function run(): void
    {
        Session::start();

        // ==========================================================
        // TRE SITUAZIONI, NON DUE
        // ==========================================================
        //
        //   config.php assente          -> installazione
        //   config.php + schema vecchio -> AGGIORNAMENTO
        //   config.php + schema attuale -> non c'e' nulla da fare
        //
        // Senza la seconda, chi carica una versione nuova sopra
        // un'installazione funzionante verrebbe rimandato al primo
        // passo e gli sarebbero chieste di nuovo le credenziali del
        // database, sovrascrivendo un config.php gia' corretto.

        if ($this->needsUpgrade()) {
            $this->upgrade();

            return;
        }

        // Un'installazione gia' completata non si rifa': sarebbe il
        // modo piu' semplice per azzerare un sito in produzione.
        if ($this->alreadyInstalled()) {
            $this->show('installed', []);

            return;
        }

        $passo = Http::str('step', 'welcome');

        if (!in_array($passo, self::STEPS, true)) {
            $passo = 'welcome';
        }

        match ($passo) {
            'requirements' => $this->requirements(),
            'database'     => $this->database(),
            'admin'        => $this->admin(),
            'site'         => $this->site(),
            'done'         => $this->done(),
            default        => $this->show('welcome', []),
        };
    }

    // ==========================================================
    // PASSI
    // ==========================================================

    /**
     * 2. Requisiti del server.
     *
     * Un requisito mancante blocca l'avanzamento; un avvertimento no.
     * La differenza e' fra "non funzionera'" e "funzionera' peggio".
     */
    private function requirements(): void
    {
        $this->show('requirements', [
            'controlli'      => Environment::check(),
            'puoiProseguire' => !Environment::hasBlockers(),
        ]);
    }

    /**
     * 3. Connessione al database.
     *
     * La connessione viene provata prima di salvare qualunque cosa:
     * un config.php scritto con credenziali sbagliate lascerebbe il
     * sito inutilizzabile e l'installer bloccato.
     */
    private function database(): void
    {
        $dati = $this->stored();

        if (!Http::isPost()) {
            $this->show('database', ['dati' => $dati, 'errori' => []]);

            return;
        }

        Session::checkToken();

        $campi = [
            'db_host'   => Http::str('db_host', 'localhost'),
            'db_name'   => Http::str('db_name'),
            'db_user'   => Http::str('db_user'),
            'db_pass'   => Http::str('db_pass'),
            'db_prefix' => Http::str('db_prefix', 'swb_'),
        ];

        $v = Validator::make($campi, [
            'db_host'   => 'L\'indirizzo del server',
            'db_name'   => 'Il nome del database',
            'db_user'   => 'L\'utente del database',
            'db_prefix' => 'Il prefisso delle tabelle',
        ])
            ->required('db_host')
            ->required('db_name')
            ->required('db_user')
            ->required('db_prefix');

        if (!$v->fails() && preg_match('/^[a-z0-9_]*$/', $campi['db_prefix']) !== 1) {
            $v->addFailure(
                'db_prefix',
                'Il prefisso puo\' contenere solo lettere minuscole, cifre e trattini bassi.'
            );
        }

        if ($v->fails()) {
            $this->show('database', ['dati' => array_merge($dati, $campi), 'errori' => $v->errors()]);

            return;
        }

        // Il salt si genera adesso e resta lo stesso per tutta
        // l'installazione: rigenerarlo a ogni passo renderebbe
        // illeggibile quanto gia' cifrato.
        $campi['app_salt'] = $dati['app_salt'] ?? bin2hex(random_bytes(32));

        $errore = $this->tryConnection($campi);

        if ($errore !== null) {
            $this->show('database', [
                'dati'   => array_merge($dati, $campi),
                'errori' => ['db_host' => $errore],
            ]);

            return;
        }

        $this->store(array_merge($dati, $campi));

        Http::redirect('install.php?step=admin');
    }

    /**
     * 4. Amministratore.
     */
    private function admin(): void
    {
        $dati = $this->stored();

        if (!isset($dati['db_name'])) {
            Http::redirect('install.php?step=database');
        }

        if (!Http::isPost()) {
            $this->show('admin', ['dati' => $dati, 'errori' => []]);

            return;
        }

        Session::checkToken();

        $campi = [
            'admin_username' => Http::str('admin_username'),
            'admin_email'    => Http::str('admin_email'),
            'admin_password' => Http::str('admin_password'),
            'admin_password2' => Http::str('admin_password2'),
        ];

        $v = Validator::make($campi, [
            'admin_username'  => 'Il nome utente',
            'admin_email'     => 'L\'indirizzo di posta',
            'admin_password'  => 'La password',
            'admin_password2' => 'La conferma della password',
        ])
            ->required('admin_username')->minLen('admin_username', 3)->maxLen('admin_username', 40)
            ->required('admin_email')->email('admin_email')
            ->required('admin_password')->minLen('admin_password', 8)
            ->required('admin_password2');

        if (!$v->fails() && $campi['admin_password'] !== $campi['admin_password2']) {
            $v->addFailure('admin_password2', 'Le due password non coincidono.');
        }

        if ($v->fails()) {
            $this->show('admin', ['dati' => array_merge($dati, $campi), 'errori' => $v->errors()]);

            return;
        }

        // La password non viene conservata in chiaro nemmeno per il
        // tempo dell'installazione: si registra solo l'impronta.
        $dati['admin_username'] = $campi['admin_username'];
        $dati['admin_email'] = $campi['admin_email'];
        $dati['admin_hash'] = password_hash($campi['admin_password'], PASSWORD_DEFAULT);

        $this->store($dati);

        Http::redirect('install.php?step=site');
    }

    /**
     * 5. Dati della struttura, e installazione vera e propria.
     */
    private function site(): void
    {
        $dati = $this->stored();

        if (!isset($dati['admin_hash'])) {
            Http::redirect('install.php?step=admin');
        }

        if (!Http::isPost()) {
            $this->show('site', ['dati' => $dati, 'errori' => []]);

            return;
        }

        Session::checkToken();

        $campi = [
            'site_name'  => Http::str('site_name'),
            'site_email' => Http::str('site_email'),
            'site_phone' => Http::str('site_phone'),
            'timezone'   => Http::str('timezone', 'Europe/Rome'),
        ];

        $v = Validator::make($campi, [
            'site_name'  => 'Il nome della struttura',
            'site_email' => 'L\'indirizzo di posta',
        ])
            ->required('site_name')->maxLen('site_name', 120)
            ->required('site_email')->email('site_email')
            ->maxLen('site_phone', 40);

        if (!$v->fails() && !in_array($campi['timezone'], timezone_identifiers_list(), true)) {
            $v->addFailure('timezone', 'Il fuso orario indicato non e\' riconosciuto.');
        }

        if ($v->fails()) {
            $this->show('site', ['dati' => array_merge($dati, $campi), 'errori' => $v->errors()]);

            return;
        }

        $dati = array_merge($dati, $campi);

        try {
            $this->install($dati);
        } catch (Throwable $e) {
            $this->show('site', [
                'dati'   => $dati,
                'errori' => ['site_name' => 'Installazione non riuscita: ' . $e->getMessage()],
            ]);

            return;
        }

        $this->store($dati);

        Http::redirect('install.php?step=done');
    }

    /**
     * 6. Conclusione.
     */
    private function done(): void
    {
        $scritto = $this->writeConfig($this->stored());

        Session::forget(self::DATA_KEY);

        $eliminato = @unlink(SWB_ROOT . '/install.php');

        $this->show('done', [
            'configScritto' => $scritto,
            'configManuale' => $scritto ? '' : $this->configContent($this->stored()),
            'eliminato'     => $eliminato,
        ]);
    }

    // ==========================================================
    // INSTALLAZIONE
    // ==========================================================

    /**
     * Crea lo schema e registra le impostazioni raccolte.
     *
     * @param array<string, string> $dati
     */
    private function install(array $dati): void
    {
        Config::loadFrom($dati);

        Migrations::run();

        Setting::flush();

        Setting::set('admin_username', $dati['admin_username'], 'admin');
        Setting::set('admin_password_hash', $dati['admin_hash'], 'admin');
        Setting::set('admin_email', $dati['admin_email'], 'admin');

        Setting::set('site_name', $dati['site_name'], 'general');
        Setting::set('site_email', $dati['site_email'], 'general');
        Setting::set('site_phone', $dati['site_phone'] ?? '', 'general');
        Setting::set('timezone', $dati['timezone'], 'general');
        Setting::set('site_url', $this->baseUrl(), 'general');
    }

    /**
     * Prova la connessione con i dati indicati.
     *
     * @param  array<string, string> $dati
     * @return string|null Messaggio d'errore, oppure null
     */
    private function tryConnection(array $dati): ?string
    {
        try {
            Config::loadFrom($dati);

            // SQL diretto in un controller: e' l'unica eccezione del
            // progetto, dichiarata in SPECIFICHE.md par. 10.
            // L'installer deve toccare il database prima che i Model
            // esistano, perche' e' cio' che sta installando.
            Db::query('SELECT 1');

            return null;
        } catch (Throwable) {
            return 'Impossibile connettersi al database. '
                . 'Verifica indirizzo, nome, utente e password.';
        }
    }

    // ==========================================================
    // CONFIGURAZIONE
    // ==========================================================

    /**
     * Scrive config.php.
     *
     * @param array<string, string> $dati
     */
    private function writeConfig(array $dati): bool
    {
        if ($dati === []) {
            return false;
        }

        return @file_put_contents(SWB_ROOT . '/config.php', $this->configContent($dati)) !== false;
    }

    /**
     * Contenuto di config.php.
     *
     * Mostrato all'utente quando la cartella non e' scrivibile,
     * perche' lo crei a mano via FTP: e' la ragione per cui
     * config.example.php resta nel pacchetto distribuito.
     *
     * @param array<string, string> $dati
     */
    private function configContent(array $dati): string
    {
        $q = static fn (string $v): string => "'" . addcslashes($v, "'\\") . "'";

        return "<?php\n\n"
            . "// Generato dall'installer di SW Booking il " . date('d/m/Y H:i') . ".\n\n"
            . "declare(strict_types=1);\n\n"
            . "defined('SWB') || exit;\n\n"
            . "return [\n"
            . "    'db_host'    => " . $q($dati['db_host'] ?? 'localhost') . ",\n"
            . "    'db_name'    => " . $q($dati['db_name'] ?? '') . ",\n"
            . "    'db_user'    => " . $q($dati['db_user'] ?? '') . ",\n"
            . "    'db_pass'    => " . $q($dati['db_pass'] ?? '') . ",\n"
            . "    'db_charset' => 'utf8mb4',\n"
            . "    'db_prefix'  => " . $q($dati['db_prefix'] ?? 'swb_') . ",\n"
            . "    'app_salt'   => " . $q($dati['app_salt'] ?? '') . ",\n"
            . "    'debug'      => false,\n"
            . "];\n";
    }

    // ==========================================================
    // SUPPORTO
    // ==========================================================

    /**
     * Indica se esiste un'installazione da aggiornare.
     *
     * config.php c'e' e il database risponde, ma lo schema e'
     * indietro rispetto al codice appena caricato.
     */
    private function needsUpgrade(): bool
    {
        if (!is_file(SWB_ROOT . '/config.php')) {
            return false;
        }

        try {
            Config::load();

            // Zero significa database vuoto o irraggiungibile: non
            // e' un aggiornamento, e' un'installazione da rifare.
            return Migrations::installedVersion() > 0 && Migrations::isPending();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Applica le migrazioni mancanti.
     *
     * ==============================================================
     * NON TOCCA I DATI
     * ==============================================================
     *
     * Non chiede credenziali, non riscrive config.php, non crea un
     * amministratore, non reinserisce le impostazioni: esegue solo i
     * passi di schema che mancano. Appartamenti, tariffe, chiusure,
     * prenotazioni, credenziali di pagamento e configurazione Google
     * restano dove sono.
     *
     * Le migrazioni sono idempotente: se qualcosa si interrompe, si
     * ricarica la pagina e riprende da dove era.
     */
    private function upgrade(): void
    {
        $da = Migrations::installedVersion();

        if (!Http::isPost()) {
            $this->show('upgrade', [
                'daVersione' => $da,
                'aVersione'  => Migrations::CURRENT,
                'errore'     => '',
            ]);

            return;
        }

        Session::checkToken();

        try {
            $applicate = Migrations::run();

            Setting::flush();
        } catch (Throwable $e) {
            $this->show('upgrade', [
                'daVersione' => $da,
                'aVersione'  => Migrations::CURRENT,
                'errore'     => $e->getMessage(),
            ]);

            return;
        }

        $this->show('upgraded', [
            'daVersione' => $da,
            'aVersione'  => Migrations::CURRENT,
            'applicate'  => $applicate,
        ]);
    }

    /**
     * Indica se l'installazione e' gia' stata completata.
     */
    private function alreadyInstalled(): bool
    {
        if (!is_file(SWB_ROOT . '/config.php')) {
            return false;
        }

        try {
            Config::load();

            return !Migrations::isPending();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Dati raccolti finora.
     *
     * @return array<string, string>
     */
    private function stored(): array
    {
        $dati = Session::get(self::DATA_KEY, []);

        return is_array($dati) ? $dati : [];
    }

    /**
     * @param array<string, string> $dati
     */
    private function store(array $dati): void
    {
        Session::set(self::DATA_KEY, $dati);
    }

    /**
     * Indirizzo di base dell'installazione.
     */
    private function baseUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $percorso = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))), '/');

        return ($https ? 'https://' : 'http://') . $host . $percorso;
    }

    /**
     * Mostra un passo.
     *
     * @param array<string, mixed> $dati
     */
    private function show(string $passo, array $dati): void
    {
        $numeri = array_flip(self::STEPS);

        // I passi di aggiornamento non fanno parte della procedura
        // di installazione: non hanno un numero nella progressione.
        if (in_array($passo, ['upgrade', 'upgraded', 'installed'], true)) {
            $numeri = [$passo => -1];
        }

        View::render('install/' . $passo, array_merge([
            'passo'      => $passo,
            'numeroPasso' => ($numeri[$passo] ?? 0) + 1,
            'totaleStep' => count(self::STEPS),
            'csrfField'  => Session::tokenField(),
            'version'    => SWB_VERSION,
            'oggi'       => H::today(),
        ], $dati), 'install');
    }
}
