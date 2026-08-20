# SW Booking — API e integrazioni

Due parti: gli **endpoint interni** che il frontend chiama in AJAX, e le **integrazioni esterne** verso Google, PayPal e SMTP.

---

## PARTE 1 — Endpoint interni

Tutti passano da `api.php?action=...` e restituiscono JSON con `Content-Type: application/json; charset=utf-8`.

**`api.php` non usa `Router`.** Il router legge il parametro `r` e, quando una rotta non è servibile, chiama `Http::abort()`, che stampa HTML: per un endpoint sarebbe la risposta sbagliata, perché chi chiama si aspetta JSON anche sugli errori e riceverebbe una pagina che il suo parser non capisce. Il dispatch è quindi in `api.php`, su una lista chiusa di azioni, e ogni uscita passa da `Http::ok()` o `Http::fail()`.

### Formato uniforme

```json
{ "ok": true,  "data": { } }
{ "ok": false, "error": "Le date selezionate non sono più disponibili.", "code": "unavailable" }
```

Il campo `error` è **sempre un messaggio leggibile da un ospite**, mai un errore tecnico. Il dettaglio tecnico va in `Log`, non nella risposta.

### Elenco

| Azione | Metodo | CSRF | Release |
|---|---|---|---|
| `calendar` | GET | no | 0.1 |
| `quote` | GET | no | 0.1 |
| `book` | POST | no* | 0.2 |
| `paypal.create` | POST | sì | 0.4 |
| `paypal.capture` | POST | sì | 0.4 |

\* **`book` non usa il token CSRF.** L'embed gira dentro una pagina di un altro sito, spesso su un dominio diverso: la sessione di SW Booking non è condivisa con quella pagina, e un token non arriverebbe mai. La protezione è la trappola antirobot — un campo invisibile che nessuna persona compila — unita alla verifica lato server di date, disponibilità e prezzo. Un invio automatico produce al massimo una prenotazione in attesa che scade da sola.

Cinque endpoint. Non serve un'API REST completa: non esistono client esterni, non c'è app mobile, non è previsto un channel manager. Quattro endpoint mirati costano un decimo e coprono il 100% dei casi d'uso.

---

### `calendar` — stato e prezzi di un periodo

```
GET api.php?action=calendar&apartment=1&from=2026-08-01&to=2026-10-31
```

| Parametro | Tipo | Note |
|---|---|---|
| `apartment` | int | Obbligatorio, deve essere attivo |
| `from`, `to` | date | `Y-m-d`, intervallo massimo 400 giorni. `to` assente → 62 giorni da `from` |

**Risposta:**

```json
{
  "ok": true,
  "data": {
    "apartment": 1,
    "currency": "€",
    "days": {
      "2026-08-10": { "s": "busy",     "p": null,  "m": null },
      "2026-08-11": { "s": "checkout", "p": 120.0, "m": 3 },
      "2026-08-12": { "s": "free",     "p": 120.0, "m": 3 },
      "2026-08-13": { "s": "past",     "p": null,  "m": null }
    }
  }
}
```

| Chiave | Significato |
|---|---|
| `s` | `free` · `busy` · `checkout` (**solo partenza**: la notte è occupata, ma il giorno resta valido come uscita per chi è arrivato prima — non è selezionabile come arrivo) · `past` · `closed` (fuori finestra o senza prezzo) |
| `p` | Prezzo della notte, `null` se non prenotabile |
| `m` | Minimo notti se si arriva quel giorno |

**Perché le chiavi sono abbreviate.** Questa struttura viaggia in JSON e per 12 mesi contiene 365 voci. Nomi brevi riducono il payload da ~28 KB a ~17 KB. È l'unico punto del progetto dove si sacrifica la leggibilità alla dimensione, ed è documentato qui e in `CalendarBuilder`.

**Privacy:** la risposta non contiene mai nomi, email o dettagli di prenotazione. Solo lo stato della data.

---

### `quote` — preventivo

```
GET api.php?action=quote&apartment=1&checkin=2026-08-10&checkout=2026-08-13&guests=2
```

**Risposta valida:**

```json
{
  "ok": true,
  "data": {
    "valid": true,
    "nights": 3,
    "breakdown": [
      { "date": "2026-08-10", "price": 120.0, "label": "Alta stagione" },
      { "date": "2026-08-11", "price": 120.0, "label": "Alta stagione" },
      { "date": "2026-08-12", "price": 90.0,  "label": "Base" }
    ],
    "subtotal": 330.0,
    "cleaning_fee": 40.0,
    "total": 370.0,
    "deposit_amount": 111.0,
    "balance_amount": 259.0,
    "min_nights": 2,
    "currency": "EUR",
    "currency_symbol": "€"
  }
}
```

