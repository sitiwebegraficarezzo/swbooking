/**
 * SW Booking - Calendario pubblico e preventivo
 *
 * JavaScript essenziale, senza dipendenze: gira dentro la pagina di
 * un sito che non controlliamo, dove una libreria in piu' e' un
 * conflitto in piu'.
 *
 * ==============================================================
 * NON CALCOLA PREZZI NE' DISPONIBILITA'
 * ==============================================================
 *
 * Il totale mostrato all'ospite arriva sempre da api.php?action=quote.
 * Qui si disegna e si chiede: replicare le regole di prezzo nel
 * browser significherebbe averne due versioni, e quella modificabile
 * dall'utente sarebbe questa.
 *
 * ==============================================================
 * REGOLE DI SELEZIONE
 * ==============================================================
 *
 *   free      notte libera         -> arrivo e notte del soggiorno
 *   checkout  notte occupata, ma   -> solo partenza: chi e' arrivato
 *             il giorno e' valido     prima puo' uscire quel giorno
 *   busy      notte occupata       -> non selezionabile
 *   past      data trascorsa       -> non selezionabile
 *   closed    fuori finestra o     -> non selezionabile
 *             senza prezzo
 *
 * Il giorno di partenza non e' una notte: puo' cadere su una data
 * occupata, purche' tutte le notti del soggiorno siano libere.
 */

