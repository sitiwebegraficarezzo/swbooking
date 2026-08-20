<?php

/**
 * SW Booking - Schema del database
 *
 * Unico punto che crea e aggiorna le tabelle. L'installazione di un
 * database vuoto e l'aggiornamento di uno esistente passano dallo
 * stesso meccanismo: due sistemi separati divergerebbero, e il primo
 * cliente ad aggiornare lo scoprirebbe al posto nostro.
 *
 * ==============================================================
 * COME FUNZIONA
 * ==============================================================
 *
 * Ogni versione dello schema e' un metodo numerato. run() confronta
 * la versione registrata nel database con CURRENT ed esegue solo i
 * passi mancanti, in ordine.
 *
 * ==============================================================
 * LA TRANSAZIONE NON PROTEGGE IL DDL
 * ==============================================================
 *
 * MySQL esegue un commit implicito a ogni CREATE, ALTER o DROP: se
 * la quinta tabella fallisce, le prime quattro restano create e
 * rollback() non le tocca. La transazione serve alle migrazioni di
 * soli dati, non a queste.
 *
 * La protezione vera e' l'IDEMPOTENZA: ogni istruzione usa
 * IF NOT EXISTS oppure INSERT IGNORE, quindi rieseguire una
 * migrazione interrotta e' sicuro e completa cio' che manca.
 *
 * Chi scrive una migrazione futura deve rispettare la stessa
 * regola: eseguirla due volte non deve produrre errori.
 *
 * REGOLA: una migrazione gia' rilasciata non si modifica MAI. Se
 * contiene un errore, si scrive quella successiva che lo corregge.
 * Un'installazione gia' aggiornata non rieseguira' mai il passo
 * corretto (SPECIFICHE.md par. 11).
 *
 * ==============================================================
 * PERCHE' STA NEL CORE
 * ==============================================================
 *
 * Non conosce il dominio: conosce le tabelle, che sono
 * persistenza. I nomi delle colonne compaiono in SQL letterale,
 * mai in una regola. Copiando app/Core in un altro progetto si
 * sostituisce il contenuto delle migrazioni, non il meccanismo.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

use Throwable;

defined('SWB') || exit;

final class Migrations
{
    /** Versione dello schema attesa da questa versione del codice. */
    public const CURRENT = 9;

    /**
     * Porta il database alla versione corrente.
     *
     * @return array<int, int> Versioni effettivamente applicate
     *
     * @throws DbException Se una migrazione fallisce
     */
    public static function run(): array
    {
        $da = self::installedVersion();
        $applicate = [];

        for ($versione = $da + 1; $versione <= self::CURRENT; $versione++) {
            $metodo = sprintf('migration_%03d', $versione);

            if (!method_exists(self::class, $metodo)) {
                throw new DbException('Migrazione mancante: ' . $versione);
            }

            // Utile per le migrazioni di soli dati; sul DDL MySQL
            // esegue un commit implicito e la transazione non ha
            // effetto. Vedi la nota in testa alla classe.
            Db::begin();

            try {
                self::{$metodo}();

                Setting::set('db_version', (string) $versione, 'system');
                Setting::set('app_version', SWB_VERSION, 'system');

                Db::commit();
            } catch (Throwable $e) {
                Db::rollback();

                // Le migrazioni sono idempotenti: chi riesegue
                // completa cio' che manca senza duplicare nulla.
                throw new DbException(
                    'Migrazione ' . $versione . ' non riuscita: ' . $e->getMessage()
                    . ' Correggi il problema e riprova: l\'operazione riprendera\' '
                    . 'da dove si e\' interrotta.'
                );
            }

            $applicate[] = $versione;
        }

        return $applicate;
    }

    /**
     * Versione dello schema attualmente installata.
     *
     * Zero su un database vuoto: l'assenza della tabella delle
     * impostazioni non e' un errore, e' la condizione di partenza.
     */
    public static function installedVersion(): int
    {
        try {
            $riga = Db::one(
                'SELECT setting_value FROM {{settings}} WHERE setting_key = :k',
                ['k' => 'db_version']
            );

            return (int) ($riga['setting_value'] ?? 0);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Indica se il database ha bisogno di essere aggiornato.
     */
    public static function isPending(): bool
    {
        return self::installedVersion() < self::CURRENT;
    }

    // ==========================================================
    // VERSIONE 1 - SCHEMA INIZIALE
    // ==========================================================

    /**
     * Crea le otto tabelle e inserisce le impostazioni predefinite.
     *
     * L'ordine non e' arbitrario: settings per prima perche' vi si
     * registra la versione, apartments prima delle tabelle che la
     * riferiscono con una chiave esterna.
     *
     * Idempotente: eseguirla due volte non produce errori ne'
     * duplicati.
     */
    private static function migration_001(): void
    {
        foreach (self::schema001() as $sql) {
            Db::query($sql);
        }

        self::seedSettings();
    }

    /**
     * Istruzioni di creazione della versione 1.
     *
     * Nessuna funzione JSON nativa, nessuna CTE, nessuna window
     * function: il DDL deve girare da MySQL 5.7 e MariaDB 10.4 in
     * avanti (SPECIFICHE.md par. 2.3).
     *
     * @return array<int, string>
     */
    private static function schema001(): array
    {
        $opzioni = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        return [
            'CREATE TABLE IF NOT EXISTS {{settings}} (
                setting_key   VARCHAR(64)  NOT NULL,
                setting_value TEXT         NULL,
                setting_group VARCHAR(32)  NOT NULL DEFAULT \'general\',
                is_encrypted  TINYINT(1)   NOT NULL DEFAULT 0,
                updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                           ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (setting_key),
                KEY idx_group (setting_group)
            )' . $opzioni,

            'CREATE TABLE IF NOT EXISTS {{apartments}} (
                id             INT UNSIGNED     NOT NULL AUTO_INCREMENT,
                name           VARCHAR(120)     NOT NULL,
                slug           VARCHAR(140)     NOT NULL,
                short_desc     VARCHAR(255)     NULL,
                description    TEXT             NULL,
                max_guests     TINYINT UNSIGNED NOT NULL DEFAULT 2,
                base_price     DECIMAL(10,2)    NOT NULL DEFAULT 0.00,
                min_nights     TINYINT UNSIGNED NOT NULL DEFAULT 1,
                checkin_from   TIME             NULL,
                checkout_until TIME             NULL,
                cleaning_fee   DECIMAL(10,2)    NOT NULL DEFAULT 0.00,
                deposit_type   ENUM(\'percent\',\'fixed\',\'none\') NOT NULL DEFAULT \'percent\',
                deposit_value  DECIMAL(10,2)    NOT NULL DEFAULT 30.00,
                gcal_id         VARCHAR(190)    NULL,
                gcal_sync_token VARCHAR(255)    NULL,
                gcal_last_sync  DATETIME        NULL,
                sort_order     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                is_active      TINYINT(1)       NOT NULL DEFAULT 1,
                created_at     DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at     DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP
                                                ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_slug (slug),
                KEY idx_active_sort (is_active, sort_order)
            )' . $opzioni,

            'CREATE TABLE IF NOT EXISTS {{rates}} (
                id           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
                apartment_id INT UNSIGNED     NOT NULL,
                label        VARCHAR(80)      NOT NULL,
                date_start   DATE             NOT NULL,
                date_end     DATE             NOT NULL,
                price        DECIMAL(10,2)    NOT NULL,
                min_nights   TINYINT UNSIGNED NULL,
                priority     TINYINT UNSIGNED NOT NULL DEFAULT 10,
                created_at   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP
                                              ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_apt_dates (apartment_id, date_start, date_end),
                CONSTRAINT fk_rates_apartment FOREIGN KEY (apartment_id)
                    REFERENCES {{apartments}} (id) ON DELETE CASCADE
            )' . $opzioni,

            'CREATE TABLE IF NOT EXISTS {{bookings}} (
                id               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
                code             VARCHAR(16)       NOT NULL,
                apartment_id     INT UNSIGNED      NOT NULL,
                checkin          DATE              NOT NULL,
                checkout         DATE              NOT NULL,
                nights           SMALLINT UNSIGNED NOT NULL,
                guests           TINYINT UNSIGNED  NOT NULL DEFAULT 1,
                customer_name    VARCHAR(120)      NOT NULL,
                customer_email   VARCHAR(180)      NOT NULL,
                customer_phone   VARCHAR(40)       NULL,
                customer_country CHAR(2)           NULL,
                customer_notes   TEXT              NULL,
                admin_notes      TEXT              NULL,
                price_breakdown  TEXT              NULL,
                subtotal         DECIMAL(10,2)     NOT NULL DEFAULT 0.00,
                cleaning_fee     DECIMAL(10,2)     NOT NULL DEFAULT 0.00,
                total            DECIMAL(10,2)     NOT NULL DEFAULT 0.00,
                deposit_amount   DECIMAL(10,2)     NOT NULL DEFAULT 0.00,
                balance_amount   DECIMAL(10,2)     NOT NULL DEFAULT 0.00,
                currency         CHAR(3)           NOT NULL DEFAULT \'EUR\',
                status           ENUM(\'pending\',\'confirmed\',\'cancelled\',\'expired\')
                                 NOT NULL DEFAULT \'pending\',
                payment_method   ENUM(\'paypal\',\'bank_transfer\') NULL,
                payment_status   ENUM(\'pending\',\'deposit_paid\',\'paid\',\'failed\')
                                 NOT NULL DEFAULT \'pending\',
                paypal_order_id    VARCHAR(60)     NULL,
                paypal_capture_id  VARCHAR(60)     NULL,
                paid_at          DATETIME          NULL,
                expires_at       DATETIME          NULL,
                gcal_event_id    VARCHAR(190)      NULL,
                source           ENUM(\'web\',\'admin\') NOT NULL DEFAULT \'web\',
                ip_address       VARCHAR(45)       NULL,
                created_at       DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at       DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP
                                                   ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uk_code (code),
                KEY idx_apt_range (apartment_id, checkin, checkout),
                KEY idx_status (status),
                KEY idx_expires (status, expires_at),
                KEY idx_checkin (checkin),
                KEY idx_paypal (paypal_order_id),
                CONSTRAINT fk_bookings_apartment FOREIGN KEY (apartment_id)
                    REFERENCES {{apartments}} (id) ON DELETE RESTRICT
            )' . $opzioni,

            'CREATE TABLE IF NOT EXISTS {{blocked_periods}} (
                id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
                apartment_id  INT UNSIGNED NOT NULL,
                date_start    DATE         NOT NULL,
                date_end      DATE         NOT NULL,
                reason        VARCHAR(180) NULL,
                source        ENUM(\'manual\',\'gcal\') NOT NULL DEFAULT \'manual\',
                gcal_event_id VARCHAR(190) NULL,
                created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                           ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_apt_range (apartment_id, date_start, date_end),
                UNIQUE KEY uk_gcal_event (apartment_id, gcal_event_id),
                CONSTRAINT fk_blocked_apartment FOREIGN KEY (apartment_id)
                    REFERENCES {{apartments}} (id) ON DELETE CASCADE
            )' . $opzioni,

            'CREATE TABLE IF NOT EXISTS {{logs}} (
                id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
                level      ENUM(\'info\',\'warning\',\'error\') NOT NULL DEFAULT \'error\',
                channel    VARCHAR(24)  NOT NULL DEFAULT \'app\',
                message    VARCHAR(500) NOT NULL,
                context    TEXT         NULL,
                ref_id     INT UNSIGNED NULL,
                created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_level_date (level, created_at),
                KEY idx_channel (channel)
            )' . $opzioni,

            'CREATE TABLE IF NOT EXISTS {{sync_queue}} (
                id           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
                booking_id   INT UNSIGNED     NULL,
                operation    ENUM(\'create\',\'update\',\'delete\') NOT NULL,
                payload      TEXT             NULL,
                attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
                last_error   VARCHAR(255)     NULL,
                status       ENUM(\'queued\',\'done\',\'failed\') NOT NULL DEFAULT \'queued\',
                created_at   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
                processed_at DATETIME         NULL,
                PRIMARY KEY (id),
                KEY idx_status (status, attempts)
            )' . $opzioni,

            'CREATE TABLE IF NOT EXISTS {{login_attempts}} (
                id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
                ip_address   VARCHAR(45)  NOT NULL,
                attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_ip_time (ip_address, attempted_at)
            )' . $opzioni,
        ];
    }

    /**
     * VERSIONE 2 - Stato di pubblicazione delle tariffe.
     *
     * Una tariffa disattivata resta scritta ma non entra nel calcolo
     * del prezzo: serve a preparare i listini della stagione
     * successiva senza pubblicarli, e a sospendere una promozione
     * senza perdere le date e gli importi gia' impostati.
     *
     * Idempotente: la colonna viene aggiunta solo se non c'e'.
     * MySQL 5.7 e MariaDB 10.4 non supportano ADD COLUMN IF NOT
     * EXISTS, quindi la presenza si verifica prima.
     */
    private static function migration_002(): void
    {
        if (self::columnExists('rates', 'is_active')) {
            return;
        }

        Db::query(
            'ALTER TABLE {{rates}}
             ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER priority'
        );
    }

    /**
     * VERSIONE 3 - Nome e cognome separati.
     *
     * customer_name era un campo unico. Separarlo permette di
     * rivolgersi all'ospite per nome nelle comunicazioni e di
     * ordinare per cognome negli elenchi, cose che con un campo solo
     * richiederebbero di indovinare dove finisce l'uno e comincia
     * l'altro - operazione che sbaglia su ogni cognome composto.
     *
     * Le prenotazioni gia' presenti non vengono divise: non esistono
     * ancora, perche' la 0.1 non scriveva su questa tabella. La
     * colonna vecchia viene rimossa.
     */
    private static function migration_003(): void
    {
        if (self::columnExists('bookings', 'customer_first_name')) {
            return;
        }

        Db::query(
            'ALTER TABLE {{bookings}}
             ADD COLUMN customer_first_name VARCHAR(60) NOT NULL DEFAULT \'\' AFTER guests,
             ADD COLUMN customer_last_name  VARCHAR(60) NOT NULL DEFAULT \'\' AFTER customer_first_name'
        );

        if (self::columnExists('bookings', 'customer_name')) {
            Db::query('ALTER TABLE {{bookings}} DROP COLUMN customer_name');
        }
    }

    /**
     * VERSIONE 4 - Impostazioni PayPal.
     *
     * Le colonne paypal_* erano gia' nello schema iniziale; mancavano
     * le impostazioni che le alimentano. Nascono ora, insieme al
     * codice che le usa.
     *
     * paypal_secret finisce fra le chiavi cifrate di Setting: e' una
     * credenziale che da' accesso al conto, e un dump del database
     * finisce spesso allegato a un'email di assistenza.
     *
     * Idempotente: INSERT IGNORE non duplica nulla se rieseguita.
     */
    private static function migration_004(): void
    {
        $impostazioni = [
            'paypal_mode'      => 'sandbox',
            'paypal_client_id' => '',
            'paypal_secret'    => '',
        ];

        foreach ($impostazioni as $chiave => $valore) {
            Db::execute(
                'INSERT IGNORE INTO {{settings}} (setting_key, setting_value, setting_group)
                 VALUES (:k, :v, :g)',
                ['k' => $chiave, 'v' => $valore, 'g' => 'payment']
            );
        }
    }

    /**
     * VERSIONE 5 - Sincronizzazione Google Calendar.
     *
     * gcal_event_id esisteva gia' nello schema iniziale. Servono
     * l'esito dell'ultimo tentativo e il momento in cui e' avvenuto:
     * senza, il pannello non puo' dire perche' un evento manca, e
     * l'amministratore riproverebbe alla cieca.
     *
     * L'errore e' una stringa breve: il messaggio per una persona,
     * non la risposta completa di Google, che finisce nel registro.
     */
    private static function migration_005(): void
    {
        if (!self::columnExists('bookings', 'gcal_synced_at')) {
            Db::query(
                'ALTER TABLE {{bookings}}
                 ADD COLUMN gcal_synced_at DATETIME     NULL AFTER gcal_event_id,
                 ADD COLUMN gcal_error     VARCHAR(255) NULL AFTER gcal_synced_at'
            );
        }

        $impostazioni = [
            'gcal_enabled'         => '0',
            'gcal_service_account' => '',
            'gcal_calendar_id'     => '',
            'gcal_event_title'     => '{apartment} - {customer}',
        ];

        foreach ($impostazioni as $chiave => $valore) {
            Db::execute(
                'INSERT IGNORE INTO {{settings}} (setting_key, setting_value, setting_group)
                 VALUES (:k, :v, :g)',
                ['k' => $chiave, 'v' => $valore, 'g' => 'google']
            );
        }
    }

    /**
     * VERSIONE 6 - Notifiche gia' inviate.
     *
     * Elenco separato da virgole delle email gia' partite per una
     * prenotazione: "created,confirmed". Serve a non ripetere lo
     * stesso messaggio quando un'azione viene rieseguita - un doppio
     * clic sul pannello, un incasso rigiocato, una sincronizzazione
     * ritentata.
     *
     * Una colonna di testo invece di una tabella: i tipi di email
     * sono cinque e non crescono, e una riga in piu' per ogni
     * messaggio inviato sarebbe una tabella di sola scrittura che
     * nessuno interroga.
     */
    private static function migration_006(): void
    {
        if (self::columnExists('bookings', 'mails_sent')) {
            return;
        }

        Db::query(
            'ALTER TABLE {{bookings}}
             ADD COLUMN mails_sent VARCHAR(180) NOT NULL DEFAULT \'\' AFTER gcal_error'
        );
    }

    /**
     * VERSIONE 7 - Chiave del cron.
     *
     * Lo script di manutenzione puo' essere avviato anche da un
     * cron via HTTP, che molti hosting condivisi offrono al posto
     * dell'accesso a riga di comando. Un indirizzo pubblico che
     * esegue operazioni sul database non puo' restare aperto: serve
     * una chiave.
     *
     * Generata a caso all'installazione, cosi' nessuno deve
     * inventarsela e due installazioni non condividono la stessa.
     * Da riga di comando non serve: chi ha accesso alla shell ha
     * gia' accesso a tutto.
     */
    private static function migration_007(): void
    {
        Db::execute(
            'INSERT IGNORE INTO {{settings}} (setting_key, setting_value, setting_group)
             VALUES (:k, :v, :g)',
            [
                'k' => 'cron_key',
                'v' => bin2hex(random_bytes(16)),
                'g' => 'system',
            ]
        );
    }

    /**
     * VERSIONE 8 - Impostazione della riserva breve.
     *
     * BookingService legge booking_hold_minutes da quando esiste il
     * form di prenotazione, ma la chiave non era mai stata inserita:
     * getInt() restituiva il valore predefinito e tutto funzionava,
     * pero' l'impostazione non era modificabile ne' visibile.
     *
     * Emerso durante l'audit dell'installazione. Nuova migrazione
     * invece di correggere il seed: la 001 e' gia' stata eseguita su
     * installazioni reali e non si riscrive (par. 11).
     */
    private static function migration_008(): void
    {
        Db::execute(
            'INSERT IGNORE INTO {{settings}} (setting_key, setting_value, setting_group)
             VALUES (:k, :v, :g)',
            ['k' => 'booking_hold_minutes', 'v' => '20', 'g' => 'booking']
        );
    }

    /**
     * VERSIONE 9 - Gruppi di prezzo e forma del calendario.
     *
     * ==============================================================
     * group_id NON CAMBIA COME SI CALCOLA UN PREZZO
     * ==============================================================
     *
     * Ogni periodo resta una riga di rates, esattamente come prima:
     * PricingService continua a ricevere le stesse tariffe e non e'
     * stato toccato.
     *
     * group_id serve solo al pannello, per trattare come una cosa
     * sola cio' che l'amministratore pensa come una cosa sola: "80
     * euro, in questi tre periodi". Senza, il prezzo andrebbe
     * riscritto per ogni intervallo, e correggerlo significherebbe
     * ricordarsi di correggerlo ovunque.
     *
     * Le righe gia' esistenti restano con group_id nullo: sono
     * gruppi di un periodo solo, e continuano a funzionare.
     */
    private static function migration_009(): void
    {
        if (!self::columnExists('rates', 'group_id')) {
            Db::query(
                'ALTER TABLE {{rates}}
                 ADD COLUMN group_id INT UNSIGNED NULL AFTER apartment_id,
                 ADD INDEX idx_group (group_id)'
            );
        }

        $impostazioni = [
            // Quanti mesi mostrare insieme. Tre affiancati su schermo
            // largo sono la forma con cui l'ospite vede una stagione
            // intera senza navigare; su telefono uno solo, perche'
            // due non ci starebbero leggibili.
            'calendar_desktop_rows' => '1',
            'calendar_desktop_cols' => '3',
            'calendar_mobile_rows'  => '1',
            'calendar_mobile_cols'  => '1',
        ];

        foreach ($impostazioni as $chiave => $valore) {
            Db::execute(
                'INSERT IGNORE INTO {{settings}} (setting_key, setting_value, setting_group)
                 VALUES (:k, :v, :g)',
                ['k' => $chiave, 'v' => $valore, 'g' => 'calendar']
            );
        }
    }

    /**
     * Indica se una colonna esiste gia'.
     *
     * SHOW COLUMNS non accetta parametri legati per il nome della
     * tabella, che viene percio' composto con il prefisso gia'
     * validato da Config (§1.4): la stringa non proviene mai
     * dall'esterno.
     */
    private static function columnExists(string $table, string $column): bool
    {
        try {
            $riga = Db::one(
                'SHOW COLUMNS FROM ' . Db::prefix() . $table . ' LIKE :colonna',
                ['colonna' => $column]
            );

            return $riga !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Inserisce le impostazioni predefinite.
     *
     * Solo quelle usate dalla versione 0.1: le altre nasceranno con
     * la funzione che le usa. Un'impostazione presente prima della
     * funzione confonde chi apre il pannello e cerca dove
     * configurarla.
     *
     * I valori raccolti dall'installer - credenziali, dati della
     * struttura - vengono scritti dopo, sopra questi.
     */
    private static function seedSettings(): void
    {
        $predefinite = [
            'general' => [
                'site_name'       => 'SW Booking',
                'site_email'      => '',
                'site_phone'      => '',
                'site_url'        => '',
                'language'        => 'it',
                'timezone'        => 'Europe/Rome',
                'currency'        => 'EUR',
                'currency_symbol' => '€',
                'date_format'     => 'd/m/Y',
                'pretty_urls'     => '0',
            ],
            'admin' => [
                'admin_username'      => '',
                'admin_password_hash' => '',
                'admin_email'         => '',
                'session_timeout'     => '120',
            ],
            'booking' => [
                'booking_min_nights'   => '1',
                'booking_max_nights'   => '30',
                'booking_advance_days' => '0',
                'booking_window_days'  => '540',
                'deposit_type'         => 'percent',
                'deposit_value'        => '30',
            ],
            'calendar' => [
                'calendar_months_ahead' => '12',
                'calendar_show_prices'  => '1',
                'calendar_color_free'   => '#e8f5e9',
                'calendar_color_busy'   => '#ffebee',
            ],
            // Il bonifico si gestisce a mano fin dalla 0.2: la
            // prenotazione nasce pending e l'amministratore conferma
            // il pagamento dal pannello. Non richiede codice di
            // integrazione, quindi le sue impostazioni nascono ora.
            // Quelle di PayPal arriveranno con la 0.4, insieme al
            // codice che le usa.
            // Solo cio' che serve alle notifiche automatiche: mittente
            // e destinatario. SMTP, testi personalizzabili e prova di
            // invio arrivano con la 0.3, insieme alla scheda che li
            // configura.
            'mail' => [
                'mail_enabled'    => '1',
                'mail_from_name'  => '',
                'mail_from_email' => '',
            ],
            'payment' => [
                'payment_bank_enabled'   => '1',
                'payment_paypal_enabled' => '0',
                'bank_account_holder'    => '',
                'bank_name'              => '',
                'bank_iban'              => '',
                'bank_bic'               => '',
                'bank_instructions'      => '',
                'payment_bank_days'      => '3',
            ],
        ];

        foreach ($predefinite as $gruppo => $voci) {
            foreach ($voci as $chiave => $valore) {
                Db::execute(
                    'INSERT IGNORE INTO {{settings}} (setting_key, setting_value, setting_group)
                     VALUES (:k, :v, :g)',
                    ['k' => $chiave, 'v' => $valore, 'g' => $gruppo]
                );
            }
        }
    }
}
