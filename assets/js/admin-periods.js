/**
 * SW Booking - Righe di periodo nel pannello
 *
 * Aggiunge e toglie le righe "dal / al" nei moduli dei prezzi e
 * delle chiusure. Nient'altro: il salvataggio e la verifica restano
 * al server, che non si fida comunque di cio' che arriva.
 *
 * Senza JavaScript il modulo resta usabile: le righe gia' presenti
 * si compilano e si salvano, semplicemente non se ne aggiungono di
 * nuove senza ricaricare.
 */

(function () {
    'use strict';

    function collega(radice) {
        var elenco = radice.querySelector('[data-swb-role="periods"]');
        var aggiungi = radice.querySelector('[data-swb-role="add"]');

        if (!elenco || !aggiungi) {
            return;
        }

        /** Nasconde il pulsante "Togli" quando resta una riga sola. */
        function aggiorna() {
            var righe = elenco.querySelectorAll('[data-swb-role="period"]');

            Array.prototype.forEach.call(righe, function (r) {
                var b = r.querySelector('[data-swb-role="remove"]');
                if (b) {
                    b.hidden = righe.length < 2;
                }
            });
        }

        aggiungi.addEventListener('click', function () {
            var righe = elenco.querySelectorAll('[data-swb-role="period"]');

            if (righe.length === 0) {
                return;
            }

            var copia = righe[righe.length - 1].cloneNode(true);

            Array.prototype.forEach.call(copia.querySelectorAll('input'), function (i) {
                i.value = '';
            });

            elenco.appendChild(copia);
            aggiorna();

            var primo = copia.querySelector('input');
            if (primo) {
                primo.focus();
            }
        });

        // Delega sul contenitore: le righe aggiunte dopo funzionano
        // senza doverle collegare una per una.
        elenco.addEventListener('click', function (e) {
            var b = e.target.closest('[data-swb-role="remove"]');

            if (!b) {
                return;
            }

            var riga = b.closest('[data-swb-role="period"]');
            var righe = elenco.querySelectorAll('[data-swb-role="period"]');

            if (riga && righe.length > 1) {
                riga.remove();
                aggiorna();
            }
        });

        aggiorna();
    }

    function avvia() {
        Array.prototype.forEach.call(
            document.querySelectorAll('form'),
            collega
        );
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', avvia);
    } else {
        avvia();
    }
}());
