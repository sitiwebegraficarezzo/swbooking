# SW Booking — Database

Schema definitivo, valido dalla release 0.1. Le tabelle vengono create tutte insieme dall'installer, anche quelle usate solo da release successive: vedi *Principi di rilascio* punto 4 in `ROADMAP.md`.

**8 tabelle. Non di più.**

---

## 1. Convenzioni

| Aspetto | Scelta |
|---|---|
| Engine | InnoDB |
| Charset / Collation | `utf8mb4` / `utf8mb4_unicode_ci` |
| Prefisso | configurabile in `config.php`, default `swb_` |
| Chiavi primarie | `id INT UNSIGNED AUTO_INCREMENT` |
| Nomi tabelle | plurale, `snake_case` |
| Nomi colonne | `snake_case` |
| Date soggiorno | `DATE` — mai `DATETIME`. Una notte non ha fuso orario. |
| Importi | `DECIMAL(10,2)` — mai `FLOAT` |
| Timestamp | `created_at`, `updated_at` su tutte le tabelle operative |
| Accesso | esclusivamente PDO con prepared statement, placeholder nominati |

**Compatibilità:** nessuna funzione JSON nativa, nessuna CTE, nessuna window function. Il DDL gira da MySQL 5.7 e MariaDB 10.4 in avanti.

---

## 2. LA REGOLA DELLE DATE

> **Il check-out è esclusivo.**
>
> `checkin = 2026-08-10`, `checkout = 2026-08-13` → occupa le notti **10, 11, 12**. Sono **3 notti**.
> Il giorno **13 è libero** ed è prenotabile da un altro ospite come check-in.

La stessa convenzione vale per `blocked_periods.date_end` e coincide con la convenzione di Google Calendar per gli eventi all-day (`end.date` esclusivo). Nessuna conversione, nessun ±1 giorno, nessun off-by-one.

**Condizione di sovrapposizione tra due intervalli:**

```sql
a.checkin < :checkout AND a.checkout > :checkin
```

Questa espressione compare in **un solo punto di tutto il codice**: `AvailabilityService`. Da nessun'altra parte, mai, per nessun motivo. È la regola che più di ogni altra previene il doppio booking.

---

## 3. Schema completo

### 3.1 `settings` — configurazione globale

```sql
CREATE TABLE `swb_settings` (
  `setting_key`   VARCHAR(64)  NOT NULL,
  `setting_value` TEXT         NULL,
  `setting_group` VARCHAR(32)  NOT NULL DEFAULT 'general',
  `is_encrypted`  TINYINT(1)   NOT NULL DEFAULT 0,
  `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                               ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`),
  KEY `idx_group` (`setting_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Caricata **una sola volta per richiesta** in un array statico. Nessuna query ripetuta.

**Non esiste una tabella `users`.** L'amministratore è uno solo e le sue credenziali stanno qui (`admin_username`, `admin_password_hash`, `admin_email`). Zero tabelle, zero join, zero interfaccia di gestione utenti. Se un giorno servissero più utenti si aggiunge una tabella e si riscrive `Auth::validate()`: nessun altro punto del codice conosce la provenienza delle credenziali.

### 3.2 `apartments` — unità prenotabili

