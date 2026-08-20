# SW Booking — Interfacce

Wireframe e comportamento di frontend e backend. Ogni schermata qui descritta esiste; nessuna schermata esiste se non è qui.

---

## Principi di interfaccia

1. **Mobile first, non mobile compatibile.** Il 70% del traffico frontend e il 60% dell'uso backend saranno da telefono. La regola base è quella per schermo stretto, le media query aggiungono.
2. **Celle del calendario mai sotto i 44 px di lato.** È la dimensione minima di un target tattile secondo le linee guida di accessibilità: sotto quella soglia le selezioni errate su mobile aumentano visibilmente.
3. **L'utente non può costruire una selezione impossibile.** Le date non selezionabili si spengono, non producono messaggi di errore. Prevenire batte segnalare.
4. **Nessun messaggio tecnico.** "Impossibile connettersi al server SMTP: Connection refused" non compare mai. Compare: "Non è stato possibile inviare l'email. Controlla le impostazioni." Il dettaglio va nel log.
5. **Ogni impostazione critica ha un pulsante di verifica.** Senza, un utente non tecnico non ha modo di capire di aver sbagliato la password SMTP: lo scoprirà da un cliente arrabbiato.

---

# PARTE 1 — Frontend pubblico

## Il canale primario è l'embed

**SW Booking non gestisce immagini.** Chi lo installa ha già un sito con le proprie fotografie e la propria grafica, e inserisce il motore di prenotazione di un appartamento in una sua pagina. Le foto le mette la pagina ospite, intorno all'embed.

## Embed — un appartamento in una pagina qualsiasi

```php
<?php $swBookingApartment = 1; include '/percorso/booking/embed.php'; ?>
```

`embed.php` stampa un frammento — calendario, selezione date, preventivo, form — **del solo appartamento indicato**. Ogni appartamento va in una pagina diversa del sito ospite. Niente iframe: il markup entra nella pagina e ne eredita larghezza e stile; l'isolamento del CSS è affidato al prefisso `swb-`, non a un confine di documento.

```
Pagina del sito ospite (WordPress / Joomla / PHP)
┌──────────────────────────────────────────────────────┐
│  [ le foto e i testi del sito ospite ]               │
│                                                      │
│  ╔══════════ swb-embed ══════════════════════════╗   │
│  ║  Bilocale Mare                                 ║   │
│  ║  ┌──── calendario ────┐   IL TUO SOGGIORNO     ║   │
│  ║  │  L M M G V S D      │   Check-in   ──        ║   │
│  ║  │  …                  │   Check-out  ──        ║   │
│  ║  └────────────────────┘   [ PRENOTA ]          ║   │
│  ╚════════════════════════════════════════════════╝   │
│                                                      │
│  [ altri contenuti del sito ospite ]                 │
└──────────────────────────────────────────────────────┘
```

Il contenitore espone `data-swb-apartment` e i punti d'innesto `data-swb-role`, su cui il JavaScript della 0.2 aggancia calendario, preventivo e form chiamando gli endpoint `calendar` e `quote`. Nella 0.1 il contenitore è presente con un avviso: nessuna funzione simulata.

### Forma del calendario

Tre mesi affiancati su schermo largo, uno su telefono: è la configurazione predefinita, e si cambia dal pannello.

```
Schermo largo (1 × 3)                    Telefono (1 × 1)
┌─────────┬─────────┬─────────┐          ┌─────────┐
│ GIUGNO  │ LUGLIO  │ AGOSTO  │          │ GIUGNO  │
└─────────┴─────────┴─────────┘          └─────────┘
```

Tre mesi insieme lasciano vedere **una stagione intera senza navigare**, che è come si sceglie una vacanza. Su telefono due non ci starebbero leggibili: le celle scenderebbero sotto la dimensione minima toccabile.

I limiti (1–3 righe, 1–4 colonne su schermo largo; 1–2 colonne su telefono) non sono arbitrari: oltre tre righe il calendario diventa più alto dello schermo e si perde il senso di *"vedere tutto insieme"*.

Le frecce avanzano di **un blocco intero**: con tre mesi affiancati, spostarsi di uno solo ripeterebbe due terzi di ciò che si sta già guardando.

Ruotando il telefono la configurazione cambia e il calendario si ridisegna **senza ricaricare i dati**, che sono già in memoria.

### Il preventivo sta sotto, non a fianco

```
┌──────────────────────────────────────────────────────┐
│   GIUGNO      │    LUGLIO     │    AGOSTO            │
│   [calendario a tutta larghezza]                     │
├──────────────────────────────────────────────────────┤
│   Arrivo 10 giu   Partenza 13 giu                    │
│   3 notti  € 270,00 · Pulizie € 40,00                │
│   TOTALE € 310,00 · Caparra € 93,00                  │
│   [ Richiedi prenotazione ]                          │
└──────────────────────────────────────────────────────┘
```

