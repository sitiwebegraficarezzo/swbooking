# TODO

Lavoro aperto, decisioni pendenti, debito tecnico.

**Aggiornato:** 2026-07-23 · **Release corrente:** 0.0 (documentazione) · **Prossima:** 0.1

> Questo file si legge **prima** di riprendere lo sviluppo dopo una pausa.
> Ordine di lettura: `README.md` → `TODO.md` → `ROADMAP.md` (release corrente) → `SPECIFICHE.md` (capitolo interessato).

---

## 🔴 BLOCCANTI — servono prima della 0.1

Sette decisioni. Nessuna blocca l'architettura, tutte incidono sull'implementazione.

### 1. Multilingua frontend
La 0.1 prevede un solo file `Lang/it.php` con struttura pronta per aggiungerne altri.

**Domanda:** serve il selettore di lingua sul frontend fin da subito, o basta che i testi siano esternalizzati per aggiungerlo dopo?

**Contesto:** un B&B che lavora con stranieri lo chiederà quasi certamente. Aggiungerlo dopo significa toccare tutte le view e aggiungere colonne multilingua a `apartments` — cioè una migrazione su installazioni già in produzione. Prevederlo ora nello schema costa poco.

**Proposta:** testi dell'interfaccia esternalizzati dalla 0.1 (già previsto), selettore e contenuti multilingua degli appartamenti valutati come prima voce post-1.0.

---

### 2. Tassa di soggiorno
Non è nell'elenco delle funzioni previste, ma in Italia è quasi universale e compare in ogni preventivo reale.

**Proposta:** campo per appartamento — importo per persona per notte, numero massimo di notti tassabili, esenzione sotto una certa età. Mostrata nel preventivo come "da pagare in loco", **non inclusa** nel totale online e non nel calcolo della caparra.

**Costo:** ~40 righe, 3 colonne in `apartments`, 4 righe nel riquadro preventivo.

**Verifica con LA REGOLA:** serve al 90% dei clienti italiani? Direi di sì. Il valore giustifica la complessità? La complessità è bassa e circoscritta a `PricingService`. **Il mio parere è sì, ma la chiamata è tua.**

---

### 3. Immagini — DECISO: mai gestite dal sistema

**Decisione (2026-07-25):** SW Booking non gestisce immagini in nessuna release. Niente upload, niente campo `image`, niente ridimensionamento, niente cartella `uploads/`. Le foto le fornisce il sito che incorpora l'embed.

La colonna `image` è stata **rimossa** dallo schema (non lasciata inerte): è una funzione cancellata, non futura, e lasciarla mentirebbe sull'intento. La domanda "una o più immagini?" non si pone più.

---

### 4. Embed — DECISO: inclusione PHP, niente iframe

**Decisione (2026-07-25):** l'embed di singolo appartamento si realizza con inclusione PHP, non con iframe:

```php
<?php $swBookingApartment = 1; include '/percorso/booking/embed.php'; ?>
```

Motivi dello scarto dell'iframe: altezza da ricalcolare via JS a ogni cambio, cookie di sessione di terze parti sempre più bloccati, contenuto invisibile ai motori di ricerca. L'inclusione stampa markup nella pagina ospite, che eredita larghezza e contesto; l'isolamento del CSS è affidato al prefisso `swb-`.

L'header `X-Frame-Options: SAMEORIGIN` resta quello previsto: non servendo iframe, non va allentato. Ogni appartamento si incorpora in una pagina diversa, indipendentemente. Vedi SPECIFICHE.md §3.6.

**Stato implementazione:** `embed.php`, `EmbedController`, view e `embed.css` esistono dalla revisione 0.1 come contratto e contenitore. Il rendering vivo (calendario + preventivo + form) arriva con gli endpoint della 0.2.

---

### 5. Percorso di installazione
**Domanda:** il target è l'installazione in sottocartella (`/booking/`) o su sottodominio dedicato?

Incide sulla gestione dei percorsi base, sui link di ritorno al sito principale e sulla configurazione dei cookie di sessione. Le specifiche assumono **sottocartella**.

---