```sql
CREATE TABLE `swb_apartments` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `name`           VARCHAR(120)  NOT NULL,
  `slug`           VARCHAR(140)  NOT NULL,
  `short_desc`     VARCHAR(255)  NULL,
  `description`    TEXT          NULL,
  `max_guests`     TINYINT UNSIGNED NOT NULL DEFAULT 2,
  `base_price`     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `min_nights`     TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `checkin_from`   TIME          NULL,
  `checkout_until` TIME          NULL,
  `cleaning_fee`   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `deposit_type`   ENUM('percent','fixed','none') NOT NULL DEFAULT 'percent',
  `deposit_value`  DECIMAL(10,2) NOT NULL DEFAULT 30.00,
  `gcal_id`         VARCHAR(190) NULL,      -- usato dalla 0.5
  `gcal_sync_token` VARCHAR(255) NULL,      -- usato dalla 0.5
  `gcal_last_sync`  DATETIME     NULL,      -- usato dalla 0.5
  `sort_order`     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `is_active`      TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                                 ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`),
  KEY `idx_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### 3.3 `rates` — periodi tariffari

```sql
CREATE TABLE `swb_rates` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `apartment_id` INT UNSIGNED  NOT NULL,
  `group_id`     INT UNSIGNED  NULL,        -- migrazione 009
  `label`        VARCHAR(80)   NOT NULL,
  `date_start`   DATE          NOT NULL,
  `date_end`     DATE          NOT NULL,   -- INCLUSIVO (è una notte, non un soggiorno)
  `price`        DECIMAL(10,2) NOT NULL,
  `min_nights`   TINYINT UNSIGNED NULL,
  `priority`     TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `is_active`    TINYINT(1)    NOT NULL DEFAULT 1,   -- aggiunta in migrazione 002
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                               ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_apt_dates` (`apartment_id`, `date_start`, `date_end`),
  CONSTRAINT `fk_rates_apartment` FOREIGN KEY (`apartment_id`)
    REFERENCES `swb_apartments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Attenzione:** `rates.date_end` è **inclusivo**, a differenza di `checkout` e `date_end` dei blocchi. È l'unica eccezione dello schema, ed è corretta: una tariffa descrive un insieme di **notti**, non un soggiorno. "Alta stagione dal 1 al 31 agosto" include la notte del 31. Se fosse esclusivo, ogni configurazione di prezzi richiederebbe di scrivere il 1° settembre, e ogni utente sbaglierebbe.

Questa eccezione è documentata anche nel commento in cima a `Rate.php` e in `PricingService`.

**`group_id`** tiene insieme i periodi che condividono lo stesso prezzo. Ogni periodo resta **una riga**, come prima: `PricingService` continua a leggerle una per una e non sa che i gruppi esistono.

Serve solo al pannello, per trattare come una cosa sola ciò che l'amministratore pensa come una cosa sola — *"80 euro, in questi tre periodi"*. Senza, il prezzo andrebbe riscritto per ogni intervallo, e correggerlo significherebbe ricordarsi di correggerlo ovunque.

Le righe create prima della migrazione 009 hanno `group_id` nullo: valgono come gruppi di un periodo solo e continuano a funzionare.

**`is_active`** distingue una tariffa scritta da una tariffa applicata. Una sospesa resta nel database con le sue date e i suoi importi, ma non entra nel calcolo: serve a preparare i listini della stagione successiva senza pubblicarli, e a sospendere una promozione senza perdere il lavoro fatto.

Il filtro vive in **`Rate::forRange()`** e **`Rate::minFuturePriceByApartment()`**, non in `PricingService`: sono i metodi che alimentano i prezzi. `Rate::forApartment()` invece le elenca tutte, perché serve al pannello, dove anche ciò che è sospeso va visto.

La colonna è stata aggiunta con la **migrazione 002**, non modificando la 001: una migrazione già eseguita su un'installazione reale non si riscrive (§11).

### 3.4 `bookings` — prenotazioni