Con tre mesi affiancati una colonna laterale comprimerebbe il calendario fino a renderlo inutilizzabile. Il preventivo sta dove lo sguardo arriva **dopo** aver scelto le date, e su schermo largo si dispone in riga per non allungare la pagina.

## Home e pagina appartamento — modalità autonoma

Restano nel prodotto per chi non ha un sito su cui incorporare e per i test, ma non sono il canale principale. Con un solo appartamento la home reindirizza alla sua pagina; quando si usa l'embed, la home non entra in gioco.

```
┌──────────────────────────────────────────────────────┐
│  NOME STRUTTURA                        tel · email   │
├──────────────────────────────────────────────────────┤
│   Le nostre soluzioni                                │
│                                                      │
│   ┌──────────────┐  ┌──────────────┐                 │
│   │ Bilocale Mare│  │ Casa Ulivi   │                 │
│   │ fino a 4 osp.│  │ fino a 6 osp.│                 │
│   │ da € 90/notte│  │ da € 120/nott│                 │
│   │ [Verifica    │  │ [Verifica    │                 │
│   │  disponibil.]│  │  disponibil.]│                 │
│   └──────────────┘  └──────────────┘                 │
└──────────────────────────────────────────────────────┘
```

Nessuna immagine nelle schede: il sistema non le gestisce. "da € X/notte" è il minimo tra le tariffe future e il prezzo base, calcolato con **una singola query aggregata** per tutti gli appartamenti.

---

## Pagina appartamento — il cuore del prodotto

```
┌──────────────────────────────────────────────────────┐
│  ◄ Torna    Bilocale Mare                            │
├──────────────────────────────────────────────────────┤
│  Descrizione…            ┌─────────────────────────┐ │
│  Max 4 ospiti            │  IL TUO SOGGIORNO       │ │
│  Check-in dalle 15:00    │  Check-in    ──         │ │
│  Check-out entro 10:00   │  Check-out   ──         │ │
│                          │  Seleziona le date sul  │ │
│                          │  calendario             │ │
│                          │  ─────────────────────  │ │
│                          │  [  PRENOTA  ] disabil. │ │
│  ┌──── AGOSTO 2026 ────┐ └─────────────────────────┘ │
│  │ L  M  M  G  V  S  D │      ▲ sticky su desktop    │
│  │             1  2  3 │      ▲ barra fissa in basso │
│  │ 90 90 90 90 90 ██ ██│        su mobile            │
│  │ 4  5  6  7  8  9 10 │                             │
│  │120 120 ▨  ██ ██ ██ ██│                            │
│  └─────────────────────┘                             │
│      ◄ Luglio   Settembre ►                          │
│                                                      │
│   ██ occupato   ▨ solo partenza   90 prezzo/notte    │
└──────────────────────────────────────────────────────┘
```

### Comportamento del calendario

| Azione | Effetto |
|---|---|
| Primo clic su data libera | Diventa check-in, cella evidenziata |
| — | Le date non selezionabili si **spengono subito**: prima del minimo notti, o oltre il primo giorno occupato |
| Secondo clic | Diventa check-out, chiamata `quote`, riquadro aggiornato, pulsante attivo |
| Clic su data già selezionata o precedente | Ricomincia la selezione |
| Hover (solo desktop) | Anteprima dell'intervallo |

**Caricamento:** i primi 3 mesi sono nell'HTML iniziale, i successivi in AJAX con cache nella memoria del browser. Nessuna richiesta ripetuta per un mese già visitato.

**Stato "solo partenza" (▨).** È il **primo giorno** di un'occupazione, non l'ultimo.

Se una prenotazione occupa le notti 10-11-12 (`checkout` = 13):

| Giorno | Stato | Perché |
|---|---|---|
| 10 | ▨ solo partenza | La notte è occupata, ma chi è arrivato prima può **partire** quel giorno |
| 11, 12 | ██ occupato | Notti occupate, nessun uso possibile |
| 13 | libero | Il giorno di partenza non è una notte: ci si può dormire e ci si può arrivare |

La cella a metà significa quindi: *non ci si può dormire, ma è una data di check-out valida*. È questo che raddoppia l'occupazione utile in alta stagione, ed è il comportamento che gli utenti conoscono da Airbnb e Booking.

Quando due occupazioni sono contigue — una finisce il 13, l'altra inizia il 13 — il 13 è "solo partenza": la notte è occupata dalla seconda, ma chi lascia la prima può uscire.

**Precedenza:** se una data risulta sia "occupata" sia "solo partenza" per intervalli diversi, vince "occupata".

### Riquadro preventivo