### 6. Cifratura dei segreti
La cifratura AES con chiave in `config.php` protegge da un dump del database (che finisce spesso allegato a un'email di assistenza) ma non da chi legge i file.

**Domanda:** è il livello che intendi, o preferisci il salvataggio in chiaro con una nota esplicita nel manuale?

La seconda opzione è più onesta, più semplice da diagnosticare e non promette più di quello che offre. La prima ha comunque un valore reale nel caso più frequente.

---

### 7. Politica sul minimo notti
Le specifiche scelgono: **vale il minimo notti della tariffa che copre la notte di check-in.**

L'alternativa: **vale il valore più alto tra tutte le notti del soggiorno.**

La prima è più permissiva e si spiega in una frase ("in agosto minimo 7 notti" = "se arrivi in agosto"). La seconda protegge meglio ponti e festività ma produce rifiuti che l'utente percepisce come arbitrari — un soggiorno di 10 notti respinto per il minimo di un ponte che attraversa.

**Domanda:** quale rispecchia il comportamento che ti aspetti?

---

## 🟡 DA DEFINIRE PRIMA DELLA 1.0

- [ ] **Licenza.** Proprietaria? GPL? Commerciale con chiave? Incide sulla distribuzione e va decisa prima del primo cliente pagante.
- [ ] **Politica di aggiornamento.** ZIP manuale o controllo versione automatico? Il secondo richiede un endpoint su un tuo server.
- [ ] **Prezzo e modello di vendita.** Licenza singola, per dominio, canone annuale, o installazione più assistenza?
- [ ] **Cookie e GDPR.** Il software usa solo cookie tecnici (sessione, CSRF, ricordami). Va documentato per il cliente, e va deciso se fornire un testo di informativa pronto.
- [ ] **Contenuti di esempio.** L'installer offre un appartamento demo con tariffe? Aiuta a capire il prodotto ma va poi cancellato: valutare un pulsante "Crea dati di esempio" nelle impostazioni invece che nell'installer.

---

## 🔵 DA VERIFICARE IN FASE DI INSTALLER (release 0.1)

- [ ] **Root non scrivibile.** Su alcuni hosting la cartella di installazione non è scrivibile e `config.php` non può essere generato. L'installer deve rilevarlo e mostrare il contenuto del file da creare a mano via FTP, con pulsante di copia. È il motivo per cui `config.example.php` **resta nel pacchetto distribuito** e non solo nel repository.
- [ ] **Rilevamento Nginx.** `.htaccess` non viene letto: l'installer mostra il blocco di configurazione da inserire nel server block e la dashboard segnala l'esposizione finché non è risolta.

---

## 🟢 FATTO IN QUESTA SESSIONE

- [x] Installer completo: `Migrations`, `Environment`, `InstallController`, 8 view, `install.css`
- [x] La dashboard verifica `install.php` — ora è un controllo reale, non morto

---

## ⚪ DA SCARICARE PRIMA DEL RILASCIO

- [ ] **`assets/css/bootstrap.min.css`** e **`assets/js/bootstrap.bundle.min.js`** — Bootstrap 5, file di terze parti non inclusi nel repository. `admin.css` è autosufficiente per accesso e dashboard; le pagine con tabelle e moduli complessi lo useranno.

---

## 🔴 DA SISTEMARE PRIMA DI CHIUDERE LA 0.1

- [x] ~~La voce "Impostazioni" del menu porta a un errore 500.~~ **Risolto il 09/08:** `SettingsController` e la sua vista esistono, tutte le voci del menu aprono una pagina funzionante.
- [x] ~~Le rotte `blocked` restano non servibili.~~ **Fatto il 13/08:** `BlockedController` e la sua vista esistono, con voce di menu propria.
- [ ] **La rotta `logs` resta non servibile.** Non sono nel menu, quindi non producono link rotti, ma sono raggiungibili via URL e rispondono 500. Va scritto `LogsController`, previsto dalla 0.1.

---

## 🟠 VINCOLI DA RISPETTARE NELLE PROSSIME CONSEGNE

- [ ] **Sei file superano le 500 righe.** La regola §10 è stata sforata progressivamente, senza che nessuna singola consegna la infrangesse in modo evidente: `Migrations` 687, `InstallController` 588, la vista Impostazioni 562, `BookingService` 556, `MailService` 522, `SettingsController` 513. Nessuno è illeggibile, ma il limite esiste proprio per accorgersene prima. **Da valutare prima della 0.2:** `Migrations` si divide per versione, `SettingsController` e la sua vista per scheda, `MailService` separando i testi dalla logica di invio.


- [ ] **Il gruppo si riscrive da capo a ogni salvataggio.** `writeGroup()` cancella i periodi e li reinserisce dentro una transazione: gli identificativi delle righe cambiano ogni volta. Non è un problema oggi — niente vi si riferisce — ma se un domani qualcosa dovesse puntare a una singola riga di `rates`, quel riferimento si romperebbe.
- [ ] **La duplicazione di un gruppo su più appartamenti non c'è.** `Rate::duplicateTo()` esiste e lavora su una riga sola: andrebbe esteso al gruppo. Con dieci appartamenti che condividono lo stesso calendario stagionale resta la funzione con il miglior rapporto valore/costo.

- [ ] **Le email usano `mail()` di PHP.** Funziona su ogni hosting condiviso, ma su alcuni server i messaggi finiscono nello spam per mancanza di SPF/DKIM. La 0.3 aggiungerà un client SMTP: la firma di `Mailer::send()` non cambierà, cambierà solo cosa c'è dentro.
- [ ] **I testi delle email non sono modificabili dal pannello.** Sono nel codice, in italiano. Le impostazioni `mail_subject_customer` e simili restano previste per la 0.3, insieme alla scheda che le espone e al pulsante di invio di prova.
- [ ] **Nessun promemoria prima dell'arrivo.** Sarebbe utile — istruzioni per il check-in il giorno prima — e ora il cron esiste: servirebbe solo un nuovo tipo in `MailService` e una query sulle prenotazioni confermate in arrivo.

- [ ] **Google Calendar non è mai stato provato contro il servizio reale.** Il container non raggiunge `oauth2.googleapis.com`: la firma del JWT, lo scambio con il token e la creazione dell'evento sono verificati solo su dati simulati. **Prima del rilascio serve una prova reale**: account di servizio, calendario condiviso, conferma di una prenotazione, e verifica che l'evento compaia come giornata intera con le date corrette.
- [ ] **La sincronizzazione è solo in scrittura.** Un evento modificato o cancellato a mano su Google non torna indietro, e le date restano occupate in SW Booking — che è il comportamento voluto, perché il database è la fonte della verità. L'importazione da Google (blocchi creati dal proprietario direttamente sul calendario) resta fuori.
- [x] ~~**Nessuna cancellazione dell'evento.**~~ **Fatto l'11/08:** `deleteEvent` è agganciato a `cancel()`, con l'evento conservato per riprovare se Google non risponde.
- [ ] **Nessun aggiornamento dell'evento.** Se le date di una prenotazione confermata vengono modificate dal pannello, l'evento su Google resta con quelle vecchie. Servirebbe `updateEvent`, agganciato alla modifica delle date — che però non esiste ancora nel pannello.

- [ ] **PayPal non è mai stato provato contro il servizio reale.** Il container di sviluppo non ha accesso a `api-m.sandbox.paypal.com`, quindi la struttura delle chiamate e la lettura delle risposte sono verificate solo su dati simulati. **Prima del rilascio va eseguito un pagamento reale in sandbox**: creazione ordine, approvazione, incasso, e verifica che `paypal_capture_id` e `paid_at` finiscano in tabella.
- [ ] **Il saldo non è gestito.** Chi versa la caparra resta `deposit_paid`: la differenza si incassa fuori dal software. Un secondo pagamento in linea richiederebbe un flusso proprio.
- [ ] **Nessun webhook.** Se il cliente chiude il browser fra l'approvazione e l'incasso, l'ordine resta approvato ma non catturato e la prenotazione in attesa: scadrà da sola. Un webhook `CHECKOUT.ORDER.APPROVED` chiuderebbe il caso, ma richiede un endpoint pubblico e la verifica della firma.

- [ ] **0.1 — Esporre nel modulo appartamento i campi che PricingService già legge.** `cleaning_fee`, `deposit_type`, `deposit_value`, `checkin_from`, `checkout_until` esistono in tabella e sono nel `$fillable`, ma il modulo non li mostra: restano ai valori predefiniti (pulizie 0, caparra 30%). Vanno aggiunti **prima** che il preventivo sia visibile al pubblico, altrimenti l'amministratore non può correggere un totale sbagliato. *(`min_nights` è stato esposto l'08/08.)*
- [ ] **0.2 — L'eliminazione di un appartamento con prenotazioni va rifiutata prima del database.** `ON DELETE RESTRICT` la impedisce già, ma produce un errore SQL grezzo invece di un messaggio utile. Il controllo va in `ApartmentsController::delete()` quando esisterà il modello `Booking`; oggi l'eliminazione è sempre consentita perché prenotazioni non ce ne sono.

