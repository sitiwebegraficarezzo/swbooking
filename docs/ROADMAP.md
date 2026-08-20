# SW Booking — Roadmap

Sviluppo **una release alla volta**. Nessuna release inizia prima che la precedente sia completa, testata e taggata.

---

## Principi di rilascio

1. **Ogni release è installabile e funzionante.** Non esistono release intermedie che "non girano ancora".
2. **Ogni release ha una checklist di test scritta prima del codice.** Se un test non passa, la release non si chiude.
3. **Nessun codice viene scritto per una release futura.** Niente ganci, niente predisposizioni nel codice, niente classi vuote "per dopo".
4. **Lo schema del database fa eccezione al punto 3.** I campi delle integrazioni future (`paypal_order_id`, `gcal_event_id`, `gcal_id`) esistono già dalla 0.1. Aggiungere una colonna dopo costa una migrazione e un rischio; averla vuota costa zero. È l'unica anticipazione ammessa, e vale solo per lo schema.
5. **Ogni release chiude con:** tag di versione, voce nel CHANGELOG, aggiornamento di SPECIFICHE e TODO, pacchetto ZIP installabile.

---

## Perché questo ordine

Il criterio è: **ogni release dipende solo da ciò che esiste già, e ogni release aggiunge valore verificabile.**

- Prezzi e disponibilità prima del frontend, perché il calendario è un consumatore dei due servizi.
- Prenotazioni prima del pagamento, perché il pagamento agisce su una prenotazione esistente.
- Email prima del pagamento — **questa è l'unica modifica al tuo ordine, e la motivo sotto.**
- Google per ultimo, perché è l'unico componente che può fallire senza compromettere il prodotto.

### Nota sulla posizione delle email

Nella tua proposta le email stavano in 1.0. Le ho spostate in **0.3**, prima di PayPal, per tre ragioni concrete:

1. Alla fine della 0.2 esiste una prenotazione completa che **nessuno riceve**. Il cliente compila il form e non ha alcuna conferma. Quella release non è testabile con utenti reali, solo con te che guardi il pannello.
2. PayPal in 0.4 avrà bisogno di inviare la conferma di pagamento. Se le email non esistono, la 0.4 va consegnata monca e ripresa in 1.0 — cioè si tocca due volte lo stesso flusso.
3. SMTP è la parte che più spesso non funziona sugli hosting reali (porte chiuse, SPF assenti, provider che bloccano). Scoprirlo in 0.3 su un'installazione di prova è economico. Scoprirlo in 1.0 a ridosso del rilascio no.

Il tuo principio — "prima il gestionale, poi il pagamento" — resta pienamente rispettato: PayPal e Google restano le ultime due integrazioni.

---

## Release 0.1 — Fondamenta

**Obiettivo:** un amministratore installa il software, entra nel pannello, crea un appartamento con i suoi prezzi e le sue chiusure, e vede un calendario pubblico corretto.

**Nessun ospite può ancora prenotare.** È voluto.

### Contenuto

| Area | Cosa |
|---|---|
| Installer | Procedura guidata a 6 passi, creazione tabelle, autoeliminazione |
| Core | `App`, `Db`, `Http`, `View`, `Auth`, `Validator`, `H`, `Log` (8 classi) |
| Database | Tutte e 8 le tabelle, schema definitivo |
| Admin | Login con protezione brute force, layout, dashboard di preparazione, logout |
| Appartamenti | CRUD completo, ordinamento, attivazione |
| Prezzi | CRUD periodi tariffari, duplicazione su più appartamenti, vista calendario annuale |
| Blocchi | CRUD periodi bloccati manuali |
| Servizi | `AvailabilityService`, `PricingService`, `CalendarBuilder` |
| Frontend | Home, pagina appartamento, embed per singolo appartamento (contenitore), calendario JS navigabile con prezzi |
| API | `calendar`, `quote` |
| Impostazioni | Schede Generale, Prenotazioni e Pagamenti (configurazione bonifico) |

### Fuori dalla 0.1

Prenotazioni (nessuna scrittura su `bookings`) · email · PayPal · Google · cron · schede Impostazioni Email/Google.