```
┌─────────────────────────┐
│  IL TUO SOGGIORNO       │
│  Check-in   ven 10 lug  │
│  Check-out  lun 13 lug  │
│  3 notti · 2 ospiti  ▾  │
│  ─────────────────────  │
│  3 notti      € 330,00  │
│  Pulizie       € 40,00  │
│  ─────────────────────  │
│  Totale       € 370,00  │
│  Caparra 30%  € 111,00  │
│  Saldo in loco€ 259,00  │
│  ─────────────────────  │
│  [     PRENOTA      ]   │
└─────────────────────────┘
```

Su mobile diventa una **barra fissa in fondo** con solo totale e pulsante, che espande il dettaglio al tocco.

**Nella release 0.1** il pulsante è disabilitato con etichetta "Prenotazioni online in arrivo". Non è un segnaposto tecnico: è lo stato reale del prodotto in quella fase.

---

## Form di prenotazione (0.2)

**Pagina separata, non modale.** Su mobile un modale con un form lungo è un disastro di usabilità; una pagina dedicata è ricaricabile, condivisibile e indicizzabile.

```
┌──────────────────────────────────────────────┐
│  Completa la prenotazione                    │
│  ┌────────────────────────────────────────┐  │
│  │ Bilocale Mare · 10–13 lug · 3 notti    │  │
│  │ Totale € 370,00 · Caparra € 111,00     │  │
│  └────────────────────────────────────────┘  │
│  Nome e cognome *  [______________________]  │
│  Email *           [______________________]  │
│  Conferma email *  [______________________]  │
│  Telefono *        [______________________]  │
│  Paese             [ Italia            ▾ ]  │
│  Ospiti *          [ 2                  ▾ ]  │
│  Note / richieste  [______________________]  │
│  ☐ Accetto le condizioni di prenotazione     │
│  ☐ Acconsento al trattamento dei dati        │
│  [ VAI AL PAGAMENTO → ]                      │
└──────────────────────────────────────────────┘
```

**Il doppio campo email non è ridondanza.** Le email di conferma non recapitate per errore di battitura sono la prima causa di assistenza in questo tipo di prodotto.

**Antispam senza CAPTCHA:** campo honeypot nascosto (compilato → richiesta respinta senza messaggio) + tempo minimo di compilazione di 3 secondi. Un CAPTCHA costerebbe conversioni e una dipendenza esterna.

---

## Pagina di pagamento (0.4)

```
┌──────────────────────────────────────────────┐
│  Prenotazione SWB-8F3K2A                     │
│  ⏱ Date riservate per 18:42                  │
│                                              │
│  Riepilogo completo…                         │
│  Caparra da versare ora:  € 111,00           │
│  Saldo all'arrivo:        € 259,00           │
│                                              │
│  ┌────────────────────────────────────────┐  │
│  │        [ Pulsanti PayPal SDK ]         │  │
│  └────────────────────────────────────────┘  │
│  Pagamento gestito da PayPal.                │
│  Nessun dato di carta transita dal sito.     │
└──────────────────────────────────────────────┘
```

Il countdown è un **elemento di conversione, non decorativo**: comunica che le date sono davvero riservate. Alla scadenza la pagina mostra un messaggio e un link per ricominciare.

## Pagine di esito

**Successo:** codice prenotazione ben visibile, riepilogo, indicazioni per l'arrivo, contatti, nota sull'email di conferma.

