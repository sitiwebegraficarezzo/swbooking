<?php

/**
 * SW Booking - Prenotazioni
 *
 * AUTORITA' sulla domanda "questa prenotazione e' accettabile?"
 * (SPECIFICHE.md par. 1.15). Compone le altre due autorita' -
 * disponibilita' e prezzo - e decide se scrivere.
 *
 * ==============================================================
 * NON SI FIDA DI NULLA
 * ==============================================================
 *
 * Del browser arrivano solo le date, il numero di ospiti e i dati
 * dell'ospite. Prezzi, notti, totali e caparra sono SEMPRE
 * ricalcolati qui: un importo che arriva dalla richiesta e' un
 * importo che l'utente puo' scrivere.
 *
 * La disponibilita' viene riverificata anche se il calendario
 * l'aveva gia' controllata. Fra la selezione delle date e l'invio
 * del modulo passano minuti, e in quei minuti qualcun altro
 * prenota.
 *
 * ==============================================================
 * IL BLOCCO CONTRO LA DOPPIA PRENOTAZIONE
 * ==============================================================
 *
 * Rileggere la disponibilita' non basta: fra la lettura e la
 * scrittura resta una finestra di millisecondi in cui una seconda
 * richiesta legge "libero" e scrive a sua volta.
 *
 *     A: legge libero
 *                        B: legge libero
 *     A: scrive
 *                        B: scrive        <- doppia prenotazione
 *
 * create() apre percio' una transazione, blocca con FOR UPDATE le
 * righe delle prenotazioni sovrapposte, verifica, scrive e chiude.
 * La seconda richiesta attende il rilascio e trova le date occupate.
 *
 * ==============================================================
 * LO SNAPSHOT ECONOMICO
 * ==============================================================
 *
 * Il dettaglio dei prezzi viene salvato nella prenotazione. Se fra
 * sei mesi le tariffe cambiano, la prenotazione mantiene gli importi
 * con cui e' stata venduta: riaprirla mostrerebbe altrimenti cifre
 * diverse da quelle pattuite, ed e' una discussione che non si vince.
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\Db;
use SWB\Core\H;
use SWB\Core\Log;
use SWB\Core\Setting;
use SWB\Models\Apartment;
use SWB\Models\Booking;
use Throwable;

defined('SWB') || exit;

final class BookingService
{
    /**
     * Durata della riserva tecnica, in minuti.
     *
     * Tiene le date mentre l'ospite compila il modulo, quando il
     * metodo di pagamento non e' ancora noto o non richiede attesa.
     */
    private const HOLD_MINUTES = 20;

    /**
     * Giorni concessi per eseguire un bonifico.
     *
     * Un bonifico non arriva in tempo reale: fra ordine, valuta e
     * fine settimana passano giorni, e una riserva di venti minuti
     * annullerebbe ogni prenotazione prima ancora che il denaro
     * parta.
     */
    private const BANK_TRANSFER_DAYS = 3;

    /** Caratteri del codice: niente 0/O/1/I, che si confondono al telefono. */
    private const CODE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const CODE_LENGTH = 6;

    private const CODE_MAX_TRIES = 20;

    private Booking $bookings;
    private Apartment $apartments;
    private AvailabilityService $availability;
    private PricingService $pricing;

    public function __construct()
    {
        $this->bookings = new Booking();
        $this->apartments = new Apartment();
        $this->availability = new AvailabilityService();
        $this->pricing = new PricingService();
    }

    /**
     * Crea una prenotazione in attesa.
     *
     * $dati contiene SOLO cio' che l'ospite puo' legittimamente
     * scegliere: appartamento, date, ospiti, recapiti, metodo di
     * pagamento, note. Tutto il resto e' calcolato.
     *
     *     [
     *       'ok'      => bool,
     *       'errors'  => string[],   quando ok e' falso
     *       'booking' => array,      quando ok e' vero
     *     ]
     *
     * @param  array<string, mixed> $dati
     * @return array<string, mixed>
     */
    public function create(array $dati): array
    {
        $apartmentId = (int) ($dati['apartment_id'] ?? 0);
        $checkin = (string) ($dati['checkin'] ?? '');
        $checkout = (string) ($dati['checkout'] ?? '');
        $guests = (int) ($dati['guests'] ?? 1);

        $apartment = $this->apartments->find($apartmentId);

        if ($apartment === null || (int) $apartment['is_active'] !== 1) {
            return $this->rifiuta('L\'appartamento richiesto non e\' disponibile.');
        }

        if (!H::validDate($checkin) || !H::validDate($checkout)) {
            return $this->rifiuta('Le date selezionate non sono valide.');
        }

        // Il preventivo e' anche la verifica delle regole di
        // soggiorno: minimo e massimo notti, ospiti, prezzo definito.
        // Non esiste un secondo posto in cui quelle regole vivono.
        $preventivo = $this->pricing->quote($apartmentId, $checkin, $checkout, $guests);

        if (!$preventivo['valid']) {
            return ['ok' => false, 'errors' => $preventivo['errors']];
        }

        // Le pending scadute vanno liberate prima di verificare, o
        // continuerebbero a occupare date che nessuno sta piu'
        // acquistando.
        $this->expireStale();

        try {
            Db::begin();

            // Blocca le righe sovrapposte: da qui fino al commit,
            // nessun'altra richiesta puo' inserire sulle stesse date.
            $occupate = $this->bookings->findOverlappingForUpdate($apartmentId, $checkin, $checkout);

            if ($occupate !== []) {
                Db::rollback();

                return $this->rifiuta('Le date selezionate non sono piu\' disponibili.');
            }

            // I blocchi manuali non partecipano alla corsa - li crea
            // solo il proprietario dal pannello - ma vanno comunque
            // verificati: potrebbe averne aggiunto uno nel frattempo.
            if (!$this->availability->isRangeAvailable($apartmentId, $checkin, $checkout)) {
                Db::rollback();

                return $this->rifiuta('Le date selezionate non sono piu\' disponibili.');
            }

            $id = $this->bookings->insert($this->comporre($dati, $apartment, $preventivo));

            Db::commit();
        } catch (Throwable $e) {
            if (Db::inTransaction()) {
                Db::rollback();
            }

            Log::error('booking', 'Creazione prenotazione non riuscita', [
                'apartment' => $apartmentId,
                'checkin'   => $checkin,
                'checkout'  => $checkout,
                'errore'    => $e->getMessage(),
            ]);

            return $this->rifiuta(
                'Non e\' stato possibile registrare la richiesta. Riprova fra qualche istante.'
            );
        }

        $prenotazione = $this->bookings->find($id);

        Log::info('booking', 'Prenotazione creata', [
            'ref_id' => $id,
            'codice' => $prenotazione['code'] ?? '',
        ]);

        // Le notifiche non possono far fallire nulla: il metodo non
        // solleva eccezioni e il suo esito non viene letto, come per
        // la sincronizzazione del calendario.
        (new MailService())->bookingCreated($id);

        return ['ok' => true, 'errors' => [], 'booking' => $prenotazione];
    }

    /**
     * Registra il pagamento ricevuto e conferma la prenotazione.
     *
     * E' l'unica via per portare un bonifico a "pagato": nessun
     * automatismo puo' farlo, perche' nessun accredito bancario
     * arriva in tempo reale al software. Lo decide chi guarda il
     * conto.
     *
     * ==============================================================
     * UNA PRENOTAZIONE SCADUTA NON SI CONFERMA
     * ==============================================================
     *
     * Le sue date sono tornate libere nell'istante in cui e' scaduta,
     * e potrebbero essere gia' state vendute a un altro ospite.
     * Confermarla creerebbe la doppia prenotazione che tutto il resto
     * del codice lavora per impedire.
     *
     * Il controllo non si limita allo stato registrato: verifica
     * anche il termine, perche' una prenotazione puo' essere scaduta
     * di fatto senza che nessuno l'abbia ancora marcata.
     *
     * @param  int         $id
     * @param  string      $paymentStatus 'deposit_paid' oppure 'paid'
     * @return array{ok: bool, errors: array<int, string>}
     */
    public function confirmPayment(int $id, string $paymentStatus = 'deposit_paid'): array
    {
        if (!in_array($paymentStatus, ['deposit_paid', 'paid'], true)) {
            return $this->rifiuta('Stato di pagamento non riconosciuto.');
        }

        $prenotazione = $this->bookings->find($id);

        if ($prenotazione === null) {
            return $this->rifiuta('Prenotazione non trovata.');
        }

        $stato = (string) $prenotazione['status'];

        if ($stato === 'cancelled' || $stato === 'expired') {
            return $this->rifiuta(
                'Questa prenotazione e\' ' . ($stato === 'expired' ? 'scaduta' : 'annullata')
                . ': le sue date sono tornate disponibili e potrebbero essere gia\' state '
                . 'prenotate da altri. Creane una nuova dal pannello se l\'ospite conferma.'
            );
        }

        $termine = (string) ($prenotazione['expires_at'] ?? '');

        if ($stato === 'pending' && $termine !== '' && $termine < date('Y-m-d H:i:s')) {
            // Scaduta di fatto ma non ancora marcata: la si registra
            // adesso, invece di confermare una prenotazione che il
            // calendario considera gia' liberata.
            $this->bookings->update($id, ['status' => 'expired']);

            return $this->rifiuta(
                'Il termine per il pagamento e\' trascorso: la prenotazione e\' scaduta '
                . 'e le sue date sono tornate disponibili.'
            );
        }

        $this->bookings->update($id, [
            'status'         => 'confirmed',
            'payment_status' => $paymentStatus,
            // Confermata, non scade piu': il termine ha esaurito il
            // suo scopo e lasciarlo confonderebbe chi legge.
            'expires_at'     => null,
        ]);

        Log::info('booking', 'Pagamento confermato', [
            'ref_id' => $id,
            'stato'  => $paymentStatus,
        ]);

        // ==========================================================
        // LA SINCRONIZZAZIONE NON PUO' FAR FALLIRE LA CONFERMA
        // ==========================================================
        //
        // Da qui in poi la prenotazione E' confermata: e' scritto nel
        // database e il denaro e' stato incassato. Google e' un
        // comodo di piu', e un suo guasto non deve tornare indietro
        // fino a chi sta pagando.
        //
        // syncBooking() non solleva eccezioni e registra da se' gli
        // errori: l'esito non viene nemmeno letto, perche' non c'e'
        // nulla che questo metodo debba deciderci sopra. Il pannello
        // mostrera' l'errore e il pulsante per riprovare.
        //
        // E' l'unico punto di aggancio: ci passano sia la conferma
        // manuale del bonifico sia quella automatica di PayPal.
        (new GoogleCalendarService())->syncBooking($id);

        (new MailService())->bookingConfirmed($id);

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Annulla una prenotazione.
     *
     * Le date tornano immediatamente disponibili.
     *
     * ==============================================================
     * L'ANNULLAMENTO NON PUO' FALLIRE PER COLPA DI GOOGLE
     * ==============================================================
     *
     * L'evento viene rimosso dal calendario PRIMA di annullare,
     * perche' finche' la prenotazione e' confermata l'evento ha
     * ancora senso. Ma se la rimozione non riesce, l'annullamento
     * procede lo stesso: le date devono tornare vendibili subito.
     *
     * Il contrario - rifiutare l'annullamento perche' Google non
     * risponde - lascerebbe occupate delle date che il proprietario
     * ha gia' deciso di liberare.
     *
     * L'esito della rimozione viene restituito come avviso, non come
     * errore: l'operazione richiesta e' riuscita, c'e' solo un
     * appuntamento rimasto nel calendario che si potra' togliere dal
     * pannello.
     *
     * @return array{ok: bool, errors: array<int, string>, warning?: string}
     */
    public function cancel(int $id): array
    {
        $prenotazione = $this->bookings->find($id);

        if ($prenotazione === null) {
            return $this->rifiuta('Prenotazione non trovata.');
        }

        if ((string) $prenotazione['status'] === 'cancelled') {
            // Gia' annullata: non si ripete nulla, e soprattutto non
            // si richiama Google per un evento gia' rimosso.
            return ['ok' => true, 'errors' => []];
        }

        $avviso = '';

        if (trim((string) ($prenotazione['gcal_event_id'] ?? '')) !== '') {
            $rimozione = (new GoogleCalendarService())->removeBooking($id);

            if (!$rimozione['ok']) {
                $avviso = 'L\'evento nel calendario Google non e\' stato rimosso: '
                    . $rimozione['message']
                    . ' Puoi riprovare dall\'elenco delle prenotazioni.';
            }
        }

        $this->bookings->update($id, ['status' => 'cancelled', 'expires_at' => null]);

        Log::info('booking', 'Prenotazione annullata', ['ref_id' => $id]);

        (new MailService())->bookingCancelled($id);

        $esito = ['ok' => true, 'errors' => []];

        if ($avviso !== '') {
            $esito['warning'] = $avviso;
        }

        return $esito;
    }

    /**
     * Libera le prenotazioni in attesa oltre il termine.
     *
     * Vale per ogni metodo, perche' il termine e' gia' stato
     * calcolato secondo il metodo al momento della creazione: venti
     * minuti per una riserva, tre giorni per un bonifico. Qui non si
     * distingue, e non si deve: la regola su quanto tempo concedere
     * vive in un punto solo, deadlineFor().
     *
     * Chiamata a ogni creazione e a ogni apertura dell'elenco nel
     * pannello: finche' non esiste un cron, e' cosi' che le date
     * tornano disponibili. Un cron potra' aggiungersi senza
     * modificare nulla - chiamerebbe questo stesso metodo.
     */
    public function expireStale(): int
    {
        $scadute = $this->bookings->expireStale();

        // Ogni cliente viene avvisato che le sue date sono tornate
        // libere: e' l'unico modo in cui puo' saperlo, e se ha
        // pagato in ritardo deve poterci scrivere.
        $posta = new MailService();

        foreach ($scadute as $id) {
            $posta->bookingExpired($id);
        }

        return count($scadute);
    }

    // ==========================================================
    // COMPOSIZIONE
    // ==========================================================

    /**
     * Riga da scrivere, composta dai dati verificati.
     *
     * Nessun importo proviene dalla richiesta: subtotale, pulizie,
     * totale, caparra e saldo arrivano tutti dal preventivo appena
     * calcolato.
     *
     * @param  array<string, mixed> $dati
     * @param  array<string, mixed> $apartment
     * @param  array<string, mixed> $preventivo
     * @return array<string, mixed>
     */
    private function comporre(array $dati, array $apartment, array $preventivo): array
    {
        $metodo = (string) ($dati['payment_method'] ?? '');
        $metodo = in_array($metodo, ['paypal', 'bank_transfer'], true) ? $metodo : null;

        return [
            'code'         => $this->generateCode(),
            'apartment_id' => (int) $apartment['id'],
            'checkin'      => (string) $dati['checkin'],
            'checkout'     => (string) $dati['checkout'],
            'nights'       => (int) $preventivo['nights'],
            'guests'       => (int) $preventivo['guests'],

            'customer_first_name' => trim((string) ($dati['first_name'] ?? '')),
            'customer_last_name'  => trim((string) ($dati['last_name'] ?? '')),
            'customer_email'      => trim((string) ($dati['email'] ?? '')),
            'customer_phone'      => trim((string) ($dati['phone'] ?? '')),
            'customer_notes'      => trim((string) ($dati['notes'] ?? '')),

            // Lo snapshot: gli importi restano quelli pattuiti anche
            // se le tariffe cambiano.
            'price_breakdown' => json_encode(
                $preventivo['breakdown'],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ),
            'subtotal'       => (float) $preventivo['subtotal'],
            'cleaning_fee'   => (float) $preventivo['cleaning_fee'],
            'total'          => (float) $preventivo['total'],
            'deposit_amount' => (float) $preventivo['deposit_amount'],
            'balance_amount' => (float) $preventivo['balance_amount'],
            'currency'       => (string) $preventivo['currency'],

            // Tre assi indipendenti (DATABASE.md par. 3.4). Il metodo
            // e' registrato ma nessun pagamento e' ancora possibile:
            // il flusso arriva con le release successive.
            'status'         => 'pending',
            'payment_method' => $metodo,
            'payment_status' => 'pending',

            'expires_at' => $this->deadlineFor($metodo),
            'source'     => 'web',
            // L'indirizzo arriva dal controller: un servizio che
            // interroga Http smetterebbe di essere utilizzabile fuori
            // da una richiesta web (par. 1.12).
            'ip_address' => trim((string) ($dati['ip_address'] ?? '')) ?: null,
        ];
    }

    /**
     * Termine entro cui la prenotazione deve essere conclusa.
     *
     * ==============================================================
     * expires_at HA UN SOLO SIGNIFICATO
     * ==============================================================
     *
     * Risponde sempre alla stessa domanda: fino a quando questa
     * prenotazione tiene occupate le date. Cambia solo la durata,
     * perche' cambia cosa si sta aspettando.
     *
     *   bonifico    tre giorni: il tempo perche' il denaro arrivi e
     *               l'amministratore lo veda sul conto
     *   altro       la riserva breve, che tiene le date mentre
     *               l'ospite completa
     *
     * I due termini non coesistono mai: quando l'ospite sceglie il
     * bonifico, la riserva breve ha gia' esaurito il suo scopo. Un
     * secondo campo distinguerebbe due cose che non si incontrano
     * (SPECIFICHE.md par. 1.15).
     *
     * PayPal non riceve il termine lungo: un pagamento in linea
     * riesce o fallisce subito, e tenere le date per tre giorni
     * significherebbe regalarle a chi ha solo aperto la pagina.
     */
    private function deadlineFor(?string $metodo): string
    {
        if ($metodo === 'bank_transfer') {
            return date('Y-m-d H:i:s', time() + ($this->bankTransferDays() * 86400));
        }

        return date('Y-m-d H:i:s', time() + ($this->holdMinutes() * 60));
    }

    /**
     * Giorni concessi per il bonifico.
     */
    private function bankTransferDays(): int
    {
        $giorni = Setting::getInt('payment_bank_days', self::BANK_TRANSFER_DAYS);

        return $giorni > 0 ? $giorni : self::BANK_TRANSFER_DAYS;
    }

    /**
     * Durata della riserva breve, in minuti.
     */
    private function holdMinutes(): int
    {
        $minuti = Setting::getInt('booking_hold_minutes', self::HOLD_MINUTES);

        return $minuti > 0 ? $minuti : self::HOLD_MINUTES;
    }

    /**
     * Codice leggibile da dettare al telefono.
     *
     * Niente 0, O, 1 e I: al telefono si confondono, e il codice
     * serve proprio a essere comunicato a voce.
     */
    private function generateCode(): string
    {
        for ($tentativo = 0; $tentativo < self::CODE_MAX_TRIES; $tentativo++) {
            $codice = 'SWB-';

            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $codice .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }

            if (!$this->bookings->codeExists($codice)) {
                return $codice;
            }
        }

        // Improbabile con trentadue caratteri elevati alla sesta; se
        // accade, l'orario rende il codice comunque unico.
        return 'SWB-' . strtoupper(base_convert((string) time(), 10, 32));
    }

    /**
     * Esito negativo con un solo messaggio.
     *
     * @return array<string, mixed>
     */
    private function rifiuta(string $messaggio): array
    {
        return ['ok' => false, 'errors' => [$messaggio]];
    }
}