```sql
CREATE TABLE `swb_bookings` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `code`            VARCHAR(16)   NOT NULL,
  `apartment_id`    INT UNSIGNED  NOT NULL,
  `checkin`         DATE          NOT NULL,
  `checkout`        DATE          NOT NULL,   -- ESCLUSIVO
  `nights`          SMALLINT UNSIGNED NOT NULL,
  `guests`          TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `customer_first_name` VARCHAR(60) NOT NULL,   -- migrazione 003
  `customer_last_name`  VARCHAR(60) NOT NULL,   -- migrazione 003
  `customer_email`  VARCHAR(180)  NOT NULL,
  `customer_phone`  VARCHAR(40)   NULL,
  `customer_country` CHAR(2)      NULL,
  `customer_notes`  TEXT          NULL,
  `admin_notes`     TEXT          NULL,
  `price_breakdown` TEXT          NULL,       -- JSON: dettaglio per notte, storicizzato
  `subtotal`        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `cleaning_fee`    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `total`           DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `deposit_amount`  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `balance_amount`  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `currency`        CHAR(3)       NOT NULL DEFAULT 'EUR',
  `status`          ENUM('pending','confirmed','cancelled','expired')
                    NOT NULL DEFAULT 'pending',
  `payment_method`  ENUM('paypal','bank_transfer') NULL,
  `payment_status`  ENUM('pending','deposit_paid','paid','failed')
                    NOT NULL DEFAULT 'pending',
  `paypal_order_id`   VARCHAR(60) NULL,       -- usato dalla 0.4
  `paypal_capture_id` VARCHAR(60) NULL,       -- usato dalla 0.4
  `paid_at`         DATETIME      NULL,
  `expires_at`      DATETIME      NULL,       -- scadenza hold delle pending
  `gcal_event_id`   VARCHAR(190)  NULL,
  `gcal_synced_at`  DATETIME      NULL,       -- migrazione 005
  `gcal_error`      VARCHAR(255)  NULL,       -- migrazione 005
  `mails_sent`      VARCHAR(180)  NOT NULL DEFAULT '',  -- migrazione 006
  `source`          ENUM('web','admin') NOT NULL DEFAULT 'web',
  `ip_address`      VARCHAR(45)   NULL,
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                                  ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_code` (`code`),
  KEY `idx_apt_range` (`apartment_id`, `checkin`, `checkout`),
  KEY `idx_status` (`status`),
  KEY `idx_expires` (`status`, `expires_at`),
  KEY `idx_checkin` (`checkin`),
  KEY `idx_paypal` (`paypal_order_id`),
  CONSTRAINT `fk_bookings_apartment` FOREIGN KEY (`apartment_id`)
    REFERENCES `swb_apartments` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Nome e cognome sono separati** dalla migrazione 003. Con un campo unico, rivolgersi all'ospite per nome o ordinare per cognome richiederebbe di indovinare dove finisce l'uno e comincia l'altro — operazione che sbaglia su ogni cognome composto.

**`expires_at` è il termine oltre il quale la prenotazione non occupa più.** Una `pending` tiene le date finché quel momento non è passato; dopo non blocca più nulla **anche se il cleanup non l'ha ancora marcata `expired`**. È una condizione nella query, non un dato da aggiornare: un cron fermo non deve congelare il calendario.

La **durata** dipende dal metodo di pagamento, ma il significato del campo è sempre lo stesso:

| Metodo | Termine | Perché |
|---|---|---|
| `bank_transfer` | **3 giorni** (`payment_bank_days`) | Fra ordine, valuta e fine settimana passano giorni: una riserva di minuti annullerebbe ogni prenotazione prima che il denaro parta |
| altro | riserva breve (`booking_hold_minutes`, 20) | Tiene le date mentre l'ospite completa |

I due termini non coesistono mai — quando l'ospite sceglie il bonifico, la riserva breve ha già esaurito il suo scopo — quindi un secondo campo distinguerebbe due cose che non si incontrano. La regola su quanto tempo concedere vive in un punto solo: `BookingService::deadlineFor()`.

Una prenotazione **confermata** ha `expires_at = NULL`: non scade più, e lasciarvi una data confonderebbe chi legge.

**I tre assi di stato sono indipendenti.** Una prenotazione ha tre domande separate, e confonderle in un unico campo genera stati impossibili da rappresentare.

| Colonna | Valori | Domanda a cui risponde |
|---|---|---|
| `status` | `pending` · `confirmed` · `cancelled` · `expired` | La prenotazione è valida e occupa il calendario? |
| `payment_method` | `paypal` · `bank_transfer` · *(null)* | Con quale mezzo il cliente paga? |
| `payment_status` | `pending` · `deposit_paid` · `paid` · `failed` | A che punto è il pagamento? |

Tenerli separati è ciò che permette di rappresentare i casi reali senza forzature: un bonifico *in attesa* è `status=pending, method=bank_transfer, payment_status=pending`; dopo la conferma manuale dell'amministratore diventa `status=confirmed, payment_status=paid`; un PayPal andato a buon fine nasce già `confirmed / paid`. Un acconto versato ma saldo mancante è `deposit_paid` — l'asse del pagamento conosce lo stato intermedio, quello della prenotazione no.

