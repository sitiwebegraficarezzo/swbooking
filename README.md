# SW Booking

Motore di prenotazione diretta per B&B, appartamenti e case vacanze.
PHP 8.2 · MySQL · Bootstrap 5 · JavaScript Vanilla · **zero dipendenze**.

**Versione corrente:** 0.1.2 — Fondamenta (in sviluppo)
**Schema database:** versione 9

### Cosa funziona

Installazione guidata · pannello con login · appartamenti · periodi tariffari · impostazioni · calendario pubblico e preventivo nell'embed · prenotazioni con bonifico e PayPal · scadenza automatica · sincronizzazione Google Calendar · email automatiche · cron di manutenzione.

### Cosa manca alla 0.1

Gestione dei periodi bloccati e visualizzazione del registro errori dal pannello (`BlockedController`, `LogsController`): le rotte esistono ma i controller no, quindi rispondono con un errore se raggiunte per indirizzo diretto. Non sono nel menu.

---

## LA REGOLA

> **SW Booking deve rimanere semplice.**
>
> Ogni nuova funzione va valutata con due domande, in quest'ordine:
>
> 1. **Serve davvero al 90% dei clienti?**
> 2. **Il valore che porta giustifica la complessità che aggiunge?**
>
> Se la risposta a una delle due è "no" — o anche solo "forse" — **la funzione non si sviluppa.**
>
> Non esistono eccezioni per funzioni "piccole", "veloci da fare" o "che chiede un cliente importante".
> Sono esattamente quelle che, sommate negli anni, trasformano un prodotto semplice in un gestionale.

Questa regola precede ogni altra decisione tecnica di questo repository.
Se una scelta architetturale la contraddice, è la scelta architetturale a essere sbagliata.

### Nota sulla formulazione

La versione originale della regola era: *"Questa funzione rende il software più semplice?"*

È stata riformulata per una ragione pratica. Nessuna funzione rende un software più semplice: ogni funzione aggiunge complessità, sempre. Una regola impossibile da soddisfare letteralmente viene ignorata dopo tre mesi. Le due domande sopra sono rispondibili, verificabili e difendibili in una discussione con un cliente.

---

## Cos'è SW Booking

Un proprietario di 1–20 unità installa il software sul proprio hosting, lo configura in mezz'ora e inizia a ricevere prenotazioni dirette con caparra, senza commissioni di intermediazione.

**Cos'è:** un motore di prenotazione.
**Cosa non è:** un gestionale, un PMS, un channel manager, un CRM.

## Cosa NON verrà mai sviluppato

CRM · statistiche e report · fatturazione · magazzino · gestione pulizie · utenti multipli · ruoli e permessi · coupon e sconti · marketplace · chat · app mobile nativa · channel manager verso OTA · check-in online · contratti digitali.

Questo elenco non è una lista di funzioni "rimandate". È una lista di funzioni **escluse dal prodotto**.

---

## Documentazione

| File | Contenuto |
|---|---|
| [`docs/SPECIFICHE.md`](docs/SPECIFICHE.md) | Architettura, principi, classi, flussi, sicurezza, convenzioni |
| [`docs/ROADMAP.md`](docs/ROADMAP.md) | Contenuto e criteri di accettazione di ogni release |
| [`docs/DATABASE.md`](docs/DATABASE.md) | Schema completo, migrazioni, query di riferimento |
| [`docs/API.md`](docs/API.md) | Endpoint AJAX e integrazioni esterne |
| [`docs/UI.md`](docs/UI.md) | Wireframe, comportamento interfacce, convenzioni CSS/JS |
| [`CHANGELOG.md`](CHANGELOG.md) | Storico delle release |
| [`TODO.md`](TODO.md) | Lavoro aperto, decisioni pendenti, debito tecnico |

**Ordine di lettura per chi riprende il progetto dopo mesi:**
README → TODO.md → ROADMAP.md (release corrente) → SPECIFICHE.md (capitolo interessato).

---

## Ciclo di lavoro per ogni release

Nessuna riga di codice viene scritta prima di aver completato i passi 1–4.

```
1. ANALIZZA    Cosa entra in questa release, cosa resta fuori, perché
2. PROGETTA    Classi, responsabilità, firme dei metodi
3. DATABASE    DDL e migrazione, prima del codice applicativo
4. TEST        Checklist di test manuali, scritta PRIMA dell'implementazione
5. CODICE      Completo e funzionante — nessun TODO, nessuno stub, nessun mock
6. VERIFICA    Esecuzione della checklist del passo 4
7. SPECIFICHE  Aggiornamento di docs/ con ciò che è cambiato in fase di sviluppo
8. CHANGELOG   Voce di release datata
9. TODO        Rimozione del completato, registrazione del debito tecnico emerso
```

**Regola vincolante sul passo 5:** ogni classe consegnata è completa, testabile e installabile. Se una funzionalità non è completabile nella release corrente, si consegna solo l'interfaccia con la documentazione esplicita di quale release la implementerà. Mai un `// TODO: implementare`.

### Segnalare invece di decidere

Chi sviluppa non si limita a eseguire il task.

Se durante il lavoro emerge un punto che può creare problemi fra sei mesi — una specifica ambigua, una convenzione non fissata, una scelta che si pagherà su decine di file — **ci si ferma e si propone una soluzione motivata**, prima di scrivere il codice.

È sempre meno costoso modificare oggi una specifica che rifattorizzare domani migliaia di righe.

Vale anche per le contraddizioni fra documenti: si segnalano, non si risolvono in autonomia.

---

## Requisiti

PHP 8.2+ con `pdo_mysql`, `curl`, `openssl`, `mbstring`, `json`, `gd` · MySQL 5.7+ / MariaDB 10.4+ · HTTPS · cron (consigliato, non obbligatorio).

## Licenza

Da definire prima della release 1.0 — vedi `TODO.md`.
