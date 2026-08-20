<?php

/**
 * SW Booking - Autenticazione amministratore
 *
 * Conosce soltanto: credenziali, password, sessione, tentativi di
 * accesso.
 *
 * Non conosce appartamenti, prenotazioni, tariffe, pagamenti ne'
 * alcun altro concetto del dominio (SPECIFICHE.md par. 1.12). Il
 * criterio pratico: questa classe deve poter essere copiata in un
 * gestionale di magazzino cambiando soltanto dove sono conservate le
 * credenziali.
 *
 * ==============================================================
 * UN SOLO AMMINISTRATORE
 * ==============================================================
 *
 * Il prodotto non prevede utenti multipli ne' ruoli: e' una delle
 * funzioni escluse dall'elenco nel README. Le credenziali vivono
 * quindi fra le impostazioni e non in una tabella dedicata.
 *
 * Se un domani servissero piu' utenti, cambierebbe soltanto
 * credentials(): nessun altro punto del progetto sa da dove
 * arrivino le credenziali.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;


defined('SWB') || exit;

final class Auth
{
    /** Tentativi falliti ammessi prima del blocco. */
    private const MAX_ATTEMPTS = 5;

    /** Ampiezza della finestra di conteggio, in minuti. */
    private const WINDOW_MINUTES = 15;

    /** Chiave della sessione che conserva l'accesso. */
    private const SESSION_KEY = '_admin';

    /** Chiave della sessione che conserva l'ultima attivita'. */
    private const ACTIVITY_KEY = '_admin_seen';

    /** Minuti di inattivita' oltre i quali l'accesso decade. */
    private const DEFAULT_TIMEOUT = 120;

    // ==========================================================
    // ACCESSO
    // ==========================================================

    /**
     * Verifica le credenziali e, se corrette, avvia l'accesso.
     *
     * L'ordine dei controlli non e' casuale: il blocco per tentativi
     * ripetuti viene prima della verifica, altrimenti un attacco
     * continuerebbe a provare password mentre il blocco e' attivo.
     */
    public static function attempt(string $username, string $password): LoginResult
    {
        $ip = Http::ip();

        if (self::isLocked($ip)) {
            Log::warning('auth', 'Accesso bloccato per troppi tentativi', ['ip' => $ip]);

            return LoginResult::TooManyAttempts;
        }

        [$utenteAtteso, $hashAtteso] = self::credentials();

        if ($utenteAtteso === '' || $hashAtteso === '') {
            Log::error('auth', 'Credenziali amministratore non configurate');

            return LoginResult::NotConfigured;
        }

        // Il nome utente si confronta a tempo costante come la
        // password: un confronto normale rivelerebbe, sui tempi di
        // risposta, quanti caratteri iniziali coincidono.
        $utenteCorretto = hash_equals($utenteAtteso, $username);
        $passwordCorretta = password_verify($password, $hashAtteso);

        if (!$utenteCorretto || !$passwordCorretta) {
            self::recordFailure($ip);
            Log::warning('auth', 'Tentativo di accesso fallito', ['ip' => $ip]);

            return LoginResult::BadCredentials;
        }

        // La password e' corretta ma l'impronta e' stata calcolata con
        // parametri ormai superati: si rigenera adesso, che e' l'unico
        // momento in cui la password e' disponibile in chiaro.
        if (password_needs_rehash($hashAtteso, PASSWORD_DEFAULT)) {
            Setting::set('admin_password_hash', password_hash($password, PASSWORD_DEFAULT), 'admin');
        }

        self::clearFailures($ip);
        self::startSessionFor($utenteAtteso);

        Log::info('auth', 'Accesso riuscito', ['ip' => $ip]);

        return LoginResult::Success;
    }

    /**
     * Indica se la sessione corrente e' autenticata.
     *
     * Verifica anche l'inattivita': una sessione dimenticata aperta su
     * un computer condiviso non deve restare valida per giorni.
     */
    public static function check(): bool
    {
        $utente = Session::get(self::SESSION_KEY);

        if (!is_string($utente) || $utente === '') {
            return false;
        }

        $minuti = Setting::getInt('session_timeout', self::DEFAULT_TIMEOUT);

        if ($minuti > 0) {
            $ultima = (int) Session::get(self::ACTIVITY_KEY, 0);

            if ($ultima > 0 && (time() - $ultima) > ($minuti * 60)) {
                self::logout();

                return false;
            }
        }

        Session::set(self::ACTIVITY_KEY, time());

        return true;
    }

    /**
     * Nome dell'amministratore collegato, oppure null.
     */
    public static function username(): ?string
    {
        $utente = Session::get(self::SESSION_KEY);

        return is_string($utente) && $utente !== '' ? $utente : null;
    }

    /**
     * Interrompe l'accesso.
     *
     * Il token CSRF viene rigenerato insieme all'identificativo di
     * sessione: mantenerlo permetterebbe a chi lo conosce di riusarlo
     * dopo un nuovo accesso.
     */
    public static function logout(): void
    {
        Session::forget(self::SESSION_KEY);
        Session::forget(self::ACTIVITY_KEY);
        Session::regenerateToken();
        Session::regenerate();
    }

    /**
     * Interrompe la richiesta se non si e' autenticati.
     *
     * Da chiamare all'inizio di ogni azione amministrativa.
     */
    public static function requireLogin(): void
    {
        if (self::check()) {
            return;
        }

        Http::redirect('login.php');
    }

    // ==========================================================
    // CREDENZIALI
    // ==========================================================

    /**
     * Credenziali configurate.
     *
     * Unico punto del progetto che sa dove sono conservate: e' il
     * metodo da cambiare se un domani servissero utenti multipli.
     *
     * @return array{0: string, 1: string} Nome utente e impronta
     */
    private static function credentials(): array
    {
        return [
            (string) Setting::get('admin_username', ''),
            (string) Setting::get('admin_password_hash', ''),
        ];
    }

    /**
     * Registra l'accesso nella sessione.
     */
    private static function startSessionFor(string $username): void
    {
        // Prima di scrivere qualsiasi cosa: chi conosceva
        // l'identificativo di sessione prima dell'accesso non deve
        // continuare a possederne uno valido dopo.
        Session::regenerate();
        Session::regenerateToken();

        Session::set(self::SESSION_KEY, $username);
        Session::set(self::ACTIVITY_KEY, time());
    }

    // ==========================================================
    // TENTATIVI RIPETUTI
    // ==========================================================

    /**
     * Indica se un indirizzo ha superato il numero di tentativi.
     */
    private static function isLocked(string $ip): bool
    {
        $riga = Db::one(
            'SELECT COUNT(*) AS totale
             FROM {{login_attempts}}
             WHERE ip_address = :ip
               AND attempted_at > :da',
            [
                'ip' => $ip,
                'da' => date('Y-m-d H:i:s', time() - (self::WINDOW_MINUTES * 60)),
            ]
        );

        return (int) ($riga['totale'] ?? 0) >= self::MAX_ATTEMPTS;
    }

    /**
     * Registra un tentativo fallito.
     */
    private static function recordFailure(string $ip): void
    {
        Db::execute(
            'INSERT INTO {{login_attempts}} (ip_address) VALUES (:ip)',
            ['ip' => $ip]
        );

        self::purge();
    }

    /**
     * Cancella i tentativi di un indirizzo dopo un accesso riuscito.
     *
     * Chi ha appena dimostrato di conoscere la password non deve
     * restare bloccato per gli errori di battitura precedenti.
     */
    private static function clearFailures(string $ip): void
    {
        Db::execute(
            'DELETE FROM {{login_attempts}} WHERE ip_address = :ip',
            ['ip' => $ip]
        );
    }

    /**
     * Elimina i tentativi piu' vecchi di un giorno.
     *
     * Chiamato a ogni fallimento: sono eventi rari, e la tabella non
     * cresce mai oltre poche righe.
     */
    private static function purge(): void
    {
        Db::execute(
            'DELETE FROM {{login_attempts}} WHERE attempted_at < :limite',
            ['limite' => date('Y-m-d H:i:s', time() - 86400)]
        );
    }
}