**Risposta non valida** — `ok` resta `true`, l'invalidità è un esito legittimo, non un errore di sistema:

```json
{
  "ok": true,
  "data": {
    "valid": false,
    "errors": ["Il soggiorno minimo per queste date è di 3 notti."]
  }
}
```

**`quote` non verifica la disponibilità.** L'endpoint chiede prima ad `AvailabilityService` se l'intervallo è libero: se non lo è, risponde con `valid: false` e il messaggio relativo, senza calcolare un preventivo che non servirebbe.

Le due autorità restano così indipendenti — il prezzo non dipende dalla disponibilità e viceversa — ed è il controller a comporre, che è il suo mestiere. `PricingService` verifica solo le regole di prezzo: minimo e massimo notti, prezzo configurato, numero di ospiti.

---

### `book` — creazione prenotazione

```
POST api.php?action=book
Content-Type: application/x-www-form-urlencoded

apartment=1&checkin=2026-08-10&checkout=2026-08-13&guests=2
&first_name=Mario&last_name=Rossi&email=mario@esempio.it&phone=3331234567
&notes=Arriviamo in tarda serata&payment_method=bank_transfer
```

**Nessun importo è un parametro.** Subtotale, pulizie, totale, caparra e saldo vengono ricalcolati dal server. Un prezzo inviato nella richiesta viene ignorato: è la stessa regola che protegge `paypal.create`, applicata fin dalla creazione.

**Risposta riuscita:**

```json
{
  "ok": true,
  "data": {
    "valid": true,
    "code": "SWB-K7M2P9",
    "nights": 3,
    "total": 310.0,
    "deposit": 93.0,
    "message": "Richiesta registrata. Ti contatteremo al più presto per la conferma."
  }
}
```

**Richiesta non accettabile** — `ok` resta `true`, l'invalidità è un esito legittimo:

```json
{
  "ok": true,
  "data": {
    "valid": false,
    "errors": ["Le date selezionate non sono più disponibili."]
  }
}
```

#### Cosa verifica il server, sempre

| Verifica | Dove |
|---|---|
| Formato e completezza dei campi | `Validator` nel controller |
| Ospiti entro il massimo dell'unità | `Validator` nel controller |
| Soggiorno minimo e massimo, prezzo definito | `PricingService::quote()` |
| Disponibilità delle date | `AvailabilityService` **e** lock su `bookings` |
| Importi | ricalcolati da `PricingService` |

La disponibilità viene riverificata **anche se il calendario l'aveva già controllata**: fra la selezione delle date e l'invio del modulo passano minuti, e in quei minuti qualcun altro prenota.

#### Il blocco contro la doppia prenotazione

`BookingService::create()` apre una transazione e legge le prenotazioni sovrapposte con `SELECT … FOR UPDATE`. Da quel momento fino al commit, nessun'altra richiesta può inserire sulle stesse date: la seconda attende il rilascio e trova le date occupate.

Senza il blocco resterebbe questa finestra:

```
A: legge libero
                   B: legge libero
A: scrive
                   B: scrive        ← doppia prenotazione
```

Sono millisecondi, ma sono esattamente quelli in cui due persone prenotano le stesse date di Ferragosto.

---

### `paypal.create` — creazione ordine

```
POST api.php?action=paypal.create
Content-Type: application/x-www-form-urlencoded

booking_code=SWB-8F3K2A&csrf=<token>
```

**Risposta:** `{ "ok": true, "data": { "order_id": "5O190127TN364715T" } }`

**Il punto critico dell'intero sistema.** Il client invia **solo il codice prenotazione**. L'importo viene letto dal record `bookings` sul server e non è mai un parametro della richiesta. Anche riscrivendo ogni byte del JavaScript, un utente non può alterare l'importo addebitato.

Controlli prima della creazione: la prenotazione esiste, è `pending`, l'hold non è scaduto, `deposit_amount > 0`, non esiste già un ordine catturato.

---

### `paypal.capture`

**La sequenza è: leggi, verifica, poi incassa.** `getOrder()` precede sempre `captureOrder()`, e se importo o valuta non corrispondono alla prenotazione salvata **l'incasso non viene tentato**. Verificato: in ogni caso di rifiuto, `captureOrder` non viene chiamato.
 — cattura pagamento