- [ ] **0.2 — Il `Booking` model e `BookingService` devono rispettare i tre assi di stato indipendenti.** Definiti scrivendo lo schema (2026-07-25): `status` (`pending|confirmed|cancelled|expired`), `payment_method` (`paypal|bank_transfer|null`), `payment_status` (`pending|deposit_paid|paid|failed`). Non collassarli in un unico campo. Flusso bonifico: nasce `pending / bank_transfer / pending`, la conferma manuale dell'amministratore porta a `confirmed / paid`. Vedi DATABASE.md §3.4 e UI.md "Pagamenti".
- [ ] **0.2 — Le impostazioni del bonifico esistono già dalla 0.1** (gruppo `payment` nel seed). La scheda Impostazioni → Pagamenti che le espone va costruita in 0.2; PayPal la estende in 0.4.
- [x] ~~**0.2 — `embed.php` va completato con il rendering vivo.**~~ **Fatto il 09/08 nella 0.1:** calendario, selezione date e preventivo funzionano. Resta il form di prenotazione (0.2), che si innesta su `data-swb-role="form"`.
- [x] ~~**0.2 — Il form di prenotazione nell'embed.**~~ **Fatto il 09/08.** Contratto, `EmbedController`, view e CSS esistono già. Vanno aggiunti: il JavaScript che aggancia `data-swb-role="calendar|quote|form"` agli endpoint, e il form di prenotazione. I punti d'innesto sono già nel markup: il JS si aggancia senza modificare la view.

