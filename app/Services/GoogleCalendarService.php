<?php

/**
 * SW Booking - Sincronizzazione con Google Calendar
 *
 * Scrive un evento nel calendario del proprietario quando una
 * prenotazione viene confermata, cosi' che le date occupate si
 * vedano dal telefono senza aprire il pannello.
 *
 * ==============================================================
 * GOOGLE NON DECIDE LA DISPONIBILITA'
 * ==============================================================
 *
 * La fonte della verita' resta il database, interrogato da
 * AvailabilityService. Questo servizio SCRIVE su Google e non legge
 * mai da Google per stabilire se una data sia libera.
 *
 * Se fosse il contrario, una connessione lenta o un calendario
 * condiviso per errore deciderebbero cosa e' vendibile, e il
 * calendario pubblico dipenderebbe da un servizio esterno per
 * funzionare.
 *
 * ==============================================================
 * IL PAGAMENTO VALE PIU' DELLA SINCRONIZZAZIONE
 * ==============================================================
 *
 * Un errore qui non annulla nulla, non tocca gli stati e non fa
 * fallire la conferma: viene registrato nella prenotazione e nel
 * registro, e resta un pulsante per riprovare. Una prenotazione
 * pagata e confermata che non compare su Google e' un fastidio; una
 * prenotazione persa perche' Google non rispondeva sarebbe un danno.
 *
 * ==============================================================
 * UN EVENTO SOLO
 * ==============================================================
 *
 * Se la prenotazione ha gia' un identificativo di evento, non se ne
 * crea un altro. La conferma puo' essere ripetuta - un doppio clic
 * nel pannello, un incasso rigiocato - e il calendario del
 * proprietario non deve riempirsi di doppioni.
 *
 * ==============================================================
 * UN CALENDARIO PER UNITA'
 * ==============================================================
 *
 * Le credenziali sono generali - un solo account di servizio per
 * l'installazione - ma il calendario e' di ogni appartamento. Chi
 * gestisce tre camere le tiene su tre calendari distinti, e li vede
 * separati sul telefono.
 *
 * Un'unita' senza identificativo viene saltata: la prenotazione
 * funziona normalmente e il pannello segnala la configurazione
 * mancante.
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\H;
use SWB\Core\Log;
use SWB\Core\Setting;
use SWB\Models\Apartment;
use SWB\Models\Booking;
use Throwable;

defined('SWB') || exit;

final class GoogleCalendarService
{
    private Booking $bookings;
    private Apartment $apartments;
    private GoogleClient $google;

    public function __construct()
    {
        $this->bookings = new Booking();
        $this->apartments = new Apartment();
        $this->google = new GoogleClient();
    }

    /**
     * Sincronizza una prenotazione confermata.
     *
     * NON solleva mai eccezioni: chi la chiama sta concludendo un
     * pagamento, e un guasto di Google non deve propagarsi fin li'.
     *
     *     ['ok' => bool, 'message' => string, 'event_id' => ?string]
     *
     * @return array<string, mixed>
     */
    public function syncBooking(int $bookingId): array
    {
        try {
            return $this->esegui($bookingId);
        } catch (Throwable $e) {
            // Rete di sicurezza: qualunque cosa accada, chi ha
            // chiamato deve poter proseguire.
            Log::error('gcal', 'Sincronizzazione interrotta da un errore', [
                'ref_id' => $bookingId,
                'errore' => $e->getMessage(),
            ]);

            $this->registraErrore($bookingId, 'Errore imprevisto durante la sincronizzazione.');

            return [
                'ok'       => false,
                'message'  => 'Errore imprevisto durante la sincronizzazione.',
                'event_id' => null,
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function esegui(int $bookingId): array
    {
        if (!GoogleClient::isUsable()) {
            // Non e' un errore: la sincronizzazione e' semplicemente
            // spenta. Non si registra nulla nella prenotazione,
            // altrimenti ogni conferma lascerebbe un avviso su una
            // funzione che nessuno ha chiesto.
            return $this->esito(false, 'Sincronizzazione Google non attiva.', null);
        }

        $prenotazione = $this->bookings->find($bookingId);

        if ($prenotazione === null) {
            return $this->esito(false, 'Prenotazione non trovata.', null);
        }

        // Un evento esiste gia': non se ne crea un secondo.
        $esistente = trim((string) ($prenotazione['gcal_event_id'] ?? ''));

        if ($esistente !== '') {
            return $this->esito(true, 'Evento gia\' presente nel calendario.', $esistente);
        }

        // Si sincronizzano solo le prenotazioni confermate. Una in
        // attesa puo' ancora scadere, e una annullata non deve
        // occupare il calendario di nessuno.
        if ((string) $prenotazione['status'] !== 'confirmed') {
            return $this->esito(
                false,
                'Solo le prenotazioni confermate vengono sincronizzate.',
                null
            );
        }

        $appartamento = $this->apartments->find((int) $prenotazione['apartment_id']);

        $calendario = $this->calendarioPer($appartamento);

        if ($calendario === '') {
            // Non e' un guasto: e' una configurazione mancante, e la
            // prenotazione e' gia' stata confermata. Si registra
            // perche' il pannello lo mostri, e si prosegue.
            $messaggio = 'Nessun calendario Google impostato per '
                . (string) ($appartamento['name'] ?? 'questo appartamento') . '.';

            $this->registraErrore($bookingId, $messaggio);

            return $this->esito(false, $messaggio, null);
        }

        $eventoId = $this->google->createEvent(
            $calendario,
            $this->comporreEvento($prenotazione, $appartamento)
        );

        if ($eventoId === null) {
            $messaggio = $this->google->lastError() !== ''
                ? $this->google->lastError()
                : 'Creazione dell\'evento non riuscita.';

            $this->registraErrore($bookingId, $messaggio);

            return $this->esito(false, $messaggio, null);
        }

        $this->bookings->update($bookingId, [
            'gcal_event_id'  => $eventoId,
            'gcal_synced_at' => date('Y-m-d H:i:s'),
            'gcal_error'     => null,
        ]);

        Log::info('gcal', 'Evento creato', [
            'ref_id' => $bookingId,
            'evento' => $eventoId,
        ]);

        return $this->esito(true, 'Evento creato nel calendario.', $eventoId);
    }

    /**
     * Rimuove dal calendario l'evento di una prenotazione.
     *
     * Come syncBooking(), NON solleva mai eccezioni: chi la chiama
     * sta annullando una prenotazione, e quell'operazione deve
     * concludersi anche se Google non risponde.
     *
     * @return array<string, mixed>
     */
    public function removeBooking(int $bookingId): array
    {
        try {
            return $this->rimuovi($bookingId);
        } catch (Throwable $e) {
            Log::error('gcal', 'Rimozione interrotta da un errore', [
                'ref_id' => $bookingId,
                'errore' => $e->getMessage(),
            ]);

            $this->registraErrore($bookingId, 'Errore imprevisto durante la rimozione.');

            return $this->esito(false, 'Errore imprevisto durante la rimozione.', null);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function rimuovi(int $bookingId): array
    {
        $prenotazione = $this->bookings->find($bookingId);

        if ($prenotazione === null) {
            return $this->esito(false, 'Prenotazione non trovata.', null);
        }

        $evento = trim((string) ($prenotazione['gcal_event_id'] ?? ''));

        // Nessun evento da rimuovere: non e' un errore, e' il caso
        // piu' frequente. Una prenotazione mai sincronizzata, o
        // annullata quando era ancora in attesa, non ha nulla su
        // Google.
        if ($evento === '') {
            return $this->esito(true, 'Nessun evento da rimuovere.', null);
        }

        if (!GoogleClient::isUsable()) {
            // La sincronizzazione e' stata spenta dopo che l'evento
            // era stato creato: resta su Google e non possiamo
            // toccarlo. Va detto, perche' l'evento c'e' ancora.
            $this->registraErrore(
                $bookingId,
                'Evento ancora presente su Google: la sincronizzazione e\' disattivata.'
            );

            return $this->esito(
                false,
                'La sincronizzazione Google e\' disattivata: l\'evento resta nel calendario.',
                $evento
            );
        }

        $appartamento = $this->apartments->find((int) $prenotazione['apartment_id']);

        $calendario = $this->calendarioPer($appartamento);

        if ($calendario === '') {
            $messaggio = 'Nessun calendario Google impostato per questo appartamento: '
                . 'l\'evento non puo\' essere rimosso.';

            $this->registraErrore($bookingId, $messaggio);

            return $this->esito(false, $messaggio, $evento);
        }

        if (!$this->google->deleteEvent($calendario, $evento)) {
            $messaggio = $this->google->lastError() !== ''
                ? $this->google->lastError()
                : 'Eliminazione dell\'evento non riuscita.';

            // L'identificativo NON viene azzerato: senza, il pulsante
            // per riprovare non saprebbe piu' quale evento eliminare,
            // e resterebbe un appuntamento fantasma nel calendario del
            // proprietario.
            $this->registraErrore($bookingId, $messaggio);

            return $this->esito(false, $messaggio, $evento);
        }

        // Riuscita: si azzerano i dati di sincronizzazione, perche'
        // ora non c'e' piu' nulla da tenere in relazione.
        $this->bookings->update($bookingId, [
            'gcal_event_id'  => null,
            'gcal_synced_at' => date('Y-m-d H:i:s'),
            'gcal_error'     => null,
        ]);

        Log::info('gcal', 'Evento rimosso', [
            'ref_id' => $bookingId,
            'evento' => $evento,
        ]);

        return $this->esito(true, 'Evento rimosso dal calendario.', null);
    }

    // ==========================================================
    // COMPOSIZIONE
    // ==========================================================

    /**
     * Evento da scrivere.
     *
     * ==============================================================
     * E' UN EVENTO DI GIORNATA INTERA
     * ==============================================================
     *
     * Un soggiorno non ha un'ora di inizio nota: inventare "dalle
     * 15:00 alle 10:00" riempirebbe il calendario di orari falsi, e
     * su un telefono un evento con orario occupa una riga sottile
     * invece della barra che attraversa i giorni.
     *
     * Google vuole start.date e end.date, con la FINE ESCLUSA: e' la
     * stessa convenzione del nostro checkout, quindi le date passano
     * cosi' come sono.
     *
     * @param  array<string, mixed>      $p
     * @param  array<string, mixed>|null $appartamento
     * @return array<string, mixed>
     */
    private function comporreEvento(array $p, ?array $appartamento): array
    {
        $nomeUnita = (string) ($appartamento['name'] ?? 'Appartamento');

        $cliente = trim(
            (string) $p['customer_first_name'] . ' ' . (string) $p['customer_last_name']
        );

        $metodi = [
            'bank_transfer' => 'bonifico bancario',
            'paypal'        => 'PayPal',
        ];

        $simbolo = (string) Setting::get('currency_symbol', '€');

        $descrizione = implode("\n", array_filter([
            'Codice prenotazione: ' . $p['code'],
            'Cliente: ' . $cliente,
            'Email: ' . $p['customer_email'],
            ((string) $p['customer_phone'] !== '' ? 'Telefono: ' . $p['customer_phone'] : ''),
            'Ospiti: ' . $p['guests'],
            'Importo: ' . H::money((float) $p['total'], $simbolo),
            'Pagamento: ' . ($metodi[(string) $p['payment_method']] ?? 'non indicato'),
            ((string) $p['customer_notes'] !== ''
                ? "\nNote del cliente:\n" . $p['customer_notes']
                : ''),
        ]));

        return [
            'summary'     => $this->titolo($nomeUnita, $cliente, (string) $p['code']),
            'description' => $descrizione,
            'start'       => ['date' => (string) $p['checkin']],
            'end'         => ['date' => (string) $p['checkout']],
            // Rende l'evento ritrovabile su Google a partire dal
            // codice, senza dover cercare nel testo.
            'source'      => [
                'title' => 'SW Booking ' . $p['code'],
                'url'   => (string) Setting::get('site_url', ''),
            ],
        ];
    }

    /**
     * Titolo dell'evento, dal modello configurabile.
     */
    private function titolo(string $unita, string $cliente, string $codice): string
    {
        $modello = trim((string) Setting::get('gcal_event_title', '{apartment} - {customer}'));

        if ($modello === '') {
            $modello = '{apartment} - {customer}';
        }

        return strtr($modello, [
            '{apartment}' => $unita,
            '{customer}'  => $cliente,
            '{code}'      => $codice,
        ]);
    }

    /**
     * Calendario di destinazione.
     *
     * ==============================================================
     * OGNI UNITA' HA IL SUO, SENZA RIPIEGHI
     * ==============================================================
     *
     * Nessun calendario generale di riserva. Chi gestisce piu' unita'
     * le tiene su calendari distinti proprio per vederle separate:
     * far confluire in un unico calendario le prenotazioni di
     * un'unita' a cui e' stato dimenticato l'identificativo
     * produrrebbe un calendario misto che nessuno ha chiesto, e chi
     * lo guarda dal telefono non saprebbe a quale appartamento si
     * riferisce ogni evento.
     *
     * Senza identificativo la sincronizzazione viene semplicemente
     * saltata: la prenotazione resta valida e il pannello lo segnala.
     *
     * @param array<string, mixed>|null $appartamento
     */
    private function calendarioPer(?array $appartamento): string
    {
        return trim((string) ($appartamento['gcal_id'] ?? ''));
    }

    // ==========================================================
    // ESITI
    // ==========================================================

    /**
     * Registra il motivo del fallimento nella prenotazione.
     *
     * Serve al pannello: senza, l'amministratore vedrebbe un evento
     * mancante senza sapere perche', e riproverebbe alla cieca.
     */
    private function registraErrore(int $bookingId, string $messaggio): void
    {
        try {
            $this->bookings->update($bookingId, [
                'gcal_error'     => mb_substr($messaggio, 0, 255),
                'gcal_synced_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable) {
            // Se non si riesce nemmeno a registrare l'errore, il
            // registro ha gia' la traccia: non si insiste.
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function esito(bool $ok, string $messaggio, ?string $eventoId): array
    {
        return ['ok' => $ok, 'message' => $messaggio, 'event_id' => $eventoId];
    }
}