**Immagini: mai.** Il sistema non gestisce immagini in nessuna release. Le foto le fornisce il sito che incorpora l'embed. Non c'è upload, campo, ridimensionamento né cartella `uploads/`.

Sulla pagina appartamento il riquadro preventivo mostra il totale calcolato e un pulsante disabilitato con etichetta "Prenotazioni online in arrivo". Non è un segnaposto tecnico: è lo stato reale del prodotto in questa fase. Lo stesso vale per l'embed, che nella 0.1 stampa il contenitore con un avviso.

### Criteri di accettazione

- [ ] L'installer gira su hosting condiviso reale e si autoelimina
- [ ] Riavviare l'installer con `config.php` presente viene rifiutato
- [ ] Login corretto entra, login errato per 5 volte blocca l'IP per 15 minuti
- [ ] La dashboard segnala `install.php` presente, appartamenti senza prezzo, cartelle non scrivibili
- [ ] Con configurazione completa la dashboard non mostra alcun avviso
- [ ] Si creano 3 appartamenti, uno disattivato: il disattivato non compare sul frontend
- [ ] `embed.php` con `$swBookingApartment` valido stampa il contenitore del solo appartamento indicato
- [ ] `embed.php` con id assente, inesistente o disattivato mostra un messaggio neutro senza errori
- [ ] Un periodo tariffario ad alta priorità sovrascrive uno a bassa priorità sulle date comuni
- [ ] Una tariffa sospesa non compare nei preventivi ma resta nell'elenco del pannello
- [ ] Salvando una tariffa coperta da una più prioritaria, l'avviso indica quante notti e quale prevale
- [ ] Una tariffa con data di fine precedente all'inizio viene rifiutata con un messaggio
- [ ] Ogni voce del menu amministrativo apre una pagina funzionante
- [ ] Attivando il bonifico senza IBAN il salvataggio viene rifiutato con un messaggio
- [ ] Salvando una scheda delle impostazioni, le altre restano invariate
- [ ] L'embed mostra il calendario del solo appartamento indicato
- [ ] Una data occupata non è selezionabile; il giorno di partenza altrui lo è
- [ ] Selezionando meno notti del minimo, il preventivo spiega perché è rifiutato
- [ ] Il preventivo mostra notti, prezzi applicati, pulizie, totale, caparra e saldo
- [ ] Il calendario non eredita né altera lo stile del sito ospite
- [ ] Una prenotazione valida viene registrata con stato `pending` e codice leggibile
- [ ] Un invio su date nel frattempo occupate viene rifiutato con un messaggio
- [ ] Un totale falsificato nella richiesta viene ignorato: vale quello ricalcolato
- [ ] Due invii simultanei sulle stesse date producono una sola prenotazione
- [ ] Una prenotazione in attesa scaduta libera le date senza intervento manuale
- [ ] Con PayPal disattivato o senza credenziali, il metodo non compare nell'embed
- [ ] Un pagamento completato in sandbox porta la prenotazione a `confirmed` / `deposit_paid`
- [ ] Un pagamento annullato lascia la prenotazione in attesa, riprovabile
- [ ] Un importo diverso da quello dovuto viene rifiutato e registrato
- [ ] Lo stesso ordine incassato due volte non produce una seconda conferma
- [ ] Una prenotazione scaduta non può essere pagata
- [ ] Una conferma (bonifico o PayPal) crea un evento di giornata intera nel calendario
- [ ] La stessa prenotazione confermata due volte produce un solo evento
- [ ] Con Google irraggiungibile la prenotazione resta confermata e l'errore è visibile
- [ ] Il pulsante «Sincronizza» crea l'evento dopo un errore risolto
- [ ] Spegnere Google Calendar non altera in alcun modo la disponibilità
- [ ] Annullando una prenotazione confermata, l'evento sparisce dal calendario
- [ ] Con Google irraggiungibile l'annullamento riesce comunque e l'evento resta segnalato
- [ ] Il pulsante «Rimuovi evento» toglie un evento residuo dopo un errore risolto
- [ ] Un prezzo con tre periodi si crea scrivendo l'importo una volta sola
- [ ] Modificare il prezzo di un gruppo lo cambia su tutti i suoi periodi
- [ ] Le chiusure rendono le date non prenotabili senza usare un prezzo zero
- [ ] I periodi senza prezzo sono segnalati ma non impediscono di salvare
- [ ] Un periodo chiuso non viene segnalato come «senza prezzo»
- [ ] Prezzi e chiusure si impostano solo da oggi a un anno
- [ ] Il calendario mostra tre mesi affiancati su schermo largo, uno su telefono
- [ ] Righe e colonne sono configurabili dal pannello entro limiti sensati
- [ ] Il preventivo compare sotto il calendario, non a fianco
- [ ] Una nuova prenotazione produce un'email al cliente e una al gestore
- [ ] Con il bonifico l'email al cliente contiene IBAN, importo, causale e termine
- [ ] La conferma del pagamento produce l'email di conferma
- [ ] Una prenotazione scaduta avvisa il cliente che le date sono libere
- [ ] Ripetere un'azione non invia una seconda volta lo stesso messaggio
- [ ] Con il server di posta fermo, prenotazioni e pagamenti restano corretti
- [ ] `cron.php` da riga di comando fa scadere le prenotazioni oltre il termine
- [ ] `cron.php` via HTTP senza chiave, o con chiave errata, risponde 403
- [ ] Eseguire il cron due volte di seguito non invia email duplicate
- [ ] Senza prenotazioni da scadere il cron termina senza errori
- [ ] Una data non coperta da nessuna tariffa usa `base_price`
- [ ] Un appartamento con `base_price = 0` e nessuna tariffa mostra le date come non prenotabili
- [ ] Un blocco manuale rende le date rosse sul calendario pubblico
- [ ] Il calendario naviga 12 mesi avanti senza errori e carica i mesi in AJAX
- [ ] Il preventivo di 3 notti a tariffe miste torna il totale corretto al centesimo
- [ ] Il minimo notti impedisce la selezione di soggiorni troppo brevi
- [ ] Nessuna pagina del pannello supera 6 query
- [ ] Il calendario è usabile su schermo da 360 px con celle ≥ 44 px
- [ ] `app/` e `storage/` non sono raggiungibili via browser
- [ ] Nessun file supera 500 righe