(function () {
    'use strict';

    var MESI = [
        'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno',
        'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'
    ];

    var GIORNI = ['lun', 'mar', 'mer', 'gio', 'ven', 'sab', 'dom'];

    /** Quanti mesi caricare in anticipo a ogni richiesta. */
    var MESI_PER_RICHIESTA = 3;

    // ==========================================================
    // DATE
    // ==========================================================

    /** Da Date a 'AAAA-MM-GG', in ora locale (mai toISOString: sposta di fuso). */
    function iso(d) {
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var g = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + g;
    }

    function daIso(s) {
        var p = s.split('-');
        return new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
    }

    function piuGiorni(s, n) {
        var d = daIso(s);
        d.setDate(d.getDate() + n);
        return iso(d);
    }

    /** Notti fra due date, con la partenza esclusa. */
    function notti(a, b) {
        return Math.round((daIso(b) - daIso(a)) / 86400000);
    }

    /** Lunedi come primo giorno: 0 = lunedi, 6 = domenica. */
    function colonna(d) {
        return (d.getDay() + 6) % 7;
    }

    // ==========================================================
    // UN RIQUADRO
    // ==========================================================

    function Embed(radice) {
        this.radice = radice;
        this.apartment = radice.getAttribute('data-swb-apartment');
        this.api = radice.getAttribute('data-swb-api');
        this.valuta = radice.getAttribute('data-swb-currency') || '€';

        // Il codice ISO e' un'altra cosa dal simbolo: l'SDK di
        // pagamento vuole "EUR", il riepilogo mostra "€".
        this.valutaCodice = radice.getAttribute('data-swb-currency-code') || 'EUR';

        // Forma del calendario, decisa nel pannello. Il browser
        // sceglie fra le due configurazioni: il server non prova a
        // indovinare il dispositivo.
        function intero(nome, pre, min, max) {
            var v = parseInt(radice.getAttribute(nome), 10);
            if (isNaN(v)) { return pre; }
            return Math.max(min, Math.min(v, max));
        }

        this.griglia = {
            desktop: {
                righe: intero('data-swb-desktop-rows', 1, 1, 3),
                colonne: intero('data-swb-desktop-cols', 3, 1, 4)
            },
            mobile: {
                righe: intero('data-swb-mobile-rows', 1, 1, 3),
                colonne: intero('data-swb-mobile-cols', 1, 1, 2)
            }
        };

        this.mesiAvanti = intero('data-swb-months-ahead', 12, 1, 24);
        this.mostraPrezzi = radice.getAttribute('data-swb-show-prices') !== '0';

        this.giorni = {};          // 'AAAA-MM-GG' -> {s, p, m}
        this.caricati = {};        // 'AAAA-MM' -> true
        this.checkin = null;
        this.checkout = null;
        this.mese = new Date();
        this.mese.setDate(1);

        this.elCal = radice.querySelector('[data-swb-role="calendar"]');
        this.elCheckin = radice.querySelector('[data-swb-role="checkin"]');
        this.elCheckout = radice.querySelector('[data-swb-role="checkout"]');
        this.elAiuto = radice.querySelector('[data-swb-role="help"]');
        this.elQuote = radice.querySelector('[data-swb-role="quote"]');
        this.elReset = radice.querySelector('[data-swb-role="reset"]');
        this.elBook = radice.querySelector('[data-swb-role="book"]');
        this.elForm = radice.querySelector('[data-swb-role="form"]');
        this.elFormErr = radice.querySelector('[data-swb-role="formerrors"]');
        this.elDone = radice.querySelector('[data-swb-role="done"]');
        this.elSubmit = radice.querySelector('[data-swb-role="submit"]');
        this.elCancel = radice.querySelector('[data-swb-role="cancel"]');
        this.elPay = radice.querySelector('[data-swb-role="pay"]');
        this.elPayIntro = radice.querySelector('[data-swb-role="payintro"]');
        this.elPayPal = radice.querySelector('[data-swb-role="paypal"]');
        this.elPayErr = radice.querySelector('[data-swb-role="payerrors"]');

        this.paypalId = radice.getAttribute('data-swb-paypal') || '';
        this.codice = null;

        this.inviando = false;

        var self = this;

        if (this.elReset) {
            this.elReset.addEventListener('click', function () {
                self.azzera();
            });
        }

        if (this.elBook) {
            this.elBook.addEventListener('click', function () {
                self.apriForm();
            });
        }

        if (this.elCancel) {
            this.elCancel.addEventListener('click', function () {
                self.chiudiForm();
            });
        }

        if (this.elSubmit) {
            this.elSubmit.addEventListener('click', function () {
                self.invia();
            });
        }

        // Ruotando il telefono o ridimensionando la finestra la
        // configurazione da usare cambia: il calendario si ridisegna
        // senza ricaricare i dati, che sono gia' in memoria.
        var stretto = window.matchMedia('(min-width: 48rem)');

        var suCambio = function () {
            if (Object.keys(self.giorni).length > 0) {
                self.disegna();
            }
        };

        if (stretto.addEventListener) {
            stretto.addEventListener('change', suCambio);
        } else if (stretto.addListener) {
            stretto.addListener(suCambio);
        }

        this.carica(this.mese);
    }

    // ── Dati ──────────────────────────────────────────────────

    Embed.prototype.carica = function (dalMese) {
        var self = this;
        var chiave = iso(dalMese).slice(0, 7);

        if (this.caricati[chiave]) {
            this.disegna();
            return;
        }

        var da = iso(dalMese);
        // Si chiede almeno quanto si mostra, piu' un margine: cosi'
        // avanzando di un mese le celle sono gia' in memoria.
        var forma = this.formaCorrente();
        var mesi = Math.max(MESI_PER_RICHIESTA, forma.righe * forma.colonne + 1);
        var fine = new Date(dalMese.getFullYear(), dalMese.getMonth() + mesi, 1);

        // Il calendario non mostra il passato: chiedere date gia'
        // trascorse riempirebbe la risposta di celle inutilizzabili.
        var oggi = iso(new Date());
        if (da < oggi) {
            da = oggi;
        }

        var url = this.api + '?action=calendar'
            + '&apartment=' + encodeURIComponent(this.apartment)
            + '&from=' + da
            + '&to=' + iso(fine);

        fetch(url, { credentials: 'omit' })
            .then(function (r) { return r.json(); })
            .then(function (risposta) {
                if (!risposta.ok) {
                    self.errore(risposta.error || 'Calendario non disponibile.');
                    return;
                }

                Object.keys(risposta.data.days).forEach(function (g) {
                    self.giorni[g] = risposta.data.days[g];
                });

                self.caricati[chiave] = true;
                self.disegna();
            })
            .catch(function () {
                self.errore('Non è stato possibile caricare il calendario.');
            });
    };

    Embed.prototype.errore = function (messaggio) {
        this.elCal.innerHTML = '';
        var p = document.createElement('p');
        p.className = 'swb-error-box';
        p.textContent = messaggio;
        this.elCal.appendChild(p);
    };

    // ── Regole ────────────────────────────────────────────────

    Embed.prototype.stato = function (data) {
        var c = this.giorni[data];
        return c ? c.s : null;
    };

    /** Una notte utilizzabile per dormire. */
    Embed.prototype.libera = function (data) {
        return this.stato(data) === 'free';
    };

    /** Puo' essere scelta come arrivo. */
    Embed.prototype.selezionabileArrivo = function (data) {
        return this.libera(data);
    };

    /**
     * Puo' essere scelta come partenza, dato l'arrivo corrente.
     *
     * Tutte le notti dall'arrivo al giorno prima devono essere libere.
     * Il giorno di partenza non e' una notte: puo' essere occupato.
     */
    Embed.prototype.selezionabilePartenza = function (data) {
        if (!this.checkin || data <= this.checkin) {
            return false;
        }

        for (var g = this.checkin; g < data; g = piuGiorni(g, 1)) {
            if (!this.libera(g)) {
                return false;
            }
        }

        return notti(this.checkin, data) >= this.minimoNotti();
    };

    /** Minimo notti della notte di arrivo, deciso dal server. */
    Embed.prototype.minimoNotti = function () {
        var c = this.checkin ? this.giorni[this.checkin] : null;
        return (c && c.m) ? c.m : 1;
    };

    // ── Disegno ───────────────────────────────────────────────

    Embed.prototype.disegna = function () {
        var frammento = document.createDocumentFragment();

        frammento.appendChild(this.barra());

        var forma = this.formaCorrente();
        var quanti = forma.righe * forma.colonne;

        var griglia = document.createElement('div');
        griglia.className = 'swb-cal-months';
        // Le colonne le decide il pannello, non un punto di rottura
        // scritto nel foglio di stile.
        griglia.style.setProperty('--swb-cols', String(this.griglia.desktop.colonne));
        griglia.style.setProperty('--swb-cols-mobile', String(this.griglia.mobile.colonne));

        for (var i = 0; i < quanti; i++) {
            var m = new Date(this.mese.getFullYear(), this.mese.getMonth() + i, 1);
            griglia.appendChild(this.mesenodo(m));
        }

        frammento.appendChild(griglia);
        frammento.appendChild(this.legenda());

        this.elCal.innerHTML = '';
        this.elCal.appendChild(frammento);
    };

    /** Configurazione da usare, secondo la larghezza disponibile. */
    Embed.prototype.formaCorrente = function () {
        return window.matchMedia('(min-width: 48rem)').matches
            ? this.griglia.desktop
            : this.griglia.mobile;
    };

    Embed.prototype.barra = function () {
        var self = this;
        var barra = document.createElement('div');
        barra.className = 'swb-cal-bar';

        var indietro = document.createElement('button');
        indietro.type = 'button';
        indietro.className = 'swb-cal-nav';
        indietro.setAttribute('aria-label', 'Mese precedente');
        indietro.textContent = '‹';

        var oggi = new Date();
        oggi.setDate(1);
        indietro.disabled = this.mese <= oggi;

        indietro.addEventListener('click', function () {
            var passo = self.formaCorrente().colonne;
            var oggi = new Date();
            oggi.setDate(1);

            var nuovo = new Date(self.mese.getFullYear(), self.mese.getMonth() - passo, 1);

            self.mese = nuovo < oggi ? oggi : nuovo;
            self.carica(self.mese);
        });

        var avanti = document.createElement('button');
        avanti.type = 'button';
        avanti.className = 'swb-cal-nav';
        avanti.setAttribute('aria-label', 'Mese successivo');
        avanti.textContent = '›';

        avanti.addEventListener('click', function () {
            // Avanza di un blocco intero: con tre mesi affiancati,
            // spostarsi di uno solo ripeterebbe due terzi di cio' che
            // si sta gia' guardando.
            var passo = self.formaCorrente().colonne;
            var limite = new Date();
            limite.setDate(1);
            limite.setMonth(limite.getMonth() + self.mesiAvanti);

            var nuovo = new Date(self.mese.getFullYear(), self.mese.getMonth() + passo, 1);

            if (nuovo <= limite) {
                self.mese = nuovo;
                self.carica(self.mese);
            }
        });

        var titolo = document.createElement('span');
        titolo.className = 'swb-cal-title';
        titolo.textContent = MESI[this.mese.getMonth()] + ' ' + this.mese.getFullYear();

        barra.appendChild(indietro);
        barra.appendChild(titolo);
        barra.appendChild(avanti);

        return barra;
    };

    Embed.prototype.mesenodo = function (mese) {
        var self = this;
        var blocco = document.createElement('div');
        blocco.className = 'swb-month';

        var intestazione = document.createElement('p');
        intestazione.className = 'swb-month-name';
        intestazione.textContent = MESI[mese.getMonth()] + ' ' + mese.getFullYear();
        blocco.appendChild(intestazione);

        var griglia = document.createElement('div');
        griglia.className = 'swb-grid';

        GIORNI.forEach(function (g) {
            var c = document.createElement('span');
            c.className = 'swb-dow';
            c.textContent = g;
            griglia.appendChild(c);
        });

        var primo = new Date(mese.getFullYear(), mese.getMonth(), 1);
        var vuote = colonna(primo);

        for (var v = 0; v < vuote; v++) {
            var s = document.createElement('span');
            s.className = 'swb-cell is-empty';
            griglia.appendChild(s);
        }

        var ultimo = new Date(mese.getFullYear(), mese.getMonth() + 1, 0).getDate();

        for (var n = 1; n <= ultimo; n++) {
            griglia.appendChild(this.cella(iso(new Date(mese.getFullYear(), mese.getMonth(), n)), n));
        }

        blocco.appendChild(griglia);
        return blocco;
    };

    Embed.prototype.cella = function (data, numero) {
        var self = this;
        var info = this.giorni[data];
        var stato = info ? info.s : 'closed';

        var cella = document.createElement('button');
        cella.type = 'button';
        cella.className = 'swb-cell is-' + stato;
        cella.setAttribute('data-swb-date', data);

        var giorno = document.createElement('span');
        giorno.className = 'swb-cell-day';
        giorno.textContent = String(numero);
        cella.appendChild(giorno);

        if (this.mostraPrezzi && info && info.p !== null && info.p !== undefined) {
            var prezzo = document.createElement('span');
            prezzo.className = 'swb-cell-price';
            prezzo.textContent = Math.round(info.p);
            cella.appendChild(prezzo);
        }

        // Selezione in corso: si sceglie la partenza.
        var scegliendoPartenza = this.checkin && !this.checkout;

        var abilitata = scegliendoPartenza
            ? this.selezionabilePartenza(data)
            : this.selezionabileArrivo(data);

        cella.disabled = !abilitata;

        if (data === this.checkin) {
            cella.classList.add('is-checkin');
        }

        if (data === this.checkout) {
            cella.classList.add('is-checkout-sel');
        }

        if (this.checkin && this.checkout && data > this.checkin && data < this.checkout) {
            cella.classList.add('is-inrange');
        }

        if (abilitata) {
            cella.addEventListener('click', function () {
                self.scegli(data);
            });
        }

        return cella;
    };

    Embed.prototype.legenda = function () {
        var voci = [
            ['free', 'libero'],
            ['checkout', 'solo partenza'],
            ['busy', 'occupato']
        ];

        var l = document.createElement('ul');
        l.className = 'swb-legend';

        voci.forEach(function (v) {
            var li = document.createElement('li');
            var q = document.createElement('span');
            q.className = 'swb-legend-box is-' + v[0];
            li.appendChild(q);
            li.appendChild(document.createTextNode(' ' + v[1]));
            l.appendChild(li);
        });

        return l;
    };

    // ── Interazione ───────────────────────────────────────────

    Embed.prototype.scegli = function (data) {
        if (!this.checkin || this.checkout) {
            this.checkin = data;
            this.checkout = null;
        } else {
            this.checkout = data;
        }

        this.aggiorna();
    };

    Embed.prototype.azzera = function () {
        this.checkin = null;
        this.checkout = null;
        this.aggiorna();
    };

    Embed.prototype.aggiorna = function () {
        this.elCheckin.textContent = this.checkin ? this.italiana(this.checkin) : '—';
        this.elCheckout.textContent = this.checkout ? this.italiana(this.checkout) : '—';

        this.elReset.hidden = !this.checkin;

        // Il pulsante di richiesta compare solo quando c'e' un
        // preventivo valido: prima non ci sarebbe nulla da inviare.
        if (this.elBook) {
            this.elBook.hidden = true;
        }

        if (!this.checkin) {
            this.elAiuto.textContent = 'Scegli la data di arrivo sul calendario.';
            this.elAiuto.hidden = false;
            this.elQuote.hidden = true;
        } else if (!this.checkout) {
            var min = this.minimoNotti();
            this.elAiuto.textContent = min > 1
                ? 'Scegli la partenza: il soggiorno minimo è di ' + min + ' notti.'
                : 'Scegli la data di partenza.';
            this.elAiuto.hidden = false;
            this.elQuote.hidden = true;
        } else {
            this.elAiuto.hidden = true;
            this.preventivo();
        }

        this.disegna();
    };

    Embed.prototype.italiana = function (data) {
        var d = daIso(data);
        return d.getDate() + ' ' + MESI[d.getMonth()].slice(0, 3) + ' ' + d.getFullYear();
    };

    // ── Preventivo ────────────────────────────────────────────

    Embed.prototype.preventivo = function () {
        var self = this;

        this.elQuote.hidden = false;
        this.elQuote.innerHTML = '<p class="swb-loading">Calcolo del preventivo…</p>';

        var url = this.api + '?action=quote'
            + '&apartment=' + encodeURIComponent(this.apartment)
            + '&checkin=' + this.checkin
            + '&checkout=' + this.checkout;

        fetch(url, { credentials: 'omit' })
            .then(function (r) { return r.json(); })
            .then(function (risposta) {
                if (!risposta.ok) {
                    self.quoteErrore([risposta.error || 'Preventivo non disponibile.']);
                    return;
                }

                if (!risposta.data.valid) {
                    self.quoteErrore(risposta.data.errors || ['Soggiorno non disponibile.']);
                    return;
                }

                self.quoteMostra(risposta.data);
            })
            .catch(function () {
                self.quoteErrore(['Non è stato possibile calcolare il preventivo.']);
            });
    };

    Embed.prototype.quoteErrore = function (messaggi) {
        this.elQuote.innerHTML = '';

        var box = document.createElement('div');
        box.className = 'swb-quote-error';

        messaggi.forEach(function (m) {
            var p = document.createElement('p');
            p.textContent = m;
            box.appendChild(p);
        });

        this.elQuote.appendChild(box);
    };

    Embed.prototype.quoteMostra = function (d) {
        var self = this;
        var simbolo = d.currency_symbol || this.valuta;

        function soldi(v) {
            return simbolo + ' ' + Number(v).toFixed(2).replace('.', ',');
        }

        function riga(etichetta, valore, classe) {
            var r = document.createElement('div');
            r.className = 'swb-row' + (classe ? ' ' + classe : '');

            var e = document.createElement('span');
            e.textContent = etichetta;

            var v = document.createElement('span');
            v.className = 'swb-row-value';
            v.textContent = valore;

            r.appendChild(e);
            r.appendChild(v);
            return r;
        }

        this.elQuote.innerHTML = '';

        var notteEtichetta = d.nights === 1 ? '1 notte' : d.nights + ' notti';
        this.elQuote.appendChild(riga(notteEtichetta, soldi(d.subtotal)));

        // Dettaglio per notte: mostrato solo se i prezzi non sono
        // tutti uguali, altrimenti ripete la stessa cifra.
        var prezzi = (d.breakdown || []).map(function (b) { return b.price; });
        var variabili = prezzi.some(function (p) { return p !== prezzi[0]; });

        if (variabili) {
            var dettaglio = document.createElement('details');
            dettaglio.className = 'swb-detail';

            var titolo = document.createElement('summary');
            titolo.textContent = 'Dettaglio per notte';
            dettaglio.appendChild(titolo);

            d.breakdown.forEach(function (b) {
                var etichetta = self.italiana(b.date) + (b.label ? ' · ' + b.label : '');
                dettaglio.appendChild(riga(etichetta, soldi(b.price), 'swb-row-small'));
            });

            this.elQuote.appendChild(dettaglio);
        }

        if (d.cleaning_fee > 0) {
            this.elQuote.appendChild(riga('Pulizie', soldi(d.cleaning_fee)));
        }

        this.elQuote.appendChild(riga('Totale', soldi(d.total), 'swb-row-total'));

        if (d.deposit_amount > 0) {
            this.elQuote.appendChild(riga('Caparra alla conferma', soldi(d.deposit_amount), 'swb-row-small'));
            this.elQuote.appendChild(riga('Saldo all\u2019arrivo', soldi(d.balance_amount), 'swb-row-small'));
        }

        if (this.elBook) {
            this.elBook.hidden = false;
        }
    };

    // ==========================================================
    // PRENOTAZIONE
    // ==========================================================

    Embed.prototype.apriForm = function () {
        this.elForm.hidden = false;
        this.elBook.hidden = true;

        var primo = this.elForm.querySelector('[data-swb-field="first_name"]');
        if (primo) {
            primo.focus();
        }

        this.elForm.scrollIntoView({ block: 'nearest' });
    };

    Embed.prototype.chiudiForm = function () {
        this.elForm.hidden = true;
        this.elFormErr.hidden = true;
        this.elBook.hidden = false;
    };

    Embed.prototype.campo = function (nome) {
        var el = this.elForm.querySelector('[data-swb-field="' + nome + '"]');
        return el ? el.value : '';
    };

    Embed.prototype.erroriForm = function (messaggi) {
        this.elFormErr.innerHTML = '';
        this.elFormErr.hidden = false;

        messaggi.forEach(function (m) {
            var p = document.createElement('p');
            p.textContent = m;
            this.elFormErr.appendChild(p);
        }, this);

        this.elFormErr.scrollIntoView({ block: 'nearest' });
    };

    Embed.prototype.invia = function () {
        var self = this;

        if (this.inviando) {
            return;
        }

        // Le date non si prendono dal modulo: sono quelle scelte sul
        // calendario. Il server le riverifica comunque.
        if (!this.checkin || !this.checkout) {
            this.erroriForm(['Scegli prima le date sul calendario.']);
            return;
        }

        var dati = new URLSearchParams();
        dati.set('apartment', this.apartment);
        dati.set('checkin', this.checkin);
        dati.set('checkout', this.checkout);

        ['first_name', 'last_name', 'email', 'phone', 'guests',
         'notes', 'payment_method', 'website'].forEach(function (n) {
            dati.set(n, self.campo(n));
        });

        this.inviando = true;
        this.elSubmit.disabled = true;
        this.elSubmit.textContent = 'Invio in corso…';
        this.elFormErr.hidden = true;

        fetch(this.api + '?action=book', {
            method: 'POST',
            credentials: 'omit',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: dati.toString()
        })
            .then(function (r) { return r.json(); })
            .then(function (risposta) {
                self.inviando = false;
                self.elSubmit.disabled = false;
                self.elSubmit.textContent = 'Invia richiesta';

                if (!risposta.ok) {
                    self.erroriForm([risposta.error || 'Richiesta non riuscita.']);
                    return;
                }

                if (!risposta.data.valid) {
                    self.erroriForm(risposta.data.errors || ['Richiesta non riuscita.']);

                    // Se le date sono state prese nel frattempo, il
                    // calendario va ricaricato: mostrarlo com'era
                    // inviterebbe a riprovare le stesse date.
                    self.caricati = {};
                    self.giorni = {};
                    self.carica(self.mese);
                    return;
                }

                self.codice = risposta.data.code;

                if (risposta.data.pay_now) {
                    self.apriPagamento(risposta.data);
                    return;
                }

                self.conferma(risposta.data);
            })
            .catch(function () {
                self.inviando = false;
                self.elSubmit.disabled = false;
                self.elSubmit.textContent = 'Invia richiesta';
                self.erroriForm(['Non è stato possibile inviare la richiesta.']);
            });
    };

    Embed.prototype.conferma = function (d) {
        this.elForm.hidden = true;
        this.elDone.hidden = false;
        this.elDone.innerHTML = '';

        var titolo = document.createElement('p');
        titolo.className = 'swb-done-title';
        titolo.textContent = d.confermata ? 'Prenotazione confermata' : 'Richiesta registrata';
        this.elDone.appendChild(titolo);

        var codice = document.createElement('p');
        codice.className = 'swb-done-code';
        codice.textContent = d.code;
        this.elDone.appendChild(codice);

        var testo = document.createElement('p');
        testo.textContent = d.message || 'Ti contatteremo al più presto.';
        this.elDone.appendChild(testo);

        var riepilogo = document.createElement('p');
        riepilogo.className = 'swb-done-sum';
        riepilogo.textContent = this.italiana(d.checkin) + ' → ' + this.italiana(d.checkout)
            + ' · ' + d.nights + (d.nights === 1 ? ' notte' : ' notti')
            + (d.total > 0
                ? ' · ' + (d.currency || this.valuta) + ' '
                    + Number(d.total).toFixed(2).replace('.', ',')
                : '');
        this.elDone.appendChild(riepilogo);

        this.elDone.scrollIntoView({ block: 'nearest' });
    };

    // ==========================================================
    // PAGAMENTO
    // ==========================================================

    Embed.prototype.apriPagamento = function (d) {
        var self = this;

        this.elForm.hidden = true;
        this.elPay.hidden = false;

        var simbolo = d.currency || this.valuta;
        var dovuto = d.deposit > 0 ? d.deposit : d.total;

        this.elPayIntro.textContent = 'Richiesta ' + d.code
            + ' registrata. Per confermarla versa ' + simbolo + ' '
            + Number(dovuto).toFixed(2).replace('.', ',')
            + (d.deposit > 0 ? ' di caparra.' : '.');

        this.caricaPayPal(function (ok) {
            if (!ok) {
                self.erroriPagamento([
                    'Non è stato possibile caricare il pagamento. '
                    + 'Annota il codice ' + d.code + ' e contattaci.'
                ]);
                return;
            }

            self.pulsantiPayPal();
        });

        this.elPay.scrollIntoView({ block: 'nearest' });
    };

    /** Carica l'SDK una volta sola per pagina. */
    Embed.prototype.caricaPayPal = function (fatto) {
        if (window.paypal) {
            fatto(true);
            return;
        }

        if (!this.paypalId) {
            fatto(false);
            return;
        }

        var esistente = document.getElementById('swb-paypal-sdk');

        if (esistente) {
            esistente.addEventListener('load', function () { fatto(true); });
            esistente.addEventListener('error', function () { fatto(false); });
            return;
        }

        var s = document.createElement('script');
        s.id = 'swb-paypal-sdk';
        s.src = 'https://www.paypal.com/sdk/js?client-id='
            + encodeURIComponent(this.paypalId)
            + '&currency=' + encodeURIComponent(this.valutaCodice)
            + '&intent=capture';
        s.onload = function () { fatto(true); };
        s.onerror = function () { fatto(false); };

        document.head.appendChild(s);
    };

    Embed.prototype.pulsantiPayPal = function () {
        var self = this;

        this.elPayPal.innerHTML = '';

        window.paypal.Buttons({
            // L'ordine lo apre il server: qui non si indica alcun
            // importo, perche' un importo scritto nel browser
            // sarebbe un importo modificabile.
            createOrder: function () {
                var dati = new URLSearchParams();
                dati.set('code', self.codice);

                return fetch(self.api + '?action=paypal.create', {
                    method: 'POST',
                    credentials: 'omit',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: dati.toString()
                })
                    .then(function (r) { return r.json(); })
                    .then(function (risposta) {
                        if (!risposta.ok || !risposta.data.valid) {
                            var m = (risposta.data && risposta.data.errors)
                                ? risposta.data.errors
                                : ['Non è stato possibile avviare il pagamento.'];
                            self.erroriPagamento(m);
                            throw new Error('create fallita');
                        }

                        return risposta.data.order_id;
                    });
            },

            // Il ritorno da PayPal non conferma nulla: si chiede al
            // server di incassare e si aspetta la sua risposta.
            onApprove: function (data) {
                var dati = new URLSearchParams();
                dati.set('code', self.codice);
                dati.set('order_id', data.orderID);

                self.elPayPal.innerHTML = '';
                self.elPayIntro.textContent = 'Verifica del pagamento in corso…';

                return fetch(self.api + '?action=paypal.capture', {
                    method: 'POST',
                    credentials: 'omit',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: dati.toString()
                })
                    .then(function (r) { return r.json(); })
                    .then(function (risposta) {
                        if (!risposta.ok || !risposta.data.valid) {
                            var m = (risposta.data && risposta.data.errors)
                                ? risposta.data.errors
                                : ['Il pagamento non è stato confermato.'];
                            self.elPayIntro.textContent = '';
                            self.erroriPagamento(m);
                            return;
                        }

                        self.elPay.hidden = true;
                        self.conferma({
                            code: risposta.data.code,
                            message: risposta.data.message,
                            checkin: self.checkin,
                            checkout: self.checkout,
                            nights: notti(self.checkin, self.checkout),
                            total: 0,
                            currency: self.valuta,
                            confermata: true
                        });
                    })
                    .catch(function () {
                        self.elPayIntro.textContent = '';
                        self.erroriPagamento([
                            'Il pagamento potrebbe essere stato addebitato ma non '
                            + 'siamo riusciti a verificarlo. Contattaci indicando il '
                            + 'codice ' + self.codice + '.'
                        ]);
                    });
            },

            onCancel: function () {
                self.erroriPagamento([
                    'Pagamento annullato. La richiesta ' + self.codice
                    + ' resta in attesa: puoi riprovare.'
                ]);
                self.pulsantiPayPal();
            },

            onError: function () {
                self.erroriPagamento([
                    'Si è verificato un problema con il pagamento. '
                    + 'La richiesta ' + self.codice + ' resta in attesa.'
                ]);
            }
        }).render(this.elPayPal);
    };

    Embed.prototype.erroriPagamento = function (messaggi) {
        this.elPayErr.innerHTML = '';
        this.elPayErr.hidden = false;

        messaggi.forEach(function (m) {
            var p = document.createElement('p');
            p.textContent = m;
            this.elPayErr.appendChild(p);
        }, this);
    };

    // ==========================================================
    // AVVIO
    // ==========================================================

    function avvia() {
        var riquadri = document.querySelectorAll('.swb-embed[data-swb-apartment]');

        Array.prototype.forEach.call(riquadri, function (r) {
            if (!r.getAttribute('data-swb-ready')) {
                r.setAttribute('data-swb-ready', '1');
                new Embed(r);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', avvia);
    } else {
        avvia();
    }
}());