```
POST api.php?action=paypal.capture
booking_code=SWB-8F3K2A&order_id=5O190127TN364715T&csrf=<token>
```

**Verifiche sulla risposta PayPal, tutte obbligatorie:**

1. `status == "COMPLETED"`
2. `amount.value` uguale a `deposit_amount` della prenotazione
3. `amount.currency_code` uguale a `currency` della prenotazione
4. `reference_id` uguale al `code` della prenotazione
5. La prenotazione è ancora `pending` (se già `confirmed`, uscita idempotente con successo)
6. Le date sono ancora disponibili

Se 1–4 falliscono: **nessuna conferma automatica.** La prenotazione resta `pending` con nota, viene registrato un `error` e compare un alert in dashboard. Il pagamento è avvenuto e va gestito a mano: è il comportamento corretto, perché confermare a fronte di una discrepanza è peggio.

Se 6 fallisce: annullamento, email di scuse al cliente, alert per il rimborso manuale. **Meglio un rimborso che un overbooking.**

**Risposta:** `{ "ok": true, "data": { "status": "confirmed", "redirect": "index.php?r=success&code=SWB-8F3K2A" } }`

---

### Regole comuni

- **Rate limiting:** 60 richieste al minuto per IP sui GET, contatore su file in `storage/cache/`, non in database.
- **CSRF:** obbligatorio su tutti i POST, verificato con `hash_equals()`.
- **Intervallo massimo** richiedibile a `calendar`: 12 mesi.
- **Nessun endpoint espone dati personali.**
- **Nessun messaggio di errore rivela dettagli interni:** il tecnico va nel log, all'utente arriva una frase comprensibile.
- **Nessun endpoint scrive senza CSRF.** `book.store` non è un endpoint API: è un POST normale su `index.php` che restituisce HTML.

---

## PARTE 2 — Integrazioni esterne

---

## Google Calendar API v3 (release 0.5)

### Perché Service Account e non OAuth2

OAuth2 con consenso utente richiederebbe: schermata di consenso, verifica dell'app da parte di Google per gli ambiti sensibili, gestione del refresh token e un URL di callback pubblico. Su un prodotto **installato dall'utente finale su domini arbitrari** questo è impraticabile: servirebbe una registrazione OAuth per ogni installazione.

Con il service account la configurazione è:

```
1. Creare un progetto su Google Cloud Console
2. Abilitare Google Calendar API
3. Creare un service account e scaricare la chiave JSON
4. Incollare il JSON nelle impostazioni di SW Booking
5. Condividere il calendario dell'appartamento con l'email del service account,
   con permesso "Apportare modifiche agli eventi"
6. Copiare l'ID del calendario nella scheda dell'appartamento
```

Sei passi, una volta sola, documentati con immagini nel manuale. Nessun consenso, nessuna verifica Google, nessun refresh token.

### Ottenimento del token — `GoogleAuth`

```
1. JWT
   header = {"alg":"RS256","typ":"JWT"}
   claims = {
     "iss":   client_email dal JSON,
     "scope": "https://www.googleapis.com/auth/calendar",
     "aud":   "https://oauth2.googleapis.com/token",
     "exp":   time() + 3600,
     "iat":   time()
   }

2. Firma
   openssl_sign(b64url(header) . "." . b64url(claims),
                $sig, $privateKey, OPENSSL_ALGO_SHA256)

3. Scambio
   POST https://oauth2.googleapis.com/token
   grant_type=urn:ietf:params:oauth:grant-type:jwt-bearer
   assertion=<jwt>

4. Cache
   storage/cache/gcal_token.json — 55 minuti
```

~160 righe, nessuna dipendenza, richiede solo `openssl`.

### Mappatura prenotazione → evento

```json
{
  "summary": "SWB-8F3K2A - Mario Rossi",
  "description": "Ospiti: 2\nTelefono: +39...\nEmail: ...\nTotale: € 370,00\nNote: ...",
  "start": { "date": "2026-08-10" },
  "end":   { "date": "2026-08-13" },
  "extendedProperties": {
    "private": { "swb_booking_id": "142", "swb_source": "swbooking" }
  },
  "transparency": "opaque"
}
```

La convenzione di Google per gli eventi all-day usa `end.date` **esclusivo**, identica alla nostra. Nessuna conversione, nessun ±1 giorno, nessun off-by-one.

Il titolo è configurabile da `settings.gcal_event_title` con i segnaposto `{code}`, `{customer_name}`, `{apartment_name}`, `{guests}`.

### Import — mappatura evento → blocco

