<?php

/**
 * SW Booking - Esito di un tentativo di accesso
 *
 * Auth::attempt() restituisce questo tipo invece di un valore
 * logico: chi chiama deve poter distinguere "credenziali errate" da
 * "troppi tentativi" per mostrare il messaggio giusto, e con un
 * booleano dovrebbe ricostruire la causa interrogando altri metodi.
 *
 * Un enum e non delle costanti perche' permette di verificare tutti i
 * casi con match(): se un domani se ne aggiungesse uno, il
 * controllore segnalerebbe subito i punti da aggiornare.
 *
 * Non contiene i messaggi da mostrare: appartengono all'interfaccia,
 * non all'autenticazione.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

defined('SWB') || exit;

enum LoginResult: string
{
    /** Accesso riuscito, sessione avviata. */
    case Success = 'success';

    /**
     * Nome utente o password non corretti.
     *
     * Un caso solo e non due distinti: dire quale dei due e' sbagliato
     * rivela a chi tenta se un nome utente esiste.
     */
    case BadCredentials = 'bad_credentials';

    /**
     * Troppi tentativi falliti dallo stesso indirizzo.
     *
     * Le credenziali non vengono nemmeno verificate finche' il blocco
     * e' attivo.
     */
    case TooManyAttempts = 'too_many_attempts';

    /**
     * Nessuna credenziale configurata.
     *
     * Accade su un'installazione interrotta a meta': la tabella delle
     * impostazioni esiste ma non contiene la password
     * dell'amministratore. Senza questo caso l'utente vedrebbe
     * "credenziali errate" e proverebbe all'infinito una password
     * che non esiste.
     */
    case NotConfigured = 'not_configured';
}
