<?php

/**
 * SW Booking - Accesso al pannello
 *
 * Non richiede autenticazione: e' la porta.
 *
 * @package SWB\Controllers\Admin
 */

declare(strict_types=1);

namespace SWB\Controllers\Admin;

use SWB\Controllers\Controller;
use SWB\Core\Auth;
use SWB\Core\Http;
use SWB\Core\LoginResult;
use SWB\Core\Session;
use SWB\Core\Validator;

defined('SWB') || exit;

final class AuthController extends Controller
{
    /** Dove si torna dopo un accesso riuscito. */
    private const HOME = 'index.php';

    /** Dove si torna dopo l'uscita o un tentativo fallito. */
    private const LOGIN = 'login.php';

    protected string $layout = 'auth';

    /**
     * Mostra il modulo di accesso e ne elabora l'invio.
     *
     * Un solo metodo per entrambi i versi: la pagina e' una sola, e
     * separarli richiederebbe due rotte per una schermata con tre
     * campi.
     */
    public function login(): void
    {
        if (Auth::check()) {
            Http::redirect(self::HOME);
        }

        if (!Http::isPost()) {
            $this->render('admin/login');

            return;
        }

        Session::checkToken();

        $utente = Http::str('username');
        $password = Http::str('password');

        $v = Validator::make(
            ['username' => $utente, 'password' => $password],
            ['username' => 'Il nome utente', 'password' => 'La password']
        )->required('username')->required('password');

        if ($v->fails()) {
            $this->back(self::LOGIN, $v->errors());
        }

        $esito = Auth::attempt($utente, $password);

        if ($esito === LoginResult::Success) {
            Http::redirect(self::HOME);
        }

        // Il messaggio dipende dall'esito, non dalla causa tecnica:
        // "utente inesistente" e "password errata" ricevono la stessa
        // risposta, altrimenti si rivelerebbe quali nomi utente
        // esistono.
        $messaggio = match ($esito) {
            LoginResult::TooManyAttempts => 'Troppi tentativi falliti. '
                . 'Riprova fra qualche minuto.',
            LoginResult::NotConfigured   => 'Le credenziali di accesso non sono state '
                . 'configurate. Esegui di nuovo l\'installazione.',
            default                      => 'Nome utente o password non corretti.',
        };

        $this->back(self::LOGIN, ['login' => $messaggio]);
    }

    /**
     * Chiude la sessione.
     */
    public function logout(): void
    {
        Auth::logout();

        Session::flash('success', 'Sei uscito dal pannello.');

        Http::redirect(self::LOGIN);
    }
}