**Il bonifico è la ragione per cui questa separazione serve dalla 0.2.** È l'unico metodo che vive a lungo nello stato intermedio *"prenotato ma non ancora pagato"*, in attesa che l'amministratore veda l'accredito e confermi a mano. PayPal, quando arriverà in 0.4, salterà quello stato: paga o fallisce.

**Perché `payment_status` parte da `pending` e non `unpaid`.** I tre stati di pagamento seguono la stessa parola — `pending` — che usa la prenotazione nella sua fase iniziale: prima del pagamento tutto è "in attesa". `failed` sostituisce la coppia `unpaid/refunded` dello schema originale perché il prodotto non gestisce rimborsi automatici: un pagamento o riesce, o è in attesa, o è fallito. Il rimborso, quando serve, è un'operazione manuale registrata nelle note.

**Perché `price_breakdown` è storicizzato.** Il dettaglio dei prezzi per notte viene salvato al momento della prenotazione. Se sei mesi dopo l'amministratore cambia le tariffe, la prenotazione mantiene gli importi con cui è stata venduta. Senza questo campo, riaprire una vecchia prenotazione mostrerebbe importi diversi da quelli pagati — ed è una discussione con il cliente che non si vince.

**Perché `ON DELETE RESTRICT` sull'appartamento.** Non si cancella un'unità che ha prenotazioni. L'interfaccia offre la disattivazione, non l'eliminazione, quando esistono prenotazioni collegate.

### 3.5 `blocked_periods` — chiusure

```sql
CREATE TABLE `swb_blocked_periods` (
  `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `apartment_id`  INT UNSIGNED  NOT NULL,
  `date_start`    DATE          NOT NULL,
  `date_end`      DATE          NOT NULL,   -- ESCLUSIVO, come checkout
  `reason`        VARCHAR(180)  NULL,
  `source`        ENUM('manual','gcal') NOT NULL DEFAULT 'manual',
  `gcal_event_id` VARCHAR(190)  NULL,       -- usato dalla 0.5
  `created_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_apt_range` (`apartment_id`, `date_start`, `date_end`),
  UNIQUE KEY `uk_gcal_event` (`apartment_id`, `gcal_event_id`),
  CONSTRAINT `fk_blocked_apartment` FOREIGN KEY (`apartment_id`)
    REFERENCES `swb_apartments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

L'indice univoco su `(apartment_id, gcal_event_id)` è ciò che rende l'importazione da Google un vero UPSERT e impedisce i blocchi duplicati a ogni sincronizzazione.

### 3.6 `logs` — errori applicativi

```sql
CREATE TABLE `swb_logs` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `level`      ENUM('info','warning','error') NOT NULL DEFAULT 'error',
  `channel`    VARCHAR(24)  NOT NULL DEFAULT 'app',  -- app|mail|paypal|gcal|auth|install
  `message`    VARCHAR(500) NOT NULL,
  `context`    TEXT         NULL,                    -- JSON, segreti già filtrati
  `ref_id`     INT UNSIGNED NULL,                    -- riferimento generico (vedi nota)
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_level_date` (`level`, `created_at`),
  KEY `idx_channel` (`channel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Nota su questa tabella.** Nella prima stesura delle specifiche i log stavano solo su file. Hai chiesto una tabella, e hai ragione per una ragione precisa: un cliente non tecnico non aprirà mai un FTP per leggere un file di log, ma un pannello "Ultimi errori" lo guarda. Per l'assistenza, la differenza è enorme.

Perché però la tabella non diventi il problema che era stata pensata per risolvere, valgono tre vincoli:

