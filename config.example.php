<?php

/**
 * SW Booking - Esempio di configurazione
 *
 * Questo file NON viene letto dall'applicazione: e' il riferimento di
 * cio' che l'installer genera in config.php.
 *
 * ==============================================================
 * QUANDO SERVE
 * ==============================================================
 *
 * Normalmente non serve: l'installer crea config.php da solo.
 *
 * Serve quando la cartella di installazione non e' scrivibile e
 * l'installer non riesce a generare il file. In quel caso mostra a
 * schermo il contenuto da salvare: copialo, oppure parti da questo
 * file, e carica il risultato via FTP con il nome "config.php".
 *
 * ==============================================================
 * COME COMPILARLO A MANO
 * ==============================================================
 *
 * 1. Duplica questo file e rinominalo in "config.php"
 * 2. Inserisci i dati di connessione forniti dal tuo hosting
 * 3. Genera app_salt (vedi sotto): NON lasciarlo vuoto
 * 4. Carica config.php nella cartella principale di SW Booking
 * 5. Apri install.php nel browser
 *
 * ==============================================================
 * COME GENERARE app_salt
 * ==============================================================
 *
 * Da riga di comando:
 *     php -r "echo bin2hex(random_bytes(32));"
 *
 * Oppure da un generatore online di stringhe casuali, chiedendo
 * almeno 64 caratteri fra lettere e numeri.
 *
 * @package SWB
 */

declare(strict_types=1);

defined('SWB') || exit;

return [

    // ==========================================================
    // CONNESSIONE AL DATABASE
    // ==========================================================
    // Sono i dati forniti dal pannello del tuo hosting. Se non li
    // conosci, li trovi nella sezione "Database MySQL" oppure li
    // puoi chiedere all'assistenza.

    /**
     * Indirizzo del server MySQL.
     *
     * Nella quasi totalita' degli hosting condivisi e' "localhost".
     * Alcuni provider usano un indirizzo dedicato, ad esempio
     * "mysql.tuodominio.it" oppure un IP.
     *
     * Obbligatorio.
     */
    'db_host' => 'localhost',

    /**
     * Nome del database.
     *
     * Obbligatorio. Il database deve gia' esistere: SW Booking crea
     * le tabelle, non il database.
     */
    'db_name' => '',

    /**
     * Utente del database.
     *
     * Obbligatorio. Deve avere i permessi SELECT, INSERT, UPDATE,
     * DELETE, CREATE, ALTER e INDEX sul database indicato sopra.
     */
    'db_user' => '',

    /**
     * Password del database.
     *
     * Puo' essere vuota solo su installazioni locali di sviluppo.
     * Su un hosting reale non lo e' mai.
     */
    'db_pass' => '',

    /**
     * Set di caratteri della connessione.
     *
     * Non modificare: l'intero progetto lavora in utf8mb4, dalle
     * tabelle alle email. Un valore diverso produce accenti e
     * simboli corrotti nelle prenotazioni.
     */
    'db_charset' => 'utf8mb4',

    /**
     * Prefisso delle tabelle.
     *
     * Permette di installare piu' copie di SW Booking sullo stesso
     * database e di convivere con altri applicativi.
     *
     * Sono ammesse SOLO lettere minuscole, cifre e trattini bassi:
     * l'espressione di controllo e' /^[a-z0-9_]*$/.
     *
     * Il motivo non e' estetico. Il prefisso viene inserito nelle
     * query prima della preparazione dello statement, quindi un
     * valore malformato non produce un errore di sintassi: produce
     * SQL arbitrario in ogni interrogazione del programma.
     * L'applicazione rifiuta di partire se il prefisso non rispetta
     * la regola.
     *
     * Una volta installato NON va piu' cambiato: le tabelle
     * esistenti non vengono rinominate.
     */
    'db_prefix' => 'swb_',

    // ==========================================================
    // CHIAVE APPLICATIVA
    // ==========================================================

    /**
     * Chiave usata per cifrare i dati riservati salvati nel
     * database: password SMTP, chiave segreta PayPal, credenziali
     * Google.
     *
     * REQUISITI OBBLIGATORI
     *   - almeno 64 caratteri
     *   - solo caratteri ASCII stampabili
     *
     * Se e' vuota o non rispetta i requisiti, SW Booking si ferma
     * immediatamente con un messaggio di configurazione non valida.
     *
     * Qui e' volutamente vuota. Non contiene un valore di esempio
     * perche' un valore di esempio finirebbe in produzione identico
     * su ogni installazione, e cifrare le password di tutti i
     * clienti con la stessa chiave equivale a non cifrarle affatto.
     *
     * ATTENZIONE: se cambi questa chiave dopo l'installazione, i
     * dati gia' cifrati diventano illeggibili e vanno reinseriti
     * dal pannello (password SMTP, credenziali PayPal e Google).
     * Il resto dei dati non e' interessato.
     *
     * Come generarla:
     *     php -r "echo bin2hex(random_bytes(32));"
     */
    'app_salt' => '',

    // ==========================================================
    // DIAGNOSTICA
    // ==========================================================

    /**
     * Modalita' diagnostica.
     *
     * Con true:
     *   - gli errori vengono mostrati a schermo con il dettaglio
     *   - il registro accoglie anche i messaggi di livello debug,
     *     compreso il dialogo con il server di posta
     *
     * DEVE restare false su un sito pubblico: i messaggi di errore
     * rivelano percorsi del server e struttura del programma.
     *
     * Attivala solo per il tempo necessario a capire un problema,
     * poi riportala a false.
     */
    'debug' => false,

];