| Caso evento | Comportamento |
|---|---|
| Ha `swb_booking_id` | **IGNORA** — è nostro, reimportarlo creerebbe il loop |
| `status = cancelled` | Elimina il blocco corrispondente |
| All-day | `start.date` → `date_start`, `end.date` → `date_end` (già esclusivo) |
| Con orario | Converte in date, `date_end` = giorno di fine + 1 |
| Ricorrente | `singleEvents=true` lo espande in occorrenze singole |

UPSERT su `(apartment_id, gcal_event_id)` grazie all'indice univoco.

### Gestione errori

| Errore | Azione |
|---|---|
| 401 / 403 | Rigenera il token una volta; se persiste, disabilita la sync e segnala in dashboard |
| 404 su delete | Successo (evento già rimosso) |
| 410 su syncToken | Azzera il token, esegue full sync |
| 429 / 5xx / timeout | Backoff esponenziale, ritenta al ciclo successivo, massimo 5 tentativi |

**Nessun errore Google impedisce mai a un ospite di prenotare.** La coda `sync_queue` esiste per questo.

---

## PayPal Checkout — Orders API v2 (release 0.4)

**Lato client:** PayPal JS SDK dal CDN ufficiale con `client-id` e `currency`. Obbligatorio dai termini PayPal, non ospitabile localmente.

**Lato server:**

```
1. Access token
   POST https://api-m.{sandbox.}paypal.com/v1/oauth2/token
   Authorization: Basic base64(client_id:secret)
   grant_type=client_credentials
   → cache 8 ore in storage/cache/

2. Creazione ordine
   POST /v2/checkout/orders
   {
     "intent": "CAPTURE",
     "purchase_units": [{
       "reference_id": "SWB-8F3K2A",
       "description":  "Caparra Bilocale Mare 10-13/08/2026",
       "amount": { "currency_code": "EUR", "value": "111.00" }
     }]
   }

3. Cattura
   POST /v2/checkout/orders/{id}/capture
   → le 6 verifiche descritte in paypal.capture
```

### Webhook: non implementati, e perché

Il flusso `createOrder → onApprove → capture server-side` è **sincrono e conclusivo**: un pagamento non può risultare completato senza che il nostro server lo abbia catturato.

I webhook servirebbero per rimborsi e dispute, che si gestiscono dal pannello PayPal. Implementarli significherebbe: endpoint pubblico, verifica della firma, gestione di eventi asincroni e dei loro ordini di arrivo. Complessità reale a fronte di beneficio marginale per il 90% degli utenti — **la regola dice di no**.

---

## SMTP (release 0.3)

### `SmtpClient` — protocollo minimo

```
stream_socket_client (ssl:// per la porta 465)
→ 220 banner
→ EHLO dominio
→ [se secure=tls] STARTTLS + stream_socket_enable_crypto + EHLO di nuovo
→ AUTH LOGIN (o PLAIN se il server lo dichiara)
→ MAIL FROM:<mittente>
→ RCPT TO:<destinatario>
→ DATA … CRLF.CRLF
→ QUIT
```

Timeout 10 secondi. Ogni comando e risposta registrati in `Log::debug` quando `debug = true` — **con la password filtrata**.

### `MailMessage` — costruzione MIME

`multipart/alternative` con parte testo e parte HTML, encoding `quoted-printable`, `Subject` in base64 se contiene caratteri non ASCII, `Message-ID` e `Date` corretti.

### Deliverability

L'installer e la scheda Impostazioni avvisano che il mittente deve appartenere a un dominio con **SPF e DKIM** configurati, e sconsigliano esplicitamente indirizzi Gmail o Libero come mittente su SMTP di terze parti: è la causa numero uno di email finite in spam.

### Fallback

Con `mail_method = php` si usa `mail()`. Funziona su molti hosting condivisi ed è un piano B utile, ma è segnalato come sconsigliato nell'interfaccia.

### Segnaposto disponibili nei template

`{booking_code}` `{customer_name}` `{customer_email}` `{customer_phone}` `{apartment_name}` `{checkin}` `{checkout}` `{nights}` `{guests}` `{subtotal}` `{cleaning_fee}` `{total}` `{deposit}` `{balance}` `{notes}` `{site_name}` `{site_email}` `{site_phone}` `{site_url}` `{checkin_from}` `{checkout_until}`

L'elenco è mostrato nella scheda Impostazioni Email accanto ai campi di testo, non solo nel manuale: un utente che deve aprire la documentazione per scrivere un'email non la personalizzerà mai.