1. **Solo `warning` ed `error` finiscono in tabella.** Il livello `debug` esiste solo su file e solo con `debug = true` in `config.php`.
2. **`context` non contiene mai segreti.** Il logger applica un filtro su una whitelist di chiavi note (`password`, `secret`, `client_secret`, `private_key`, `smtp_pass`, `assertion`, `access_token`) sostituendone il valore con `***`.
3. **Purge automatico:** le righe più vecchie di 30 giorni vengono eliminate dal cron dalla 0.5, e da un controllo probabilistico (1 scrittura su 200) nelle release precedenti. La tabella non supera mai qualche migliaio di righe.

**Perché `ref_id` e non `booking_id`.** La colonna permette di filtrare gli errori legati a un singolo record senza analizzare il JSON — utile perché le funzioni JSON native non si comportano allo stesso modo su MySQL 5.7 e MariaDB. Il nome è però volutamente generico: `Log` appartiene al Core, e §1.12 vieta a una classe del Core di conoscere il dominio. Dalla 0.5 la colonna servirà anche agli eventi Google, che prenotazioni non sono. È il pannello — che il dominio lo conosce — a interpretare il riferimento e a costruire il collegamento giusto.

Il pannello mostra gli ultimi 100 errori con filtro per canale e un pulsante "Svuota".

### 3.7 `sync_queue` — coda export Google (usata dalla 0.5)

```sql
CREATE TABLE `swb_sync_queue` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id`   INT UNSIGNED NULL,
  `operation`    ENUM('create','update','delete') NOT NULL,
  `payload`      TEXT         NULL,
  `attempts`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_error`   VARCHAR(255) NULL,
  `status`       ENUM('queued','done','failed') NOT NULL DEFAULT 'queued',
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `processed_at` DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`, `attempts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Esiste per un solo motivo: **un guasto di Google non deve mai impedire una prenotazione**. La prenotazione si conferma, l'operazione si accoda, il cron recupera.

### 3.8 `login_attempts` — protezione brute force

```sql
CREATE TABLE `swb_login_attempts` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address`   VARCHAR(45)  NOT NULL,
  `attempted_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

5 tentativi falliti dallo stesso IP in 15 minuti → blocco per 15 minuti. Purge delle righe oltre le 24 ore insieme a quello dei log.

---

## 4. Perché NON esiste una tabella `availability`

Materializzare un record per ogni giorno e ogni appartamento renderebbe banali le query. È comunque un errore su questo prodotto:

- 20 appartamenti × 730 giorni = 14.600 righe da tenere sincronizzate con **tre** sorgenti diverse (prenotazioni, blocchi, Google).
- Ogni modifica di tariffa o cancellazione richiede una riscrittura di massa.
- Introduce uno stato derivato che può divergere dalla verità — che è esattamente il meccanismo con cui nasce l'overbooking.

La disponibilità resta **calcolata**, con due query indicizzate su intervallo. Su un anno di calendario per un appartamento sono meno di 5 ms.

---

## 5. Query di riferimento

Queste sono le uniche query non banali del progetto. Vivono nei punti indicati e da nessun'altra parte.

### 5.1 Prenotazioni che occupano un intervallo — `AvailabilityService`

```sql
SELECT b.id, b.checkin, b.checkout
FROM {{bookings}} b
WHERE b.apartment_id = :apartment_id
  AND b.checkin  < :checkout
  AND b.checkout > :checkin
  AND (
        b.status = 'confirmed'
     OR (b.status = 'pending' AND b.expires_at > NOW())
      )
  AND (:exclude_id IS NULL OR b.id <> :exclude_id)
```

**Le pending scadute non bloccano nulla**, anche se il cleanup non le ha ancora marcate `expired`. Un cron fermo non congela mai il calendario.

### 5.2 Blocchi che occupano un intervallo — `AvailabilityService`

```sql
SELECT bp.id, bp.date_start, bp.date_end, bp.source
FROM {{blocked_periods}} bp
WHERE bp.apartment_id = :apartment_id
  AND bp.date_start < :date_end
  AND bp.date_end   > :date_start
```

### 5.3 Verifica sotto lock prima della conferma — `BookingService`

```sql
-- dentro transazione
SELECT id FROM {{apartments}} WHERE id = :apartment_id FOR UPDATE;
-- poi 5.1 e 5.2, poi INSERT/UPDATE, poi COMMIT
```