**Fallimento:** messaggio comprensibile, pulsante per riprovare il pagamento (la pending è ancora valida se l'hold non è scaduto), contatti diretti della struttura.

---

## Responsive

| Larghezza | Calendario | Preventivo |
|---|---|---|
| < 576 px | 1 mese, celle ≥ 44 px, prezzo in font ridotto | Barra fissa in basso |
| 576–991 px | 1 mese più ampio | Sotto il calendario |
| ≥ 992 px | 2 mesi affiancati | Colonna laterale sticky |

---

# PARTE 2 — Backend amministrativo

## Menu — cinque voci

```
Dashboard · Appartamenti · Prezzi · Prenotazioni · Impostazioni
```

**Cinque voci, e restano cinque.** I periodi bloccati vivono dentro Prezzi come seconda scheda: sono la stessa attività mentale — "definire cosa succede in un periodo" — e un menu che cresce è il primo sintomo di un prodotto che sta diventando un gestionale.

I log applicativi stanno in Impostazioni, ultima scheda: sono uno strumento di diagnosi, non un'attività quotidiana.

---

## Login

Pagina isolata, senza layout admin. Utente, password, "ricordami" (cookie 30 giorni con token rigenerato). Dopo 5 tentativi falliti da uno stesso IP in 15 minuti: blocco per 15 minuti, con messaggio che indica quando riprovare.

---

## Dashboard

### Nella 0.1: "posso andare online?"

Il software è appena installato e non esistono prenotazioni. Mostrare quattro contatori a zero occuperebbe il posto migliore della pagina senza informare nessuno.

```
┌──────────────────────────────────────────────────────┐
│ SW Booking   Dashboard Appartamenti Prezzi           │
│              Impostazioni                   [esci]   │
├──────────────────────────────────────────────────────┤
│                                                      │
│   2 appartamenti attivi                              │
│                                                      │
│   ⛔ Il file install.php è ancora presente.          │
│      Eliminalo via FTP.                              │
│                                                      │
│   ⛔ Nessun prezzo definito per: Casa Ulivi.         │
│      Il calendario mostrerà tutte le date come       │
│      non prenotabili.                                │
│                                                      │
│   ⚠  Nessuna immagine per: Bilocale Mare.           │
│                                                      │
│   ⚠  Non hai indicato un indirizzo di posta della   │
│      struttura: non riceverai le notifiche.          │
│                                                      │
└──────────────────────────────────────────────────────┘
```

**Zero avvisi = pronto a vendere**, ed è l'informazione più preziosa della schermata.

### Dalla 0.2: quattro numeri

```
┌──────────────────────────────────────────────────────┐
│ SW Booking   Dashboard Appartamenti Prezzi           │
│              Prenotazioni Impostazioni      [esci]   │
├──────────────────────────────────────────────────────┤
│  ┌──────────┐┌──────────┐┌──────────┐┌──────────┐    │
│  │PRENOTAZ. ││  ARRIVI  ││ PARTENZE ││ INCASSI  │    │
│  │  30 gg   ││   oggi   ││   oggi   ││   mese   │    │
│  │    12    ││    2     ││    1     ││ € 1.340  │    │
│  └──────────┘└──────────┘└──────────┘└──────────┘    │
│                                                      │
│  ⚠ 1 prenotazione in attesa di conferma              │
│  ⚠ 3 errori registrati nelle ultime 24 ore           │
│                                                      │
│  PROSSIMI ARRIVI (7 giorni)                          │
│  ┌──────────────────────────────────────────────┐    │
│  │ 24/07  Rossi Mario   Bilocale  3 notti  ✓   │    │
│  │ 25/07  Smith John    Casa Uliv 7 notti  ✓   │    │
│  └──────────────────────────────────────────────┘    │
│                                                      │
│  ULTIME PRENOTAZIONI                                 │
│  ┌──────────────────────────────────────────────┐    │
│  │ SWB-8F3K2A  Rossi  10–13/08  €370  Confermata│    │
│  └──────────────────────────────────────────────┘    │
└──────────────────────────────────────────────────────┘
```

**Quattro numeri, punto.** Nessun grafico, nessun confronto anno su anno, nessun tasso di occupazione storico: sarebbero statistiche, che sono fuori dal prodotto.

### Definizione di "Incassi"

È **l'incassato reale del mese corrente**: somma delle caparre con pagamento registrato (`payment_status IN ('deposit_paid','paid')` e `paid_at` nel mese).

**Non** è il valore delle prenotazioni ricevute, che è un numero diverso e più alto. La distinzione va tenuta ferma: un proprietario che legge "€ 1.340" deve poter contare su quella cifra sul conto, non su una previsione. Un cruscotto che mostra soldi non ancora incassati perde la fiducia dell'utente la prima volta che se ne accorge.

Prima della 0.4 il numero riflette solo le prenotazioni marcate come pagate a mano dall'amministratore.

**Gli alert sono la parte più utile della schermata.** Compaiono solo quando c'è qualcosa da fare: pending in attesa, errori recenti, sincronizzazione ferma, `install.php` ancora presente, cron non attivo. Zero alert = nulla da fare, ed è l'informazione più preziosa.

Costo complessivo: **4 query**.

---

## Appartamenti

Elenco con stato, azioni di riga e **identificativo in evidenza**: è ciò che serve alla pagina ospite per incorporare il calendario di quella singola unità, e cercarlo nel database non è accettabile.

```
┌──────────────────────────────────────────────────────────────┐
│  Appartamenti                          [ Nuovo appartamento ]│
├────┬──────────────┬─────────────┬──────┬─────┬────────┬────────┤
│ ID │ Nome         │ Indirizzo   │Ospiti│Min.n│ Prezzo │ Stato  │
├────┼──────────────┼─────────────┼──────┼─────┼────────┼────────┤
│ 1  │ Bilocale Mare│bilocale-mare│   4  │  3  │ € 90,00│ ●attivo│
│ 2  │ Casa Ulivi   │casa-ulivi   │   6  │  2  │ non imp│ ○disatt│
└────┴──────────────┴─────────────┴──────┴─────┴────────┴────────┘
    Modifica · Disattiva · Elimina

  Come inserire un appartamento nel tuo sito
  ┌────────────────────────────────────────────┐
  │ <?php                                      │
  │ $swBookingApartment = 1;                   │
  │ include '/percorso/booking/embed.php';     │
  │ ?>                                         │
  └────────────────────────────────────────────┘
```

Un prezzo base a zero è segnalato in rosso come **"non impostato"**: è la condizione che rende l'unità non prenotabile, e va vista dall'elenco senza aprire la scheda.

### Campi del modulo (0.1)

| Campo | Note |
|---|---|
| Nome | 2–120 caratteri, obbligatorio |
| Indirizzo web | Vuoto → generato dal nome. Normalizzato sempre, reso univoco con suffisso numerico. Modificabile a mano |
| Ospiti massimi | 1–50 |
| Soggiorno minimo | Notti minime per prenotare. Intero da 1 a 255 (limite della colonna `TINYINT`). **Predefinito 3** sui nuovi appartamenti |
| Prezzo base | Non negativo. A zero l'unità non è prenotabile |
| Attivo | Disattivato sparisce dal pubblico e dall'embed, ma conserva prezzi e storia |

Il **soggiorno minimo** dell'appartamento non è l'ultima parola: `PricingService` lo compone con il minimo generale e con quello di un'eventuale tariffa, secondo `max(globale, tariffa ?? appartamento)` (§6.2). Una tariffa stagionale può quindi allentarlo oltre che irrigidirlo, e il modulo lo dice.

**Campi presenti nello schema ma non ancora nel modulo:** `cleaning_fee`, `deposit_type`, `deposit_value`, `checkin_from`, `checkout_until`. `PricingService` li legge già e usa i valori predefiniti della tabella (pulizie 0, caparra 30%). Vanno esposti in una consegna successiva della 0.1, prima che il preventivo sia mostrato al pubblico.

**Eliminazione.** Nella 0.1 è sempre consentita, perché non esistono prenotazioni: rimuove a cascata prezzi e blocchi collegati, e l'interfaccia lo dice nella conferma. Dalla 0.2 un appartamento con prenotazioni **non sarà eliminabile**: l'interfaccia offrirà la disattivazione e spiegherà perché.

**Google Calendar ID** compare nella scheda di ogni appartamento quando la sincronizzazione è configurata, con lo stato accanto:

```
Google Calendar ID
[ calendario-a@group.calendar.google.com    ]
● Configurato — le prenotazioni confermate finiscono in questo calendario

[                                           ]
⚠ Non configurato — le prenotazioni funzionano, ma non vengono sincronizzate
```

Le **credenziali** restano nella scheda Impostazioni → Google Calendar: valgono per tutta l'installazione. Il **calendario** è di ogni unità, così tre camere finiscono su tre calendari distinti.

L'elenco degli appartamenti mostra una colonna **Google** con lo stesso stato, per vedere a colpo d'occhio quali unità restano da configurare.

---

## Prezzi

**Le tariffe si leggono nel contesto del proprio appartamento.** Un elenco unico di tutte le unità mescolerebbe listini che non si confrontano fra loro: con più appartamenti, una riga di schede in cima seleziona quello corrente.

```
┌──────────────────────────────────────────────────────────────┐
│  Prezzi                                    [ Nuovo periodo ] │
├──────────────────────────────────────────────────────────────┤
│  ┌ Bilocale Mare ┐ Casa Ulivi                                │
│  ─────────────────────────────────────────────────────────── │
│  Prezzo base: € 90,00 a notte. Vale per le notti non         │
│  coperte da nessun periodo qui sotto.                        │
│                                                              │
│  Periodo       Dal        Al       Prezzo  Min  Pri  Stato   │
│  Agosto        01/08/26  31/08/26  €90,00   3    10  ●attiva │
│  Ferragosto    13/08/26  17/08/26 €150,00   7    20  ●attiva │
│  Natale 2025   20/12/25  06/01/26  €70,00   —    10  passato │
└──────────────────────────────────────────────────────────────┘
```

### Un prezzo, più periodi

L'amministratore pensa *"80 euro, in questi tre periodi"*, non *"tre tariffe da 80 euro"*. Il modulo segue quel pensiero: il prezzo si scrive **una volta**, i periodi si aggiungono sotto con un pulsante.

```
┌──────────────────────────────────────────────────────────────┐
│  € 80,00  Bassa stagione                    ● attivo         │
│  ( 01/06 → 15/06 ) ( 20/06 → 30/06 ) ( 10/07 → 20/07 )       │
│  Modifica · Sospendi · Elimina                               │
├──────────────────────────────────────────────────────────────┤
│  € 120,00  Alta stagione                    ● attivo         │
│  ( 16/06 → 19/06 ) ( 01/07 → 09/07 ) ( 21/07 → 31/08 )       │
└──────────────────────────────────────────────────────────────┘
```

Modificare il prezzo lo cambia su **tutti** i suoi periodi: è la ragione per cui i gruppi esistono. Eliminare un gruppo elimina tutti i suoi periodi insieme — un gruppo cancellato a metà lascerebbe intervalli orfani con un prezzo che si crede rimosso.

Nel database ogni periodo resta una riga: il motore di calcolo non è cambiato.

### Periodi senza prezzo

Sopra l'elenco compare un avviso quando ci sono date senza prezzo né chiusura:

```
⚠️ Periodi senza prezzo
   12/09/2027 → 29/09/2027  (18 giorni)
```

**È solo informativo.** Non impedisce di salvare, di pubblicare, di mostrare il calendario né di prenotare: un buco può essere voluto, e bloccarlo costringerebbe a riempire il calendario per salvare una modifica che non c'entra.

Un periodo **chiuso non viene segnalato**: chi chiude ha già deciso.

Il **prezzo base non elimina l'avviso**: con 80 € di base quelle notti si vendono comunque, ma all'importo predefinito invece che a quello della stagione. È esattamente il caso che serve vedere — agosto venduto a tariffa di bassa stagione perché nessuno ha impostato il periodo.

### Finestra di modifica

Prezzi e chiusure si impostano da **oggi a un anno**, un limite ricalcolato a ogni richiesta e mai scritto nel codice. Oltre, un listino si rifà comunque prima di pubblicarlo.

### Campi del modulo

| Campo | Note |
|---|---|
| Appartamento | Obbligatorio, verificato che esista. La tariffa vale solo per quella unità |
| Nome del periodo | 2–80 caratteri. Compare nel dettaglio del preventivo |
| Dalla notte del · Alla notte del | **Estremo finale compreso**: "1–31 agosto" include la notte del 31. La fine non può precedere l'inizio; possono coincidere (tariffa di una notte) |
| Prezzo a notte | Maggiore di zero |
| Soggiorno minimo | Zero → vale quello dell'appartamento. Un valore lo **sostituisce**, anche per allentarlo (§6.2) |
| Priorità | 0–255, predefinita 10. Più alta vince sulle date condivise |
| Attiva | Sospesa resta scritta ma non entra nei preventivi |

Sono ammesse **tariffe con date passate**: servono a conservare lo storico dei listini.

### Le sovrapposizioni non si vietano

Il progetto le risolve per precedenza (§6.2), e vietarle renderebbe impossibile il caso d'uso principale: "Agosto 90 €" con dentro "Ferragosto 150 €, priorità 20".

Dopo il salvataggio, se la tariffa appena scritta **non prevale su tutte le proprie notti**, un avviso lo dice: *"su 5 delle 31 notti prevale un'altra tariffa (Ferragosto)"*. L'amministratore vede l'effetto invece di scoprirlo dal preventivo.

L'avviso **non ricalcola la regola**: interroga `PricingService::nightlyPrices()` e confronta le etichette. Chi decide quale tariffa vince resta l'unico proprietario di quella domanda (§1.15).

In coda all'elenco, un riquadro spiega la regola di precedenza in parole: priorità più alta, poi intervallo più breve, poi il più recente.

### Non ancora realizzato

**Calendario annuale** — dodici mini-mesi con il prezzo risultante per ogni giorno, colorati per fascia, di sola lettura. È la vista che rende immediatamente evidenti buchi e sovrapposizioni.

**Duplica su altri appartamenti** — copia un periodo su una selezione multipla di unità. `Rate::duplicateTo()` esiste già nel modello. Con dieci appartamenti che condividono lo stesso calendario stagionale, **risparmia il 90% del lavoro di configurazione iniziale**.

## Chiusure

Periodi in cui l'appartamento non si vende: manutenzione, uso personale, stagione chiusa. Voce di menu propria, perché è un'operazione diversa dal mettere un prezzo.

**Una chiusura non è un prezzo zero.** Rappresentarla così funzionerebbe per sbaglio — il calendario mostrerebbe comunque le date come non prenotabili — ma confonderebbe *"non lo vendo"* con *"non ho ancora deciso il prezzo"*, e il controllo sui buchi di listino non saprebbe più distinguerli.

Le date si scrivono come giorni chiusi, estremi compresi (*"dal 24 al 31 dicembre"*): la conversione all'estremo finale escluso avviene nel controller, in un punto solo.

Più periodi si aggiungono in un solo invio, come per i prezzi. Le chiusure importate da Google sono in sola lettura: eliminarle qui le farebbe riapparire alla sincronizzazione successiva.

**Periodi bloccati** — CRUD delle chiusure manuali. Dalla 0.5 i blocchi importati da Google saranno in sola lettura, con la nota *"gestito da Google Calendar"*: modificarli qui creerebbe una divergenza che la sincronizzazione successiva sovrascriverebbe comunque.

---

## Prenotazioni

Elenco con filtro per stato. Tre colonne rispondono alle domande che contano su ogni riga: **quando è arrivata**, **entro quando va pagata**, **a che punto è**.

```
┌──────────────────────────────────────────────────────────────────┐
│  Prenotazioni                                                    │
│  ┌ Tutte ┐ In attesa  Confermate  Scadute  Annullate             │
│  ─────────────────────────────────────────────────────────────── │
│  Codice     Ospite      Soggiorno   Richiesta  Scadenza   Stato  │
│  SWB-K7M2P9 Mario Rossi 10→13 ago   06/08 14:22 09/08 14:22 attesa│
│                                                  [da pagare]      │
│  SWB-P3X8ZQ Anna Bianchi 20→24 set  01/08 09:10     —    confermata│
│  SWB-B2N5KR Luca Verdi  01→05 ago   28/07 18:44 31/07 18:44 scaduta│
│                                                                   │
│  Pagamento ricevuto · Annulla        (solo sulle righe in attesa) │
└──────────────────────────────────────────────────────────────────┘
```

**"Pagamento ricevuto"** è l'unica azione che porta un bonifico a confermato: la prenotazione diventa `confirmed` / `deposit_paid` e smette di avere una scadenza.

Sulle righe **scadute o annullate non compaiono azioni**: le loro date sono già tornate disponibili e potrebbero essere state vendute. Se l'ospite si fa vivo dopo il termine, si crea una nuova prenotazione.

Con Google Calendar attivo compare una colonna **Google** con lo stato della sincronizzazione: `sincronizzata` con l'identificativo dell'evento, `non riuscita` con il motivo, oppure **`evento da rimuovere`** quando una prenotazione è stata annullata ma il suo evento è rimasto nel calendario.

Il pulsante accanto va in **due direzioni** secondo lo stato: crea l'evento mancante su una prenotazione confermata, lo rimuove da una non più viva. Uno solo, perché chiedere all'amministratore quale premere sarebbe un dettaglio tecnico scaricato su di lui.

All'apertura dell'elenco le prenotazioni oltre il termine vengono marcate scadute, e un avviso dice quante: è il momento in cui qualcuno guarda, e finché non esiste un cron è così che gli stati restano allineati.

In coda alla pagina un riquadro spiega la regola dei tre giorni in parole, perché è la domanda che l'amministratore si pone guardando una riga in attesa.

## Prenotazioni — dettaglio (0.2)

Lista con filtri — appartamento, stato, periodo, testo libero su nome/email/codice — paginata a 25.

Colonne: codice, cliente, appartamento, date, notti, totale, stato pagamento, stato prenotazione, azioni.

**Dettaglio:** conferma manuale, annullamento (con opzione "invia email al cliente"), modifica date con verifica di disponibilità, modifica dati cliente, note interne, reinvio email di conferma, versione stampabile.

### Prenotazione manuale

Form identico a quello pubblico, con in più: stato iniziale, stato pagamento, e possibilità di **forzare** la prenotazione su date occupate previa conferma esplicita, registrata nelle note.

È la funzione che permette di inserire una prenotazione telefonica, e viene usata quotidianamente. Senza, il proprietario tiene un secondo calendario a parte — e allora il software ha fallito.

---

## Impostazioni

| Scheda | Stato | Contenuto |
|---|---|---|
| **Generale** | ✅ 0.1 | Nome struttura, posta pubblica e dell'amministratore, telefono, fuso, formato date, simbolo di valuta |
| **Prenotazioni** | ✅ 0.1 | Minimo e massimo notti, preavviso, finestra di prenotazione, caparra predefinita |
| **Pagamenti** | ✅ 0.1 | Bonifico on/off, intestatario, banca, IBAN, BIC, istruzioni. PayPal on/off (credenziali in 0.4) |
| **Aspetto** | 0.1 | Colori del calendario, prezzi visibili, mesi mostrati — *rimandata: non esiste ancora un calendario pubblico che li usi* |
| **Log** | 0.1 | Ultimi 100 errori con filtro per canale, "Svuota" |
| **Email** | 0.3 | Metodo, SMTP, mittente, testi con elenco segnaposto, **"Invia email di prova"** |
| **Google** | 0.5 | On/off, JSON service account, direzione, intervallo, stato, **"Verifica connessione"**, guida passo passo |

**Un solo pulsante di salvataggio per scheda.** Salvare i dati bancari non deve richiedere di ricompilare il fuso orario, e un modulo unico da trenta campi rende ogni salvataggio un rischio.

### La scheda Pagamenti è anticipata alla 0.1

Era prevista per la 0.2 insieme al flusso di prenotazione, ma le sue impostazioni sono già nel seed della 0.1 e configurarle **non richiede il flusso**: servono solo i dati da mostrare al cliente. Attivare PayPal oggi non ha effetto sul frontend, e l'interfaccia lo dice esplicitamente invece di lasciarlo intuire.

**Con il bonifico attivo, IBAN e intestatario diventano obbligatori.** Un metodo di pagamento annunciato senza le coordinate per usarlo lascerebbe il cliente davanti a una schermata vuota nel momento peggiore.

L'IBAN è verificato **nella forma, non nell'esistenza**: due lettere di paese, due cifre di controllo, poi da 11 a 30 caratteri. Gli spazi vengono rimossi automaticamente, perché è così che la gente li copia dall'home banking. Accertare che il conto esista davvero non è compito di questo software.

### Nessuna impostazione nuova

Tutte le venti chiavi gestite esistono già nel seed della migrazione (`DATABASE.md` §7). Il pannello espone ciò che c'è: un'impostazione senza codice che la legge confonde chi la trova e cerca cosa faccia.

**I pulsanti di verifica sono obbligatori, non opzionali.** Sono ciò che distingue un prodotto installabile da un utente non tecnico da uno che richiede assistenza al primo tentativo.

---

## Pagamenti — bonifico e conferma manuale (0.2)

Il prodotto separa tre domande indipendenti su ogni prenotazione: **è valida?** (`status`), **con che mezzo si paga?** (`payment_method`), **a che punto è il pagamento?** (`payment_status`). Tenerle distinte è ciò che permette di gestire il bonifico, che vive a lungo nello stato intermedio "prenotato ma non ancora pagato".

**Flusso del bonifico.** Il cliente sceglie il bonifico, la prenotazione nasce `pending / bank_transfer / pending`. La pagina di esito mostra i **dati bancari configurati** — intestatario, IBAN, BIC — e il codice prenotazione da indicare come causale. L'amministratore, quando vede l'accredito sul conto, apre la prenotazione e la conferma a mano: diventa `confirmed / paid`.

```
┌──────────────────────── Prenotazione SWB-8F3K2A ──────────────────────┐
│  Bilocale Mare · 10→13 ago · 3 notti · 2 ospiti                       │
│  Stato: ● pending      Pagamento: bonifico · in attesa                │
│  Totale € 360,00   Caparra € 108,00                                   │
│  ──────────────────────────────────────────────────────────────────  │
│  [ Conferma pagamento ricevuto ]   [ Annulla ]                       │
└───────────────────────────────────────────────────────────────────────┘
```

Il pulsante **"Conferma pagamento ricevuto"** è l'unica azione che porta un bonifico a `paid`: non esiste automatismo, perché nessun accredito bancario arriva in tempo reale al software. Se il cliente ha versato solo la caparra, l'amministratore la registra come `deposit_paid` e il saldo resta atteso.

**PayPal (0.4)** salterà questo stato intermedio: paga o fallisce, e la conferma è automatica. Il bonifico è la ragione per cui l'intera macchina di stato esiste già dalla 0.2.

---

# Convenzioni CSS e JavaScript

## CSS

- **Nessuno stile inline in HTML.**
- Bootstrap 5 come base, personalizzazioni in `front.css` e `admin.css`.
- **Tutte le classi proprie con prefisso `swb-`.** Il software si installa spesso in una sottocartella di un sito esistente: il conflitto di nomi è una certezza, non un rischio.
- Colori configurabili come variabili CSS, iniettate da un unico blocco `:root` generato dalle impostazioni.
- Mobile first: la regola base è per schermo stretto.

## JavaScript

- Vanilla ES6+, nessun framework, nessuna libreria.
- **Nessuno `<script>` inline nelle view.** I dati PHP→JS passano da un unico blocco:

```html
<script type="application/json" id="swb-data">
{"apartment":1,"days":{...},"currency":"€","minNights":2}
</script>
```

- Un file per componente, ciascuno con `init()`.
- `const`/`let`, `fetch` con `async/await`.
- **Nessun `innerHTML` su contenuto proveniente dal server** senza escape.
- Prefisso `swb` sugli oggetti globali.

## Accessibilità (verificata in 1.0)

Calendario navigabile da tastiera con frecce, `aria-label` su ogni cella con data e stato in forma leggibile, contrasto minimo 4.5:1 sui testi, focus visibile su ogni elemento interattivo, form con `<label>` reali associate.

Lo stato del calendario non è comunicato **solo** dal colore: occupato ha anche un pattern, e ogni cella ha il proprio `aria-label`. Un daltronico deve poter prenotare.
