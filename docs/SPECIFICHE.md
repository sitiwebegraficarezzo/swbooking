# SW Booking — Specifiche Tecniche

**Versione documento:** 2.0
**Stato:** approvato, sviluppo release 0.1 non iniziato
**Modifica principale rispetto alla v1.0:** riduzione delle classi da 47 a 26, sviluppo per release invece che per sprint, tabella `logs` in database.

Documenti collegati: [ROADMAP](ROADMAP.md) · [DATABASE](DATABASE.md) · [API](API.md) · [UI](UI.md)

---

## Indice

1. [Principi vincolanti](#1-principi-vincolanti)
2. [Requisiti e vincoli di hosting](#2-requisiti-e-vincoli-di-hosting)
3. [Struttura delle cartelle](#3-struttura-delle-cartelle)
4. [Le classi — inventario completo](#4-le-classi--inventario-completo)
5. [Core: cosa contiene ogni classe](#5-core-cosa-contiene-ogni-classe)
6. [Servizi: le tre autorità](#6-servizi-le-tre-autorità)
7. [Flussi applicativi](#7-flussi-applicativi)
8. [Installer](#8-installer)
9. [Sicurezza](#9-sicurezza)
10. [Convenzioni di sviluppo](#10-convenzioni-di-sviluppo)
11. [Versioning e manutenzione](#11-versioning-e-manutenzione)

---

## 1. Principi vincolanti

Sopra a tutti sta **LA REGOLA** del README. Questi principi ne discendono e sono altrettanto vincolanti: una modifica futura che ne contraddice uno va discussa, non implementata.

### 1.1 Zero dipendenze PHP

Nessun Composer, nessun `vendor/`, nessuna libreria di terze parti lato server. Le tre integrazioni sono tutte REST su HTTPS:

- **Google Calendar** — JWT firmato con `openssl_sign()` + REST. ~400 righe contro i 15 MB della libreria ufficiale.
- **PayPal** — OAuth2 client credentials + Orders API v2. ~250 righe.
- **SMTP** — client su `fsockopen` con STARTTLS e AUTH LOGIN/PLAIN. ~350 righe.

Su hosting condiviso Composer spesso non c'è. Un aggiornamento deve essere "sovrascrivi i file via FTP", non "esegui composer install".

Lato client: Bootstrap 5 servito localmente, PayPal JS SDK dal CDN ufficiale (obbligatorio per policy PayPal).

### 1.2 Un solo punto di verità per la disponibilità

Esiste **una sola funzione** che risponde a "questo intervallo è libero?": `AvailabilityService::isRangeAvailable()`.

La usano il calendario frontend, il preventivo, la creazione prenotazione, la prenotazione manuale, la modifica date in admin e l'importazione da Google. Non esistono varianti, scorciatoie o query di disponibilità scritte inline in un controller.

È il principio che più di ogni altro previene il doppio booking.

#### Filtrare non è decidere

Il principio riguarda la **decisione**, non l'espressione SQL che la alimenta.

`BlockedPeriod::overlapping()` e — dalla 0.2 — `Booking::findOverlapping()` contengono entrambi la condizione di sovrapposizione, ciascuno sulla propria tabella. Non è una violazione: stanno **filtrando** righe, non decidendo. La decisione combina blocchi, prenotazioni, stati e scadenze degli hold, e vive in un punto solo.

Spostare quelle query nel Service romperebbe la stratificazione (§1.13): il Service interrogherebbe tabelle di cui non è proprietario.

**Forma canonica dell'intervallo, da usare identica ovunque:**

```sql
inizio < :fine_richiesta AND fine > :inizio_richiesta
```

Vale per `bookings` (`checkin`/`checkout`) e per `blocked_periods` (`date_start`/`date_end`), che condividono la convenzione dell'estremo finale **esclusivo**. Non vale per `rates`, il cui `date_end` è inclusivo.

Il rischio di questa scelta è che le due espressioni divergano nel tempo. La mitigazione è che siano due sole, entrambe in metodi con un nome che le rende cercabili (`overlapping`, `findOverlapping`), e che la forma canonica sia scritta qui.

### 1.3 Un solo punto di verità per il prezzo

`PricingService::quote()` è l'unica funzione che calcola un preventivo. Il frontend non calcola mai prezzi: li chiede al server. Il totale mostrato all'utente e il totale addebitato da PayPal provengono dalla stessa chiamata.

### 1.4 Configurazione nel database

`config.php` contiene **solo** i parametri di connessione, il prefisso tabelle, il salt e il flag di debug. Otto voci. Tutto il resto vive in `settings` ed è modificabile dal pannello.

#### Accesso alla configurazione

**Non si legge mai l'array direttamente.** Nessun `$config['db_prefix']` sparso nel progetto: dopo qualche mese diventa impossibile capire dove un valore viene letto e dove modificato.

```php
Config::get('db_prefix');        // valore obbligatorio: manca -> eccezione
Config::get('debug', false);     // valore opzionale con default
Config::isDebug();               // scorciatoia per il flag più letto
```

`Config` è la proprietaria unica del dato. `App` non conosce la configurazione: la fa caricare e non la legge mai, salvo il flag di diagnostica che le serve per installare gli handler.

#### Validazione obbligatoria all'avvio

La configurazione viene validata **una sola volta**, in `Config::loadFrom()`, attraversata sia dall'avvio normale sia dall'installer. Un valore non conforme ferma l'applicazione **subito**, con un messaggio che dice cosa fare.

| Voce | Regola | Se non conforme |
|---|---|---|
| `db_host` | non vuoto | arresto |
| `db_name` | non vuoto | arresto |
| `db_prefix` | `/^[a-z0-9_]*$/` | arresto |
| `app_salt` | almeno 64 caratteri, solo ASCII stampabili (0x20–0x7E) | arresto |
| `db_charset` | non vuoto, default `utf8mb4` | default |
| `debug` | booleano, default `false` | default |

**Perché `app_salt` non può essere vuoto.** Nel file di esempio è una stringa vuota, mai un valore fittizio: un valore di esempio finirebbe in produzione identico su ogni installazione, e cifrare le password SMTP di tutti i clienti con la stessa chiave equivale a non cifrarle. Stringa vuota più arresto immediato rende l'errore impossibile da ignorare e obbliga chi crea il file a generare una chiave propria.

**Perché `db_prefix` va validato.** Il prefisso viene inserito nelle query da `Db::replaceTables()` **prima del `prepare`**, quindi non passa da un prepared statement (§10). Finché arriva dall'installer non c'è rischio; ma `config.php` può essere scritto a mano quando la root non è scrivibile, e un prefisso malformato non produce un errore di sintassi: produce SQL arbitrario in ogni query del progetto. La regola `/^[a-z0-9_]*$/` chiude il fianco della convenzione `{tabella}`.

Messaggio mostrato all'utente in caso di arresto:

```
Configurazione non valida.

app_salt è mancante o non valido.

Rigenera il file config.php tramite l'installer, oppure inserisci
una chiave casuale di almeno 64 caratteri.
```

Nessun percorso, nessun numero di riga, nessun valore letto: il dettaglio va nel log.

### 1.5 Illimitati appartamenti dal primo giorno

Non esiste da nessuna parte l'assunzione "un solo appartamento". Ogni tabella operativa ha `apartment_id`, ogni query è filtrata. Con un solo appartamento l'interfaccia nasconde il selettore e va diretta al calendario, ma il modello dati resta invariato.

### 1.6 Semplicità sopra eleganza

Niente Dependency Injection Container, niente Event Dispatcher, niente ORM, niente Repository Pattern astratto, **niente interfacce dove esiste una sola implementazione**.

Profondità massima delle chiamate: **3 livelli** — Controller → Service → Model. Se serve un quarto livello, il design è sbagliato.

### 1.7 Poche classi, ciascuna con una responsabilità reale

Le due regole convivono e vanno lette insieme:

- Una classe ha **una** responsabilità.
- Una responsabilità non è una **funzione**.

`Request` da 130 righe, `Response` da 90 e `Csrf` da 70, in tre file separati, non sono tre responsabilità: sono un'unica responsabilità — *gestire il ciclo richiesta/risposta HTTP* — sparpagliata su tre file. La frammentazione costa più di quanto renda: per capire un controller devi aprire tre file, e ogni file ha il suo header, il suo namespace, il suo docblock.

Il criterio operativo è: **un file esiste se, aprendolo da solo, si capisce un concetto intero del sistema.**

### 1.8 Nessun codice duplicato

Prima di scrivere una funzione si verifica che non esista già in `Core/` o in un servizio. Le operazioni ricorrenti — validazione date, formattazione valuta, escape HTML, generazione URL, invio email — hanno un solo punto di implementazione.

### 1.9 Nessun codice scritto per il futuro

Non si scrivono ganci, classi vuote o predisposizioni per release successive.

**La regola vale anche per le cartelle:** una cartella si crea nella release in cui serve, non prima. Una cartella vuota oggi sembra innocua, ma fra un anno nessuno ricorderà se è stata creata perché serviva davvero o perché era "già pronta".

L'unica eccezione è **lo schema del database**, dove i campi delle integrazioni future esistono già dalla 0.1: aggiungere una colonna dopo un rilascio pubblico costa una migrazione e un rischio, mentre averla vuota costa zero.

### 1.10 Una classe nuova deve guadagnarsi il posto

Prima di creare una classe si verifica se può essere implementata estendendo una classe esistente, o se aggiunge davvero una responsabilità nuova.

**Non si crea una classe per una sola funzione, né per astrarre codice che non ha almeno due utilizzi concreti.**

Il test è in tre domande. Servono tutte e tre affermative:

1. Ha più di un metodo pubblico, oppure possiede un dato proprio?
2. Ha almeno due chiamanti distinti, oggi — non "in futuro"?
3. Aprendo solo questo file si capisce un concetto intero del sistema?

Una classe con un solo metodo pubblico e un solo chiamante è una funzione travestita: costa un file, un namespace, un header e un docblock, e non restituisce nulla in cambio.

**Esempio deciso con questo criterio.** In fase di scomposizione di `App` è stata valutata una classe `ConfigValidator` con il solo metodo `validate()`, chiamato unicamente da `App::configure()`: bocciata su tutte e tre le domande. Il codice è finito in `Config`, che possiede la configurazione, espone quattro metodi pubblici ed è chiamata da `App`, dall'installer, da `Db`, da `Log` e da ogni Model.

Il principio convive con §1.7: poche classi, ciascuna con una responsabilità reale. Le due regole si controllano a vicenda — la prima impedisce i file onnivori, la seconda impedisce la proliferazione di classi inutili.

### 1.11 Il nome della classe è il test della responsabilità

Ogni classe del Core deve avere una responsabilità identificabile dal nome.

**Se descriverne lo scopo richiede la parola "e" — "carica e valida", "instrada e renderizza", "gestisce e salva" — probabilmente contiene più responsabilità del dovuto e va rivalutata.**

Non è una regola rigida: `Config` fa caricamento, validazione e lettura, ma sono tre facce di una cosa sola, *possedere la configurazione*, e il nome lo dice. È un controllo rapido da fare ad alta voce durante lo sviluppo, non un divieto formale.

Il caso che ha motivato la regola: `App` era arrivata a *"legge la configurazione **e** la valida **e** instrada **e** avvia la sessione **e** imposta il fuso **e** registra gli handler"*. Sei "e" sono sei responsabilità. Da lì la scomposizione in `App`, `Config` e `Router`.

### 1.12 Il Core è autosufficiente

Due formulazioni della stessa regola. La prima si verifica con un comando, la seconda richiede giudizio.

> **1. Nessuna classe di `app/Core/` può importare una classe di `app/Models/`, `app/Services/` o `app/Controllers/`.**
>
> **2. Nessuna classe di `app/Core/` deve contenere una parola del dominio delle prenotazioni.**

La prima è meccanica:

```bash
grep -rn "use SWB\\(Models|Services|Controllers)" app/Core/    # deve dare 0
```

La seconda copre ciò che il comando non vede — un metodo `Http::bookingId()` non importerebbe nulla ma violerebbe comunque il confine:

```php
Http::bookingId()              Session::loginUser()
Validator::validateBooking()   Db::isAvailable()
Log::forBooking()              Config::defaultNights()
```

Il criterio di giudizio: **l'intera cartella `app/Core/` deve poter essere copiata in un gestionale di officine senza modificare una riga.** Se un metodo lo impedisce, appartiene a un Model, a un Service o a un Controller.

#### La stratificazione che ne risulta

```
Controllers  →  Services  →  Models  →  Core
                                         ↑
                                    non risale mai
```

Le dipendenze vanno in una sola direzione. Prima dello spostamento di `Setting` esisteva una dipendenza **ad U** — `Core → Models → Core` — che rendeva impossibile ragionare sui livelli e non era rilevabile automaticamente.

Il confine non è formale. Appena una parola di dominio entra nel Core, la classe smette di essere riutilizzabile e — più importante — smette di avere un solo motivo per cambiare: cambierà anche quando cambiano le regole delle prenotazioni.

#### Violazioni trovate e corrette

**`Log::writeToDb()`** estraeva `$context['booking_id']` per popolare la colonna `logs.booking_id`. La funzione era utile, il nome la legava alle prenotazioni. Colonna e campo sono diventati `ref_id`: comportamento identico, e dalla 0.5 servirà anche agli eventi Google, che prenotazioni non sono.

**`Setting` viveva in `app/Models/`**, ed era usata da `App` e `Auth`: il Core dipendeva da Models. Spostata in `app/Core/`. Non è un'entità del dominio — non estende `Model`, usa direttamente `Db`, è una cache statica, cifra i valori riservati — ed è configurazione del programma, non rappresentazione di appartamenti o tariffe. Passa il test dell'officina: un gestionale di magazzino avrebbe impostazioni identiche.

Il principio è complementare a §1.7 e §1.10: quelle stabiliscono *quanto grande* debba essere una classe, questa stabilisce *cosa può sapere*.

### 1.13 Un Model conosce solo la propria tabella

**`Apartment` interroga `apartments`. `Rate` interroga `rates`. `BlockedPeriod` interroga `blocked_periods`. Nessun Model fa `JOIN` con l'entità di un altro.**

È §1.12 applicato al livello successivo: ogni strato conosce solo ciò che gli compete.

Ammesso, perché esprime una regola sulla propria entità:

```php
Apartment::active()          // cosa significa "attivo"
Apartment::findBySlug()      // come si raggiunge un'unità
Rate::forApartment()         // le tariffe di un'unità
```

Vietato, perché coinvolge altre tabelle e altre regole:

```php
Apartment::availability()    // servono bookings e blocked_periods
Apartment::quote()           // servono rates e le regole di prezzo
Apartment::withRates()       // JOIN
```

Appena un Model inizia a unire entità diverse, il confine fra Model e Service si assottiglia e nessuno sa più dove cercare una regola. Quelle operazioni appartengono ai Service, che esistono proprio per comporre.

#### Il criterio è la responsabilità, non il `JOIN`

**La regola non vieta i `JOIN`. Vieta di mescolare concetti di dominio diversi.**

Un `JOIN` che resta dentro la stessa responsabilità è legittimo:

```sql
FROM {{apartments}} a JOIN {{apartment_translations}} t ...   -- ammesso
FROM {{rates}} r JOIN {{rates_history}} h ...                  -- ammesso
```

Quello che la regola vieta è:

```sql
FROM {{apartments}} a JOIN {{rates}} r ...            -- due entità
FROM {{apartments}} a JOIN {{bookings}} b ...         -- due entità
FROM {{rates}} r JOIN {{blocked_periods}} bp ...      -- due entità
```

La distinzione è sottile ma va tenuta ferma: fra due anni qualcuno potrebbe leggere "mai un `JOIN`" e complicarsi la vita per nulla. **Il principio è "mai mescolare responsabilità".**

#### Come si compone senza `JOIN`

Il prezzo minimo mostrato in prima pagina — *"da € 90/notte"* — nasce dall'unione fra le tariffe future e il prezzo base. Con un `JOIN` starebbe in un Model che sconfina; la composizione avviene invece nel Service:

```php
// PricingService
$apartments = (new Apartment())->active();          // solo apartments
$minimi     = (new Rate())->minFuturePriceByApartment();  // solo rates
// unione in PHP
```

Due query invece di una, nessun `JOIN`, nessun Model che sconfina. Su venti appartamenti la differenza di prestazioni è nulla, e la regola resta verificabile leggendo un file solo.

### 1.14 Un Model prepara i dati, non prende decisioni

**Un Model può filtrare, ordinare e aggregare i dati della propria entità. Non può trasformarli in una decisione di business.**

È il filo conduttore che collega §1.13 e §1.2, ed è la regola che tiene separata la persistenza dalle regole del dominio.

| Operazione | Dove |
|---|---|
| `WHERE is_active = 1` | Model — filtro sulla propria entità |
| `ORDER BY priority DESC` | Model — ordinamento per proprietà delle tariffe |
| `MIN(price)`, `COUNT(*)` | Model — aggregazione |
| `date_start < :fine AND date_end > :inizio` | Model — filtro di sovrapposizione |
| *Quale tariffa vince?* | Service |
| *Qual è il prezzo finale?* | Service |
| *Questo intervallo è prenotabile?* | Service |

Il caso che rende la distinzione concreta è `Rate::forRange()`. Ordina secondo la regola di precedenza — priorità, poi intervallo più breve, poi la più recente — ma **non sceglie**. Ordinare è una proprietà delle tariffe; scegliere è una regola di prezzo.

Senza questa separazione, basta che qualcuno aggiunga un innocuo `return $rates[0]` dentro `Rate` perché il Model diventi il motore di pricing, e nessuno se ne accorgerebbe finché non serve cambiare la regola.

### 1.15 Ogni regola di business ha un proprietario unico

**Per ogni domanda che il dominio pone, esiste una sola classe che risponde.**

| Domanda | Proprietario |
|---|---|
| *Questa data è utilizzabile per una prenotazione?* | `AvailabilityService` |
| *Quanto costa questa notte?* | `PricingService` |
| *Questa prenotazione è accettabile?* | `BookingService` |
| *Come si rappresenta il calendario per il frontend?* | `CalendarBuilder` |
| *La configurazione è completa?* | `DashboardService` |

Non "una sola classe che la implementa bene", ma **una sola che la conosce**. Se una seconda risponde alla stessa domanda, anche in forma semplificata o parziale, le due divergeranno — e chi corregge la regola ne troverà una sola.

#### Autorità e compositori sono la conseguenza

| Service | Ruolo |
|---|---|
| `AvailabilityService`, `PricingService` | **autorità** |
| `CalendarBuilder`, `DashboardService` | compositori |
| `BookingService` | **autorità** |

**Un'autorità** possiede una domanda del dominio, interroga i Model e decide.

**Un compositore** non possiede regole di dominio: chiede alle autorità viste già definitive e le accosta in una forma pronta all'uso.

La distinzione è verificabile: **in un compositore non compare mai un `if` su un valore di dominio.** Se ce n'è uno, o quella condizione appartiene a un'autorità, o il compositore ne è diventato una di nascosto.

#### Due zone grigie, dichiarate

**Traduzione di protocollo.** `CalendarBuilder` trasforma "notte assente dai prezzi" in `closed`. Non sta decidendo *perché* non sia vendibile — quella regola è di `PricingService` — sta traducendo il contratto interno del servizio nel contratto esterno dell'API. È composizione, non decisione.

**Domanda propria di un compositore.** `DashboardService` possiede *"la configurazione è completa?"*. Non è una regola del dominio prenotazioni, è una regola di prodotto — quali mancanze meritano un avviso e con quale urgenza — e non ha altro posto naturale. Resta un compositore per tutto ciò che riguarda disponibilità e prezzi: se vi comparisse un giudizio su quelli, sarebbe uno sconfinamento.

#### Il caso che ha fatto emergere il principio

`CalendarBuilder` non può decidere che una data passata sia `past`, perché *"non si vende nel passato"* è una regola di prenotabilità e appartiene ad `AvailabilityService`. Se la calcolasse lui, esisterebbero due luoghi in cui si stabilisce se una data è vendibile — che è esattamente ciò che §1.2 impedisce.

### 1.16 Le decisioni trasversali si prendono prima del codice

**Se una decisione influenza più di 20 file, si prende prima di iniziare a scrivere.**

Non è una questione di metodo ma di costo: una convenzione cambiata dopo cinquanta file richiede cinquanta modifiche, cinquanta possibilità di sbagliare e una rilettura completa. La stessa decisione presa prima costa dieci minuti di discussione.

Decisioni di questa natura già prese, tutte prima della prima riga di codice:

| Decisione | File influenzati |
|---|---|
| Placeholder `{tabella}` per i nomi tabella | ogni Model, ogni query |
| `defined('SWB') \|\| exit;` | ogni file PHP applicativo |
| `SWB_ROOT` e `SWB_VERSION` | ogni file che tocca percorsi o versione |
| Esclusioni di packaging | script di build, criteri di release |
| Cartelle create solo nella release che le usa | struttura dell'intero progetto |
| `config.example.php` nel repository e nel pacchetto | installer, documentazione |

Quando emerge una decisione di questo tipo a sviluppo avviato: **ci si ferma, si propone, si aggiorna la documentazione, poi si scrive.** Mai il contrario.

---

## 2. Requisiti e vincoli di hosting

### 2.1 Requisiti minimi

| Componente | Minimo | Consigliato |
|---|---|---|
| PHP | 8.2 | 8.3 |
| MySQL / MariaDB | 5.7 / 10.4 | 8.0 / 10.11 |
| Estensioni | `pdo_mysql`, `curl`, `openssl`, `mbstring`, `json`, `gd` | + `intl` |
| Spazio | 15 MB + immagini | 100 MB |
| HTTPS | obbligatorio | — |
| Cron | dalla 0.5, consigliato | ogni 15 minuti |

`gd` non è più richiesto: il sistema non gestisce immagini (le fornisce il sito che incorpora l'embed). Resta un requisito facoltativo per eventuali usi futuri, ma la sua assenza non limita alcuna funzione della 0.1.

### 2.2 Vincoli da rispettare

**Document root non spostabile.** Molti hosting economici puntano fissi su `public_html/`. Non si può quindi adottare la struttura `public/` + codice fuori dalla web root come farebbe un framework moderno. Protezione a tre livelli: `.htaccess` con `Require all denied`, `index.html` vuoto, e la costante di guardia in cima a ogni file PHP applicativo.

**La costante di guardia.** Ogni file PHP sotto `app/` si apre così, senza eccezioni:

```php
<?php

declare(strict_types=1);

defined('SWB') || exit;
```

La costante è definita da `app/bootstrap.php`, che è l'unico punto di ingresso al codice applicativo. Un accesso diretto a `app/Core/Db.php` trova `SWB` non definita ed esce prima di qualunque effetto.

Forma scelta: `defined('SWB') || exit;` invece di `if (!defined('SWB')) { exit; }`. Una riga sola, idioma diffuso (Joomla usa `_JEXEC`, WordPress `ABSPATH`), e si distingue a colpo d'occhio dal codice vero.

Su Nginx `.htaccess` non funziona: l'installer rileva il server e mostra il blocco di configurazione da incollare; la dashboard segnala l'esposizione finché non è risolta.

**Altri vincoli operativi:**

- `allow_url_fopen` talvolta disabilitato → tutte le chiamate HTTP passano da cURL, mai da `file_get_contents()`.
- Memoria spesso 128 MB → nessun caricamento in memoria di dataset ampi, liste sempre paginate.
- `max_execution_time` spesso 30 s → la sincronizzazione Google è incrementale, a batch, con ripresa.
- mod_rewrite non garantito → gli URL funzionano anche senza (`?r=...`), con rewrite opzionale attivabile dalle impostazioni.

---

## 3. Struttura delle cartelle

### 3.1 Regola sulle cartelle

**Una cartella si crea nella release in cui serve, non prima.**

Discende dal principio 1.9. Una cartella vuota oggi sembra innocua, ma fra un anno nessuno ricorderà se è stata creata perché serviva davvero o perché era "già pronta" — e il dubbio costa più del minuto risparmiato.

L'albero sotto è quello **completo a 1.0**. La colonna *Rel.* indica in quale release ciascuna cartella viene effettivamente creata.

### 3.2 Albero completo

```
swbooking/                       Rel.
│
├── index.php                    0.1   Front controller pubblico
├── api.php                      0.1   Endpoint AJAX (JSON) — separato di proposito
├── install.php                  0.1   Installer guidato — si autoelimina
├── config.php                   —     Generato dall'installer, mai versionato
├── config.example.php           0.1   Riferimento di ciò che l'installer genera
├── .htaccess                    0.1
├── .gitignore                   0.1
│
├── admin/                       0.1
│   ├── index.php                0.1   Front controller admin
│   ├── login.php                0.1
│   └── .htaccess                0.1
│
├── app/                         0.1   ══ non accessibile da web ══
│   ├── .htaccess                0.1
│   ├── bootstrap.php            0.1
│   │
│   ├── Core/                    0.1   14 file, autosufficiente
│   │   ├── App.php              0.1
│   │   ├── Db.php               0.1
│   │   ├── Http.php             0.1
│   │   ├── View.php             0.1
│   │   ├── Auth.php             0.1
│   │   ├── Validator.php        0.1
│   │   ├── H.php                0.1
│   │   ├── Log.php              0.1
│   │   ├── Config.php           0.1
│   │   ├── Router.php           0.1
│   │   ├── Session.php          0.1
│   │   ├── Setting.php          0.1
│   │   ├── LoginResult.php      0.1
│   │   ├── Exceptions.php       0.1   Eccezioni di dominio, file unico
│   │   └── Migrations.php       1.0
│   │
│   ├── Models/                  0.1
│   │   ├── Model.php            0.1
│   │   ├── Apartment.php        0.1
│   │   ├── Rate.php             0.1
│   │   ├── BlockedPeriod.php    0.1
│   │   └── Booking.php          0.2
│   │
│   ├── Services/                0.1
│   │   ├── AvailabilityService.php  0.1
│   │   ├── PricingService.php       0.1
│   │   ├── CalendarBuilder.php      0.1
│   │   ├── DashboardService.php     0.1
│   │   ├── BookingService.php       0.2
│   │   └── MailService.php          0.3
│   │
│   ├── Integrations/            0.3
│   │   ├── SmtpClient.php       0.3
│   │   ├── MailMessage.php      0.3
│   │   ├── PayPal.php           0.4
│   │   ├── GoogleAuth.php       0.5
│   │   ├── GoogleCalendar.php   0.5
│   │   └── GoogleSync.php       0.5
│   │
│   ├── Routes/                  0.1   Mappe azione -> controller (dati)
│   │   ├── front.php            0.1
│   │   └── admin.php            0.1
│   │
│   ├── Controllers/             0.1
│   │   ├── Controller.php       0.1
│   │   ├── Front/               0.1
│   │   │   ├── HomeController.php       0.1
│   │   │   ├── ApartmentController.php  0.1
│   │   │   ├── ApiController.php        0.1
│   │   │   ├── BookingController.php    0.2
│   │   │   └── PaymentController.php    0.4
│   │   └── Admin/               0.1
│   │       ├── AuthController.php       0.1
│   │       ├── DashboardController.php  0.1
│   │       ├── ApartmentsController.php 0.1
│   │       ├── RatesController.php      0.1
│   │       ├── BlockedController.php    0.1
│   │       ├── SettingsController.php   0.1
│   │       ├── LogsController.php       0.1
│   │       └── BookingsController.php   0.2
│   │
│   ├── Views/                   0.1
│   │   ├── layouts/             0.1   front.php, admin.php, email.php (0.3)
│   │   ├── front/               0.1
│   │   ├── admin/               0.1
│   │   │   ├── apartments/      0.1
│   │   │   ├── rates/           0.1
│   │   │   ├── blocked/         0.1
│   │   │   ├── settings/        0.1
│   │   │   ├── logs/            0.1
│   │   │   └── bookings/        0.2
│   │   ├── emails/              0.3
│   │   └── partials/            0.1
│   │
│   └── Lang/                    0.1
│       └── it.php               0.1
│
├── assets/                      0.1
│   ├── css/                     0.1   bootstrap.min.css, front.css, admin.css
│   ├── js/                      0.1   bootstrap.bundle.min.js, swb-calendar.js,
│   │                                  swb-booking.js (0.2), swb-paypal.js (0.4),
│   │                                  admin.js
│   └── img/                     0.1
│
├── storage/                     0.1   ══ non accessibile da web ══
│   ├── logs/                    0.1
│   └── cache/                   0.1
│
├── cron/                        0.5
│   └── sync.php                 0.5
│
├── docs/                        0.1   ESCLUSA dal pacchetto distribuito
├── README.md                    0.1   ESCLUSO dal pacchetto distribuito
├── CHANGELOG.md                 0.1   ESCLUSO dal pacchetto distribuito
└── TODO.md                      0.1   ESCLUSO dal pacchetto distribuito
```

### 3.3 Protezione delle cartelle

`SPECIFICHE` §2.2 definisce tre livelli, tutti presenti dalla 0.1:

| Livello | Meccanismo | Fallisce quando |
|---|---|---|
| 1 | `.htaccess` con `Require all denied` | Server Nginx, o `AllowOverride None` |
| 2 | `index.html` vuoto in ogni cartella | Mai — impedisce almeno il listing e la lettura casuale |
| 3 | Costante di guardia in cima a ogni file PHP | Mai — è dentro il codice |

Ogni `.htaccess` contiene sia la sintassi Apache 2.4 (`mod_authz_core`) sia quella 2.2 (`Order allow,deny`): su hosting datati la sintassi nuova viene ignorata silenziosamente, lasciando `app/` esposta.

### 3.4 Packaging

Repository di sviluppo e pacchetto consegnato al cliente **non coincidono**. Lo script di packaging della 1.0 esclude:

```
docs/
README.md
CHANGELOG.md
TODO.md
.git/
.github/
.gitignore
.gitkeep
config.php
storage/logs/*
storage/cache/*
```

Il cliente riceve solo il software. `config.example.php` **resta nel pacchetto**: serve a chi deve ricreare la configurazione a mano quando l'installer non riesce a scrivere in root.

### 3.5 Perché `api.php` è separato da `index.php`

Le risposte JSON non devono mai passare dal layout né dal buffer HTML. Separare i due front controller elimina un'intera categoria di bug — output spurio prima dell'header `Content-Type` — e alleggerisce il bootstrap per le chiamate AJAX, che sono le più frequenti del prodotto.

### 3.6 `cron.php` — manutenzione periodica

Punto d'ingresso autonomo, come `install.php` e `embed.php`. **Non contiene regole proprie:** chiama `BookingService::expireStale()`, che possiede già la logica di scadenza e l'invio delle notifiche, e `Log::purge()`.

```bash
# da riga di comando
/usr/bin/php /percorso/installazione/cron.php

# oppure via HTTP, con la chiave
https://ilmiosito.it/booking/cron.php?key=LA-CHIAVE
```

#### La chiave serve solo via HTTP

Da riga di comando non è richiesta: chi ha accesso alla shell ha già accesso al database, e chiederla sarebbe un ostacolo senza protezione.

Via HTTP è obbligatoria — un indirizzo pubblico che esegue operazioni sui dati non può restare aperto. È generata a caso all'installazione (migrazione 007), così nessuno deve inventarsela e due installazioni non condividono la stessa. Il confronto usa `hash_equals`: un confronto normale impiega tempi diversi secondo quanti caratteri combaciano, e quella differenza permette di indovinare la chiave un carattere alla volta.

L'indirizzo completo è mostrato nella scheda Impostazioni → Generale, altrimenti la chiave resterebbe introvabile.

#### Eseguirlo più volte è sicuro

Una prenotazione già scaduta non viene toccata di nuovo, perché `expireStale()` cerca solo quelle ancora in attesa. Le email non si ripetono, perché `MailService` registra cosa ha già inviato in `mails_sent`.

#### Non produce HTML

Poche righe di testo con `Content-Type: text/plain`, così il messaggio del cron è leggibile nella posta di sistema. Il codice di uscita è `1` in caso di errore, perché un cron che restituisce sempre `0` non permette a nessuno di accorgersi di un guasto.

Un errore nella scadenza **non interrompe** la pulizia del registro: le due operazioni sono indipendenti e vengono tentate entrambe.

#### Il cron non è indispensabile

Senza, le date restano comunque corrette: le query di disponibilità escludono le `pending` oltre il termine, marcate o no. Cambia solo *quando* gli stati in tabella si allineano — con il cron a orario fisso, senza soltanto quando qualcuno apre il pannello o arriva una nuova prenotazione.

### 3.7 Embed per singolo appartamento

**Il canale d'uso primario del frontend è l'embed, non le pagine standalone.** Chi installa SW Booking ha già un sito — WordPress, Joomla, o una pagina PHP — e vuole inserire il motore di prenotazione di *un* appartamento in *una* sua pagina, con le proprie immagini e la propria grafica intorno.

#### Il contratto

```php
<?php
$swBookingApartment = 1;
include '/percorso/della/installazione/embed.php';
```

`embed.php` è un punto d'ingresso autonomo, come `install.php`: fa il proprio `bootstrap`, legge `$swBookingApartment`, e **stampa un frammento HTML** — un contenitore con calendario, selezione delle date, box del preventivo e form di prenotazione — accompagnato da un `<link>` al CSS e da uno `<script>` che dialoga con gli endpoint `calendar` e `quote`.

#### Le tre regole che lo definiscono

1. **Un solo appartamento.** L'embed mostra esclusivamente l'appartamento indicato. Non elenca gli altri, non ha navigazione fra appartamenti. Ogni appartamento si inserisce in una pagina diversa del sito ospite, indipendentemente.

2. **Niente iframe.** L'iframe risolve l'isolamento ma introduce tre problemi che l'inclusione PHP non ha: l'altezza va ricalcolata via JavaScript a ogni cambio di contenuto, i cookie di sessione di terze parti sono sempre più bloccati dai browser, e il contenuto è invisibile ai motori di ricerca. L'embed stampa markup nella pagina ospite, che eredita larghezza e contesto in modo naturale. L'isolamento del CSS si ottiene col prefisso `swb-` su ogni classe, non con un confine di documento.

3. **Nessuna dipendenza imposta all'ospite.** Il CSS e il JS dell'embed sono prefissati e non toccano lo stile del sito che li ospita. Non richiedono jQuery, non caricano un framework, non registrano stili globali.

#### Conseguenza sul frontend standalone

La **pagina appartamento** e la **home con elenco** restano nel prodotto come modalità autonoma — utile per chi non ha un sito e per i test — ma non sono più il canale principale. Con un solo appartamento la home reindirizza alla sua pagina; con l'embed, la home non entra proprio in gioco.

#### Percorsi assoluti, non relativi

L'embed è incluso da una pagina che sta in un'altra cartella, spesso di un altro programma. Un percorso come `assets/css/embed.css` verrebbe risolto rispetto a *quella* pagina e non troverebbe nulla.

Foglio di stile, script ed endpoint usano quindi l'indirizzo assoluto registrato da `site_url`. Se manca — installazione spostata di dominio, configurazione incompleta — `EmbedController` lo ricava dalla richiesta in corso: l'embed continua a funzionare invece di mostrare un riquadro senza stile.

#### Un solo caricamento di stile e script

Se in una pagina ci fossero più appartamenti, il `<link>` e lo `<script>` verrebbero ripetuti. Una costante segna che sono già stati emessi: i riquadri successivi stampano solo il proprio contenitore, e lo script li trova tutti da solo interrogando il DOM.

#### Stato: calendario e preventivo attivi

Il calendario pubblico, la selezione delle date e il preventivo funzionano dalla 0.1. Resta fuori il **salvataggio della prenotazione**, che arriva con la 0.2 insieme a `BookingService` e al form dei dati dell'ospite.

## 4. Le classi — inventario completo

**26 classi a 1.0**, contro le 47 della v1.0 di questo documento.

| Livello | v1.0 | v2.0 | Taglio |
|---|---|---|---|
| Core | 17 | 14 | −18% |
| Models | 6 | 6 | — |
| Services | 7 | 6 | −14% |
| Integrations | 9 | 6 | −33% |
| Controllers | 14 | 14 | — |
| **Totale** | **53** | **43** | **−19%** |

Il Core è passato da 8 a 10 classi in fase di scomposizione di `App`, che aveva raggiunto 452 righe e sei responsabilità prima ancora di essere eseguibile. `Config` e `Router` sono state estratte perché possiedono un dato proprio e hanno più chiamanti; una terza candidata, `ConfigValidator`, è stata respinta da §1.10 — un metodo pubblico, un chiamante — e il suo codice è finito in `Config`.

La tabella sopra è un consuntivo, non un obiettivo: il numero di classi non è una metrica da difendere. Ciò che va difeso è che ciascuna superi §1.7 e §1.10.

I controller restano quattordici perché ciascuno corrisponde a una schermata reale del prodotto: accorparli significherebbe creare file da 800 righe con nove responsabilità, che è il problema opposto.

### 4.1 Ripartizione per release

| Release | Classi nuove | Cumulativo |
|---|---|---|
| 0.1 | 14 Core + 4 Model + 3 Service + 8 Controller | 29 |
| 0.2 | 1 Model + 1 Service + 2 Controller | 28 |
| 0.3 | 1 Service + 2 Integration + 1 Controller | 32 |
| 0.4 | 1 Integration + 2 Controller | 35 |
| 0.5 | 3 Integration + 1 Controller | 39 |
| 1.0 | `Migrations` | 40 |

### 4.2 La discussione sull'accorpamento

Hai proposto un unico `Core.php` da ~300 righe con dentro `Request()`, `Redirect()`, `Json()`, `View()`, `Csrf()`.

**Sul principio hai ragione, e l'ho applicato:** 17 classi Core erano troppe. `Response.php` da 90 righe con cinque metodi statici è overhead cognitivo, non design.

**Sulla soluzione propongo qualcosa di diverso**, per tre motivi concreti:

1. Un `Core.php` che gestisce richiesta, risposta, routing, rendering, CSRF e sessione è un God Object: violerebbe la regola "una classe, una responsabilità" che hai correttamente voluto tenere nell'elenco delle cose da non toccare.
2. **Non resterebbe a 300 righe.** Richiesta + risposta + CSRF + rendering con layout e parziali + gestione flash sono già ~450 righe scritte bene. Alla prima aggiunta si sfonda il limite di 500 e va spezzato comunque — ma a quel punto lo si spezza sotto pressione, male, come `Core2.php`.
3. `View` ha una ragione di esistere separata che le altre non hanno: è **l'unica classe che produce output HTML**. Tenerla isolata significa che quando cerchi un problema di escape o di layout sai esattamente dove guardare.

**La proposta:** da 17 a 8, con `Http` che assorbe quattro classi.

| Classe | Assorbe | Righe stimate |
|---|---|---|
| `App` | Config, Router, bootstrap, error handler | ~200 |
| `Db` | Database | ~150 |
| `Http` | **Request + Response + Session + Csrf** | ~280 |
| `View` | View | ~140 |
| `Auth` | Auth + brute force | ~140 |
| `Validator` | Validator | ~200 |
| `H` | DateHelper + Format + string helper | ~250 |
| `Log` | Logger (file + tabella) | ~150 |

Totale Core: ~1.510 righe su 8 file, media 190. Nessun file oltre 300. Nessun file sotto 140 — cioè nessun file che non giustifichi la propria esistenza.

Se preferisci comunque il file unico, si fa: è una tua chiamata di prodotto. Ma la previsione è che si spezzi entro la 0.3, e preferisco spezzarlo adesso a mente fredda.

---

## 5. Core: cosa contiene ogni classe

### `bootstrap.php` — ciò che viene prima di tutto

Non è una classe: è il file che rende caricabile il resto. Contiene **solo ciò che deve esistere prima che una classe sia istanziabile**, e per questo non dipende da `config.php` né dal database.

| Responsabilità | Dettaglio |
|---|---|
| Requisito PHP | Verifica la versione minima e si ferma con un messaggio leggibile, non con un fatal error |
| Costanti | `SWB`, `SWB_ROOT`, `SWB_VERSION` — **tre, e restano tre** |
| Autoloader | PSR-4, `SWB\` → `app/` |
| Handler di emergenza | Cattura gli errori che avvengono prima che `App` sia pronta |

**Il criterio del confine con `App` è funzionale, non estetico:** `install.php` deve poter girare su un'installazione vuota, senza `config.php` e senza database. Include quindi `bootstrap.php` e **non chiama mai `App::boot()`**.

Tutto ciò che richiede `config.php` — connessione, sessione, fuso orario, impostazioni, routing — appartiene ad `App`.

### `App` — avvio dell'applicazione

Prepara l'ambiente di esecuzione e passa la mano al router. **Non conosce la configurazione, non conosce le rotte, non produce output.**

```php
public static function boot(): void
{
    Config::load();
    self::registerHandlers();
    Http::startSession();
    self::applyTimezone();
}
```

L'ordine non è arbitrario: senza configurazione non si fa nulla; gli handler vanno installati prima di codice che può fallire, così anche un errore nei passi successivi finisce nel registro; la sessione va aperta prima che un controller la usi; il fuso richiede il database, quindi viene per ultimo.

Restano in `App` due metodi privati — `registerHandlers()` e `applyTimezone()` — perché sono *ambiente di esecuzione*, la stessa responsabilità di `boot()`. Non sono state create classi `Session` e `Timezone`: la prima appartiene a `Http` che possiede già il ciclo richiesta/risposta, la seconda avrebbe avuto un metodo e un chiamante, bocciata da §1.10.

**Aprendo `App.php` si deve capire l'intero avvio in meno di un minuto.** Se in futuro serve un passo in più, prima ci si chiede se appartiene davvero all'avvio.

### `Config` — proprietaria della configurazione

Due ingressi, una sola validazione:

```php
Config::load();                  // legge config.php dal disco
Config::loadFrom(array $data);   // riceve la configurazione in memoria
```

`load()` delega a `loadFrom()`: la validazione vive in un punto solo ed è attraversata da entrambi i percorsi.

**Perché due ingressi.** Allo step del database l'installer deve creare le tabelle, quindi gli serve `Db`, quindi il prefisso — ma `config.php` in quel momento non esiste ancora su disco: i valori sono nel form appena compilato. `loadFrom()` glieli fa registrare senza toccare il disco.

Lettura tramite `Config::get()` e `Config::isDebug()` (§1.4). Un valore non conforme ferma l'applicazione con un messaggio che dice cosa fare, risposta 503 e dettaglio nel solo registro di PHP.

`fail()` non usa `Log` né `Http` né `View`: viene invocato quando la configurazione non è utilizzabile, quindi il database potrebbe non rispondere e `Log` non avrebbe dove scrivere. È l'unico punto del progetto con HTML e stile in linea, e la ragione è documentata nel file.

### `Setting` — impostazioni dell'applicazione

**Vive nel Core, non fra i Model.** Non è un'entità del dominio — non estende `Model`, usa direttamente `Db`, è una cache statica, cifra i valori riservati — ed è configurazione del programma, non rappresentazione di appartamenti o tariffe. Passa il test dell'officina di §1.12: un gestionale di magazzino avrebbe impostazioni identiche e non cambierebbe una riga di questa classe.

**Non estende `Model`.** La tabella `settings` ha come chiave primaria `setting_key` e non una colonna `id` autoincrementale: `find(int $id)`, `insert()` — che restituirebbe `lastInsertId()` a zero — `update()` e `delete()` non sarebbero utilizzabili, e le operazioni che servono davvero sono un UPSERT e una lettura totale, che `Model` non genera. Ereditare per non usare nulla sarebbe ereditarietà decorativa (§1.10).

Interfaccia interamente statica, perché le impostazioni sono lette da decine di punti e vivono in una cache caricata **una sola volta per richiesta** (§1.4):

```php
Setting::get('site_name');
Setting::getInt('booking_min_nights', 1);
Setting::getBool('calendar_show_prices', true);
Setting::getFloat('deposit_value', 30.0);
Setting::set('smtp_pass', $password);
Setting::group('booking');       // per le schede del pannello
```

**Due query in tutto**, indipendentemente da quante impostazioni si leggono: una `SELECT` al primo accesso, una `INSERT … ON DUPLICATE KEY UPDATE` per ogni scrittura. `group()` filtra la cache, non interroga il database.

#### Cifratura

Password SMTP, segreto PayPal e credenziali Google sono cifrati con AES-256-CBC e autenticati con HMAC-SHA256, con chiavi distinte derivate da `app_salt`.

**La cifratura è interamente interna alla classe.** Il resto dell'applicazione non sa che avviene:

```php
Setting::set('smtp_pass', $password);   // cifra
Setting::get('smtp_pass');              // decifra
```

Non esistono `setEncrypted()`, `decrypt()` pubblici né flag passati dal chiamante, e non devono essere introdotti.

**Quale valore viene cifrato lo decidono due fonti diverse, e non è una svista:**

| | Fonte | Perché |
|---|---|---|
| Scrittura | costante privata `ENCRYPTED_KEYS` | La riga può non esistere ancora. Un'installazione fatta in 0.1 e aggiornata alla 0.3 non ha la riga `smtp_pass`: senza la costante nascerebbe con `is_encrypted = 0` e la password finirebbe in chiaro |
| Lettura | campo `is_encrypted` della riga | Un valore salvato in chiaro da una versione precedente resta leggibile |

L'HMAC copre IV e testo cifrato ed è verificato con `hash_equals()` prima di decifrare: senza, un valore alterato nel database verrebbe decifrato in dati arbitrari senza che nulla lo segnali.

Una decifratura fallita — quasi sempre `app_salt` cambiato dopo l'installazione — registra un warning e restituisce il default. Restituire caratteri illeggibili sarebbe peggio: finirebbero in una connessione SMTP o in una chiamata API.

### `Router` — instradamento

```php
Router::dispatch('front', 'home');
Router::dispatch('admin', 'dashboard');
```

Carica la mappa da `app/Routes/{gruppo}.php` e chiama il metodo corrispondente. Nessun pattern matching, nessuna riflessione, nessuna convenzione implicita fra URL e nome di classe.

**Le rotte sono dati, non logica**, e vivono in file separati: aggiungere una pagina è una riga in un file di dati, i conflitti in fase di merge spariscono e `Router` resta sotto le cento righe.

Il nome del gruppo è validato contro una lista chiusa. Proviene sempre dal sorgente e mai da input dell'utente, ma il controllo costa nulla e impedisce che una modifica distratta trasformi quel punto in un'inclusione di file arbitraria.

Una rotta che punta a una classe o a un metodo inesistente produce **500, non 404**: l'utente ha chiesto una pagina prevista che il programma non sa servire, ed è un errore da correggere, non da nascondere.

### `Db` — accesso ai dati

Singleton PDO con `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES = false`. Tre helper e le transazioni:

```php
Db::query(string $sql, array $p = []): PDOStatement
Db::all(string $sql, array $p = []): array
Db::one(string $sql, array $p = []): ?array
Db::begin(); Db::commit(); Db::rollback(); Db::lastId();
```

Nient'altro. **Nessun query builder:** le query stanno nei Model, scritte in SQL leggibile, con placeholder nominati.

### `Http` — la richiesta in corso

Legge l'ingresso in forma tipizzata e scrive l'uscita. **Nessun controller tocca mai `$_GET`, `$_POST`, `$_FILES` o `$_SERVER`.**

```php
// Ingresso
Http::str('name', ''); Http::int('guests', 1); Http::float('price');
Http::bool('active'); Http::arr('ids');
Http::isPost(); Http::ip();

// Uscita
Http::json(array $data, int $status = 200): never
Http::ok(array $data = []): never                    // { ok: true, data: … }
Http::fail(string $msg, string $code, int $s): never // { ok: false, error: … }
Http::redirect(string $path): never
Http::abort(int $status, string $msg = ''): never
```

`Http::date()` **non esiste**: validare una data richiede la stessa logica che vive in `H::validDate()`, e duplicarla violerebbe §1.8. Le date si leggono con `Http::str()` e si validano con `Validator`, che è il proprietario della validazione.

`Http::ip()` **ignora gli header inoltrati**: sono falsificabili da chiunque, e un blocco per tentativi ripetuti basato su un valore falsificabile non protegge nulla. Dietro un proxy l'indirizzo reale va ricavato con una configurazione dedicata, non fidandosi ciecamente di un'intestazione.

`Http::redirect()` accetta **solo percorsi interni**: un indirizzo assoluto proveniente anche indirettamente dalla richiesta trasformerebbe il metodo in un reindirizzamento aperto.

`Http::abort()` scrive HTML in linea e non passa da `View`. È uno dei **due soli punti** del progetto con marcatura in linea, insieme a `Config::fail()`, e per la stessa ragione: sono chiamati quando qualcosa è già andato storto, e un errore durante il rendering della pagina di errore produrrebbe un ciclo. Devono funzionare quando non funziona nient'altro.

### `Session` — ciò che sopravvive alla richiesta

```php
Session::start();                        // chiamata da App::boot()
Session::get('k'); Session::set('k', $v); Session::forget('k');
Session::regenerate();                   // all'accesso
Session::flash('success', 'Salvato'); Session::flashes(): array
Session::token(); Session::tokenField(); Session::checkToken();
```

**Perché non è dentro `Http`.** Nella prima stesura lo era, e il file è uscito a 515 righe: oltre il limite di §10. La divisione non è però una questione di conteggio, è la ragione per cui il conteggio è cresciuto — sono **due cicli di vita diversi**. Un parametro esiste per la durata di una richiesta; un messaggio temporaneo o un token CSRF attraversano un reindirizzamento. Applicando §1.11: *"gestisce la richiesta **e** conserva lo stato fra le richieste"* contiene una "e".

`Session` dipende da `Http` (per `str()` e `abort()` in `checkToken()`), mai il contrario.

### `View` — rendering

Unica classe del progetto che produce HTML.

```php
View::render('admin/apartments/index', ['items' => $items], 'admin');
View::partial('partials/calendar', ['days' => $days]);
```

Il template viene eseguito in un buffer; il risultato diventa la variabile `$content` del layout.

#### `View` non legge `Setting`

Sarebbe comodo, perché eviterebbe `H::money($price, $currency)` con due argomenti in ogni template. È però la strada per cui `View` diventa lentamente un contenitore di logica applicativa.

**Il contesto lo compone il controller**, una volta sola, nella classe base `Controller`:

```php
// Controller (base) aggiunge al contesto di ogni pagina
'currency'   => Setting::get('currency_symbol'),
'dateFormat' => Setting::get('date_format'),
'siteName'   => Setting::get('site_name'),
```

Nel template si scrive `H::money($price, $currency)`. `View` riceve solo dati e non sa da dove vengano: se un domani servisse una cache del rendering, o si volesse provare una vista in isolamento, continuerebbe a funzionare.

**Non esistono `View::money()` né `View::date()`.** Sembrano comodi per nascondere due argomenti, ma dopo qualche versione diventano `View::time()`, `View::phone()`, `View::address()`, `View::translate()`, e la classe smette di avere una responsabilità sola. La formattazione appartiene ad `H`, i valori di configurazione al controller.

#### Un frammento non eredita il contesto

`partial()` passa al frammento **solo** le variabili che riceve, non quelle del template chiamante. Una dipendenza implicita dal contesto esterno è impossibile da seguire quando lo stesso frammento viene riusato in un'altra pagina.

#### Dettagli

- Se il template solleva un errore a metà, il buffer viene svuotato prima di propagare: senza, la pagina di errore comparirebbe dopo l'HTML già prodotto dal template interrotto.
- Il nome del template è validato con un'espressione che non ammette il punto, quindi `../` non è esprimibile. Proviene sempre dal sorgente, ma il controllo costa nulla.
- `extract()` usa `EXTR_SKIP` e le variabili interne hanno il doppio trattino basso: una chiave del contesto non può sovrascrivere il percorso del file.

### `Exceptions` — eccezioni del Core

`ConfigException`, `DbException`, `ViewException`, tutte in `app/Core/Exceptions.php`: sono classi vuote, e un file ciascuna significherebbe tre file da venti righe con più intestazione che contenuto.

**Il file è caricato esplicitamente da `bootstrap.php`**, non dall'autoloader: PSR-4 cerca un file per classe e non può risolvere tre classi in un file solo. Sono vuote, quindi il caricamento costa nulla.

Si dichiara una classe qui **solo quando chi cattura deve poter distinguere questo errore dagli altri**. Per gli errori di programmazione si usano le native, che hanno già la semantica giusta e non vanno catturate: `LogicException` per una proprietà obbligatoria non definita o un nome di colonna non ammesso, `RuntimeException` per un guasto senza gestione specifica.

Le eccezioni delle release successive — pagamenti, disponibilità, sincronizzazione — nasceranno insieme al codice che le solleva (§1.9).


### `Auth` — autenticazione amministratore

Conosce soltanto credenziali, password, sessione e tentativi di accesso. **Non conosce appartamenti, prenotazioni, tariffe, pagamenti né alcun altro concetto del dominio** (§1.12).

Il criterio pratico: `Auth` deve poter essere copiata in un gestionale di magazzino cambiando soltanto `credentials()`.

```php
Auth::attempt($utente, $password): LoginResult
Auth::check(): bool
Auth::username(): ?string
Auth::logout(): void
Auth::requireLogin(): void
```

#### `attempt()` restituisce un esito, non un booleano

```php
enum LoginResult: string {
    case Success;
    case BadCredentials;
    case TooManyAttempts;
    case NotConfigured;
}
```

Con un valore logico il controller dovrebbe ricostruire la causa interrogando altri metodi per capire quale messaggio mostrare. Un enum e non delle costanti perché permette il `match` esaustivo: se un domani se ne aggiungesse un caso, il controllore segnalerebbe subito i punti da aggiornare.

`BadCredentials` è **un caso solo** e non due distinti: dire quale fra nome utente e password è sbagliato rivela a chi tenta se un nome utente esiste.

`NotConfigured` copre l'installazione interrotta a metà — tabella presente, password mancante. Senza, l'utente vedrebbe "credenziali errate" e proverebbe all'infinito una password che non esiste.

L'enum **non contiene i messaggi** da mostrare: appartengono all'interfaccia, non all'autenticazione.

#### Ordine dei controlli

Il blocco per tentativi ripetuti viene **prima** della verifica delle credenziali. Al contrario, un attacco continuerebbe a provare password mentre il blocco è nominalmente attivo.

Cinque tentativi falliti per indirizzo in quindici minuti bloccano per altri quindici. Un accesso riuscito **cancella** i tentativi di quell'indirizzo: chi ha appena dimostrato di conoscere la password non deve restare bloccato per gli errori di battitura precedenti.

#### Dettagli di sicurezza

- Il **nome utente** si confronta con `hash_equals()` come la password: un confronto normale rivelerebbe sui tempi di risposta quanti caratteri iniziali coincidono.
- `password_needs_rehash()` rigenera l'impronta con i parametri correnti **durante l'accesso**, l'unico momento in cui la password è disponibile in chiaro.
- Identificativo di sessione **e** token CSRF rigenerati sia all'accesso sia all'uscita: mantenere il token permetterebbe a chi lo conosce di riusarlo dopo un nuovo accesso.
- `check()` verifica anche l'inattività (`session_timeout`, predefinito 120 minuti): una sessione dimenticata aperta su un computer condiviso non resta valida per giorni.

#### Un solo amministratore

Il prodotto non prevede utenti multipli né ruoli. Le credenziali vivono fra le impostazioni e non in una tabella dedicata. `credentials()` è l'unico punto che sa dove sono conservate: è il metodo da cambiare se un domani servissero più utenti, e nessun altro punto del progetto ne risentirebbe.


### `Validator` — validazione

Lavora **esclusivamente sui dati che riceve**. Non conosce HTTP, non conosce la sessione, non conosce il database, non conosce il dominio.

Non esistono `Validator::post()`, `Validator::request()` né `Validator::csrf()`: quei dati li legge `Http` e li passa. Lo stesso codice vale quindi per un modulo HTML, un endpoint JSON, un'importazione da file o una verifica da riga di comando.

```php
$v = Validator::make($dati, ['checkin' => 'Data di arrivo'])
    ->required('customer_name')->maxLen('customer_name', 120)
    ->required('customer_email')->email('customer_email')
    ->required('checkin')->date('checkin')->notPast('checkin')
    ->required('checkout')->date('checkout')->after('checkout', 'checkin')
    ->intBetween('guests', 1, $apartment['max_guests']);

if ($v->fails()) {
    return $v->errors();
}
```

Le **etichette** stanno nel costruttore e non su ogni regola: i messaggi dicono "Data di arrivo non può essere una data passata" senza ripetere l'etichetta cinque volte.

#### Due comportamenti da conoscere

**Un campo che ha già un errore viene saltato dalle regole successive.** Senza, un indirizzo di posta vuoto produrrebbe sia "è obbligatorio" sia "non è un indirizzo valido", e l'utente leggerebbe due messaggi per un solo problema.

**Un campo assente o vuoto supera tutte le regole tranne `required()`.** Un campo facoltativo lasciato in bianco è valido: è `required()` a stabilire se può mancare, non le altre regole.

#### `addFailure()`

Registra un errore deciso dal chiamante. Serve alle verifiche che `Validator` non può conoscere — l'unicità di uno slug nel database, per esempio: il controllo lo fa il Model, il messaggio si raccoglie qui insieme agli altri, così la vista ne gestisce uno solo.

È il modo in cui la validazione di dominio resta **fuori** dal Core pur confluendo nello stesso elenco di errori.


### `H` — funzioni di servizio

Nome corto perché ricorre ovunque: `H::money(370.00)` si legge meglio di `Format::money(370.00)` ripetuto trenta volte in una vista.

```php
// Date
H::validDate($d): bool         H::today(): string
H::nights($in, $out): int      H::range($in, $out): array
H::addDays($d, $n): string     H::isPast($d): bool
H::monthGrid($anno, $mese): array

// Formato
H::formatDate($d, $fmt = 'd/m/Y'): string
H::money(370.0, $simbolo = '€'): string

// Testo
H::e(?string $v): string       H::slug('Casa Ulivi'): string
```

#### Tutte le funzioni sono pure

Stesso ingresso, stessa uscita. **Nessun metodo legge `Config`, `Setting`, `Session`, `Http` o il database, e nessuno scrive da nessuna parte.**

Non è un vincolo stilistico: una funzione pura si prova con una riga, si legge senza sapere altro e non cambia comportamento secondo lo stato dell'applicazione. Appena un metodo di `H` avesse bisogno di leggere un'impostazione, quel metodo non apparterrebbe più qui.

Per questo `money()` e `formatDate()` ricevono valuta e formato come **argomenti**, con i valori predefiniti del prodotto. Chi deve rispettare la configurazione dell'utente li legge da `Setting` e li passa. Se nelle view diventasse ripetitivo, l'aggancio si farà in `View` — che ha già il compito di preparare l'output — e non dentro `H`.

#### `H::range()` è la funzione più importante del progetto

```php
H::range('2026-08-10', '2026-08-13')
// ['2026-08-10', '2026-08-11', '2026-08-12']
```

Materializza l'insieme delle notti di un soggiorno e **implementa concretamente la regola del check-out esclusivo**. Tutto il progetto la usa invece di ricalcolarla: se è corretta, le date sono corrette ovunque.

#### Metodi non implementati e perché

`H::t()` per le traduzioni e `H::random()` erano previsti nella prima stesura. `t()` leggerebbe la lingua da `Setting`, quindi non sarebbe pura: le traduzioni vivranno in `Lang/` e verranno usate dalle view. `random()` serve a `BookingService::generateCode()`, che è della 0.2: nessun codice scritto per il futuro (§1.9).

Non esiste **alias globale `e()`**: le convenzioni escludono le funzioni globali. Nelle view si scrive `H::e($x)`.

#### La regola di ammissione a `H`

> **Un nuovo metodo entra in `H` solo se è usato da almeno due punti del progetto, oppure se elimina una duplicazione concreta già presente.**

`H` è la classe che tende naturalmente a diventare una discarica. Il percorso è sempre lo stesso e non se ne accorge nessuno: `parseMoney()`, `bytes()`, `phone()`, `initials()`, `uuid()`, `maskEmail()` — ognuno piccolo, ognuno "comodo", e dopo un anno una classe da mille righe che nessuno sa più cosa contenga.

Un metodo con un solo chiamante appartiene a quel chiamante. Diventa di `H` quando ne compare un secondo.

Il criterio è più stretto di quello generale sui metodi (§10, "nessun CRUD per completezza"), che chiede *almeno un* chiamante reale: qui ne servono **due**, proprio perché `H` non ha un dominio che ne limiti la crescita.


### `Log` — registrazione

Due destinazioni con scopi diversi:

| Destinazione | Livelli | Per chi |
|---|---|---|
| `storage/logs/swb-AAAA-MM-GG.log` | tutti | Chi ha accesso ai file, si legge con `tail` e `grep` |
| Tabella `logs` | solo `warning` ed `error` | Il pannello: un cliente non tecnico non aprirà mai un FTP |

```php
Log::error('gcal', 'events.insert fallita', ['booking_id' => 142, 'http' => 403]);
Log::warning('mail', 'SMTP timeout', ['host' => $h]);
Log::info('auth', 'Login riuscito');          // solo file
Log::debug('app', 'Risposta', ['body' => $b]); // solo file, solo con debug = true
```

#### `Log` non solleva mai eccezioni

**Nessun metodo di questa classe rilancia.** Cartella non scrivibile, database che non risponde, tabella non ancora creata durante l'installazione: la registrazione degrada sulla destinazione che funziona, e in ultima istanza su `error_log()` di PHP.

Non è comodità. `Log` scrive nella tabella `logs`, quindi passa da `Db`: se una scrittura fallita rilanciasse, l'handler degli errori chiamerebbe di nuovo `Log`, che fallirebbe di nuovo. `Db` evita il problema non usando `Log`; `Log` lo evita non propagando nulla.

Un errore non registrato è un fastidio. Un errore che manda in ricorsione l'applicazione è un guasto.

#### Filtro dei segreti

Il contesto passa da un filtro **ricorsivo** che sostituisce con `***` il valore di ogni chiave il cui nome contiene: `password`, `passwd`, `pass`, `secret`, `private_key`, `privatekey`, `assertion`, `token`, `salt`, `authorization`, `credentials`.

Il confronto è su sottostringa e senza distinzione di maiuscole: `smtp_password`, `SMTP_PASS` e `paypal_client_secret` ricadono tutte nell'elenco senza doverle prevedere una per una. La ricorsione arriva a cinque livelli, perché le risposte delle API esterne — che finiscono spesso nel contesto — hanno strutture profonde.

**Un segreto non finisce mai in un registro.**

#### Dettagli operativi

- `booking_id` presente nel contesto finisce nella colonna dedicata, così il pannello collega l'errore alla prenotazione senza analizzare il JSON.
- Il messaggio è ridotto a una riga sola e troncato a 500 caratteri: una riga di registro con a capo non è più analizzabile con `grep`, che è il modo in cui questi file vengono letti.
- Conservazione 30 giorni per file e righe. `Log::purge()` è chiamato dal cron dalla 0.5; fino ad allora, e come rete di sicurezza per chi non ha il cron, scatta con probabilità 1 su 200 a ogni scrittura.
- La scrivibilità della cartella è verificata **una sola volta per richiesta**: ripetere il controllo a ogni riga significherebbe un accesso al disco per ogni registrazione.

---

---

#### I Model

Ogni Model concreto dichiara `$table` e `$fillable`, ed espone **solo** i metodi che il prodotto usa davvero (§10) e che riguardano **solo la propria tabella** (§1.13).

**`Apartment`** — `active()`, `findBySlug()`, `slugExists()`, `nextSortOrder()`, `reorder()`.

`findBySlug()` restituisce null anche quando l'appartamento esiste ma è disattivato: dal frontend un'unità non attiva non esiste, e mostrarla porterebbe a un calendario prenotabile per qualcosa che non è in vendita. Il pannello carica per identificativo.

`reorder()` aggiorna in **una sola query** con `CASE`, non con un ciclo di `UPDATE`: è atomica per costruzione, e le transazioni appartengono ai Service. Un ciclo interrotto a metà lascerebbe un ordine incoerente.

I campi `gcal_*` **non sono in `$fillable`**: li gestirà la sincronizzazione con Google nella 0.5. Un campo scrivibile prima che esista la funzione che lo usa sarebbe codice scritto per il futuro (§1.9).

**`Rate`** — `forApartment()`, `forRange()`, `minFuturePriceByApartment()`, `duplicateTo()`.

**Questa classe non decide il prezzo.** Restituisce le tariffe che esistono; quale si applichi a una notte, come si combini con il prezzo base, quale minimo di notti ne consegua, sono decisioni di `PricingService`. Se in `Rate` comparisse un metodo che risponde a *"qual è il prezzo finale?"* o *"questa tariffa è prenotabile?"*, sarebbe nel posto sbagliato.

`forRange()` esegue **una sola query per l'intero soggiorno**, mai una per notte, e ordina secondo la regola di precedenza — priorità più alta, poi intervallo più breve perché più specifico, poi la più recente. Ordinare qui evita al servizio di riordinare in PHP, ma la *scelta* resta sua: `Rate` presenta le candidate nell'ordine giusto.

Restituisce **solo le tariffe attive** (`is_active = 1`): una sospesa resta scritta ma non partecipa al calcolo. È un filtro sulla propria tabella, non una decisione (§1.14). `forApartment()` invece le elenca tutte, perché alimenta il pannello, dove anche ciò che è sospeso va visto.

`minFuturePriceByApartment()` restituisce una mappa identificativo → prezzo, senza confrontarla con `base_price`: quel confronto unirebbe due entità e appartiene a `PricingService` (§1.13).

`duplicateTo()` usa **un solo `INSERT` con più righe**, non un ciclo: è atomico per costruzione, e una copia interrotta a metà lascerebbe alcuni appartamenti con la tariffa e altri senza, senza che nulla lo segnali. L'appartamento di origine viene escluso, altrimenti si creerebbero due periodi identici in conflitto.

**`BlockedPeriod`** — `forApartment()`, `overlapping()`. Il Model più lineare della release: due metodi, nessuna decisione.

`overlapping()` usa la forma canonica di §1.2 e restituisce i blocchi, non un giudizio. Un metodo `isAvailable()` o `isFree()` qui sarebbe nel posto sbagliato: quella decisione combina blocchi, prenotazioni, stati e scadenze degli hold.

`source` e `gcal_event_id` **non sono in `$fillable`**: i blocchi creati a mano usano il valore predefinito della tabella, quelli importati arrivano dalla sincronizzazione con Google (0.5).

**`blocked_periods.date_end` è esclusivo**, come `checkout`. È la convenzione opposta a `rates.date_end`, e non è una svista: una tariffa descrive un insieme di *notti*, un blocco descrive un *intervallo di occupazione* come una prenotazione. Entrambe le eccezioni sono documentate nell'intestazione dei rispettivi file, perché è il dettaglio che a distanza di mesi produce errori di un giorno.

**`rates.date_end` è inclusivo**, unica eccezione dello schema. Una tariffa descrive un insieme di *notti*: "alta stagione dal 1 al 31 agosto" comprende la notte del 31. Se fosse esclusivo, ogni configurazione richiederebbe di scrivere il 1° settembre, e ogni utente sbaglierebbe. È documentato in `DATABASE.md` §3.3, nell'intestazione di `Rate` e in `PricingService`.


### `Model` — base dei Model concreti

Le sole operazioni identiche su ogni tabella: `find`, `findBy`, `all`, `exists`, `count`, `insert`, `update`, `delete`. Otto metodi, nessuno in più.

**Non è un ORM e non deve diventarlo.** Niente `save()` che decide da solo se inserire o aggiornare, niente `hydrate()`, niente `toArray()`, niente `__get()`/`__set()`, niente relazioni o Active Record. Sono comodi il primo giorno e nascondono cosa sta succedendo per tutti quelli dopo.

I risultati sono **array associativi, non oggetti**: quello che si legge è quello che c'è nella tabella.

`$table` e `$fillable` sono **obbligatorie**: una classe figlia che le dimentica solleva `LogicException` nel costruttore. Meglio un errore all'avvio che un inserimento permissivo che passa inosservato per mesi. `$fillable` è anche la protezione contro l'assegnazione di massa: un form che invia campi non previsti non può scriverli.

Quando un Model ha una query particolare, la scrive per esteso in SQL leggibile. `Model` non genera SQL complesso.

#### Nomi non parametrizzati

`buildWhere()` e `buildOrder()` inseriscono nomi di colonna nell'SQL, e i nomi non passano da un prepared statement — solo i valori. Entrambi validano contro un'espressione chiusa prima di comporre. Finché le chiavi arrivano dal sorgente il rischio è nullo, ma un `findBy($_POST)` scritto per distrazione diventerebbe un'iniezione.

`buildOrder()` accetta un solo criterio nella forma `colonna ASC|DESC`: niente virgole, parentesi o funzioni. Un ordinamento su più colonne appartiene a una query scritta per esteso.

## 6. Servizi: le tre autorità

### 6.1 `AvailabilityService`

**Autorità unica** sulla domanda "questo intervallo è libero?".

```php
isRangeAvailable(int $apartmentId, string $checkin, string $checkout): bool
getBusyDates(int $apartmentId, string $from, string $to): array
getDateStates(int $apartmentId, string $from, string $to): array
```

#### `getDateStates()` — la vista definitiva della prenotabilità

Unisce le **due ragioni** per cui una data non è vendibile:

| Ragione | Stato | Origine |
|---|---|---|
| Data già passata | `past` | `H::isPast()` |
| Fuori dalla finestra di prenotazione | `closed` | `booking_advance_days`, `booking_window_days` |
| Notte occupata | `busy` | blocchi, e dalla 0.2 prenotazioni |
| Primo giorno di un'occupazione | `checkout` | come sopra |

Chi la riceve **non deve dedurre nulla**, e in particolare non deve sapere che cosa siano `booking_advance_days` o `booking_window_days`.

`past` ha la precedenza su tutto: l'informazione utile è che non si può prenotare, e *"passata"* lo spiega meglio di *"occupata"*.

**Perché la finestra temporale sta qui.** *"Non si vende nel passato"* e *"non si vende oltre diciotto mesi"* sono regole di prenotabilità quanto *"non si vende una notte occupata"*. Se le calcolasse `CalendarBuilder`, esisterebbero due luoghi in cui si stabilisce se una data è vendibile — che è ciò che §1.2 impedisce.

#### Non scrive SQL

Chiede ai Model le righe che si sovrappongono e decide. Zero `Db::`, zero segnaposto `{{tabella}}`, zero parole SQL nel file: è la separazione di §1.13 e §1.14 vista dall'altro lato.

#### `collect()` è il solo punto che dichiara cosa occupa

```php
private function collect(int $apartmentId, string $from, string $to): array
```

Raccoglie le fonti di occupazione e le normalizza in una forma unica — `['start' => …, 'end' => …]`, fine sempre esclusiva — così che il resto della classe non sappia da quale tabella provengano.

**Nella 0.1 la fonte è una sola: i periodi bloccati.** Dalla 0.2 si aggiungono le prenotazioni che occupano — `confirmed`, oppure `pending` con hold ancora valido. **Le pending scadute non bloccano nulla**, anche se il cleanup non le ha ancora marcate `expired`: un cron fermo non deve congelare il calendario.

Aggiungere una fonte significa aggiungere una chiamata a un Model dentro `collect()`. `isRangeAvailable()` e `getBusyDates()` non cambiano di una riga.

#### Semantica del calendario

`getBusyDates()` restituisce **solo le date occupate**: le altre sono libere per esclusione, e trasmetterle gonfierebbe una risposta che copre fino a dodici mesi.

Per un'occupazione che va dal 10 al 13 (notti 10, 11, 12):

| Giorno | Stato | Significato |
|---|---|---|
| 10 | `checkout` | Notte occupata, ma valido come **giorno di partenza** per chi è arrivato prima |
| 11, 12 | `busy` | Notte occupata, nessun uso possibile |
| 13 | *assente* | Libero: il giorno di partenza non è una notte |

**Il primo giorno di un'occupazione è "solo partenza", non l'ultimo.** È l'errore che le specifiche contenevano fino alla stesura di questa classe: `UI.md` descriveva il giorno di check-out come cella a metà, mentre quel giorno è completamente libero. Ciò che raddoppia l'occupazione in alta stagione è poter *uscire* il giorno in cui un altro *entra*.

**Precedenza:** se una data risulta `busy` per un intervallo e `checkout` per un altro, vince `busy`. Basta una notte impegnata perché non ci si possa dormire.


### 6.2 `PricingService`

**Autorità unica** sul prezzo. Il frontend non calcola mai: chiede. Il totale mostrato all'ospite e quello addebitato dal pagamento nascono dalla stessa chiamata (§1.3).

```php
quote(int $apartmentId, string $checkin, string $checkout, int $guests = 1): array
nightlyPrices(int $apartmentId, string $firstNight, string $lastNight): array
minPriceByApartment(): array
```

Zero `Db::`, zero SQL: interroga `Apartment` e `Rate` e applica le regole.

#### Le due convenzioni sulle date si incontrano qui

Un soggiorno ha il **check-out esclusivo**; una tariffa ha **`date_end` inclusivo**. Questa classe è il punto in cui le due convenzioni si toccano, ed è per questo la più delicata della release.

La traduzione avviene **una volta sola**, al passaggio fra `quote()` e `nightlyPrices()`:

```php
$prezzi = $this->nightlyPrices($apartmentId, $checkin, H::addDays($checkout, -1));
```

Da lì in poi si ragiona solo per notti.

#### Non verifica la disponibilità

Prezzo e disponibilità sono autorità distinte e non si conoscono. Chi chiede un preventivo interroga prima `AvailabilityService`: se le date sono occupate, non serve calcolare nulla. È il controller a comporre.

#### Risoluzione della tariffa

`Rate::forRange()` restituisce le candidate **già ordinate** per precedenza — priorità più alta, poi intervallo più breve perché più specifico, poi la più recente. `resolve()` scorre l'elenco e si ferma alla prima che copre la data.

Nessuna tariffa → `base_price` dell'appartamento. `base_price` a zero e nessuna tariffa → la notte **non compare** nell'elenco: l'appartamento non è vendibile in quelle date, il calendario le mostra non prenotabili e `quote()` rifiuta. Meglio non vendere che vendere a un importo inventato.

#### I gruppi di prezzo non toccano il calcolo

Un "prezzo con più periodi" è una comodità del pannello, non una struttura del dominio: `rates.group_id` tiene insieme le righe, e `forRange()` continua a restituirle una per una.

**`PricingService` non è stato modificato** quando i gruppi sono arrivati, ed è la prova che la separazione regge: il servizio riceve tariffe, non sa da quale schermata siano state scritte.

#### Minimo notti

> **Il `min_nights` è determinato esclusivamente dalla notte di check-in.**
>
> Le notti successive possono appartenere a periodi con regole diverse senza modificare un soggiorno già iniziato.

È la ragione per cui `quote()` legge il minimo dalla prima notte e non il massimo di tutto il soggiorno:

```php
$minNights = $prezzi[$checkin]['min_nights'];
```

*"In agosto minimo 7 notti"* significa *"se arrivi in agosto"*. Una stagione o una promozione determina le **condizioni di ingresso**, non cambia le regole a metà soggiorno. Il massimo su tutte le notti produrrebbe rifiuti che l'ospite percepisce come arbitrari — un soggiorno di dieci notti respinto per il minimo di un ponte che attraversa.

**Come si combinano le tre fonti**

```
minimo = max(globale, tariffa ?? appartamento)
```

Una tariffa che dichiara un minimo **sostituisce** quello dell'appartamento; il minimo globale resta un pavimento.

| | Globale | Appartamento | Tariffa | Risultato |
|---|---|---|---|---|
| A | 1 | 2 notti | 7 notti | 7 |
| B | 1 | 3 notti | 2 notti | **2** |

Il caso B è la ragione della scelta. La formulazione originale era *"il più restrittivo dei tre"* — cioè `max(globale, appartamento, tariffa)` — e con quella un gestore che scrive "sotto Natale accetto anche 2 notti" compilerebbe un campo **che non produce alcun effetto**. Un minimo dichiarato su una tariffa è un'eccezione voluta, e deve poter allentare oltre che irrigidire.

#### Caparra

`deposit_type` e `deposit_value` dell'appartamento, con ripiego sui valori globali quando l'appartamento non li specifica. `percent` calcola sul totale, `fixed` è un importo, `none` azzera.

Una caparra superiore al totale viene **ridotta al totale**: chiedere più del dovuto sarebbe un errore visibile all'ospite nel momento peggiore.

#### `minPriceByApartment()`

Alimenta il *"da € X/notte"* della prima pagina componendo due fonti **senza unirle in SQL**: gli appartamenti attivi da `Apartment`, i minimi delle tariffe future da `Rate`, e il confronto con `base_price` qui. Due query invece di una, e nessun Model che sconfina (§1.13).


### 6.3 `CalendarBuilder`

**Compositore, non autorità** (§1.15). Non decide nulla e non conosce nessuna regola di dominio: chiede due viste già definitive e le fonde.

```php
build(int $apartmentId, string $from, string $to): array
```

```
AvailabilityService::getDateStates()  →  quali date non sono vendibili
PricingService::nightlyPrices()       →  quanto costa ogni notte
                    ↓
        una sola iterazione
                    ↓
        ['2026-08-12' => ['s' => 'free', 'p' => 120.0, 'm' => 3]]
```

Zero Model interrogati, zero `Db::`, zero `Setting::`, **una sola iterazione** sull'intervallo. Le due viste arrivano complete: qui si accosta, non si calcola.

#### Cosa non deve mai comparire

```php
if ($price === 0)      { $stato = 'busy'; }    // regola di prezzo
if (H::isPast($data))  { $stato = 'past'; }    // regola di prenotabilità
if ($minNights > 3)    { … }                   // regola di soggiorno
```

Se una nuova condizione serve, va aggiunta all'autorità che la possiede.

#### L'unica composizione ammessa

**Una notte senza prezzo non è prenotabile** → `closed`.

Non è una regola nuova: è la definizione dell'uscita di `nightlyPrices()`, che omette le notti prive di tariffa e di prezzo base. Uno stato già assegnato da `AvailabilityService` ha comunque la precedenza — *"occupata"* e *"passata"* dicono all'ospite qualcosa di più utile di *"chiusa"*.

#### Chiavi abbreviate

`s`, `p`, `m` invece di `state`, `price`, `minNights`. La struttura viaggia in JSON e per dodici mesi contiene oltre trecento voci: i nomi brevi riducono la risposta di circa il 40%, da ~28 KB a ~17 KB.

È l'unico punto del progetto in cui si sacrifica la leggibilità alla dimensione, ed è documentato anche in `API.md`.


### 6.4 `BookingService`

**Autorità** sulla domanda *"questa prenotazione è accettabile?"*. Compone le altre due autorità e decide se scrivere.

```php
create(array $dati): array   // ['ok' => bool, 'errors' => [], 'booking' => []]
expireStale(): int
```

#### Non si fida di nulla

Dal browser arrivano **solo** le scelte dell'ospite: date, numero di persone, recapiti, metodo di pagamento. Subtotale, pulizie, totale, caparra e saldo sono **sempre ricalcolati** — un importo che arriva dalla richiesta è un importo che l'utente può scrivere.

La disponibilità viene riverificata **anche se il calendario l'aveva già controllata**: fra la selezione delle date e l'invio del modulo passano minuti, e in quei minuti qualcun altro prenota.

Le regole di soggiorno non sono duplicate: `create()` chiama `PricingService::quote()`, che le possiede già (minimo e massimo notti, ospiti, prezzo definito). Un secondo posto in cui vivono sarebbe un secondo posto da correggere.

#### Il blocco contro la doppia prenotazione

```
A: legge libero
                   B: legge libero
A: scrive
                   B: scrive        ← doppia prenotazione
```

Rileggere la disponibilità non chiude questa finestra. `create()` apre una transazione, legge le prenotazioni sovrapposte con **`SELECT … FOR UPDATE`**, verifica, scrive e chiude: la seconda richiesta attende il rilascio e trova le date occupate.

Sono millisecondi, ma sono esattamente quelli in cui due persone prenotano le stesse date di Ferragosto — e il danno non è un record sbagliato, sono due famiglie allo stesso appartamento.

#### Le scadenze

`deadlineFor()` è l'unico punto che decide quanto tempo concedere: **3 giorni** per il bonifico, la riserva breve per tutto il resto. `expireStale()` non distingue i metodi e non deve — il termine è già stato calcolato alla creazione.

**Perché PayPal non riceve i 3 giorni.** Un pagamento in linea riesce o fallisce subito; tenere le date per tre giorni significherebbe regalarle a chi ha solo aperto la pagina e chiuso il browser.

Le scadenze si applicano **quando qualcuno guarda**: alla creazione di una prenotazione e all'apertura dell'elenco nel pannello. Non è l'unica difesa — le query di disponibilità escludono comunque le `pending` oltre il termine, marcate o no — quindi un pannello mai aperto non blocca il calendario. Un cron potrà aggiungersi senza modificare nulla: chiamerebbe lo stesso `expireStale()`.

#### `confirmPayment()` — l'unica via al pagamento registrato

Nessun automatismo può portare un bonifico a "pagato": nessun accredito bancario arriva in tempo reale al software. Lo decide chi guarda il conto.

**Una prenotazione scaduta non si conferma.** Le sue date sono tornate libere nell'istante in cui è scaduta, e potrebbero essere già state vendute: confermarla creerebbe la doppia prenotazione che il resto del codice lavora per impedire.

Il controllo non si limita allo stato registrato: verifica anche il termine, perché una prenotazione può essere **scaduta di fatto senza che nessuno l'abbia ancora marcata**. In quel caso viene marcata sul momento e la conferma rifiutata.

#### Lo snapshot economico

`price_breakdown` conserva il dettaglio per notte al momento della vendita. Se fra sei mesi le tariffe cambiano, riaprire la prenotazione mostra gli importi pattuiti, non quelli correnti.

#### Il codice prenotazione

Sei caratteri da un alfabeto che **esclude `0`, `O`, `1` e `I`**: il codice serve a essere dettato al telefono, e quelle quattro si confondono. Verificata l'unicità prima di scrivere.

### 6.5 `PaymentService` e `PayPalClient`

**`PayPalClient`** parla con le API Orders v2 usando cURL. Nessuna libreria: l'SDK ufficiale porta decine di dipendenze per tre chiamate HTTP, e questo programma non ha un gestore di pacchetti (§1.1). Non conosce le prenotazioni — riceve importi, restituisce risposte.

**`PaymentService`** è l'**autorità** sulla domanda *"questo pagamento è valido?"*.

#### Il ritorno del browser non è una prova

Quando il cliente torna da PayPal, il suo browser dice soltanto che è passato di lì: chiunque può costruire quella richiesta senza aver pagato. L'unica prova è la risposta di PayPal alla **nostra chiamata dal server**. Se non risponde `COMPLETED`, non si conferma niente.

#### Prima si guarda, poi si incassa

```
1. l'ordine appartiene a questa prenotazione?
2. getOrder(): cosa dice PayPal dell'ordine?
3. è APPROVED, cioè il cliente ha confermato?
4. importo e valuta corrispondono alla prenotazione?
5. solo allora captureOrder()
6. l'incasso è COMPLETED per l'importo giusto?
7. solo allora si conferma la prenotazione
```

**L'ordine dei passi non è un dettaglio.** Incassare e poi accorgersi che l'importo era sbagliato lascerebbe un addebito da rimborsare a mano, con il cliente che ha visto il pagamento riuscire e la prenotazione non confermata. Verificando prima, quando qualcosa non torna non è stato mosso un centesimo.

Un ordine in stato `CREATED` (cliente non ha ancora confermato) o `COMPLETED` (già incassato) non viene catturato. Il controllo su `COMPLETED` è ridondante rispetto alla guardia su `paypal_capture_id`, ma copre il caso in cui l'incasso sia avvenuto senza che noi l'abbiamo registrato.

#### L'importo non arriva mai dal browser

Viene letto dalla prenotazione salvata e confrontato con quanto PayPal dichiara — **importo e valuta**. Il confronto avviene **due volte**: sull'ordine prima di incassare, e sull'incasso dopo. Il primo evita l'addebito, il secondo verifica quanto è stato davvero mosso; se fallisce il secondo, il denaro è già partito e il caso è registrato come errore perché richiede una persona.

#### Un pagamento si elabora una volta sola

Se la prenotazione ha già un `paypal_capture_id`, la richiesta è riconosciuta come ripetuta e restituisce l'esito raggiunto **senza chiamare PayPal**. Un doppio clic, un aggiornamento della pagina o una richiesta rigiocata non producono un secondo incasso.

L'ordine deve inoltre essere **quello aperto per quella prenotazione**: un identificativo altrui, anche valido su PayPal, non conferma nulla.

#### La conferma passa da `BookingService`

`PaymentService` prova il pagamento, poi chiama `confirmPayment()`, che possiede le regole su quali prenotazioni siano confermabili. Scadute e annullate vengono rifiutate anche a pagamento avvenuto — e quel caso viene registrato come **errore**, perché del denaro è stato ricevuto e serve una persona.

#### Cosa si versa

La **caparra** quando è prevista, il totale quando non lo è: `deposit_paid` nel primo caso, `paid` nel secondo. Il saldo non passa da qui.

### 6.6 `CoverageService`

Trova gli intervalli in cui un appartamento non ha né un prezzo né una chiusura, da oggi a un anno.

```php
gapsForApartment(int $apartmentId): array
gapsForAll(): array
windowStart(): string   // oggi
windowEnd(): string     // oggi + 365 giorni
```

#### È solo informativo

Non impedisce di salvare, di pubblicare, di mostrare il calendario né di prenotare. Un buco di listino può essere voluto — un periodo che il proprietario non ha ancora deciso come vendere — e trasformarlo in un errore bloccante costringerebbe a riempire il calendario per poter salvare una modifica che non c'entra nulla.

#### Un periodo chiuso non è un periodo senza prezzo

Chi chiude dal 15 al 30 novembre ha già deciso: quelle date non si vendono, e chiedergli anche un prezzo sarebbe un avviso su un problema che non esiste. **Una chiusura copre quanto una tariffa.**

#### Il prezzo base non copre un buco di listino

`base_price` **non** conta come copertura. Con 80 € di base quelle notti si vendono comunque, ma all'importo predefinito invece che a quello della stagione: è un ripiego, non una scelta.

La domanda che il pannello pone è *"il listino è completo?"*, non *"l'appartamento è vendibile?"* — sono due domande diverse, e questa è la seconda. Considerare il prezzo base come copertura nasconderebbe proprio il caso che serve vedere: **agosto venduto a tariffa di bassa stagione** perché nessuno ha impostato il periodo.

#### Non decide la disponibilità

Legge tariffe e chiusure per confrontarle, ma non stabilisce se una data sia prenotabile: quella domanda resta di `AvailabilityService` (§1.15).

#### La finestra è dinamica

`windowStart()` e `windowEnd()` sono ricalcolate a ogni chiamata, mai scritte nel codice: un limite fisso diventerebbe sbagliato il giorno dopo. È la stessa finestra entro cui prezzi e chiusure si possono modificare — segnalare un buco oltre il limite in cui si può intervenire sarebbe un avviso su cui non si può agire.

### 6.7 `GoogleCalendarService` e `GoogleClient`

**`GoogleClient`** autentica con un account di servizio e chiama la Calendar API v3, usando `openssl` e cURL. Nessuna libreria: quella ufficiale porta l'intero ecosistema Google per firmare un token e fare una POST (§1.1).

**Perché un account di servizio** e non OAuth con consenso: OAuth richiede un giro di autorizzazione nel browser e un token di aggiornamento da conservare e rinnovare. L'account di servizio agisce da solo — si condivide il calendario con il suo indirizzo e funziona, senza scadenze da gestire.

#### Google non decide la disponibilità

La fonte della verità resta il database, interrogato da `AvailabilityService`. Questo servizio **scrive** su Google e non legge mai da Google per stabilire se una data sia libera.

Se fosse il contrario, una connessione lenta o un calendario condiviso per errore deciderebbero cosa è vendibile, e il calendario pubblico dipenderebbe da un servizio esterno per funzionare. Verificato: `AvailabilityService` e `CalendarBuilder` non nominano Google, e il client non ha metodi di lettura degli eventi.

#### Un calendario per unità, senza ripieghi

Le **credenziali** sono dell'installazione — un solo account di servizio. Il **calendario** è di ogni appartamento, in `apartments.gcal_id`.

Chi gestisce tre camere le tiene su tre calendari distinti proprio per vederle separate sul telefono. Far confluire in un calendario generale le prenotazioni di un'unità a cui è stato dimenticato l'identificativo produrrebbe un calendario misto che nessuno ha chiesto, e chi lo guarda non saprebbe a quale appartamento si riferisce ogni evento.

**Non esiste più un calendario globale di riserva.** Un'unità senza `gcal_id` viene saltata: la prenotazione resta valida, l'errore finisce in `gcal_error` e il pannello lo segnala con `⚠ Non configurato`.

`GoogleClient::isUsable()` verifica attivazione e credenziali, **non il calendario**: un'unità incompleta non deve spegnere la sincronizzazione anche per le altre.

#### Il pagamento vale più della sincronizzazione

`syncBooking()` **non solleva mai eccezioni**. Chi la chiama sta concludendo un pagamento, e un guasto di Google non deve propagarsi fin lì: l'esito non viene nemmeno letto da `confirmPayment()`, perché non c'è nulla da deciderci sopra.

Un errore viene registrato nella prenotazione (`gcal_error`) e nel registro, e il pannello mostra un pulsante per riprovare. Una prenotazione pagata che non compare su Google è un fastidio; una prenotazione persa perché Google non rispondeva sarebbe un danno.

#### Un solo punto di aggancio

`confirmPayment()` è l'unico posto da cui parte la sincronizzazione, e ci passano **entrambi** i percorsi: la conferma manuale del bonifico e quella automatica di PayPal. Agganciarla in due punti avrebbe significato ricordarsene due volte.

#### Un evento solo

Con `gcal_event_id` già presente non se ne crea un altro, senza nemmeno chiamare Google. La conferma può essere ripetuta — un doppio clic, un incasso rigiocato — e il calendario del proprietario non deve riempirsi di doppioni.

#### L'annullamento rimuove l'evento, ma non dipende da Google

`cancel()` toglie l'evento dal calendario **prima** di annullare — finché la prenotazione è confermata, quell'evento ha ancora senso. Ma se la rimozione fallisce, **l'annullamento procede lo stesso**: le date devono tornare vendibili subito.

Il contrario — rifiutare l'annullamento perché Google non risponde — lascerebbe occupate delle date che il proprietario ha già deciso di liberare.

L'esito della rimozione torna come **avviso**, non come errore: l'operazione richiesta è riuscita, resta solo un appuntamento nel calendario da togliere dal pannello.

**`gcal_event_id` non viene azzerato quando la rimozione fallisce.** Senza, il pulsante per riprovare non saprebbe più quale evento eliminare, e resterebbe un appuntamento fantasma per sempre.

#### `404` e `410` sono successi

Google risponde `404` se l'evento non esiste e `410` se è già stato eliminato. In entrambi i casi il risultato voluto è già raggiunto. Trattarli come errori costringerebbe a riprovare all'infinito una cancellazione già avvenuta — magari fatta a mano dal telefono.

#### Il pulsante del pannello va in due direzioni

Uno solo, e cosa fa dipende dallo stato: una prenotazione confermata senza evento lo **crea**, una non più viva con evento residuo lo **rimuove**. Due pulsanti distinti avrebbero richiesto all'amministratore di sapere quale premere.

#### È un evento di giornata intera

Un soggiorno non ha un'ora di inizio nota: inventare «dalle 15:00 alle 10:00» riempirebbe il calendario di orari falsi, e su un telefono un evento con orario occupa una riga sottile invece della barra che attraversa i giorni.

Google vuole `start.date` e `end.date` con la **fine esclusa**: è la stessa convenzione del nostro `checkout`, quindi le date passano così come sono, senza conversione.

### 6.8 `MailService` e `Mailer`

**`Mailer`** (nel Core) spedisce con `mail()` di PHP, già configurata su ogni hosting condiviso. Non conosce il dominio: riceve destinatario, oggetto e corpo. Un client SMTP proprio arriverà con la 0.3, e la firma di `send()` non cambierà.

**`MailService`** compone i messaggi legati al ciclo di vita della prenotazione.

#### Quattro eventi, otto messaggi

| Evento | Cliente | Gestore |
|---|---|---|
| Prenotazione creata | riepilogo (+ coordinate bancarie se bonifico) | avviso con metodo e stato |
| Pagamento confermato | conferma con codice | avviso |
| Scaduta per mancato pagamento | avviso, date liberate | avviso, date liberate |
| Annullata | riepilogo con stato | conferma dell'operazione |

Il gestore riceve un avviso per **tutti e quattro** gli eventi. Su scadenza e annullamento serve come conferma scritta di ciò che è successo: le date sono tornate vendibili senza che nessuno abbia deciso nulla, e se l'ospite si fa vivo dopo il termine occorre sapere di quale prenotazione parlava.

#### Un guasto della posta non tocca nulla

Nessun metodo solleva eccezioni, e chi li chiama **non ne legge l'esito**. È la stessa regola già applicata a Google Calendar: una prenotazione pagata la cui email non è partita è un fastidio, una prenotazione persa perché il server di posta non rispondeva sarebbe un danno.

#### Ogni messaggio parte una volta sola

La colonna `mails_sent` registra i tipi già inviati (`created,confirmed`). Un doppio clic nel pannello, un incasso rigiocato o una sincronizzazione ritentata non producono un secondo messaggio allo stesso cliente.

**Il marcatore segue l'esito dell'invio al cliente**, non quello al gestore. Se la posta era ferma, il prossimo tentativo riprova invece di dare per fatto qualcosa che non è mai partito.

Il rovescio: se fallisce solo il messaggio all'ospite, al secondo tentativo il gestore ne riceve due. È un compromesso accettato — le due email partono a pochi millisecondi di distanza dallo stesso server, quindi o fallisce il servizio (e non parte nulla) o è un problema del destinatario (e ne fallisce una sola). Un avviso in più al gestore vale meno di un cliente che non riceve la sua conferma.

#### `expireStale()` ora restituisce gli identificativi

Faceva un `UPDATE` di massa e restituiva un conteggio: non sapeva *quali* prenotazioni fossero scadute, quindi non poteva avvisarne i clienti. Ora legge, aggiorna e restituisce gli id.

#### Un solo modello, HTML e testo

`mail/message.php` serve tutti i messaggi: cambia il testo, non la forma. Cinque file quasi identici si sarebbero disallineati alla prima modifica del piè di pagina.

Tabelle e stili in linea, larghezza massima 600 px: nei programmi di posta il CSS esterno non arriva e i fogli di stile vengono rimossi. **È l'unico punto del progetto in cui gli stili in linea sono corretti.**

Ogni messaggio ha anche una versione testuale — non è una cortesia: molti filtri antispam trattano peggio i messaggi di solo HTML.

### 6.9 `DashboardService`

Compositore. Produce lo stato del sistema per la pagina iniziale del pannello.

```php
build(): array   // ['ready' => bool, 'apartments' => int, 'checks' => array]
```

#### Nella 0.1 la dashboard è un controllo di preparazione

Il software è appena installato e non esistono prenotazioni. La domanda di chi apre il pannello non è *"quante prenotazioni ho?"* ma **"posso andare online?"**.

I quattro contatori — prenotazioni, arrivi, partenze, incassi — arrivano in **0.2**, quando avranno un significato. Quattro zeri non informano nessuno, e occuperebbero il posto migliore della pagina.

Controlli della 0.1, dal più urgente:

| Livello | Controllo |
|---|---|
| `critical` | `install.php` ancora presente |
| `critical` | Nessun appartamento attivo |
| `critical` | Appartamenti senza prezzo |
| `warning` | Cartelle `storage/logs/` o `storage/cache/` non scrivibili |
| `warning` | Appartamenti senza immagine |
| `warning` | `site_email` o `site_name` non impostati |
| `info` | Errori registrati negli ultimi 7 giorni |

Con l'arrivo delle prenotazioni questi indicatori restano utili e i contatori prendono gradualmente il centro della pagina.

#### "Senza prezzo" non viene dedotto qui

`PricingService::minPriceByApartment()` restituisce i minimi **solo per le unità vendibili**. La differenza con quelle attive è esattamente l'elenco di chi non lo è.

La regola su cosa renda vendibile un appartamento — tariffa applicabile, oppure `base_price` maggiore di zero — resta di chi la possiede. `DashboardService` non la conosce e non la ripete.

#### La domanda che possiede

*"La configurazione è completa?"* — quali mancanze meritano un avviso e con quale urgenza. È una regola di **prodotto**, non del dominio prenotazioni, e non ha altro posto naturale (§1.15).

Resta un compositore per tutto il resto: se qui comparisse un giudizio su disponibilità o prezzi, sarebbe uno sconfinamento.


### `Controller` — base dei controller

Un controller traduce: richiesta HTTP → chiamata a un servizio → risposta.

```
1. legge l'ingresso con Http
2. lo verifica con Validator
3. chiama un Service o un Model
4. sceglie cosa mostrare
```

Se in un controller compare un calcolo di prezzo, una condizione sulla disponibilità o una query, quel codice appartiene altrove.

#### Il contesto comune

`View` non legge `Setting`: riceve solo dati. È `Controller` a comporre — una volta sola — ciò che serve a ogni pagina:

```php
'siteName', 'siteEmail', 'sitePhone', 'currency', 'dateFormat',
'flashes', 'csrfField', 'action', 'version'
```

Nessun controller lo ripete e nessun template va a cercarselo. È la risposta alla domanda lasciata aperta scrivendo `H`: dove si legge `currency_symbol` senza rendere impure le funzioni di formattazione.

#### `$requiresAuth` invece di una classe intermedia

```php
protected bool $requiresAuth = false;   // true nei controller admin
```

Verificato nel **costruttore**, quindi prima di qualunque metodo: il router istanzia e poi chiama, e non esiste modo di raggiungere un'azione saltando il controllo.

Un booleano invece di un `AdminController` intermedio: quella classe eviterebbe otto ripetizioni, ma al prezzo di un livello di ereditarietà per una riga di codice (§1.10).

#### `redirect()` dopo ogni scrittura

Rimandare invece di disegnare impedisce che un aggiornamento della pagina ripeta l'operazione — un appartamento creato due volte perché l'utente ha premuto F5.

Il messaggio viaggia come flash e viene **consumato** alla prima pagina che lo mostra: un messaggio che sopravvive a più pagine confonde.

#### `requirePost()`

Metodo POST **e** token CSRF valido, in una chiamata. Da usare all'inizio di ogni azione che modifica dati: dimenticarne uno dei due è l'errore più facile da commettere e il più difficile da notare.

---

## 7. Flussi applicativi

### 7.1 Prenotazione completa (dalla 0.4)

```
OSPITE              FRONTEND JS            SERVER                    ESTERNI
  ├─ apre pagina ──────────────────────► ApartmentController::show
  │                                       CalendarBuilder (3 mesi inline)
  ├─ naviga mesi ──► fetch api.php?action=calendar ──► CalendarBuilder
  ├─ clic check-in ─► stato locale
  ├─ clic check-out ► fetch ?action=quote ──────────► PricingService
  ├─ compila form ──► POST book.store ──────────────► BookingService::create()
  │                                                    → PENDING, hold 20 min
  ├─ clic PayPal ───► createOrder ─────────► paypal.create ──► PayPal API
  ├─ approva ───────────────────────────────────────────────► PayPal
  │                   onApprove ───────────► paypal.capture ─► PayPal API
  │                                          verifica importo/valuta/riferimento
  │                                          BookingService::confirm()
  │                                          → CONFIRMED + coda Google + email
  └─ pagina conferma
                      [cron 15 min] ──────► GoogleSync ────────► Google Calendar
```

### 7.2 Sincronizzazione Google (dalla 0.5)

Bidirezionale ma **asimmetrica**, e la distinzione è il cuore dell'integrazione:

- **Export:** ogni prenotazione confermata genera un evento all-day con `extendedProperties.private.swb_booking_id`.
- **Import:** ogni evento **non creato da SW Booking** diventa un periodo bloccato. È questo che permette al proprietario di bloccare le date dal telefono, ed è la vera ragione per cui l'integrazione esiste.

**Prevenzione del loop.** L'importatore ignora ogni evento che possiede `swb_booking_id`. Senza questo controllo: la prenotazione esportata rientra come blocco, il blocco occupa l'appartamento, e alla cancellazione della prenotazione resta un blocco fantasma. È il bug numero uno di questo tipo di integrazione e ha un test dedicato nei criteri di accettazione della 0.5.

```
cron/sync.php
  ├─ lock su file (esce se lock < 10 min)
  ├─ FASE 1  expireStale() + purge log e login_attempts
  ├─ FASE 2  export: svuota sync_queue, max 50 operazioni
  │           create → insert · update → patch · delete → delete (404 = ok)
  │           errore → attempts++, oltre 5 → failed + log
  ├─ FASE 3  import per appartamento con gcal_id
  │           syncToken presente → incrementale · 410 Gone → full sync
  │           per ogni evento:
  │             ha swb_booking_id?     → IGNORA
  │             status = cancelled?    → elimina blocco
  │             all-day?               → start.date / end.date (già esclusivo)
  │             con orario?            → converte in date, end al giorno dopo
  │             → UPSERT su (apartment_id, gcal_event_id)
  │           salva nextSyncToken
  ├─ FASE 4  retry email fallite
  └─ rilascia lock
```

**Conflitto import.** Un evento Google che copre date già prenotate crea comunque il blocco (convivono senza problemi nel calcolo) e viene segnalato in dashboard come sovrapposizione da verificare. **Non si annulla mai automaticamente una prenotazione pagata a causa di un evento di calendario.**

### 7.3 Casi limite del pagamento

| Situazione | Comportamento |
|---|---|
| Abbandono prima di pagare | La pending scade, lo slot si libera |
| Browser chiuso dopo l'approvazione | La capture è già avvenuta server-side: prenotazione confermata, email inviata |
| Doppia capture | `confirm()` è idempotente |
| Importo manomesso lato client | L'ordine è costruito server-side dal record `bookings`; il client invia solo il codice prenotazione |
| Discrepanza di importo in capture | Nessuna conferma automatica: pending con nota e alert in dashboard |
| Slot occupato tra creazione e conferma | Annullamento, email al cliente, alert per rimborso manuale |
| PayPal disattivato o caparra 0 | Nessun pagamento: pending in attesa di conferma manuale |

---

## 8. Installer

Procedura guidata in stile Joomla, sei passi, `install.php` che si autoelimina alla fine.

```
1. BENVENUTO       Licenza, prerequisiti, cosa serve avere a portata di mano
2. REQUISITI       PHP, estensioni, permessi cartelle, mod_rewrite — semaforo per voce
3. DATABASE        Host, nome, utente, password, prefisso — con test di connessione
4. AMMINISTRATORE  Utente, password (indicatore di robustezza), email
5. STRUTTURA       Nome, email, telefono, valuta, fuso orario, formato date
6. FINE            Riepilogo, link al pannello, autoeliminazione
```

**Il passo 2 determina il successo dell'installazione.** Verifica versione PHP, estensioni, scrivibilità di `storage/`, presenza di mod_rewrite, e per ogni voce mostra verde/giallo/rosso con **istruzioni concrete su come risolvere**. Un rosso blocca l'avanzamento; un giallo avvisa e prosegue.

Il passo 3 crea `config.php` solo dopo una connessione riuscita, e crea le otto tabelle in un'unica transazione.

`install.php` rifiuta di eseguirsi se `config.php` esiste già ed è valido. Se l'autoeliminazione fallisce per permessi, la dashboard mostra un avviso persistente e ben visibile finché il file non viene rimosso a mano.

---

### 8.1 Aggiornare un'installazione esistente

`install.php` riconosce **tre situazioni**, non due:

| Stato | Cosa succede |
|---|---|
| `config.php` assente | installazione guidata, sei passi |
| `config.php` + schema indietro | **aggiornamento**: solo le migrazioni mancanti |
| `config.php` + schema attuale | non c'è nulla da fare |

Senza il caso di mezzo, chi carica una versione nuova sopra un'installazione funzionante verrebbe rimandato al primo passo e gli sarebbero chieste di nuovo le credenziali del database, sovrascrivendo un `config.php` già corretto.

#### L'aggiornamento non tocca i dati

Non chiede credenziali, non riscrive `config.php`, non crea un amministratore, non reinserisce le impostazioni. Esegue solo i passi di schema mancanti: appartamenti, tariffe, chiusure, prenotazioni, credenziali di pagamento e configurazione Google restano dove sono.

`installedVersion()` a zero significa database vuoto o irraggiungibile — non è un aggiornamento, è un'installazione da fare.

#### Riprendere è sicuro

Le migrazioni sono idempotenti: `CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE`, `columnExists()`. Se qualcosa si interrompe si ricarica la pagina e riprende da dove era.

## 9. Sicurezza

| Ambito | Misura |
|---|---|
| SQL | Esclusivamente PDO con prepared statement. Nessuna concatenazione, mai. Gli ordinamenti dinamici passano da una whitelist di colonne. |
| Output | Ogni variabile in view passa da `H::e()`. Nessun `echo $var` nudo. La descrizione appartamento, unico campo con HTML ammesso, passa da sanificazione con whitelist di tag. |
| CSRF | `Session::token()`, rigenerato all'accesso, su ogni form e ogni POST AJAX. Verifica con `hash_equals()`. Fallimento → 419. |
| Autenticazione | `password_hash()` con `PASSWORD_DEFAULT`. Rigenerazione ID sessione al login. Timeout inattività. Blocco brute force per IP. |
| Header | `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`. CSP presente commentata con istruzioni: il PayPal SDK la rende fragile su installazioni personalizzate. |
| Dati personali | Il calendario pubblico espone solo lo stato della data, mai chi occupa. Nessun URL pubblico indovinabile per vedere una prenotazione. |
| Segreti | Cifrati in `settings` con AES-256-CBC, chiave da `app_salt`. Mai nei log (filtro su whitelist di chiavi). |
| Antispam | Honeypot nascosto + tempo minimo di compilazione (3 s). Nessun CAPTCHA. |
| Installer | Rifiuta di girare se `config.php` è valido; si autoelimina; avviso persistente se non ci riesce. |

---

## 10. Convenzioni di sviluppo

### PHP
PSR-12, PSR-4 su namespace `SWB\` mappato su `app/`. `declare(strict_types=1);` in ogni file. Tipizzazione esplicita di parametri e ritorni, sempre. Classi `PascalCase`, metodi `camelCase`, costanti `UPPER_SNAKE`, colonne `snake_case`.

Le eccezioni di dominio (`ConfigException`, `DbException`, `UnavailableException`, `PaymentException`, `SyncException`, `ValidationException`) stanno tutte in `app/Core/Exceptions.php`, nel namespace `SWB\Core`: sono classi vuote, non meritano un file ciascuna.

Nessuna variabile globale oltre alle costanti di `bootstrap.php`. Nessun `die()` o `exit()` fuori dai front controller.

### Commenti
Ogni file si apre con un blocco che dichiara scopo e responsabilità. Ogni metodo pubblico ha `@param` e `@return`. I commenti inline spiegano **perché**, non **cosa**:

```php
// NO
$nights = $end->diff($start)->days;  // calcola le notti

// SÌ
// Il check-out è esclusivo: 10→13 sono 3 notti (10, 11, 12).
$nights = $end->diff($start)->days;
```

In italiano, coerentemente con il pubblico del prodotto.

### SQL

Parole chiave maiuscole, una clausola per riga sulle query lunghe, alias brevi e coerenti (`b` bookings, `a` apartments, `r` rates, `bp` blocked_periods). Placeholder PDO **sempre nominati**.

#### Nomi tabella: placeholder `{{tabella}}`

Il prefisso tabelle è configurabile. Nelle query **non si concatena mai** e non si scrive mai il prefisso a mano: si usa il placeholder a doppia graffa, che `Db` risolve prima del `prepare`.

```php
Db::all("
    SELECT b.id, b.code, a.name
    FROM {{bookings}} b
    JOIN {{apartments}} a ON a.id = b.apartment_id
    WHERE b.status = :status
    ORDER BY b.checkin ASC
", ['status' => 'confirmed']);
```

Implementazione in `Db`:

```php
public static function replaceTables(string $sql): string
{
    return preg_replace_callback(
        '/\{\{([a-z0-9_]+)\}\}/',
        static fn (array $m): string => self::$prefix . $m[1],
        $sql
    );
}
```

**Perché la doppia graffa e non la singola.** Con `{...}` un letterale JSON dentro una query — `WHERE dati = '{stato}'` — verrebbe sostituito silenziosamente. Il doppio delimitatore non compare mai in SQL legittimo e rende la collisione praticamente impossibile.

**Perché il placeholder:** SQL leggibile e copiabile in phpMyAdmin sostituendo `{{` con `swb_`; il prefisso si cambia in un solo punto; nessuna concatenazione, nessuna costante globale, nessun query builder.

#### LA REGOLA DEL PLACEHOLDER

> **Il placeholder `{{...}}` sostituisce esclusivamente nomi di tabella. Mai altro.**

Ammesso:

```sql
FROM {{bookings}}          JOIN {{rates}}
UPDATE {{settings}}        INSERT INTO {{logs}}
DELETE FROM {{blocked_periods}}
```

Vietato, senza eccezioni:

```sql
SELECT {{campo}}           -- nomi di colonna
ORDER BY {{sort}}          -- ordinamenti dinamici
WHERE {{condizione}}       -- frammenti di query
FROM {{tabella}} AS {{a}}  -- alias
```

**Perché la regola è assoluta.** Il pattern viene risolto prima del `prepare`: qualunque cosa vi finisca dentro entra nell'SQL **senza passare da un prepared statement**. Finché i valori sono nomi di tabella letterali scritti nel sorgente, la superficie di attacco è nulla. Il giorno in cui qualcuno scrive `ORDER BY {{$_GET['sort']}}` risolto dallo stesso meccanismo, il progetto ha una SQL injection.

Gli **ordinamenti dinamici** si validano contro una whitelist esplicita di colonne e si interpolano solo dopo la verifica — mai tramite il placeholder.

Il `preg_replace_callback` accetta solo `[a-z0-9_]` proprio per questo: un nome tabella valido non contiene maiuscole, spazi, punti o parentesi, e il pattern rifiuta per costruzione qualunque tentativo di iniettare frammenti SQL.

#### Ogni query passa da `Db`

Non esiste `$pdo->prepare()` in nessun punto del progetto fuori da `Db`. Nessuna classe riceve o espone l'oggetto PDO.

Il motivo è pratico: il giorno in cui servirà registrare le query lente, profilare, contarle o aggiungere un tentativo automatico dopo una disconnessione, si interviene **in un punto solo**. Con dieci `prepare()` sparsi nei Model, la stessa aggiunta diventa dieci modifiche e una dimenticanza.

#### Le transazioni appartengono ai Service

```php
// SÌ — il Service conosce il flusso applicativo
BookingService::create()
    → Db::begin()
    → Booking::insert()
    → Rate::...
    → Db::commit()

// NO — il Model non sa in quale flusso è inserito
Booking::insert()
    → Db::begin()
```

Un Model che apre una transazione non può sapere se è già dentro una transazione aperta da chi lo ha chiamato, e non può decidere quando è corretto confermare. La responsabilità sta a chi conosce l'operazione nel suo insieme.

### JavaScript
Vanilla ES6+, nessun framework, nessuna libreria. **Nessuno `<script>` inline nelle view**: i dati PHP→JS passano da un unico blocco `<script type="application/json" id="swb-data">`. Un file per componente, ciascuno con `init()`. `const`/`let`, `fetch` con `async/await`, nessun `innerHTML` su contenuto non sanificato. Prefisso `swb` sugli oggetti globali.

### CSS
**Nessuno stile inline in HTML.** Bootstrap 5 come base, personalizzazioni in `front.css` e `admin.css`. Tutte le classi proprie con prefisso `swb-`: il software può essere installato in una sottocartella di un sito esistente, e il conflitto di nomi è una certezza, non un rischio. Variabili CSS per i colori configurabili, iniettate da un unico blocco `:root`. Mobile first.

### Metodi dei Model: nessun CRUD "per completezza"

**Ogni metodo pubblico di un Model deve corrispondere a un'operazione realmente usata dall'applicazione.** Se non ha almeno un chiamante reale nella release corrente, non si implementa.

È §1.9 applicato ai Model. Il CRUD completo "già che ci siamo" è il modo più comune di far crescere un progetto senza che nessuno se ne accorga: nessuno lo nota perché ogni singolo metodo è piccolo, e in sei mesi ci si ritrova con classi il cui 40% non è mai stato eseguito.

La verifica è meccanica e va fatta alla chiusura di ogni release:

```bash
# per ogni metodo pubblico di un Model, deve esistere almeno un chiamante
grep -rn "->nomeMetodo(" app/ --include='*.php' | grep -v 'Models/'
```

Un metodo senza chiamanti si rimuove. Tornerà quando servirà davvero, e a quel punto sarà scritto sapendo come viene usato.

### Controlli sui Controller

Non sono principi nuovi: sono l'applicazione di quelli esistenti al livello che tocca HTTP e HTML. Da verificare alla chiusura di ogni release.

| Controllo | Comando |
|---|---|
| I controller sono sottili | `find app/Controllers -name '*.php' -exec wc -l {} +` → nessuno oltre ~250 righe |
| Nessun SQL nei controller | `grep -rn "Db::\|SELECT\|{{" app/Controllers/` → solo `InstallController` |
| Nessun HTML nei Service | `grep -rn "<\|echo " app/Services/` → 0 |
| Nessun redirect nei Model | `grep -rn "Http::\|header(" app/Models/` → 0 |
| I Service non conoscono HTTP | `grep -rn "Http::\|Session::\|\$_POST" app/Services/` → 0 |

L'ultimo è il più importante: se un Service resta ignaro di HTTP, lo stesso codice serve il pannello, l'API pubblica e — un domani — un'importazione da riga di comando. È la verifica che l'intera stratificazione ha funzionato.

**La validazione dell'ingresso resta nei controller.** `Http` legge, `Validator` verifica, il controller compone i due e passa dati puliti al Service. Un Service che riceve `$_POST` avrebbe già perso.

**Unica eccezione al divieto di SQL nei controller: `InstallController`.** Prova la connessione con `Db::query('SELECT 1')` prima di scrivere `config.php`, e crea lo schema chiamando `Migrations`. Deve toccare il database direttamente perché è ciò che sta installando: i Model non sono utilizzabili finché lo schema non esiste. È un'eccezione dichiarata, non una svista — l'installer vive prima dell'applicazione, non dentro.

### Moratoria sui principi

**Da qui in avanti non si introducono nuovi principi architetturali salvo che emerga un problema davvero nuovo.**

I sedici esistenti sono nati quasi tutti scrivendo codice reale, non a tavolino, e ciascuno risolve un problema incontrato: è il motivo per cui reggono. Ma ogni principio aggiuntivo aumenta il costo cognitivo del progetto, e un documento che nessuno finisce di leggere non protegge nulla.

La fase è cambiata: fino a `DashboardService` si costruiva l'architettura, da `Controller` si costruisce l'applicazione. Sono due mestieri diversi.

### La regola delle 500 righe
Nessun file la supera. Al superamento si divide **per responsabilità**, non per lunghezza: si estrae una classe che ha senso da sola, mai un `parte2.php`.

---

## 11. Versioning e manutenzione

### Numerazione

`MAJOR.MINOR.PATCH` — semantico ma pragmatico:

- **PATCH** (0.1.0 → 0.1.1) — correzioni, nessuna funzione nuova, nessuna migrazione.
- **MINOR** (0.1 → 0.2) — una release della roadmap.
- **MAJOR** (1.0 → 2.0) — solo per un cambio che richiede intervento manuale nell'aggiornamento.

La versione del **codice** vive in un solo posto: la costante `SWB_VERSION`, definita in `app/bootstrap.php`. Non esiste nessun'altra costante o proprietà di versione nel progetto.

Nel database esiste `settings.app_version`, che non è una copia ma un dato di significato diverso: **la versione con cui il database è stato scritto l'ultima volta**. Uno scostamento fra `SWB_VERSION` e `settings.app_version` è esattamente la condizione che innesca le migrazioni.

Due valori, due ruoli:

| | Dove | Significa |
|---|---|---|
| `SWB_VERSION` | `bootstrap.php` | Versione del codice attualmente installato |
| `settings.app_version` | database | Versione con cui il database è allineato |
| `settings.db_version` | database | Numero progressivo dell'ultima migrazione eseguita |

`SWB_VERSION` è usata da: footer del pannello, installer, header HTML, log, controllo aggiornamenti e cache busting di CSS e JS.

### Chiusura di una release

```
✓ Tutti i criteri di accettazione superati
✓ Nessun file oltre 500 righe          → verifica automatica
✓ Nessun TODO/FIXME/stub nel codice    → verifica automatica
✓ docs/ aggiornati con quanto emerso in sviluppo
✓ CHANGELOG.md: voce datata
✓ TODO.md: completato rimosso, debito tecnico registrato
✓ Tag di versione
✓ ZIP installabile provato su hosting pulito
```

Le prime due verifiche automatiche sono due righe di shell, ed è meglio che le esegua una macchina:

```bash
find app -name '*.php' -exec wc -l {} + | awk '$1 > 500'
grep -rn "TODO\|FIXME\|XXX\|placeholder" app/ --include='*.php'
```

### Aggiornamenti

Sovrascrittura dei file, con `config.php` preservato. `Migrations.php` confronta `settings.db_version` con la versione del codice ed esegue i soli passi mancanti, in ordine, in transazione.

**Una migrazione rilasciata non si modifica mai.** Se contiene un errore, si scrive la successiva che lo corregge.

### Packaging

Repository e pacchetto distribuito non coincidono. L'elenco delle esclusioni è in §3.4 ed è vincolante: il cliente riceve solo il software, mai la documentazione di sviluppo.

Lo script di packaging viene scritto in 1.0 e la sua esecuzione è uno dei criteri di chiusura di ogni release successiva.

### Backup

Non esiste una funzione di backup integrata: sarebbe da gestionale e ogni hosting ne offre una propria. La documentazione indica cosa salvare — **il database e il file `config.php`** — e nient'altro.

### Log e diagnostica

File giornalieri in `storage/logs/`, conservazione 30 giorni, più la tabella `logs` per `warning` ed `error` visibile dal pannello. Il pannello mostra gli ultimi 100 errori con filtro per canale.

Questa è la funzione che riduce di più il costo dell'assistenza: senza, ogni segnalazione inizia con "riesci ad accedere all'FTP?".

---

*SW Booking — Specifiche Tecniche v2.0*