Il lock sulla riga appartamento serializza le creazioni concorrenti sulla stessa unità. Dura millisecondi: nessuna contesa reale, doppio booking impossibile.

### 5.4 Tariffe di un intervallo — `PricingService`

```sql
SELECT r.date_start, r.date_end, r.price, r.min_nights, r.priority, r.label
FROM {{rates}} r
WHERE r.apartment_id = :apartment_id
  AND r.date_start <= :last_night
  AND r.date_end   >= :first_night
ORDER BY r.priority DESC, DATEDIFF(r.date_end, r.date_start) ASC, r.id DESC
```

**Una sola query per l'intero soggiorno**, mai una per notte. La risoluzione della tariffa applicabile a ogni notte avviene in PHP sull'array già caricato.

### 5.5 Scadenza delle pending — `BookingService::expireStale`

```sql
UPDATE {{bookings}}
SET status = 'expired'
WHERE status = 'pending'
  AND expires_at IS NOT NULL
  AND expires_at < NOW()
```

### 5.6 Quattro numeri della dashboard — `DashboardService`

```sql
-- Arrivi e partenze di oggi (una sola query)
SELECT
  SUM(CASE WHEN checkin  = CURDATE() THEN 1 ELSE 0 END) AS arrivi,
  SUM(CASE WHEN checkout = CURDATE() THEN 1 ELSE 0 END) AS partenze
FROM {{bookings}}
WHERE status = 'confirmed'
  AND (checkin = CURDATE() OR checkout = CURDATE());

-- Prenotazioni ricevute negli ultimi 30 giorni
SELECT COUNT(*) FROM {{bookings}}
WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
  AND status IN ('pending','confirmed');

-- Incassato: caparre effettivamente riscosse nel mese corrente
SELECT COALESCE(SUM(deposit_amount), 0) FROM {{bookings}}
WHERE payment_status IN ('deposit_paid','paid')
  AND paid_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01');
```

**Definizione di "Incassi".** Il quarto numero della dashboard è **l'incassato reale del mese corrente**: somma delle caparre con pagamento registrato. Non è il valore delle prenotazioni ricevute, che è un numero diverso e più alto. La distinzione va tenuta ferma: un proprietario che vede "€ 4.200" deve poter contare su quella cifra sul conto, non su una previsione.

Prima della release 0.4 (nessun pagamento online) questo numero riflette solo le prenotazioni marcate come pagate manualmente dall'amministratore.

---

## 6. Migrazioni

`app/Core/Migrations.php` confronta `settings.db_version` con la versione del codice ed esegue in ordine i soli passi mancanti, ciascuno dentro una transazione.

```php
// Ogni migrazione è un metodo numerato. Mai modificare una migrazione già rilasciata.
protected function migration_002(): void { /* ALTER TABLE ... */ }
```

Regola: **una migrazione rilasciata non si modifica mai**. Se contiene un errore, si scrive la migrazione successiva che lo corregge. Un'installazione già aggiornata non rieseguirà mai il passo corretto.

Lo schema di questo documento è la versione **1** e viene creato interamente dall'installer della 0.1. La prima migrazione reale nascerà solo quando lo schema cambierà dopo un rilascio pubblico.

---

## 7. Impostazioni predefinite

Le impostazioni della 0.1 sono inserite dall'installer; le altre nascono con la migrazione della release che le introduce, insieme al codice che le usa. Un'impostazione presente prima della funzione confonde chi apre il pannello e cerca dove configurarla. Le impostazioni del bonifico fanno eccezione a favore della 0.2 perché il pagamento manuale non richiede codice di integrazione: bastano i dati bancari da mostrare al cliente. `is_encrypted = 1` → AES-256-CBC con chiave derivata da `app_salt` in `config.php`.

