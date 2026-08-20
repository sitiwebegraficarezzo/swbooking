<?php

/**
 * SW Booking - Sessione, messaggi temporanei e protezione CSRF
 *
 * Cio' che persiste fra una richiesta e l'altra. Http si occupa della
 * richiesta in corso; qui vive lo stato che le sopravvive.
 *
 * La separazione non e' teorica: sono due cicli di vita diversi. Un
 * parametro esiste per la durata di una richiesta, un messaggio
 * temporaneo o un token CSRF attraversano un reindirizzamento.
 *
 * REGOLA: nessun controller tocca mai $_SESSION direttamente.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

defined('SWB') || exit;

final class Session
{
    /** Nome del cookie di sessione. */
    private const NAME = 'SWBSESS';

    /** Chiave del token CSRF. */
    private const CSRF_KEY = '_csrf';

    /** Nome del campo che trasporta il token nei form. */
    public const CSRF_FIELD = 'csrf';

    /** Chiave dei messaggi temporanei. */
    private const FLASH_KEY = '_flash';

    /**
     * Avvia la sessione con un cookie protetto.
     *
     * SameSite vale Lax e non Strict: il ritorno dal pagamento PayPal
     * e' una navigazione proveniente da un dominio esterno, e con
     * Strict il cookie non verrebbe inviato.
     */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name(self::NAME);

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => self::isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    /**
     * Legge un valore dalla sessione.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    /**
     * Scrive un valore nella sessione.
     */
    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    /**
     * Rimuove un valore dalla sessione.
     */
    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /**
     * Rigenera l'identificativo di sessione.
     *
     * Va chiamato all'accesso: senza, chi conosce l'identificativo
     * prima dell'autenticazione continua a possederlo dopo.
     */
    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /**
     * Registra un messaggio da mostrare alla richiesta successiva.
     *
     * @param string $type success|error|warning|info
     */
    public static function flash(string $type, string $message): void
    {
        $messaggi = $_SESSION[self::FLASH_KEY] ?? [];
        $messaggi[] = ['type' => $type, 'message' => $message];

        $_SESSION[self::FLASH_KEY] = $messaggi;
    }

    /**
     * Preleva i messaggi temporanei e li rimuove.
     *
     * @return array<int, array{type: string, message: string}>
     */
    public static function flashes(): array
    {
        $messaggi = $_SESSION[self::FLASH_KEY] ?? [];

        unset($_SESSION[self::FLASH_KEY]);

        return is_array($messaggi) ? $messaggi : [];
    }



    /**
     * Token della sessione corrente, generato alla prima richiesta.
     */
    public static function token(): string
    {
        $token = $_SESSION[self::CSRF_KEY] ?? null;

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::CSRF_KEY] = $token;
        }

        return $token;
    }

    /**
     * Campo nascosto da inserire in ogni form.
     */
    public static function tokenField(): string
    {
        return '<input type="hidden" name="' . self::CSRF_FIELD . '" value="'
            . htmlspecialchars(self::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
    }

    /**
     * Verifica il token e interrompe la richiesta se non e' valido.
     *
     * Il confronto usa hash_equals: un confronto normale rivela
     * quanti caratteri iniziali coincidono.
     */
    public static function checkToken(): void
    {
        $atteso = $_SESSION[self::CSRF_KEY] ?? '';
        $ricevuto = Http::str(self::CSRF_FIELD);

        if (!is_string($atteso) || $atteso === '' || !hash_equals($atteso, $ricevuto)) {
            Http::abort(419, 'La sessione e\' scaduta. Ricarica la pagina e riprova.');
        }
    }

    /**
     * Rigenera il token.
     *
     * Va chiamato all'accesso e all'uscita, insieme alla rigenerazione
     * dell'identificativo di sessione.
     */
    public static function regenerateToken(): void
    {
        unset($_SESSION[self::CSRF_KEY]);
    }

    /**
     * Indica se la connessione e' cifrata.
     */
    private static function isSecure(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }

        if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
            return true;
        }

        return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}
