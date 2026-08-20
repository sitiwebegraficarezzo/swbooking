# Changelog

Tutte le modifiche rilevanti di SW Booking.
Formato basato su [Keep a Changelog](https://keepachangelog.com/it/1.1.0/), versionamento [SemVer](https://semver.org/lang/it/).

---

## [0.1.2] — 2026-08-20

**Un calendario Google per appartamento** — correzione.

`apartments.gcal_id` esisteva in tabella dalla migrazione 001, ma era **escluso dal `$fillable`**: il pannello non avrebbe potuto salvarlo nemmeno mostrandolo. E `calendarioPer()` ripiegava su `gcal_calendar_id` globale, facendo confluire tutte le prenotazioni in un unico calendario.

Ora: **credenziali globali, calendario per unità**. Il campo è nella scheda di ogni appartamento con lo stato accanto (`● Configurato` / `⚠ Non configurato`), e l'elenco ha una colonna che li riassume.

*Nessun calendario di riserva.* Un'unità senza identificativo viene saltata: la prenotazione resta valida, l'errore finisce in `gcal_error`, il pannello lo segnala. Prima quelle prenotazioni finivano nel calendario generale — un calendario misto che nessuno aveva chiesto.

*`isUsable()` non richiede più il calendario:* verificava anche `gcal_calendar_id`, e senza quello la sincronizzazione restava spenta per tutti. Ora un'unità incompleta non ne spegne altre.

*Rimosso il campo globale dalle Impostazioni*, sostituito da una nota che indica dove trovarlo. La chiave resta nel seed della migrazione 005, inerte: rimuoverla richiederebbe una migrazione per un valore che nessuno legge.

*Nessuna modifica al database:* lo schema resta alla 009. `AvailabilityService` e `PricingService` non toccati.

---

## [0.1.1] — 2026-08-19

**Il prezzo base non copre più un buco di listino** — correzione a `CoverageService`.

`gapsForApartment()` restituiva un elenco vuoto quando l'appartamento aveva `base_price` maggiore di zero. Era sbagliato: confondeva *"l'appartamento è vendibile"* con *"il listino è completo"*, e nascondeva proprio il caso che serve vedere — agosto venduto a tariffa di bassa stagione perché nessuno ha impostato il periodo.

Ora il controllo verifica solo tariffe attive e chiusure. Una data senza nessuna delle due viene segnalata, qualunque sia il prezzo base.

*Resta esclusivamente informativo:* `gapsForApartment()` è chiamata in un punto solo e il risultato va alla vista. `PricingService` non è stato toccato — un'unità con prezzo base continua a vendere quelle notti a quell'importo.

*Nessuna modifica al database:* lo schema resta alla migrazione 009.

**Percorso di aggiornamento nell'installer.** `alreadyInstalled()` restituiva `false` quando c'erano migrazioni pendenti: con `config.php` presente e schema indietro, l'installer sarebbe ripartito dal primo passo chiedendo di nuovo le credenziali e sovrascrivendo una configurazione corretta.

`install.php` riconosce ora tre situazioni: installazione, **aggiornamento**, niente da fare. L'aggiornamento applica solo le migrazioni mancanti e non tocca dati, credenziali né impostazioni.

---

## [Non rilasciato] — Release 0.1 "Fondamenta"

### Fatto

**Gruppi di prezzo, chiusure e forma del calendario** (2026-08-13) — migrazione 009, `CoverageService`, `BlockedController`, `RatesController` riscritto.

*Un prezzo, più periodi.* `rates.group_id` tiene insieme le righe che condividono lo stesso importo: si scrive una volta e vale per tutti i suoi intervalli. **Ogni periodo resta una riga come prima**, e `PricingService` non è stato toccato — riceve tariffe, non sa da quale schermata siano state scritte. È la prova che la separazione regge.

*Chiusure con voce di menu propria.* Vivono in `blocked_periods`, che `AvailabilityService` legge già fra le fonti di occupazione. **Nessun prezzo zero:** funzionerebbe per sbaglio, ma confonderebbe *"non lo vendo"* con *"non ho ancora deciso il prezzo"*, e il controllo sui buchi non saprebbe più distinguerli. Chiude anche una rotta che rispondeva 500.

*Le date si scrivono come giorni chiusi*, estremi compresi: la conversione all'estremo finale escluso avviene nel controller, in un punto solo.

*`CoverageService`: periodi senza prezzo.* Segnala gli intervalli senza tariffa né chiusura, da oggi a un anno. **Solo informativo:** non impedisce di salvare, pubblicare, mostrare il calendario o prenotare. Un periodo chiuso non viene segnalato, perché chi chiude ha già deciso.

*Finestra di modifica dinamica*, ricalcolata a ogni richiesta: un limite fisso diventerebbe sbagliato il giorno dopo.

*Calendario a griglia configurabile.* Tre mesi affiancati su schermo largo, uno su telefono, entrambi modificabili dal pannello entro limiti sensati (oltre tre righe il calendario supera l'altezza dello schermo; oltre quattro colonne le celle scendono sotto la dimensione minima toccabile). Le frecce avanzano di un blocco intero. Ruotando il telefono si ridisegna senza ricaricare i dati.

*Preventivo sotto il calendario*, non a fianco: con tre mesi affiancati una colonna laterale comprimerebbe il calendario fino a renderlo inutilizzabile.


**Audit dell'installazione** (2026-08-13) — verifica completa su venti punti, tre correzioni.

*README obsoleto:* diceva ancora "Versione corrente: 0.0 (documentazione — sviluppo non ancora iniziato)". Ora riporta 0.1.0, lo schema alla versione 8, cosa funziona e cosa manca.

*Estensione `gd` non più richiesta:* era fra i requisiti ma non viene usata da nessuna riga di codice — serviva alle immagini, che il progetto non gestisce. Chiederla faceva credere che mancasse qualcosa.

*`booking_hold_minutes` mancava dal seed* (migrazione 008). `BookingService` la legge da quando esiste il form di prenotazione: `getInt()` restituiva il valore predefinito e tutto funzionava, ma l'impostazione non era modificabile né visibile. Migrazione nuova invece di correggere la 001, che è già stata eseguita su installazioni reali.

*Simulazione dello schema riuscita:* 8 tabelle, 16 indici, chiavi esterne e `ON DELETE CASCADE` verificati; la sequenza 002→008 si applica correttamente su un database partito dalla 001.


**Cron di manutenzione** (2026-08-12) — `cron.php`, chiave di esecuzione (migrazione 007), riquadro nel pannello.

*Non duplica nulla.* Chiama `BookingService::expireStale()`, che già scade le prenotazioni e avvisa i clienti, e `Log::purge()`. Nel file non compaiono `expires_at`, `'expired'` né assegnazioni di stato: la regola vive dove viveva già.

*Eseguibile da riga di comando o via HTTP.* Molti hosting condivisi offrono solo la seconda: un indirizzo pubblico che opera sul database non può restare aperto, quindi serve una **chiave generata a caso all'installazione**. Da CLI non è richiesta — chi ha la shell ha già accesso a tutto, e chiederla sarebbe un ostacolo senza protezione.

*Confronto con `hash_equals`:* un confronto normale impiega tempi diversi secondo quanti caratteri combaciano, e quella differenza permette di indovinare la chiave un carattere alla volta.

*L'indirizzo completo è mostrato in Impostazioni → Generale*, altrimenti la chiave resterebbe introvabile.

*Nessun HTML:* `Content-Type: text/plain` e poche righe, così il messaggio del cron è leggibile nella posta di sistema. **Codice di uscita `1` in caso di errore** — un cron che restituisce sempre `0` non permette di accorgersi di un guasto.

*Le due operazioni sono indipendenti:* un errore nella scadenza non impedisce la pulizia del registro.

*Il cron resta facoltativo.* Senza, le date sono comunque corrette — le query di disponibilità escludono le `pending` oltre il termine, marcate o no. Cambia solo quando gli stati in tabella si allineano.


**Email automatiche** (2026-08-12) — `Mailer` nel Core, `MailService`, modello unico HTML+testo, migrazione 006.

*Quattro eventi, otto messaggi:* prenotazione creata, pagamento confermato, scadenza e annullamento — **cliente e gestore per ciascuno**. Su scadenza e annullamento l'avviso al gestore serve come conferma scritta: le date sono tornate vendibili senza che nessuno abbia deciso nulla, e se l'ospite si fa vivo dopo il termine occorre sapere di quale prenotazione parlava.

*Con il bonifico, il messaggio al cliente contiene coordinate, importo, causale e termine.* È l'unico momento in cui riceve le istruzioni per pagare: cercarle altrove non deve servire.

*Un guasto della posta non tocca nulla.* Nessun metodo solleva eccezioni e chi li chiama non ne legge l'esito — la stessa regola già applicata a Google Calendar. Verificato: con il server di posta fermo la prenotazione viene creata regolarmente.

*Ogni messaggio parte una volta sola.* Nuova colonna `mails_sent` con l'elenco dei tipi già inviati. **Il marcatore segue l'esito dell'invio al cliente**, così un tentativo fallito viene ripetuto invece di essere dato per fatto.

Compromesso accettato: se fallisce solo il messaggio all'ospite, al secondo tentativo il gestore ne riceve due. Le due email partono a pochi millisecondi di distanza dallo stesso server — o fallisce il servizio e non parte nulla, o è un problema del destinatario e ne fallisce una sola. Un avviso in più al gestore vale meno di un cliente senza conferma.

*`expireStale()` restituisce ora gli identificativi.* Faceva un `UPDATE` di massa e tornava un conteggio: non sapeva **quali** prenotazioni fossero scadute, quindi non poteva avvisarne i clienti.

*`View::capture()` reso pubblico:* comporre il corpo di un messaggio è la stessa operazione che disegnare una pagina, con una destinazione diversa. L'alternativa — costruire HTML dentro il servizio — avrebbe violato il controllo che vieta marcatura nei Service.

*Un solo modello per tutti i messaggi:* cinque file quasi identici si sarebbero disallineati alla prima modifica del piè di pagina. Tabelle e stili in linea, 600 px, versione testuale sempre presente — quest'ultima non per cortesia, ma perché molti filtri antispam trattano peggio i messaggi di solo HTML.

*Niente SMTP:* `mail()` di PHP, già configurata su ogni hosting condiviso. Un client SMTP arriverà con la 0.3 senza cambiare la firma di `send()`.

*Nessuna credenziale nei messaggi né nei log:* verificato che `paypal_secret`, `gcal_service_account`, `private_key` e password non compaiano nei modelli né nel servizio. Il destinatario non finisce nel registro: è un dato personale, e sapere che un invio è fallito basta a intervenire.


**Annullamento e rimozione dell'evento Google** (2026-08-11) — `GoogleClient::deleteEvent()`, `GoogleCalendarService::removeBooking()`, aggancio in `cancel()`, pulsante bidirezionale nel pannello.

*L'annullamento non dipende da Google.* L'evento viene rimosso **prima** di annullare — finché la prenotazione è confermata, quell'evento ha ancora senso — ma se la rimozione fallisce l'annullamento procede lo stesso. Rifiutarlo perché Google non risponde lascerebbe occupate delle date che il proprietario ha già deciso di liberare.

*L'esito torna come avviso, non come errore:* l'operazione richiesta è riuscita, resta solo un appuntamento da togliere.

*`gcal_event_id` non viene azzerato quando la rimozione fallisce.* Senza, il pulsante per riprovare non saprebbe più quale evento eliminare, e resterebbe un appuntamento fantasma per sempre.

*`404` e `410` sono successi.* Google li usa per «non esiste» e «già eliminato»: in entrambi i casi il risultato voluto è raggiunto. Trattarli come errori costringerebbe a riprovare all'infinito una cancellazione già avvenuta, magari fatta a mano dal telefono.

*`chiamaStato()` accanto a `chiama()`:* DELETE risponde con un corpo vuoto, che il metodo esistente avrebbe letto come risposta non valida restituendo `null` anche a operazione riuscita.

*Il doppio annullamento non richiama Google.* Una prenotazione già `cancelled` esce subito.

*Un pulsante, due direzioni:* crea l'evento mancante su una prenotazione confermata, lo rimuove da una non più viva. Nella colonna Google compare lo stato **`evento da rimuovere`** quando resta un residuo.

*Sincronizzazione ancora solo in scrittura:* nessuna lettura di eventi da Google, `AvailabilityService` invariato.


**Google Calendar** (2026-08-11) — `GoogleClient`, `GoogleCalendarService`, scheda impostazioni, colonna e pulsante nel pannello, migrazione 005.

*`bookings.gcal_event_id` esisteva già* dallo schema iniziale, e `gcal_service_account` era già fra le chiavi cifrate. La migrazione 005 aggiunge `gcal_synced_at` e `gcal_error` — senza, il pannello non potrebbe dire *perché* un evento manca, e si riproverebbe alla cieca.

*Nessuna dipendenza:* JWT firmato con `openssl_sign`, chiamate con cURL. La libreria ufficiale porterebbe l'intero ecosistema Google per firmare un token e fare una POST (§1.1).

*Account di servizio invece di OAuth:* niente giro di autorizzazione nel browser, niente token di aggiornamento da rinnovare. Si condivide il calendario con l'indirizzo dell'account e funziona.

*Google non decide la disponibilità.* Il servizio **scrive** e non legge mai: `AvailabilityService` e `CalendarBuilder` non nominano Google, e il client non ha metodi per leggere eventi. Se fosse il contrario, una connessione lenta deciderebbe cosa è vendibile.

*Il pagamento vale più della sincronizzazione.* `syncBooking()` non solleva mai eccezioni e il suo esito non viene nemmeno letto da `confirmPayment()`: una prenotazione pagata che non compare su Google è un fastidio, una prenotazione persa perché Google non rispondeva sarebbe un danno. L'errore finisce in `gcal_error` e nel registro, con un pulsante per riprovare.

*Un solo punto di aggancio:* `confirmPayment()`, dove passano **entrambi** i percorsi — conferma manuale del bonifico e conferma automatica di PayPal.

*Evento di giornata intera.* Inventare «dalle 15:00 alle 10:00» riempirebbe il calendario di orari falsi. Google vuole `start.date`/`end.date` con la fine esclusa: **la stessa convenzione del nostro `checkout`**, quindi le date passano senza conversione.

*Errori tradotti in azioni:* «403 Forbidden» diventa «condividi il calendario con l'indirizzo dell'account di servizio, con permesso di modifica».

*Non provato contro il servizio reale:* il container non raggiunge Google. Struttura delle chiamate e gestione degli esiti sono verificate su dati simulati — serve una prova reale prima del rilascio, annotata nel TODO.


**Revisione del flusso di capture PayPal** (2026-08-11) — corretta un'incoerenza fra codice e documentazione.

*`getOrder()` era scritto ma non veniva mai chiamato.* Il metodo esisteva, documentato come verifica preventiva, mentre `captureOrder()` incassava subito e confrontava importo e valuta **dopo**. Un ordine manomesso veniva quindi addebitato, e solo allora rifiutato: il cliente vedeva il pagamento riuscire e la prenotazione non confermata, con un rimborso da fare a mano.

La sequenza è ora: appartenenza dell'ordine → `getOrder()` → stato `APPROVED` → confronto di importo e valuta → **solo allora** `captureOrder()` → verifica dell'incasso → conferma. Verificato che in ogni caso di rifiuto — importo errato, valuta diversa, ordine non approvato, prenotazione scaduta o annullata, ordine altrui — `captureOrder` **non viene chiamato**.

*Il confronto resta anche dopo l'incasso*, perché ciò che conta è quanto è stato davvero addebitato. Se fallisce lì, il denaro è già partito: il caso è registrato come errore e richiede una persona.

*Riconosciuto l'ordine già `COMPLETED` su PayPal.* È ridondante rispetto alla guardia su `paypal_capture_id`, ma copre il caso in cui l'incasso sia avvenuto senza che noi l'avessimo registrato.

*Valuta dell'SDK non più fissa a EUR.* Il codice ISO viaggia in `data-swb-currency-code`, distinto dal simbolo (`€`) usato per la lettura umana. Chi configura una valuta diversa non carica più un SDK che non corrisponde alla prenotazione.


**Pagamento PayPal** (2026-08-09) — `PayPalClient`, `PaymentService`, endpoint `paypal.create` e `paypal.capture`, checkout nell'embed, credenziali nel pannello, migrazione 004.

*Nessuna dipendenza.* Orders v2 via cURL: l'SDK ufficiale porterebbe decine di pacchetti per tre chiamate HTTP, e il progetto non ha un gestore di dipendenze (§1.1).

*Il ritorno del browser non è una prova.* Il cliente che torna da PayPal dimostra solo di esserci passato — chiunque può costruire quella richiesta. La conferma arriva **solo** dalla risposta di PayPal alla chiamata fatta dal server, e solo se dice `COMPLETED`.

*L'importo non arriva mai dal browser.* Viene letto dalla prenotazione salvata e confrontato con quanto PayPal dichiara di aver incassato, **importo e valuta**. Se non coincidono: rifiutato, `payment_status = failed`, anomalia registrata.

*Un pagamento si elabora una volta sola.* Con `paypal_capture_id` già presente la richiesta è riconosciuta come ripetuta e non chiama PayPal. L'ordine deve inoltre essere quello aperto per quella prenotazione: un identificativo altrui non conferma nulla.

*La conferma passa da `confirmPayment()`*, che possiede già le regole su cosa sia confermabile: scadute e annullate vengono rifiutate anche a pagamento avvenuto — e quel caso è registrato come **errore**, perché del denaro è stato ricevuto e serve una persona.

*Il metodo non compare se non è utilizzabile.* Attivo non basta: senza `paypal_client_id` e `paypal_secret` il selettore non lo mostra, perché porterebbe il cliente a una pagina di errore. Stessa regola per il bonifico senza IBAN. Con un metodo solo, il selettore sparisce.

*Il segreto non viene mai rimostrato* nel pannello: si riscrive solo compilando il campo, e un invio a vuoto non lo cancella. È già fra le chiavi cifrate di `Setting`.

*Il flusso bonifico non è stato toccato:* `deadlineFor()`, `confirmPayment()` e la scadenza a 3 giorni sono invariati.

*Non provato contro il servizio reale:* il container non ha accesso alla rete PayPal. Struttura delle chiamate e lettura delle risposte sono verificate su dati simulati — **serve una prova in sandbox prima del rilascio**, annotata nel TODO.


**Scadenza automatica del bonifico** (2026-08-09) — termine di 3 giorni, `confirmPayment()`, `BookingsController` ed elenco nel pannello.

*Un solo campo, un solo significato.* `expires_at` risponde sempre alla stessa domanda — *fino a quando questa prenotazione tiene occupate le date* — e cambia solo la durata: **3 giorni** per il bonifico, riserva breve per il resto. I due termini non coesistono mai, perché quando l'ospite sceglie il bonifico la riserva breve ha già esaurito il suo scopo; un secondo campo distinguerebbe due cose che non si incontrano (§1.15). La regola vive in un punto solo: `deadlineFor()`.

*`expireStale()` non è stata modificata.* La sua query era già corretta: il termine giusto viene scritto alla creazione, e il cleanup non deve distinguere i metodi. Nessuna duplicazione di logica.

*PayPal non riceve i 3 giorni.* Un pagamento in linea riesce o fallisce subito; tenere le date per tre giorni significherebbe regalarle a chi ha solo aperto la pagina.

*`confirmPayment()` è l'unica via al pagamento registrato* — nessun accredito bancario arriva in tempo reale al software. Porta a `confirmed` / `deposit_paid` e azzera il termine.

*Una prenotazione scaduta non si conferma.* Le sue date sono già tornate libere e potrebbero essere state vendute: confermarla creerebbe la doppia prenotazione che il resto del codice impedisce. Il controllo verifica anche il **termine**, non solo lo stato registrato: una prenotazione può essere scaduta di fatto senza che nessuno l'abbia marcata, e in quel caso viene marcata sul momento.

*Nuovo `BookingsController` e voce di menu "Prenotazioni".* L'elenco mostra data della richiesta, scadenza del pagamento e stato, con filtro e azioni solo sulle righe ancora in attesa. All'apertura applica le scadenze e dice quante ne ha trovate.

*Nuova impostazione `payment_bank_days`* (predefinito 3) nel gruppo `payment`.

*Non dipende da un cron*, e un cron potrà aggiungersi senza modifiche: chiamerebbe lo stesso `expireStale()`.


**Prenotazione** (2026-08-09) — `Booking` model, `BookingService`, endpoint `book`, form nell'embed, migrazione 003. **Terza autorità del progetto.**

*Migrazione 003: nome e cognome separati.* Con un campo unico, rivolgersi all'ospite per nome o ordinare per cognome richiederebbe di indovinare dove finisce l'uno — operazione che sbaglia su ogni cognome composto. `migration_001` è rimasta intatta: le installazioni nuove eseguono 001→002→003 e arrivano allo stesso schema (§11).

*`AvailabilityService` ha finalmente la seconda fonte.* `collect()` aggiunge le prenotazioni ai blocchi, ed era il punto previsto dall'architettura fin dalla 0.1: `isRangeAvailable()` e `getBusyDates()` non sono cambiati di una riga. Ogni intervallo dichiara ora la propria origine in `type` (`blocked` o `booked`), come annotato nel TODO da luglio.

*Il server non si fida di nulla.* Dal browser arrivano solo date, ospiti e recapiti. Importi e notti sono ricalcolati da `PricingService`; un `total` inviato nella richiesta viene ignorato. Le regole di soggiorno non sono duplicate: `create()` chiama `quote()`, che le possiede già.

*`SELECT … FOR UPDATE` chiude la finestra della doppia prenotazione.* Rileggere la disponibilità non basta: fra lettura e scrittura restano millisecondi in cui una seconda richiesta legge "libero" e scrive. Ora la transazione blocca le righe sovrapposte fino al commit. Verificato: due richieste identiche producono **una sola** prenotazione.

*Le pending scadute non occupano*, anche se il cleanup non le ha ancora marcate: è una condizione nella query, non un dato da aggiornare. Un cron fermo non congela il calendario.

*Codice prenotazione senza `0`, `O`, `1` e `I`*: serve a essere dettato al telefono, e quelle quattro si confondono.

*Trappola antirobot* nel form — un campo invisibile che nessuna persona compila. Chi lo riempie riceve una risposta apparentemente riuscita, così non capisce di essere stato riconosciuto.

*Corretta una violazione durante la scrittura:* `BookingService` usava `Http::ip()`, ma i Service devono restare ignari di HTTP (§1.12). L'indirizzo arriva ora dal controller.

*Non implementati, come previsto:* nessun pagamento, nessuna email, nessuna sincronizzazione. Il metodo di pagamento viene registrato ma nessun flusso è attivo.


**Calendario pubblico e preventivo** (2026-08-09) — `api.php`, `ApiController`, `embed.js`, calendario e preventivo nell'embed. **Il percorso date disponibili → selezione periodo → preventivo funziona.**

*Le API non esistevano.* `api.php`, le azioni `calendar` e `quote` sono state scritte in questo blocco: la documentazione le prevedeva, il codice no.

*`api.php` non usa `Router`.* Il router legge `r` e su rotta non servibile chiama `Http::abort()`, che stampa **HTML**: per un endpoint sarebbe la risposta sbagliata, perché chi chiama si aspetta JSON anche sugli errori. Il dispatch è in `api.php`, su lista chiusa, e ogni uscita passa da `Http::ok()` o `Http::fail()`. Nessuna modifica al Core.

*Corretto un bug nell'embed:* la view usava percorsi relativi (`assets/css/embed.css`, `api.php`) che si sarebbero rotti, perché l'embed è incluso da una pagina in un'altra cartella. Ora usa l'indirizzo assoluto di `site_url`, con ripiego sulla richiesta in corso se manca.

*Il JavaScript non calcola nulla.* Il totale arriva sempre da `quote`: replicare le regole di prezzo nel browser significherebbe averne due versioni, e quella modificabile dall'utente sarebbe quella. Vanilla, zero dipendenze, 569 righe.

*Regole di selezione.* Arrivo solo su `free`. Partenza valida se tutte le notti intermedie sono libere **e** il minimo è rispettato — il giorno di partenza non è una notte, quindi può cadere su una data occupata da altri. È ciò che permette di uscire il giorno in cui un altro entra.

*Corretta un'incoerenza in `API.md`:* diceva che lo stato `checkout` è *"selezionabile come check-in"*. È il contrario — è il primo giorno di un'occupazione, quindi valido solo come **partenza**. Il codice era già corretto, la documentazione no.

*`quote` interroga prima `AvailabilityService`*, poi `PricingService`: le due autorità restano indipendenti ed è il controller ad accostarle. Nessuno dei due servizi è stato modificato.

*Isolamento dal sito ospite.* Ogni regola CSS è contenuta sotto `.swb-embed`, tutti i selettori hanno prefisso `swb-`, celle da 40 px minimi e navigazione da 44 px. Verificato: zero selettori senza prefisso.


**Impostazioni** (2026-08-09) — `SettingsController`, vista a tre schede. **Risolto l'errore 500 del menu: ogni voce del pannello ora apre una pagina funzionante.**

*Tre schede, tre salvataggi indipendenti.* Generale (nome struttura, posta pubblica e dell'amministratore, telefono, fuso, formato date, valuta), Prenotazioni (minimo e massimo notti, preavviso, finestra, caparra predefinita), Pagamenti (bonifico on/off, coordinate bancarie, PayPal on/off). Salvare i dati bancari non richiede di ricompilare il fuso orario.

*Nessuna impostazione nuova.* Tutte e venti le chiavi gestite esistono già nel seed della migrazione: il pannello espone ciò che c'è. Verificato automaticamente confrontando le chiavi scritte dal controller con quelle del seed.

*Il gruppo di appartenenza conta.* `Setting::set()` vuole il gruppo assegnato nel seed; scriverne uno diverso creerebbe la stessa chiave classificata in due modi, e la scheda non la ritroverebbe più. `groupOf()` è l'unico punto che lo decide.

*Con il bonifico attivo, IBAN e intestatario diventano obbligatori.* Un metodo di pagamento annunciato senza le coordinate per usarlo lascerebbe il cliente davanti a una schermata vuota. L'IBAN è verificato nella forma — due lettere di paese, due cifre di controllo, poi 11-30 caratteri — non nell'esistenza: gli spazi vengono rimossi automaticamente, perché è così che si copia dall'home banking.

*Una caparra in percentuale non può superare il 100%.* `PricingService` la ridurrebbe comunque al totale, ma un valore impossibile va rifiutato dove viene scritto.

*Scheda Pagamenti anticipata alla 0.1.* Era prevista per la 0.2 con il flusso di prenotazione, ma configurare i dati bancari non lo richiede. Attivare PayPal oggi non ha effetto sul frontend, e l'interfaccia lo dice invece di lasciarlo intuire.

*Scheda Aspetto rimandata:* i colori del calendario non hanno ancora un calendario pubblico che li usi.


**CRUD Tariffe** (2026-08-09) — `RatesController`, due view, migrazione 002, filtro `is_active` nel modello.

*Operazioni.* Elenco per appartamento con schede di selezione, creazione, modifica, sospensione, eliminazione. Ogni scrittura passa da `requirePost()` e conserva l'appartamento nel redirect.

*Nuova colonna `rates.is_active`*, aggiunta con **migrazione 002** e non modificando la 001: una migrazione già eseguita su un'installazione reale non si riscrive (§11). Idempotente tramite `columnExists()`, perché `ADD COLUMN IF NOT EXISTS` non esiste su MySQL 5.7.

*Il filtro vive nel modello, non nel servizio.* `Rate::forRange()` e `Rate::minFuturePriceByApartment()` restituiscono solo le tariffe attive; `forApartment()` le elenca tutte perché alimenta il pannello. `PricingService` **non è stato toccato**: filtrare righe è del Model, decidere quale vince resta suo (§1.14).

*Le sovrapposizioni non si vietano.* Il progetto le risolve per precedenza, e vietarle renderebbe impossibile "Agosto 90 €" con dentro "Ferragosto 150 €". Dopo il salvataggio, se la tariffa non prevale su tutte le proprie notti, un avviso dice quante notti e quale tariffa vince. L'avviso **interroga** `PricingService::nightlyPrices()` invece di ricalcolare la regola: chi decide resta l'unico proprietario di quella domanda (§1.15).

*Validazione date.* Fine non precedente all'inizio (possono coincidere: una notte sola è legittima), date passate ammesse per conservare lo storico. `date_end` resta **inclusivo**, e il form lo spiega.

*`min_nights` a zero significa "nessun minimo proprio"* e viene salvato come `NULL`, perché è così che `PricingService` distingue "la tariffa non si esprime" da "la tariffa dice zero".

**Corretto un bug in `InstallController`** — chiamava `Validator::passes()` in tre punti, ma quel metodo non esiste nel progetto (fu deliberatamente escluso). Sarebbe stato un errore fatale ai passi 3, 4 e 5 dell'installazione. Sostituito con `!$v->fails()`.

**Rimosse due rotte non servibili** — `rates.duplicate` e `rates.calendar` puntavano a metodi inesistenti: il router avrebbe risposto 500 invece di 404. Torneranno con le rispettive funzioni.


**Soggiorno minimo per appartamento** (2026-08-08) — `min_nights` esposto nel modulo e nell'elenco.

Il campo esisteva già in tabella e `PricingService` lo leggeva, ma l'amministratore non poteva modificarlo: restava al predefinito del database. Ora è configurabile per unità, con **valore proposto 3** sui nuovi appartamenti — il caso frequente delle strutture ricettive brevi, che chi accetta anche una notte abbassa.

*Limite superiore 255*, non una soglia inventata: è il tetto di `TINYINT UNSIGNED`, oltre il quale il database troncherebbe il valore in silenzio. Meglio rifiutarlo con un messaggio.

*`PricingService` non è stato toccato.* Continua a leggere `min_nights` dall'appartamento e a comporlo secondo `max(globale, tariffa ?? appartamento)` (§6.2): il modulo scrive il valore dell'unità, la regola di composizione resta di chi la possiede. Il suggerimento nel form lo dice, perché una tariffa stagionale può allentare quel minimo oltre che irrigidirlo.

*Aggiunta la colonna "Min. notti" nell'elenco*, per vedere il valore senza aprire la scheda.


**CRUD Appartamenti** (2026-08-08) — `ApartmentsController`, due view, estensione di `admin.css`. Prima schermata di gestione del pannello.

*Operazioni.* Elenco, creazione, modifica, attivazione/disattivazione, ordinamento, eliminazione. Ogni scrittura passa da `requirePost()` (POST + token CSRF) e termina con un redirect e un messaggio: ricaricare la pagina non ripete l'operazione.

*Lo slug.* `resolveSlug()` compone due pezzi che esistevano già e che da soli non bastavano: `H::slug()` normalizza ma non conosce il database, `Apartment::slugExists()` verifica ma non risolve il conflitto. Vuoto → generato dal nome; scritto a mano → normalizzato comunque; occupato → suffisso numerico progressivo. La composizione sta nel controller perché è lui a conoscere l'intento dell'utente. Verificato su accenti, apostrofi, simboli, spazi multipli e quattro omonimi consecutivi.

*L'identificativo è in evidenza.* L'elenco mostra l'id di ogni unità e la riga di `include` pronta da copiare: è il contratto con l'embed (§3.6), e cercarlo nel database non sarebbe accettabile.

*Nuova rotta* `apartments.toggle`: l'attivazione mancava nella mappa. Le altre cinque erano già previste.

*Un prezzo base a zero* è segnalato in rosso come "non impostato" già nell'elenco: è la condizione che rende l'unità non prenotabile.

*Campi non ancora esposti.* `min_nights`, `cleaning_fee`, `deposit_type`, `deposit_value`, `checkin_from`, `checkout_until` restano ai valori predefiniti della tabella. `PricingService` li legge già; vanno aggiunti al modulo prima che il preventivo sia pubblico. Annotato in `TODO.md`.

*Eliminazione.* Sempre consentita nella 0.1 (prenotazioni non ne esistono), con rimozione a cascata di prezzi e blocchi dichiarata nella conferma. Il rifiuto per appartamenti prenotati arriva in 0.2 con il modello `Booking`.


**Embed, niente immagini, pagamenti separati** (2026-07-25) — tre decisioni di prodotto che ridefiniscono il frontend e lo schema.

*Immagini rimosse dal sistema.* SW Booking non gestisce immagini in nessuna release: le foto le fornisce il sito che incorpora l'embed. Rimossa la colonna `image` da `apartments` (schema e fillable), il controllo "senza immagine" dalla dashboard, la cartella `/uploads/apartments` dai requisiti, la cartella `uploads/` dal pacchetto. Tolta del tutto, non lasciata inerte: è una funzione cancellata, non futura. Chiusa la voce "immagini multiple" del TODO.

*Embed per singolo appartamento (SPECIFICHE §3.6).* Canale primario del frontend: `<?php $swBookingApartment = 1; include 'embed.php'; ?>`. Stampa il frammento del solo appartamento indicato — niente iframe, niente dipendenze imposte all'ospite, niente elenco degli altri. Isolamento CSS col prefisso `swb-`, non con un confine di documento. Creati `embed.php`, `EmbedController`, la view `front/embed` e `embed.css`. Nella 0.1 è contratto e contenitore; il rendering vivo arriva con gli endpoint 0.2. Chiusa la voce "widget/embed" del TODO, aperta con iframe.

*Pagamenti: tre assi di stato indipendenti.* Lo schema `bookings` separa `status` (`pending|confirmed|cancelled|expired`), `payment_method` (`paypal|bank_transfer|null`) e `payment_status` (`pending|deposit_paid|paid|failed`). Il bonifico è supportato dalla 0.2: nasce `pending`, l'amministratore conferma a mano. PayPal (0.4) salta lo stato intermedio. `payment_status` usa `pending` (non `unpaid`) e `failed` (non `refunded`: niente rimborsi automatici). Aggiunte le impostazioni del gruppo `payment` al seed. Caparra mantenuta: `deposit_paid` conservato.

*Documentazione allineata:* SPECIFICHE §3.6, DATABASE §3.4 + §7, UI.md (embed + flusso bonifico), ROADMAP (0.1/0.2/0.4), TODO (voci 3-4 chiuse, vincoli 0.2).

---

**Struttura del progetto** (2026-07-23) — 31 cartelle, 7 `.htaccess`, 27 `index.html` di protezione, `.gitignore`. Nessun file PHP.

**`app/bootstrap.php`** (2026-07-23) — requisito PHP, tre costanti globali, autoloader PSR-4, handler di emergenza. 248 righe.

**`config.example.php`** (2026-07-23) — riferimento delle otto voci di configurazione, con istruzioni per la compilazione manuale nel caso di root non scrivibile. 178 righe.

**Installer completo** (2026-07-24) — `Migrations`, `Environment`, `InstallController`, 8 view, `install.css`, `install.php`. **Il software è ora installabile da una cartella vuota.**

### `Migrations` nel Core, anticipata dalla 1.0

Era prevista per la 1.0, ma ha un chiamante reale adesso — l'installer — quindi anticiparla non viola §1.9: sarebbe stato codice per il futuro il contrario. Beneficio: creazione della v1 e aggiornamenti futuri passano dallo stesso meccanismo dal primo giorno.

**La transazione non protegge il DDL.** MySQL fa commit implicito su ogni `CREATE`: se la quinta tabella fallisce, le prime quattro restano. La protezione vera è l'**idempotenza** — `IF NOT EXISTS` e `INSERT IGNORE` — che rende sicuro rieseguire una migrazione interrotta. Documentato invece di lasciar credere che la transazione basti.

### `Environment` estratto: duplicazione eliminata

`InstallController::checkRequirements()` e `DashboardService::storage()` verificavano entrambi le stesse cartelle scrivibili, con messaggi diversi (§1.8). Estratto `Environment` nel Core: due chiamanti reali, elimina una duplicazione concreta, supera §1.10. L'installer elenca tutto e blocca; la dashboard segnala solo ciò che si è rotto dopo.

### L'installer è la sola eccezione al divieto di SQL nei controller

`InstallController` prova la connessione con `Db::query('SELECT 1')` e crea lo schema con `Migrations`. Deve toccare il database direttamente perché è ciò che sta installando: i Model non esistono finché lo schema non c'è. Eccezione dichiarata in §10 e annotata nel codice, non una svista.

### Deciso scrivendo l'installer

- **Non estende `Controller`:** `Controller::render()` compone il contesto leggendo `Setting`, che nei primi tre passi non esiste. Usa `View` con un contesto proprio ridotto.
- **Il passo non è uno stato salvato.** Ogni passo verifica di nuovo le proprie condizioni: ricaricare o tornare indietro non rompe nulla, non c'è una macchina a stati da mantenere coerente.
- **La connessione si prova prima di salvare.** Un `config.php` con credenziali sbagliate lascerebbe il sito e l'installer bloccati.
- **La password non è mai conservata in chiaro**, nemmeno in sessione durante l'installazione: solo l'impronta.
- **Ripiego "root non scrivibile":** se `config.php` non può essere scritto, l'ultima pagina ne mostra il contenuto da caricare via FTP.
- **Autoeliminazione**, con avviso persistente in dashboard se fallisce. Rifiuta di reinstallare su un sito già attivo.

### Verifica del `.htaccess`

Confermato che `install.php` **non** è tra i file bloccati (lo sono `config.php`, `config.example.php`, `.md`, `.log`, `.gitkeep`). Il software è raggiungibile per l'installazione.

**Primo ciclo verticale** (2026-07-23) — `AuthController`, `DashboardController`, `admin/login.php`, `admin/index.php`, due layout, tre view, `admin.css`. **Esiste il primo flusso completo che attraversa tutti i livelli.**

Il software è ora **avviabile**, non ancora **utilizzabile**: manca l'installer, e la configurazione iniziale richiede di eseguire lo schema SQL a mano e di inserire le credenziali da riga di comando. È architettura verificabile, non ancora un prodotto installabile.

Percorso completo: `bootstrap` → `Config` → `Db` → `Setting` → `Session` → `Auth` → `View` → risposta HTTP.

### Deciso scrivendo il ciclo di accesso

- **`login()` è un metodo solo per GET e POST.** La pagina è una, e separarli richiederebbe due rotte per una schermata con tre campi.
- **Il messaggio di errore dipende dall'esito, non dalla causa.** "Utente inesistente" e "password errata" ricevono la stessa risposta: distinguerle rivelerebbe quali nomi utente esistono. `LoginResult::TooManyAttempts` e `NotConfigured` hanno invece messaggi propri, perché indicano cosa fare.
- **`admin/login.php` è un punto di ingresso separato dal router.** È l'unica pagina del pannello che non richiede una sessione autenticata: tenerla fuori evita di dover prevedere un'eccezione nella mappa delle rotte.
- **Due layout, non uno con un flag.** `auth` non ha menu né barra: chi non è autenticato non deve vedere nulla della struttura interna.
- **La dashboard non ha contatori.** Mostra lo stato di preparazione, e con configurazione completa mostra "Tutto pronto" — zero avvisi è l'informazione più preziosa della schermata.

### Bootstrap non è nel pacchetto

Le specifiche lo prevedono servito localmente, ma è un file di terze parti da scaricare. `admin.css` è **autosufficiente** per accesso e dashboard: se Bootstrap viene aggiunto si sovrappone senza conflitti, grazie al prefisso `swb-` su ogni classe propria.

### Controlli di release: tutti a zero

```
Core autosufficiente          0
SQL nei controller            0
HTML nei service              0
Redirect nei model            0
Service che conoscono HTTP    0
File oltre 500 righe          0
Marcatori TODO/FIXME          0
```

**`app/Controllers/Controller.php`** (2026-07-23) — 174 righe. **Inizio del livello applicativo.**

### Moratoria sui principi

Da qui in avanti **non si introducono nuovi principi architetturali** salvo che emerga un problema davvero nuovo. I sedici esistenti sono nati quasi tutti scrivendo codice reale, non a tavolino, ed è il motivo per cui reggono — ma ogni principio aggiuntivo aumenta il costo cognitivo, e un documento che nessuno finisce di leggere non protegge nulla.

La fase è cambiata: fino a `DashboardService` si costruiva l'architettura, da `Controller` si costruisce l'applicazione.

### Nuovi controlli di release

Cinque verifiche eseguibili con un comando, aggiunte alle tre esistenti:

```bash
grep -rn "Db::\|SELECT\|{{" app/Controllers/     # 0 — nessun SQL nei controller
grep -rn "<\|echo " app/Services/                # 0 — nessun HTML nei service
grep -rn "Http::\|header(" app/Models/           # 0 — nessun redirect nei model
grep -rn "Http::\|Session::\|\$_POST" app/Services/  # 0 — i service ignorano HTTP
```

L'ultimo è il più importante: se un Service resta ignaro di HTTP, lo stesso codice serve il pannello, l'API pubblica e un domani un'importazione da riga di comando. È la verifica che l'intera stratificazione ha funzionato. **Tutti e quattro danno 0.**

### Deciso scrivendo Controller

- **Il contesto comune si compone qui.** `View` non legge `Setting`, quindi `siteName`, `currency`, `dateFormat`, `flashes`, `csrfField` arrivano da `Controller::context()`, una volta sola. È la risposta alla domanda lasciata aperta scrivendo `H`: dove si legge `currency_symbol` senza rendere impure le funzioni di formattazione.
- **`$requiresAuth` invece di una classe `AdminController`.** Verificato nel costruttore, quindi prima di qualunque metodo. Un booleano evita otto ripetizioni senza aggiungere un livello di ereditarietà per una riga (§1.10).
- **`requirePost()` verifica metodo e token insieme.** Dimenticarne uno dei due è l'errore più facile da commettere e il più difficile da notare.
- **I messaggi flash sono consumati alla prima pagina che li mostra.** Un messaggio che sopravvive a più pagine confonde.

**`app/Services/DashboardService.php`** (2026-07-23) — 283 righe. **I quattro servizi della 0.1 sono completi.**

### §1.15 riscritto nella forma generale: ogni regola di business ha un proprietario unico

Il principio "autorità o compositore" era la conseguenza, non la causa. La formulazione generale è: **per ogni domanda che il dominio pone esiste una sola classe che risponde** — non "una che la implementa bene", ma "una che la conosce".

| Domanda | Proprietario |
|---|---|
| *Questa data è utilizzabile?* | `AvailabilityService` |
| *Quanto costa questa notte?* | `PricingService` |
| *Questa prenotazione è accettabile?* | `BookingService` (0.2) |
| *Come si rappresenta il calendario?* | `CalendarBuilder` |
| *La configurazione è completa?* | `DashboardService` |

Documentate anche **due zone grigie**, perché non diventino precedenti:

- **Traduzione di protocollo.** `CalendarBuilder` trasforma "notte assente dai prezzi" in `closed`: non decide *perché* non sia vendibile, traduce il contratto interno in quello esterno dell'API.
- **Domanda propria di un compositore.** `DashboardService` possiede *"la configurazione è completa?"*: è una regola di prodotto, non del dominio prenotazioni, e non ha altro posto naturale.

### La dashboard della 0.1 non ha contatori

Il software è appena installato e non esistono prenotazioni: quattro zeri occuperebbero il posto migliore della pagina senza informare nessuno. La domanda di chi apre il pannello è **"posso andare online?"**.

La dashboard è quindi un controllo di preparazione — `install.php` presente, appartamenti senza prezzo o senza immagine, cartelle non scrivibili, impostazioni mancanti, errori recenti — ordinato per urgenza. **Zero avvisi = pronto a vendere.**

I quattro contatori arrivano in 0.2 insieme alle prenotazioni. `UI.md` e `ROADMAP.md` aggiornati.

### Deciso scrivendo DashboardService

- **"Senza prezzo" non viene dedotto.** `PricingService::minPriceByApartment()` restituisce i minimi solo per le unità vendibili: la differenza con quelle attive è l'elenco di chi non lo è. La regola su cosa renda vendibile un appartamento resta di chi la possiede.
- **`Log::countRecentErrors()` aggiunto**, perché il servizio non può interrogare la tabella `logs`: appartiene a `Log`. Restituisce zero se la tabella non risponde — un guasto del registro non deve impedire di aprire il pannello, che è il posto da cui lo si diagnostica.

**`app/Services/CalendarBuilder.php`** (2026-07-23) — 124 righe. **I tre servizi della 0.1 sono completi.**

### Nuovo principio §1.15 — Un Service è un'autorità oppure un compositore, mai entrambi

| Service | Ruolo |
|---|---|
| `AvailabilityService`, `PricingService` | autorità |
| `CalendarBuilder`, `DashboardService` | compositori |
| `BookingService` (0.2) | autorità |

Un'autorità possiede una domanda del dominio ed è l'unico posto in cui riceve risposta. Un compositore non decide nulla: chiede viste già definitive e le accosta.

Verificabile: **in un compositore non compare mai un `if` su un valore di dominio.** Se ce n'è uno, o quella condizione appartiene a un'autorità, o il compositore ne è diventato una di nascosto.

### `AvailabilityService` esteso: `getDateStates()`

`API.md` prevede cinque stati per il calendario, ma `past` e `closed` non avevano un proprietario. Calcolarli in `CalendarBuilder` avrebbe significato dedurre — `if (H::isPast($data))`, `if ($data > $limiteFinestra)` — cioè creare un secondo luogo in cui si stabilisce se una data è vendibile.

*"Non si vende nel passato"* e *"non si vende oltre diciotto mesi"* sono regole di prenotabilità quanto *"non si vende una notte occupata"*: appartengono all'autorità. `getDateStates()` restituisce la vista definitiva, e chi la riceve non deve sapere che cosa siano `booking_advance_days` o `booking_window_days`.

### Verifiche su CalendarBuilder

| Controllo | Esito |
|---|---|
| Model interrogati | 0 |
| `Db::` / SQL | 0 |
| `Setting::` | 0 |
| Iterazioni sull'intervallo | **1** |
| Deduzioni di dominio | 0 (le due occorrenze sono nei commenti che le vietano) |

**Unica composizione ammessa:** una notte senza prezzo non è prenotabile → `closed`. Non è una regola nuova, è la definizione dell'uscita di `nightlyPrices()`. Uno stato già assegnato da `AvailabilityService` ha comunque la precedenza.

**`app/Services/PricingService.php`** (2026-07-23) — 367 righe, 3 metodi pubblici. **Seconda autorità completata.**

### Modifica alla regola del minimo notti

`SPECIFICHE.md` §6.2 diceva: *"vale il più restrittivo tra tariffa, appartamento e globale"*, cioè il massimo dei tre. Implementato invece l'**override**: una tariffa che dichiara un minimo sostituisce quello dell'appartamento, e il minimo globale resta un pavimento.

| | Appartamento | Tariffa | Regola vecchia | Regola nuova |
|---|---|---|---|---|
| A | 2 notti | 7 notti | 7 | 7 |
| B | 3 notti | 2 notti | **3** | **2** |

Il caso B è la ragione: con il massimo, un gestore che scrive "sotto Natale accetto anche 2 notti" non verrebbe ascoltato, e non esisterebbe modo di allentare la regola generale su un periodo. Un minimo dichiarato su una tariffa è un'eccezione voluta.

### Deciso scrivendo PricingService

- **Le due convenzioni sulle date si traducono in un punto solo**, al passaggio fra `quote()` e `nightlyPrices()`: `H::addDays($checkout, -1)`. Da lì in poi si ragiona solo per notti.
- **`quote()` non verifica la disponibilità.** Prezzo e disponibilità sono autorità distinte che non si conoscono; è il controller a comporre. `API.md` aggiornato.
- **Una notte senza prezzo rende il soggiorno non calcolabile.** `base_price` a zero e nessuna tariffa: la notte non compare, il calendario la mostra non prenotabile, `quote()` rifiuta. Meglio non vendere che vendere a un importo inventato.
- **`nightlyPrices()` serve sia il calendario sia il preventivo**, con una sola query sulle tariffe per l'intero periodo. `quote()` la usa internamente invece di duplicare la risoluzione.
- **Una caparra superiore al totale viene ridotta al totale**: chiedere più del dovuto sarebbe un errore visibile all'ospite nel momento peggiore.

**`app/Services/AvailabilityService.php`** (2026-07-23) — 161 righe, 2 metodi pubblici. **Primo Service del progetto.**

### I tre principi alla prova

| Principio | Verifica | Esito |
|---|---|---|
| §1.13 — il Service non scrive SQL | `Db::` 0, `{{tabella}}` 0, parole SQL 0 | ✔ |
| §1.2 — un solo punto di verità | espressioni di sovrapposizione nel Service: 0 | ✔ |
| §1.14 — i Model non decidono | `isAvailable`/`isFree` nei Model: 0 | ✔ |

Il servizio interroga un solo Model — `BlockedPeriod::overlapping()` — e decide.

### Deciso scrivendo AvailabilityService

- **`collect()` è il solo punto che dichiara cosa occupa una data.** Normalizza le fonti in una forma unica con fine sempre esclusiva. Aggiungere le prenotazioni in 0.2 significa aggiungere una chiamata lì dentro: `isRangeAvailable()` e `getBusyDates()` non cambiano di una riga.
- **`getBusyDates()` restituisce solo le date occupate**, non tutte. Le altre sono libere per esclusione, e trasmetterle gonfierebbe una risposta che copre fino a dodici mesi.
- **Precedenza `busy` su `checkout`**: basta una notte impegnata perché non ci si possa dormire.

### Corretto un errore semantico in `UI.md`

`UI.md` descriveva il **giorno di check-out** come cella a metà, *"occupato per chi vuole dormirci, libero per chi vuole arrivare"*. È sbagliato in entrambe le metà: se una prenotazione occupa le notti 10-11-12, il 13 è completamente libero.

Lo stato "solo partenza" riguarda il **primo giorno** di un'occupazione: la notte del 10 è occupata, ma il 10 resta valido come giorno di uscita per chi è arrivato prima. È questo che raddoppia l'occupazione in alta stagione — poter *uscire* il giorno in cui un altro *entra*.

L'errore era nelle specifiche da prima della stesura del codice ed è emerso solo implementando la classe.

**`app/Models/BlockedPeriod.php`** (2026-07-23) — 124 righe, 2 metodi. **I quattro Model della 0.1 sono completi.**

### Nuovo principio §1.14 — Un Model prepara i dati, non prende decisioni

Un Model può filtrare, ordinare e aggregare i dati della propria entità; non può trasformarli in una decisione di business. `ORDER BY priority DESC` sì, `MIN(price)` sì, `COUNT(*)` sì; *"quale tariffa vince?"*, *"qual è il prezzo finale?"*, *"è prenotabile?"* no.

È il filo conduttore che collega §1.13 e §1.2. Senza, basta che qualcuno aggiunga un innocuo `return $rates[0]` dentro `Rate` perché il Model diventi il motore di pricing, e nessuno se ne accorgerebbe finché non serve cambiare la regola.

### §1.2 riformulato: filtrare non è decidere

Il principio diceva *"la condizione di sovrapposizione compare in un solo punto, in `AvailabilityService`"*. Scrivendo `BlockedPeriod::overlapping()` — e in prospettiva `Booking::findOverlapping()` — sarebbero stati due punti, e il promemoria 4 li avrebbe chiamati bug.

L'alternativa, spostare le query nel Service, avrebbe rotto la stratificazione: il Service interrogherebbe tabelle di cui non è proprietario.

Il principio riguarda la **decisione**, non l'espressione SQL che la alimenta. I Model filtrano le righe sovrapposte sulla propria tabella; la decisione — che combina blocchi, prenotazioni, stati e scadenze degli hold — resta in un punto solo. La **forma canonica** è ora documentata in §1.2:

```sql
inizio < :fine_richiesta AND fine > :inizio_richiesta
```

### Deciso scrivendo BlockedPeriod

- **Nessun `isAvailable()` né `isFree()`.** `overlapping()` restituisce i blocchi, non un giudizio.
- **`source` e `gcal_event_id` fuori da `$fillable`:** i blocchi manuali usano il valore predefinito della tabella, quelli importati arrivano dalla sincronizzazione (0.5).
- **`date_end` esclusivo**, opposto a `rates.date_end` che è inclusivo. Non è una svista: una tariffa descrive un insieme di notti, un blocco un intervallo di occupazione come una prenotazione. Entrambe le eccezioni sono documentate nell'intestazione dei rispettivi file.

**`app/Models/Rate.php`** (2026-07-23) — 217 righe, 4 metodi. Interroga solo `{{rates}}`.

### Deciso scrivendo Rate

- **`Rate` non decide il prezzo.** Restituisce le tariffe che esistono; quale si applichi, come si combini con il prezzo base, quale minimo di notti ne consegua sono decisioni di `PricingService`. Un metodo che risponda a "qual è il prezzo finale?" sarebbe nel posto sbagliato.
- **`forRange()` ordina secondo la regola di precedenza** (priorità, poi intervallo più breve, poi la più recente) ma non sceglie: presenta le candidate nell'ordine giusto ed è il servizio a decidere. Una sola query per l'intero soggiorno, mai una per notte.
- **`minFuturePriceByApartment()` non confronta con `base_price`:** unirebbe due entità (§1.13). Restituisce una mappa e `PricingService` compone.
- **`duplicateTo()` con un solo `INSERT` a più righe.** Atomico per costruzione; un ciclo interrotto a metà lascerebbe alcuni appartamenti con la tariffa e altri senza. L'appartamento di origine è escluso, altrimenti nascerebbero due periodi identici in conflitto.
- **`date_end` inclusivo** ricordato nell'intestazione: è l'unica eccezione dello schema e la fonte più probabile di errori a distanza di mesi.

### §1.13 precisato: il criterio è la responsabilità, non il `JOIN`

La regola non vieta i `JOIN` — vieta di mescolare concetti di dominio diversi. `apartments` con una propria tabella di traduzioni, o `rates` con un proprio storico, restano dentro la stessa responsabilità e sarebbero legittimi. `apartments` con `rates` no.

Senza questa precisazione, fra due anni qualcuno leggerebbe "mai un `JOIN`" e si complicherebbe la vita per nulla.

**`app/Models/Apartment.php`** (2026-07-23) — 190 righe, 5 metodi. Primo file del progetto che parla di prenotazioni.

### Nuovo principio §1.13 — Un Model conosce solo la propria tabella

`Apartment` interroga `apartments` e nient'altro. Niente `availability()`, niente `quote()`, nessun `JOIN`: coinvolgono altre tabelle e altre regole, e appartengono ai Service. È §1.12 applicato al livello successivo.

**Conseguenza concreta sulla 0.1.** `UI.md` prevede "da € 90/notte" in prima pagina, che è il minimo fra tariffe future e prezzo base: con un `JOIN` starebbe in un Model che sconfina. La composizione avviene invece in `PricingService`, che chiede gli attivi ad `Apartment` (solo `apartments`) e i minimi a `Rate` (solo `rates`) e unisce in PHP. Due query invece di una, differenza di prestazioni nulla su venti appartamenti.

### Deciso scrivendo Apartment

- **`reorder()` in una sola query con `CASE`**, non un ciclo di `UPDATE`. Atomica per costruzione, quindi non serve una transazione — e le transazioni appartengono ai Service (§10), che per gli appartamenti nella 0.1 non esiste. Un ciclo interrotto a metà lascerebbe un ordine incoerente.
- **`findBySlug()` restituisce null per gli appartamenti disattivati.** Dal frontend un'unità non attiva non esiste; mostrarla porterebbe a un calendario prenotabile per qualcosa che non è in vendita. Il pannello carica per identificativo.
- **`slugExists()` con esclusione**, perché in modifica un appartamento non deve risultare in conflitto con sé stesso. `Model::exists()` non prevede l'esclusione di una riga.
- **`gcal_*` fuori da `$fillable`:** li gestirà la sincronizzazione in 0.5 (§1.9).
- **`nextSortOrder()`**: i nuovi appartamenti vanno in fondo, così chi ha già sistemato l'ordine non se lo vede sconvolto da un inserimento.

### Refactoring finale del Core: `Setting` da `Models/` a `Core/`

`App` e `Auth` la usavano, quindi il Core dipendeva da Models: una dipendenza **ad U** — `Core → Models → Core` — che rendeva impossibile ragionare sui livelli.

`Setting` non è un'entità del dominio: non estende `Model`, usa direttamente `Db`, è una cache statica, cifra i valori riservati. Rappresenta la configurazione del programma, non appartamenti o tariffe. Passa il test dell'officina: un gestionale di magazzino avrebbe impostazioni identiche e non cambierebbe una riga della classe.

La stratificazione risultante:

```
Controllers  →  Services  →  Models  →  Core
                                         ↑  non risale mai
```

**§1.12 riformulato in due enunciati.** Il primo si verifica con un comando, il secondo richiede giudizio:

1. *Nessuna classe di `app/Core/` può importare una classe di `app/Models/`, `app/Services/` o `app/Controllers/`* — `grep -rn "use SWB\\(Models|Services|Controllers)" app/Core/` deve dare 0.
2. *Nessuna classe di `app/Core/` deve contenere una parola del dominio* — copre ciò che il comando non vede, come un ipotetico `Http::bookingId()` che non importerebbe nulla ma violerebbe il confine.

Verifica eseguita: **0 riferimenti a `SWB\Models` in tutto il Core.**

**`app/Core/Auth.php`** (280 righe) e **`app/Core/LoginResult.php`** (58 righe) (2026-07-23) — **Core chiuso: 13 file, nessuna dipendenza non risolta.**

### Deciso scrivendo Auth

- **`attempt()` restituisce `LoginResult`, non un booleano.** Il controller deve poter distinguere "credenziali errate" da "troppi tentativi" per mostrare il messaggio giusto. Enum e non costanti: permette il `match` esaustivo, così un caso aggiunto in futuro segnala subito i punti da aggiornare. L'enum non contiene i messaggi — appartengono all'interfaccia.
- **`BadCredentials` è un caso solo.** Distinguere nome utente errato da password errata rivelerebbe se un nome utente esiste.
- **`NotConfigured`** copre l'installazione interrotta a metà: senza, l'utente proverebbe all'infinito una password che non esiste.
- **Il blocco per tentativi viene prima della verifica.** Al contrario un attacco continuerebbe a provare password mentre il blocco è nominalmente attivo.
- **Un accesso riuscito cancella i tentativi di quell'indirizzo.** Chi ha appena dimostrato di conoscere la password non resta bloccato per gli errori di battitura precedenti.
- **Il nome utente si confronta con `hash_equals()`** come la password, per non rivelare sui tempi di risposta quanti caratteri coincidono.
- **`password_needs_rehash()` durante l'accesso**, l'unico momento in cui la password è in chiaro.
- **Identificativo di sessione e token CSRF rigenerati sia all'accesso sia all'uscita.**

**Test dell'officina superato:** zero parole di dominio in `Auth`; legge solo `admin_username`, `admin_password_hash`, `session_timeout`; usa solo la tabella `login_attempts`.

### Modificato

- **`View::execute()`** — parametri `$__file`/`$__data` rinominati in `$templateFile`/`$context`: `EXTR_SKIP` protegge già le variabili locali, e il doppio trattino basso costava leggibilità senza aggiungere sicurezza. Aggiunta una nota che `extract()` è l'unico costrutto implicito del progetto e il primo candidato da eliminare in un futuro ripensamento delle viste.

**`app/Core/View.php`** (169 righe) e **`app/Core/Exceptions.php`** (73 righe) (2026-07-23).

### Deciso scrivendo View

- **`View` non legge `Setting`.** Sarebbe comodo per evitare `H::money($price, $currency)` in ogni template, ma è la strada per cui la classe diventa un contenitore di logica applicativa. Il contesto lo compone la classe base `Controller`, una volta sola: `currency`, `dateFormat`, `siteName`. `View` riceve solo dati e non sa da dove vengano.
- **Nessun `View::money()` né `View::date()`.** Dopo qualche versione diventerebbero `View::time()`, `View::phone()`, `View::translate()`, e la classe smetterebbe di avere una responsabilità sola.
- **`partial()` non eredita il contesto del chiamante.** Un frammento riceve solo le variabili che gli vengono passate: una dipendenza implicita è impossibile da seguire quando lo stesso frammento viene riusato altrove.
- **Buffer svuotato prima di propagare un errore.** Senza, la pagina di errore comparirebbe dopo l'HTML già prodotto dal template interrotto a metà.
- **`extract()` con `EXTR_SKIP`** e variabili interne con doppio trattino basso: una chiave del contesto non può sovrascrivere il percorso del file.

### Dipendenza mancante trovata: `Exceptions.php`

`Config`, `Router` e `Db` usavano già `ConfigException` e `DbException`, ma il file non era mai stato scritto: era previsto in §3.2 ed è sfuggito. Aggiunto con `ConfigException`, `DbException`, `ViewException` — solo quelle usate oggi, le altre nasceranno con il codice che le solleva (§1.9).

**Caricato esplicitamente da `bootstrap.php`**, non dall'autoloader: PSR-4 cerca un file per classe e non può risolvere tre classi in un file solo.

**`app/Core/Validator.php`** (2026-07-23) — validazione pura, 495 righe, 18 metodi pubblici.

### Deciso scrivendo Validator

- **Purezza verificata:** zero riferimenti a `Http`, `Session`, `Db`, `Config`, `Log`, `Setting`; zero superglobali; zero parole di dominio. Usa solo `H`, che è a sua volta pura.
- **`Validator::make($data, $labels)`** invece di `new Validator(...)`: permette di concatenare senza parentesi aggiuntive. Le etichette stanno nel costruttore e non su ogni regola.
- **Un campo con un errore viene saltato dalle regole successive.** Senza, un indirizzo vuoto produrrebbe due messaggi per un solo problema.
- **Un campo vuoto supera tutte le regole tranne `required()`.** È `required()` a decidere se un campo può mancare.
- **`addFailure()`** permette al chiamante di registrare errori che `Validator` non può conoscere — l'unicità di uno slug, per esempio. È il modo in cui la validazione di dominio resta fuori dal Core pur confluendo in un unico elenco.
- **`passes()` rimosso**: complemento esatto di `fails()`, nessun chiamante reale. Il file era uscito a 502 righe, due oltre il limite.
- **Messaggi in italiano dentro la classe**, non in `Lang/`: leggere la lingua richiederebbe `Setting` e comprometterebbe la purezza. Si sposteranno quando arriverà il multilingua, senza toccare le regole.

### Nuova regola: ammissione a `H`

> Un nuovo metodo entra in `H` solo se è usato da **almeno due punti** del progetto, oppure se elimina una duplicazione concreta già presente.

`H` è la classe che tende a diventare una discarica — `parseMoney()`, `bytes()`, `phone()`, `uuid()`, ognuno piccolo e "comodo". Il criterio è più stretto di quello generale sui metodi (§10, almeno *un* chiamante) proprio perché `H` non ha un dominio che ne limiti la crescita.

**`app/Core/H.php`** (2026-07-23) — funzioni pure di date, formato e testo, 305 righe, 11 metodi.

### Deciso scrivendo H

- **Purezza totale, verificata:** zero riferimenti a `Config`, `Setting`, `Session`, `Http`, `Db`, `Log`; zero accessi a superglobali, disco o database.
- **`money()` e `formatDate()` ricevono valuta e formato come argomenti**, con i default del prodotto (`€`, `d/m/Y`). Leggerli da `Setting` avrebbe reso `H` impura. Chi deve rispettare la configurazione li passa; se nelle view risultasse ripetitivo, l'aggancio si farà in `View`.
- **`H::t()` non implementata:** leggerebbe la lingua da `Setting`. Le traduzioni vivranno in `Lang/` e le useranno le view.
- **`H::random()` non implementata:** serve a `BookingService::generateCode()`, che è della 0.2 (§1.9).
- **Nessun alias globale `e()`:** le convenzioni escludono le funzioni globali. Nelle view si scrive `H::e($x)`. §5 corretta.
- **`slug()` non usa `iconv`:** dipende dalla localizzazione del sistema e su alcuni hosting elimina il carattere accentato invece di trasformarlo. La mappa di sostituzione è esplicita.
- **`monthGrid()` restituisce righe sempre complete** da lunedì a domenica, riempite con i giorni dei mesi adiacenti: una griglia irregolare costringerebbe la vista a gestire celle vuote, che diventano errori di allineamento.

### Nuovo principio §1.12 — Il Core non conosce il dominio

Nessuna classe di `app/Core/` contiene una parola del dominio delle prenotazioni. Il criterio pratico: **l'intera cartella deve poter essere copiata in un gestionale di officine senza modificare una riga.**

**Violazione trovata e corretta:** `Log::writeToDb()` estraeva `$context['booking_id']` per popolare la colonna `logs.booking_id`. Colonna e campo sono diventati `ref_id`: comportamento identico, e dalla 0.5 servirà anche agli eventi Google, che prenotazioni non sono. `DATABASE.md` aggiornato con la motivazione.

**`app/Core/Http.php`** (329 righe) e **`app/Core/Session.php`** (196 righe) (2026-07-23) — **il Core è chiuso per la 0.1: nessuna dipendenza non risolta nel progetto.**

### Deciso scrivendo Http

- **`Http` diviso in `Http` + `Session`.** Il file unico era uscito a 515 righe, oltre il limite di §10. La divisione non è però una questione di conteggio: sono due cicli di vita diversi. Un parametro esiste per la durata di una richiesta; un messaggio temporaneo o un token CSRF attraversano un reindirizzamento. Applicando §1.11, *"gestisce la richiesta **e** conserva lo stato fra le richieste"* contiene una "e". **Era la proposta originale, respinta in fase di scomposizione di `App` con la motivazione che la sessione appartenesse a `Http`: la motivazione era sbagliata e il conteggio righe lo ha dimostrato.** `Session` dipende da `Http`, mai il contrario.
- **`Http::date()` non esiste.** Validare una data richiede la stessa logica che vivrà in `H::validDate()`: duplicarla violerebbe §1.8. Le date si leggono con `Http::str()` e si validano con `Validator`. §5 corretta.
- **`Http::userAgent()` rimosso**: nessun chiamante nella 0.1, `bookings` registra `ip_address` e non lo user agent. Applicazione della regola sul CRUD per completezza.
- **`Http::ip()` ignora gli header inoltrati.** Sono falsificabili, e il blocco per tentativi ripetuti del login si baserebbe su un valore che l'attaccante controlla.
- **`Http::redirect()` accetta solo percorsi interni**, con controllo su `//` iniziale e su a capo: altrimenti sarebbe un reindirizzamento aperto e un vettore di header injection.
- **`Http::abort()` scrive HTML in linea.** È il secondo dei due soli punti con marcatura in linea, insieme a `Config::fail()`: è chiamato dall'handler delle eccezioni, e passare da `View` significherebbe rischiare un ciclo se il rendering fallisce. §5 corretta, dove `Config::fail()` era indicato come punto unico.
- **`Http::float()` accetta la virgola decimale**: un utente italiano scrive "120,50" e non deve vedersi rifiutare il valore.

**Core da 10 a 11 classi.**

**`app/Core/Log.php`** (2026-07-23) — registro su file e tabella, 434 righe, 5 metodi pubblici, 9 privati.

### Deciso prima di scrivere Log

- **Nessun metodo rilancia.** Zero `throw` nella classe. Cartella non scrivibile, database assente, tabella non ancora creata: si degrada sulla destinazione che funziona, in ultima istanza `error_log()` di PHP. Chiude il vincolo registrato consegnando `Db`.
- **Filtro dei segreti ricorsivo e su sottostringa.** `smtp_password`, `SMTP_PASS` e `paypal_client_secret` ricadono tutte nell'elenco senza doverle prevedere una per una. Cinque livelli di profondità, perché le risposte delle API esterne hanno strutture annidate.
- **`booking_id` dal contesto finisce nella colonna dedicata**, così il pannello collega l'errore alla prenotazione senza analizzare il JSON.
- **Messaggio ridotto a una riga sola** e troncato a 500 caratteri come la colonna: una riga di registro con a capo non è più analizzabile con `grep`.
- **Purge probabilistico 1 su 200** finché il cron non esiste (0.5), poi rete di sicurezza per chi non ha il cron disponibile.
- **Scrivibilità della cartella verificata una volta per richiesta**, non a ogni riga.

**`app/Models/Setting.php`** (2026-07-23) — impostazioni con cache statica e cifratura interna, 403 righe, 8 metodi pubblici, 5 privati.

### Deciso prima di scrivere Setting

- **`Setting` non estende `Model`.** `settings` ha come chiave primaria `setting_key` e non una colonna `id`: nessuno degli otto metodi ereditati sarebbe utilizzabile, e le operazioni che servono sono un UPSERT e una lettura totale che `Model` non genera. §5 corretta, dove era stato scritto il contrario.
- **La cifratura è interamente interna.** Nessun `setEncrypted()`, nessun `decrypt()` pubblico, nessun flag dal chiamante: `Setting::set('smtp_pass', $x)` e `Setting::get('smtp_pass')`, e chi chiama non sa che avviene.
- **Due fonti per decidere cosa cifrare.** In scrittura la costante privata `ENCRYPTED_KEYS`, in lettura il campo `is_encrypted` della riga. La sola dipendenza dal metadata aveva un buco: un'installazione fatta in 0.1 e aggiornata alla 0.3 non ha la riga `smtp_pass`, che nascerebbe con `is_encrypted = 0` e la password finirebbe in chiaro senza alcuna segnalazione.
- **AES-256-CBC con HMAC-SHA256** e chiavi distinte per cifratura e autenticazione derivate da `app_salt`. Senza HMAC un valore alterato nel database verrebbe decifrato in dati arbitrari; il confronto usa `hash_equals()`.
- **Due query in tutto**, indipendentemente da quante impostazioni si leggono. `group()` filtra la cache invece di interrogare di nuovo.
- **Una decifratura fallita non restituisce spazzatura.** Registra un warning e restituisce il default: caratteri illeggibili finirebbero in una connessione SMTP o in una chiamata API.

**`app/Models/Model.php`** (2026-07-23) — base dei Model, 379 righe, 8 metodi pubblici, 4 privati.

### Deciso prima di scrivere Model

- **Otto metodi e nessuno in più.** `find`, `findBy`, `all`, `exists`, `count`, `insert`, `update`, `delete`. Esplicitamente esclusi `save()`, `hydrate()`, `toArray()`, `__get()`, `__set()`, relazioni e Active Record: comodi il primo giorno, opachi per tutti i giorni dopo.
- **`$table` e `$fillable` obbligatorie**, verificate nel costruttore con `LogicException`. `$fillable` è la protezione contro l'assegnazione di massa: i campi non elencati vengono scartati senza segnalazione.
- **Nuova regola in §10: nessun CRUD "per completezza".** Ogni metodo pubblico di un Model deve avere almeno un chiamante reale nella release corrente. Verifica meccanica alla chiusura di ogni release. `exists()` e `count()` sono da riverificare a fine 0.1.
- **`LogicException` nativa invece di una classe dedicata.** Gli errori intercettati — `$fillable` mancante, colonna non valida, ordinamento malformato — sono errori di programmazione, non condizioni di runtime: la semantica di `LogicException` è esatta e non serve una classe nuova (§1.10).
- **`Setting` avrà una doppia interfaccia**, istanza ereditata da `Model` più metodi statici propri, perché le impostazioni vivono in una cache statica (§1.4). Documentato in §5 come caso unico, perché non diventi un precedente.

**`app/Core/Db.php`** (2026-07-23) — accesso al database, 318 righe, 12 metodi pubblici, un solo metodo privato.

### Deciso prima di scrivere Db

- **Placeholder a doppia graffa: `{{bookings}}`.** Con la graffa singola un letterale JSON dentro una query (`WHERE dati = '{stato}'`) verrebbe sostituito silenziosamente; il doppio delimitatore non compare mai in SQL legittimo. Il pattern accetta `[a-z0-9_]`. §10 e `DATABASE.md` §5 aggiornati.
- **`Db` non conosce il dominio.** Nessun `Db::bookingQuery()`, nessun `Db::isAvailable()`, nessuna query. L'unica dipendenza è `Config`, che è infrastruttura e non dominio: la classe è copiabile in un altro progetto senza modifiche.
- **`Db` non usa `Log`.** `Log` scrive nella tabella `logs`, quindi passa da `Db`: se `Db` registrasse i propri errori tramite `Log`, un guasto di connessione produrrebbe ricorsione infinita. `Db` lancia `DbException` con messaggio ripulito e lascia decidere a chi la cattura. Conseguenza per la consegna di `Log`: la scrittura in tabella deve degradare su file senza rilanciare.
- **Ogni query passa da `Db`.** Nessun `$pdo->prepare()` altrove, l'oggetto PDO non è mai esposto. Registrare le query lente, profilare o ritentare dopo una disconnessione sarà una modifica in un punto solo.
- **Le transazioni appartengono ai Service, mai ai Model.** Un Model non sa in quale flusso è inserito, quindi non può decidere quando confermare. Documentato in §10.

**Core — avvio** (2026-07-23) — `App.php` 132 righe, `Config.php` 277, `Router.php` 106, `Routes/front.php` 38, `Routes/admin.php` 70.

### Refactoring: scomposizione di App

`App` aveva raggiunto **452 righe e sei responsabilità** — leggeva la configurazione, la validava, instradava, avviava la sessione, impostava il fuso e registrava gli handler — prima ancora di essere eseguibile. Spezzata all'inizio del progetto invece che fra qualche release a 1.200 righe.

- **`Config`** — proprietaria della configurazione: caricamento da disco (`load()`) o da memoria (`loadFrom()`, per l'installer), validazione in un punto solo, lettura via `Config::get()` e `Config::isDebug()`, arresto con messaggio comprensibile.
- **`Router`** — solo `dispatch()`. Carica la mappa da `app/Routes/{gruppo}.php`.
- **`app/Routes/front.php` e `admin.php`** — le rotte sono dati, non logica. Aggiungere una pagina è una riga in un file di dati; i conflitti in fase di merge spariscono.
- **`App`** — ridotta all'avvio: `boot()` in quattro chiamate, più `registerHandlers()` e `applyTimezone()`. Si legge in meno di un minuto.
- **`App::config()` → `Config::get()`** in tutto il progetto. Fatto ora che il chiamante era uno solo: è il caso da manuale di §1.12.

**Respinta `ConfigValidator`.** Un metodo pubblico, un chiamante: bocciata dalla regola §1.10 appena introdotta. Il codice è finito in `Config`, che possiede un dato proprio ed è chiamata da `App`, dall'installer, da `Db`, da `Log` e da ogni Model.

**Respinte `Session` e `Timezone`.** La sessione appartiene a `Http`, che possiede già il ciclo richiesta/risposta (§5); `Timezone` avrebbe avuto un metodo e un chiamante.

**Core da 8 a 10 classi.** §4 aggiornata con la motivazione: il numero di classi è un consuntivo, non un obiettivo da difendere.

### Nuove regole architetturali

- **§1.10 — Una classe deve guadagnarsi il posto.** Più di un metodo pubblico o un dato proprio; almeno due chiamanti reali oggi, non "in futuro"; un concetto intero comprensibile aprendo solo quel file. Servono tutte e tre. Una classe con un metodo e un chiamante è una funzione travestita.
- **§1.11 — Il nome è il test della responsabilità.** Se descrivere lo scopo di una classe richiede la parola "e" — "carica e valida", "instrada e renderizza" — probabilmente contiene più responsabilità del dovuto. `App` ne richiedeva sei.

Le due regole si controllano a vicenda: §1.7 impedisce i file onnivori, §1.10 impedisce la proliferazione di classi inutili.

### Deciso prima di scrivere il codice

- **`app_salt` non può mai essere vuoto.** Nel file di esempio è una stringa vuota e mai un valore fittizio: un valore di esempio finirebbe in produzione identico su ogni installazione, e cifrare le password SMTP di tutti i clienti con la stessa chiave equivale a non cifrarle. Requisiti: almeno 64 caratteri, solo ASCII stampabili. Non conforme → arresto immediato con messaggio che dice cosa fare.
- **Anche `db_prefix` viene validato** con `/^[a-z0-9_]*$/`. Il prefisso entra nelle query prima del `prepare`, quindi non passa da un prepared statement: un valore malformato non è un errore di sintassi ma SQL arbitrario in ogni query del progetto. Senza questo controllo la convenzione `{tabella}` di §10 aveva una porta aperta sul fianco.
- **Nessun accesso diretto all'array di configurazione.** Si usa `App::config('chiave')`. Non è stata introdotta una classe `Config` separata: la v1.0 ne aveva una e l'avevamo accorpata in `App`, reintrodurla riporterebbe il Core a 9 classi contraddicendo §4. `App` è già il proprietario della configurazione.
- **`App` ha due ingressi distinti:** `boot()` per i front controller (legge `config.php` da disco, poi sessione, fuso, routing) e `configure(array)` per l'installer (riceve la configurazione già in memoria). `boot()` chiama `configure()`, così la validazione vive in un punto solo attraversato da entrambi i percorsi. Serviva perché allo step 3 l'installer deve creare le tabelle — quindi `Db`, quindi il prefisso — ma `config.php` non esiste ancora su disco. Il confine di §5 è stato precisato da "install non tocca `App`" a "install non chiama `App::boot()`".

- **Placeholder `{tabella}` per i nomi tabella nelle query.** `Db` risolve `{bookings}` in `swb_bookings` prima del `prepare`. SQL leggibile e copiabile in phpMyAdmin, prefisso modificabile in un solo punto, nessuna concatenazione. **Il placeholder sostituisce esclusivamente nomi di tabella**: mai colonne, alias, ordinamenti o frammenti, perché non passa da un prepared statement. Gli ordinamenti dinamici si validano contro whitelist. Documentato in `SPECIFICHE.md` §10.
- **Costante di guardia `defined('SWB') || exit;`** in cima a ogni file PHP di `app/`, subito dopo `declare(strict_types=1);`. Documentata in §2.2.
- **Tre costanti globali e non di più:** `SWB`, `SWB_ROOT`, `SWB_VERSION`. I percorsi derivati si compongono da `SWB_ROOT` al punto d'uso. Documentate in §5.
- **`SWB_VERSION` è la fonte unica della versione del codice.** `App::VERSION` è stata eliminata dalle specifiche: erano due copie dello stesso dato e sarebbero divergite. `settings.app_version` resta perché ha significato diverso — la versione con cui il database è allineato — ed è lo scostamento fra le due a innescare le migrazioni. §11 riscritta.
- **Confine fra `bootstrap.php` e `App` chiuso.** §3 e §5 si sovrapponevano su tre voci. Criterio adottato, funzionale e non estetico: `install.php` deve girare su un'installazione vuota, quindi `bootstrap.php` contiene solo ciò che non dipende da `config.php` (requisito PHP, costanti, autoloader, handler di emergenza) e `App` tutto il resto (config, fuso, sessione, handler completo, routing). Documentato in §5.
- **Correzione:** `SWB_ROOT` usa `dirname(__DIR__)` e non `__DIR__`, perché `bootstrap.php` risiede in `app/`.
- **Nuovo principio §1.10:** se una decisione influenza più di 20 file, si prende prima di scrivere il codice.

### Deciso in revisione della struttura

- **`config.example.php` entra nel progetto.** Non fa parte di ciò che l'installer produce, ma serve a capire cosa genera, a dare un riferimento agli sviluppatori e a evitare di aprire il `config.php` reale. Aggiunto all'albero in `SPECIFICHE.md` §3.2. Resta nel pacchetto distribuito perché serve quando la root non è scrivibile e la configurazione va creata a mano.
- **Nessuna cartella creata in anticipo.** `app/Integrations/`, `cron/` e `Views/admin/bookings/` erano state create con la struttura iniziale e sono state rimosse: nasceranno nella release che le usa. Il principio 1.9 di `SPECIFICHE.md` è stato esteso esplicitamente alle cartelle. L'albero in §3.2 riporta ora, per ogni voce, la release che la introduce.
- **`docs/` esclusa dal pacchetto distribuito.** Aggiunto §3.4 con l'elenco vincolante delle esclusioni di packaging, e criterio di accettazione corrispondente in `ROADMAP.md` per la 1.0.
- **`BlockedController` resta separato da `RatesController`.** Il menu utente ha cinque voci, il codice può averne di più: due controller piccoli sono preferibili a uno da 900 righe. Nessuna modifica alla documentazione.
- **Nuova regola di collaborazione:** segnalare invece di decidere. Chi sviluppa si ferma e propone quando trova un punto che può creare problemi fra sei mesi, prima di scrivere il codice. Aggiunta al `README.md` e ai promemoria permanenti del `TODO.md`.

Prossima release. Contenuto e criteri di accettazione in [`docs/ROADMAP.md`](docs/ROADMAP.md).

### Da aggiungere
- Installer guidato a 6 passi con autoeliminazione
- Core: `App`, `Db`, `Http`, `View`, `Auth`, `Validator`, `H`, `Log`
- Schema database completo — 8 tabelle
- Login amministratore con protezione brute force
- Dashboard con 4 indicatori e alert
- Gestione appartamenti con upload immagini
- Gestione prezzi per periodo con duplicazione multipla
- Gestione periodi bloccati
- `AvailabilityService`, `PricingService`, `CalendarBuilder`
- Frontend: home, pagina appartamento, calendario JS con prezzi
- API: `calendar`, `quote`
- Impostazioni: Generale, Prenotazioni, Aspetto, Log

---

## [0.0.0] — 2026-07-23

Documentazione di progetto. Nessun codice.

### Aggiunto
- `README.md` con LA REGOLA e il ciclo di lavoro in 9 passi
- `docs/SPECIFICHE.md` v2.0 — architettura, classi, flussi, sicurezza, convenzioni
- `docs/ROADMAP.md` — release da 0.1 a 1.0 con criteri di accettazione
- `docs/DATABASE.md` — schema completo, query di riferimento, migrazioni
- `docs/API.md` — endpoint interni e integrazioni esterne
- `docs/UI.md` — wireframe e comportamento delle interfacce
- `CHANGELOG.md`, `TODO.md`

### Deciso in revisione (v1.0 → v2.0 delle specifiche)

**Sviluppo per release invece che per sprint.** Sei release invece di dieci sprint. Ogni release è installabile, testabile e potenzialmente vendibile. La 0.2 lo è già per una struttura che lavora con bonifico e conferma telefonica.

**Classi ridotte da 53 a 40, il Core da 17 a 8.** `Request` + `Response` + `Session` + `Csrf` accorpate in `Http`: non erano quattro responsabilità ma una sola — mediare tra HTTP e applicazione — sparpagliata su quattro file. `DateHelper` + `Format` accorpate in `H`. Non si è però adottato un `Core.php` unico: sarebbe un God Object, sfonderebbe le 500 righe entro la 0.3 e finirebbe spezzato male sotto pressione. Motivazione completa in `SPECIFICHE.md` §4.2.

**Tabella `logs` in database.** Nella v1.0 i log stavano solo su file. Un cliente non tecnico non aprirà mai un FTP, ma un pannello "Ultimi errori" lo guarda: per l'assistenza la differenza è enorme. Con tre vincoli: solo `warning` ed `error` in tabella, filtro sui segreti, purge a 30 giorni.

**Email spostate da 1.0 a 0.3, prima di PayPal.** Alla fine della 0.2 esisterebbe una prenotazione che nessuno riceve. PayPal in 0.4 avrebbe comunque bisogno di inviare conferme, e il flusso andrebbe toccato due volte. SMTP è inoltre la parte che più spesso non funziona sugli hosting reali: meglio scoprirlo in 0.3 che a ridosso del rilascio. Il principio "prima il gestionale, poi il pagamento" resta rispettato.

**Menu admin a cinque voci.** I periodi bloccati sono diventati una scheda dentro Prezzi: stessa attività mentale, e un menu che cresce è il primo sintomo di un prodotto che diventa gestionale.

**Dashboard a quattro numeri**, con "Incassi" definito come incassato reale del mese (caparre con pagamento registrato) e non come valore delle prenotazioni ricevute.

**LA REGOLA riformulata.** Da *"Questa funzione rende il software più semplice?"* a due domande rispondibili: *"Serve al 90% dei clienti?"* e *"Il valore giustifica la complessità?"*. Nessuna funzione rende un software più semplice — ogni funzione aggiunge complessità — e una regola impossibile da soddisfare letteralmente viene ignorata dopo tre mesi. Discussione completa nel `README.md`.

**Schema database completo dalla 0.1**, comprese le colonne usate solo dalla 0.4 e dalla 0.5. È l'unica anticipazione ammessa: aggiungere una colonna dopo costa una migrazione e un rischio, averla vuota costa zero.

---

## Formato delle voci future

```markdown
## [0.1.0] — 2026-XX-XX

### Aggiunto
- Funzioni nuove

### Modificato
- Comportamenti cambiati

### Corretto
- Bug risolti

### Rimosso
- Cose eliminate

### Sicurezza
- Correzioni di sicurezza (sezione sempre in evidenza)

### Migrazione
- Cosa fare per aggiornare dalla versione precedente
```

**Regola:** una voce di changelog descrive **cosa cambia per l'utente**, non quali file sono stati toccati. "Corretto il calcolo del minimo notti a cavallo di due periodi tariffari" — non "modificato PricingService.php".