| Chiave | Gruppo | Default | Da release |
|---|---|---|---|
| `db_version` | system | 1 | 0.1 |
| `cron_key` | system | casuale | 0.2 |
| `app_version` | system | 0.1.0 | 0.1 |
| `site_name` | general | SW Booking | 0.1 |
| `site_email` | general | — | 0.1 |
| `site_phone` | general | — | 0.1 |
| `site_url` | general | rilevato | 0.1 |
| `language` | general | it | 0.1 |
| `timezone` | general | Europe/Rome | 0.1 |
| `currency` | general | EUR | 0.1 |
| `currency_symbol` | general | € | 0.1 |
| `date_format` | general | d/m/Y | 0.1 |
| `pretty_urls` | general | 0 | 0.1 |
| `admin_username` | admin | — | 0.1 |
| `admin_password_hash` | admin | — | 0.1 |
| `admin_email` | admin | — | 0.1 |
| `session_timeout` | admin | 120 | 0.1 |
| `booking_min_nights` | booking | 1 | 0.1 |
| `booking_max_nights` | booking | 30 | 0.1 |
| `booking_advance_days` | booking | 0 | 0.1 |
| `booking_window_days` | booking | 540 | 0.1 |
| `calendar_months_ahead` | calendar | 12 | 0.1 |
| `calendar_desktop_rows` | calendar | 1 | 0.2 |
| `calendar_desktop_cols` | calendar | 3 | 0.2 |
| `calendar_mobile_rows` | calendar | 1 | 0.2 |
| `calendar_mobile_cols` | calendar | 1 | 0.2 |
| `calendar_show_prices` | calendar | 1 | 0.1 |
| `calendar_color_free` | calendar | #e8f5e9 | 0.1 |
| `calendar_color_busy` | calendar | #ffebee | 0.1 |
| `deposit_type` | booking | percent | 0.1 |
| `deposit_value` | booking | 30 | 0.1 |
| `booking_hold_minutes` | booking | 20 | 0.2 |
| `booking_auto_confirm` | booking | 1 | 0.2 |
| `booking_terms_url` | booking | — | 0.2 |
| `mail_method` | mail | smtp | 0.3 |
| `smtp_host` | mail | — | 0.3 |
| `smtp_port` | mail | 587 | 0.3 |
| `smtp_secure` | mail | tls | 0.3 |
| `smtp_user` | mail | — | 0.3 |
| `smtp_pass` | mail | — 🔒 | 0.3 |
| `mail_enabled` | mail | 1 | 0.2 |
| `mail_from_name` | mail | — | 0.2 |
| `mail_from_email` | mail | — | 0.2 |
| `mail_subject_customer` | mail | testo | 0.3 |
| `mail_body_customer` | mail | testo | 0.3 |
| `mail_subject_admin` | mail | testo | 0.3 |
| `mail_body_admin` | mail | testo | 0.3 |
| `payment_bank_enabled` | payment | 1 | 0.1 |
| `payment_paypal_enabled` | payment | 0 | 0.1 |
| `bank_account_holder` | payment | — | 0.1 |
| `bank_name` | payment | — | 0.1 |
| `bank_iban` | payment | — | 0.1 |
| `bank_bic` | payment | — | 0.1 |
| `bank_instructions` | payment | — | 0.1 |
| `payment_bank_days` | payment | 3 | 0.2 |
| `paypal_mode` | payment | sandbox | 0.2 |
| `paypal_client_id` | payment | — | 0.2 |
| `paypal_secret` | payment | — 🔒 | 0.2 |
| `gcal_enabled` | google | 0 | 0.2 |
| `gcal_service_account` | google | — 🔒 | 0.2 |
| `gcal_sync_direction` | google | both | 0.5 |
| `gcal_sync_interval` | google | 15 | 0.5 |
| `gcal_last_run` | google | — | 0.5 |
| `gcal_calendar_id` | google | — | 0.2 |
| `gcal_event_title` | google | `{apartment} - {customer}` | 0.2 |

🔒 = cifrato

**Sulla cifratura.** La chiave sta in `config.php`, quindi protegge da un dump del database (che finisce spesso allegato a un'email di assistenza) ma non da chi ha accesso ai file. È un livello di protezione onesto e va documentato come tale nel manuale utente, senza promettere più di quello che offre. Vedi la voce aperta in `TODO.md`.