---

## Release 0.2 — Prenotazioni

**Obiettivo:** un ospite prenota. Un amministratore vede, conferma, modifica e annulla le prenotazioni.

La prenotazione arriva in stato `pending` e l'amministratore la conferma dal pannello. Il **bonifico** è supportato fin da subito: il cliente vede i dati bancari e la causale, l'amministratore conferma a mano quando l'accredito arriva. Nessuna email automatica ancora (arriva in 0.3), nessun pagamento online (PayPal in 0.4). Per un B&B che lavora con bonifico e conferma telefonica, **questa release è già vendibile.**

### Contenuto

| Area | Cosa |
|---|---|
| Modelli | `Booking` |
| Servizi | `BookingService` (create, confirm, cancel, expireStale, generateCode) |
| Pagamenti | Bonifico: dati bancari mostrati al cliente, prenotazione `pending`, conferma manuale → `confirmed / paid`. Macchina di stato a tre assi (`status`, `payment_method`, `payment_status`) |
| Frontend | Form di prenotazione, scelta metodo di pagamento, pagina di esito con dati bancari, embed completo (calendario vivo + preventivo + form), antispam honeypot + tempo minimo |
| Concorrenza | Lock transazionale, hold configurabile sulle pending |
| Admin | Dashboard con i quattro contatori, lista prenotazioni con filtri e paginazione, dettaglio, cambio stato, "Conferma pagamento ricevuto", modifica date, note interne |
| Admin | Prenotazione manuale (per telefonate), con opzione di forzatura su date occupate |
| Housekeeping | Scadenza pending eseguita a ogni richiesta admin (il cron arriva in 0.5) |
| Impostazioni | Scheda Pagamenti (bonifico), campi hold, conferma automatica, URL condizioni |

### Criteri di accettazione