- [x] ~~**0.2 — `AvailabilityService::collect()` dovrà esporre l'origine dell'occupazione.**~~ **Fatto il 09/08:** ogni intervallo dichiara `type` (`blocked` o `booked`).
- [x] ~~**Cron di pulizia.**~~ **Fatto il 12/08:** `cron.php` chiama `BookingService::expireStale()` e `Log::purge()`. Eseguibile da CLI o via HTTP con chiave.
- [ ] ~~**Le prenotazioni scadono solo quando qualcuno le guarda.**~~ *(sostituita dalla voce sopra)* `expireStale()` è chiamata alla creazione di una prenotazione; finché non esiste un cron (0.5), su un sito senza traffico le riserve restano `pending` oltre il termine. Non blocca il calendario — la query esclude comunque le scadute — ma gli stati in tabella restano imprecisi. Oggi restituisce `[start, end]`; con l'arrivo delle prenotazioni servirà `type => blocked|booking`. Non per `isRangeAvailable()`, ma perché il calendario del pannello mostrerà colori e suggerimenti diversi, e perché un blocco manuale si elimina mentre una prenotazione no. Il formato resta unico: si aggiunge un metadato, e `collect()` resta l'unico punto di composizione.

- [ ] **Verifica a fine 0.1: `Apartment::nextSortOrder()` e `slugExists()` hanno chiamanti reali?** Previsti entrambi in `ApartmentsController::save()`.
- [ ] **Verifica a fine 0.1: `Rate::minFuturePriceByApartment()` ha un chiamante reale?** Previsto in `PricingService`, per il "da € X/notte" della prima pagina. Se la prima pagina non lo mostrasse, il metodo si rimuove.
- [ ] **Verifica a fine 0.1: `Auth::username()` ha un chiamante reale?** Previsto nel layout admin (intestazione del pannello).
- [ ] **Verifica a fine 0.1: `Http::arr()`, `Http::float()`, `Session::regenerate()` hanno chiamanti reali?** Previsti in `RatesController` (duplicazione su più appartamenti), `RatesController` (prezzo), `AuthController` (accesso).
- [ ] **Verifica a fine 0.1: `Model::exists()` e `Model::count()` hanno chiamanti reali?** Previsti in `ApartmentsController` (unicità slug) e `HomeController` (redirect con un solo appartamento attivo). Se non ne hanno, si rimuovono.
- [ ] **Verifica a fine 0.1: `Setting::getFloat()` e `Setting::setMany()` hanno chiamanti reali?** Previsti in `PricingService` (`deposit_value`) e `SettingsController` (salvataggio di una scheda intera).
- [ ] **`ENCRYPTED_KEYS` va estesa a ogni release che introduce un valore riservato:** `smtp_pass` in 0.3, `paypal_secret` in 0.4, `gcal_service_account` in 0.5. Sono già tutte elencate; se ne nascono altre, vanno aggiunte **prima** che l'impostazione sia salvabile dal pannello.