- [ ] Prenotazione completa dal frontend in meno di 2 minuti su mobile
- [ ] L'embed di un appartamento mostra calendario, preventivo e form funzionanti nella pagina ospite
- [ ] Una prenotazione con bonifico nasce `pending / bank_transfer / pending` e mostra i dati bancari
- [ ] "Conferma pagamento ricevuto" porta la prenotazione a `confirmed / paid`
- [ ] Due prenotazioni simultanee sulle stesse date: una passa, l'altra riceve un errore comprensibile
- [ ] Una pending scaduta libera le date senza intervento manuale
- [ ] Una pending scaduta non è riattivabile
- [ ] Il check-out di una prenotazione è selezionabile come check-in di un'altra
- [ ] La modifica delle date in admin verifica la disponibilità e rifiuta le sovrapposizioni
- [ ] La forzatura su date occupate richiede una conferma esplicita e viene registrata nelle note
- [ ] Il codice prenotazione è univoco su 10.000 generazioni consecutive
- [ ] Un bot che compila il form in meno di 3 secondi viene respinto
- [ ] Il campo honeypot compilato respinge la richiesta senza messaggio di errore
- [ ] Nessun dato personale è visibile dal calendario pubblico

---

## Release 0.3 — Email

**Obiettivo:** cliente e proprietario ricevono le comunicazioni. La 0.2 diventa utilizzabile in produzione reale.

### Contenuto

| Area | Cosa |
|---|---|
| SMTP | `SmtpClient` (fsockopen, STARTTLS/SSL, AUTH LOGIN/PLAIN), `MailMessage` (MIME multipart) |
| Servizio | `MailService` con sostituzione segnaposto |
| Template | Conferma cliente, notifica amministratore, annullamento cliente |
| Admin | Scheda Impostazioni Email, invio di prova, elenco segnaposto disponibili |
| Admin | Reinvio manuale dell'email di conferma dal dettaglio prenotazione |
| Robustezza | Un fallimento SMTP non annulla mai una prenotazione: log ed evidenza in dashboard |

### Criteri di accettazione

- [ ] Invio riuscito su SMTP con STARTTLS porta 587
- [ ] Invio riuscito su SMTP con SSL implicito porta 465
- [ ] Credenziali errate producono un messaggio comprensibile, non un errore PHP
- [ ] Server irraggiungibile: timeout entro 10 secondi, prenotazione comunque salvata
- [ ] L'email arriva leggibile su Gmail, Outlook e client mobile
- [ ] Accenti e caratteri speciali corretti in oggetto e corpo
- [ ] Tutti i segnaposto vengono sostituiti, nessuno resta letterale nell'email
- [ ] La password SMTP non compare in nessun file di log

---

## Release 0.4 — PayPal

**Obiettivo:** l'ospite versa la caparra online con PayPal e la prenotazione si conferma da sola, come alternativa al bonifico già presente dalla 0.2.

### Contenuto

| Area | Cosa |
|---|---|
| Integrazione | `PayPalClient` (OAuth2 client credentials), `PayPalOrder` (create, capture, verifica) |
| Servizio | `PaymentService` |
| Frontend | Pagina di pagamento con countdown dell'hold, PayPal JS SDK, pagine di esito |
| API | `paypal.create`, `paypal.capture` |
| Admin | Estensione della scheda Pagamenti (già presente dalla 0.2) con la sezione PayPal, switch sandbox/live, verifica connessione |
| Sicurezza | Importo sempre calcolato server-side, verifica di importo, valuta e riferimento in fase di capture |
| Idempotenza | `confirm()` a prova di doppia notifica |

### Criteri di accettazione

- [ ] Pagamento completo in ambiente sandbox
- [ ] Pagamento completo in ambiente live con importo minimo reale
- [ ] Chiusura del browser subito dopo l'approvazione: la prenotazione risulta comunque confermata
- [ ] Doppia chiamata di capture: nessun doppio addebito, nessun doppio effetto
- [ ] Manomissione dell'importo lato client: l'ordine PayPal riporta l'importo corretto del server
- [ ] Pagamento rifiutato: la prenotazione resta pending e l'hold prosegue
- [ ] Hold scaduto durante il pagamento: messaggio chiaro, nessuna conferma
- [ ] Date occupate tra creazione e capture: annullamento, email al cliente, alert per rimborso
- [ ] PayPal disattivato: il flusso salta il pagamento e la prenotazione attende conferma manuale

---

## Release 0.5 — Google Calendar

**Obiettivo:** il proprietario blocca le date dal telefono e vede le prenotazioni nel proprio calendario.

### Contenuto

| Area | Cosa |
|---|---|
| Autenticazione | `GoogleAuth` — JWT service account firmato con `openssl_sign`, cache token 55 minuti |
| Client | `GoogleCalendarClient` — events list/insert/patch/delete |
| Export | `GoogleExporter` — prenotazioni confermate → eventi all-day |
| Import | `GoogleImporter` — eventi esterni → periodi bloccati, con syncToken incrementale |
| Coda | Tabella `sync_queue`, backoff esponenziale, massimo 5 tentativi |
| Cron | `cron/sync.php` con lock su file, più modalità pseudo-cron se il cron non è disponibile |
| Admin | Scheda Impostazioni Google, verifica connessione, sincronizzazione manuale, reset sincronizzazione |
| Anti-loop | Gli eventi con `extendedProperties.private.swb_booking_id` non vengono mai reimportati |

### Criteri di accettazione

- [ ] Configurazione completa da parte di un utente non tecnico seguendo la guida, in meno di 15 minuti
- [ ] Una prenotazione confermata compare su Google entro un ciclo di cron
- [ ] Un evento creato su Google blocca le date sul calendario pubblico
- [ ] **Una prenotazione esportata non rientra mai come blocco** (test del loop)
- [ ] L'annullamento di una prenotazione rimuove l'evento da Google
- [ ] La cancellazione di un evento su Google rimuove il blocco corrispondente
- [ ] Un `syncToken` scaduto (410) innesca un full sync senza duplicare i blocchi
- [ ] Google irraggiungibile: le prenotazioni continuano a funzionare, la coda recupera
- [ ] Due esecuzioni simultanee del cron: la seconda esce per lock, nessun duplicato
- [ ] Un evento Google che si sovrappone a una prenotazione pagata **non la annulla mai**
- [ ] Il JSON del service account non compare in nessun log

---

## Release 1.0 — Prodotto

**Obiettivo:** pacchetto vendibile.

### Contenuto

| Area | Cosa |
|---|---|
| Rifinitura | Revisione responsive completa, accessibilità tastiera, contrasto, `aria-label` sul calendario |
| Messaggi | Revisione di tutti i testi di errore in linguaggio non tecnico |
| Prestazioni | Profilo query di ogni pagina, minificazione CSS/JS, header di cache sugli asset |
| Sicurezza | Revisione finale: CSRF, escape, upload, header, gestione segreti |
| Installer | Prova su almeno 3 hosting condivisi diversi, gestione Nginx |
| Migrazioni | `Migrations.php` con versionamento schema |
| Documentazione | Manuale utente con immagini, guida Google passo passo, guida PayPal, FAQ |
| Packaging | Script di packaging con esclusioni (SPECIFICHE §3.4), ZIP distribuibile, procedura di aggiornamento, licenza |

### Criteri di accettazione

- [ ] Installazione completa su 3 hosting condivisi differenti
- [ ] Configurazione completa in meno di 30 minuti da parte di un utente non tecnico, cronometrata
- [ ] Pagina frontend sotto i 250 KB, immagini escluse
- [ ] Nessun errore o notice in PHP 8.2 e 8.3 con `error_reporting(E_ALL)`
- [ ] Nessun file oltre 500 righe
- [ ] Aggiornamento da 0.5 a 1.0 senza perdita di dati
- [ ] Manuale utente completo
- [ ] Il pacchetto distribuito non contiene `docs/`, `README.md`, `CHANGELOG.md`, `TODO.md`, `.git/`, `.gitkeep`

---

## Dopo la 1.0

Non esiste una roadmap post-1.0, ed è una scelta deliberata.

Ogni richiesta successiva passa dalla regola del README. Le candidate già discusse sono registrate in `TODO.md` nella sezione **Valutate e respinte**, con la motivazione — così tra due anni nessuno riproporrà una funzione già scartata senza sapere perché lo era stata.

Le sole due voci attualmente in valutazione aperta sono la **tassa di soggiorno** e la **modalità widget/embed**. Vedi `TODO.md`.