---

## 🟢 DEBITO TECNICO

*(vuoto — nessun codice scritto)*

Ogni voce registrata qui deve avere: **cosa**, **perché è stato accettato**, **quando si paga**.

---

## ⚪ VALUTATE E RESPINTE

Registrate con la motivazione, così tra due anni nessuno ripropone una funzione già scartata senza sapere perché.

| Funzione | Motivazione |
|---|---|
| Tabella `availability` materializzata | Stato derivato che può divergere dalla verità: è il meccanismo con cui nasce l'overbooking. La disponibilità resta calcolata. |
| Webhook PayPal | Il flusso capture server-side è sincrono e conclusivo. I webhook servirebbero per rimborsi e dispute, gestiti dal pannello PayPal. Complessità reale, beneficio marginale. |
| OAuth2 per Google | Richiederebbe una registrazione OAuth per ogni installazione. Il service account risolve in 6 passi. |
| Composer e librerie ufficiali | Spesso non disponibile su hosting condiviso. 15 MB di vendor contro ~1.000 righe scritte da noi. |
| ORM / query builder | 26 classi non giustificano l'indirezione. SQL leggibile nei Model. |
| Dependency Injection Container | Vedi sopra. Profondità massima 3 livelli. |
| CAPTCHA sul form | Costa conversioni e una dipendenza esterna. Honeypot + tempo minimo bastano. |
| Backup integrato | Funzione da gestionale. Ogni hosting ne offre uno. |
| Statistiche e grafici | Fuori dal prodotto per definizione. |
| Utenti multipli e ruoli | Fuori dal prodotto per definizione. |
| Coupon e codici sconto | Fuori dal prodotto per definizione. |
| API REST completa | Nessun client esterno, nessuna app, nessun channel manager. Quattro endpoint bastano. |
| Modale per il form di prenotazione | Disastro di usabilità su mobile. Pagina separata: ricaricabile, condivisibile, indicizzabile. |
| `Core.php` unico | Sarebbe un God Object; a ~450 righe scritte bene sfonda il limite entro la 0.3 e finisce spezzato male. Accorpato invece da 17 a 8 classi. |

---

## 🔵 CONTROLLI DI RELEASE — da eseguire alla chiusura della 0.1

```bash
# Core autosufficiente
grep -rnE "use SWB\\(Models|Services|Controllers)" app/Core/          # 0
# Nessun file oltre 500 righe
find app -name '*.php' -exec wc -l {} + | awk '$1 > 500'                # vuoto
# Nessun marcatore di codice incompleto
grep -rn "TODO\|FIXME\|XXX\|placeholder" app/ --include='*.php'       # 0
# Nessun SQL nei controller
grep -rn "Db::\|SELECT\|{{" app/Controllers/                            # 0
# Nessun HTML nei service
grep -rn "<\|echo " app/Services/                                       # 0
# Nessun redirect nei model
grep -rn "Http::\|header(" app/Models/                                   # 0
# I service non conoscono HTTP
grep -rn "Http::\|Session::\|\$_POST" app/Services/                      # 0
```

---

## 📌 PROMEMORIA PERMANENTI

Da rileggere prima di ogni release.

1. **LA REGOLA vale sempre.** Serve al 90%? Il valore giustifica la complessità? Nel dubbio, no.
2. **Nessun codice per il futuro.** Niente ganci, niente classi vuote, niente predisposizioni. Unica eccezione: lo schema del database.
3. **Ogni classe consegnata è completa.** Nessun TODO, nessuno stub, nessun mock, nessun codice dimostrativo. Se una funzione non è completabile nella release corrente, si consegna solo l'interfaccia con la documentazione di quale release la implementerà.
4. **La DECISIONE sulla disponibilità esiste in un solo punto.** `AvailabilityService`. I Model possono filtrare le righe che si sovrappongono sulla propria tabella (`overlapping`, `findOverlapping`) usando la forma canonica di §1.2: filtrare non è decidere.
5. **Ogni regola di business ha un proprietario unico.** Non una che la implementa bene: una sola che la conosce. In un compositore non compare mai un `if` su un valore di dominio.
6. **Il prezzo si calcola in un solo punto.** `PricingService`. Il frontend non calcola mai.
7. **Il minimo notti è determinato dalla sola notte di check-in.** `max(globale, tariffa ?? appartamento)`. Una tariffa può allentare, non solo irrigidire.
8. **Nessun file oltre 500 righe.** Verifica automatica prima di chiudere una release.
9. **Un segreto non finisce mai in un log.**
10. **Un guasto esterno non impedisce mai una prenotazione.** Google offline, SMTP offline: la prenotazione si salva comunque.
11. **Meglio un rimborso che un overbooking.**
12. **Ogni release chiude aggiornando `docs/`, `CHANGELOG.md` e questo file.** Il passo 7-8-9 del ciclo non è opzionale: è ciò che permette di riprendere il progetto dopo sei mesi.
13. **Una cartella si crea nella release in cui serve, non prima.**
14. **Segnalare invece di decidere.** Un punto che può creare problemi fra sei mesi si solleva prima di scrivere il codice, non dopo.
15. **Un Model prepara i dati, non prende decisioni.** Filtrare, ordinare, aggregare sì; "quale vince?", "quanto costa?", "è prenotabile?" no.
16. **Un Model conosce solo la propria responsabilità.** Il criterio non è il `JOIN` ma il mescolare concetti di dominio diversi: `apartments` con `rates` no, `rates` con un proprio storico sì.
17. **Il Core è autosufficiente.** `grep -rn "use SWB.\\(Models|Services|Controllers)" app/Core/` deve dare 0. E nessuna parola di dominio nei nomi: niente `bookingId`, `validateBooking`, `isAvailable`.
18. **Se una decisione influenza più di 20 file, si prende prima di scrivere.** Cambiare una convenzione dopo cinquanta file costa cinquanta modifiche e una rilettura completa; deciderla prima costa dieci minuti.
19. **Una classe nuova deve guadagnarsi il posto.** Più di un metodo pubblico o un dato proprio, almeno due chiamanti reali oggi, e un concetto intero comprensibile aprendo solo quel file. Altrimenti è una funzione travestita da classe.
20. **Il nome della classe è il test della responsabilità.** Se serve la parola "e" per descriverne lo scopo, contiene più responsabilità del dovuto.
21. **Il placeholder `{{...}}` sostituisce solo nomi di tabella.** Mai colonne, alias, ordinamenti o frammenti: viene risolto prima del `prepare`, quindi non passa da un prepared statement.
22. **Nessun CRUD per completezza.** Un metodo pubblico di un Model senza chiamanti reali non si scrive.
