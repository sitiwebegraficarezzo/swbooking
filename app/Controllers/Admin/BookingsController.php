<?php

/**
 * SW Booking - Prenotazioni nel pannello
 *
 * Elenco, conferma del pagamento e annullamento.
 *
 * ==============================================================
 * LE SCADENZE SI APPLICANO ALL'APERTURA
 * ==============================================================
 *
 * Ogni volta che l'elenco viene aperto, le prenotazioni oltre il
 * termine vengono marcate scadute. Non esiste ancora un cron, e
 * questo e' il momento in cui qualcuno guarda: se una riserva e'
 * scaduta stanotte, l'amministratore la trova gia' aggiornata.
 *
 * Non e' l'unica difesa: le query di disponibilita' escludono
 * comunque le pending oltre il termine, anche se nessuno le ha
 * ancora marcate. Un pannello mai aperto non blocca il calendario.
 *
 * @package SWB\Controllers\Admin
 */

declare(strict_types=1);

namespace SWB\Controllers\Admin;

use SWB\Controllers\Controller;
use SWB\Core\Http;
use SWB\Models\Apartment;
use SWB\Models\Booking;
use SWB\Services\BookingService;
use SWB\Services\GoogleCalendarService;
use SWB\Services\GoogleClient;

defined('SWB') || exit;

final class BookingsController extends Controller
{
    private const LIST = 'index.php?r=bookings';

    /** Stati selezionabili dal filtro. */
    private const FILTERS = [
        ''          => 'Tutte',
        'pending'   => 'In attesa',
        'confirmed' => 'Confermate',
        'expired'   => 'Scadute',
        'cancelled' => 'Annullate',
    ];

    protected bool $requiresAuth = true;

    protected string $layout = 'admin';

    private Booking $bookings;
    private BookingService $service;

    public function __construct()
    {
        parent::__construct();

        $this->bookings = new Booking();
        $this->service = new BookingService();
    }

    /**
     * Elenco delle prenotazioni.
     */
    public function index(): void
    {
        // Prima di mostrare: chi ha superato il termine viene
        // marcato scaduto, cosi' l'elenco dice la verita'.
        $scadute = $this->service->expireStale();

        $filtro = Http::str('status', '');

        if (!array_key_exists($filtro, self::FILTERS)) {
            $filtro = '';
        }

        $unita = [];

        foreach ((new Apartment())->all() as $a) {
            $unita[(int) $a['id']] = (string) $a['name'];
        }

        $this->render('admin/bookings/index', [
            'filtri'    => self::FILTERS,
            'filtro'    => $filtro,
            'bookings'  => $this->bookings->recent($filtro === '' ? null : $filtro),
            'unita'     => $unita,
            'scadute'   => $scadute,
            'gcalAttivo' => GoogleClient::isUsable(),
        ]);
    }

    /**
     * Registra il pagamento ricevuto.
     *
     * La decisione - se la prenotazione possa ancora essere
     * confermata - appartiene al servizio: qui si legge l'ingresso,
     * si chiama e si riferisce l'esito.
     */
    public function confirm(): void
    {
        $this->requirePost();

        $esito = $this->service->confirmPayment(
            Http::int('id', 0),
            Http::str('payment_status', 'deposit_paid')
        );

        if (!$esito['ok']) {
            $this->redirect(self::LIST, $esito['errors'][0], 'error');
        }

        $this->redirect(self::LIST, 'Pagamento registrato: la prenotazione e\' confermata.');
    }

    /**
     * Riprova la sincronizzazione con Google Calendar.
     *
     * Serve dopo un errore: connessione caduta, calendario non ancora
     * condiviso, credenziali corrette solo in un secondo momento.
     * La prenotazione resta confermata in ogni caso - lo era gia'
     * prima e lo resta se il tentativo fallisce di nuovo.
     */
    public function gcalSync(): void
    {
        $this->requirePost();

        $id = Http::int('id', 0);
        $prenotazione = $this->bookings->find($id);

        if ($prenotazione === null) {
            $this->redirect(self::LIST, 'Prenotazione non trovata.', 'error');
        }

        // Che cosa serve dipende dallo stato: una prenotazione viva
        // vuole l'evento nel calendario, una annullata vuole che
        // sparisca. Un pulsante solo, due direzioni.
        $servizio = new GoogleCalendarService();

        $esito = (string) $prenotazione['status'] === 'confirmed'
            ? $servizio->syncBooking($id)
            : $servizio->removeBooking($id);

        $this->redirect(
            self::LIST,
            $esito['message'],
            $esito['ok'] ? 'success' : 'error'
        );
    }

    /**
     * Annulla una prenotazione.
     */
    public function cancel(): void
    {
        $this->requirePost();

        $esito = $this->service->cancel(Http::int('id', 0));

        if (!$esito['ok']) {
            $this->redirect(self::LIST, $esito['errors'][0], 'error');
        }

        // L'annullamento e' riuscito; se l'evento Google e' rimasto,
        // e' un avviso, non un errore.
        if (isset($esito['warning'])) {
            $this->redirect(
                self::LIST,
                'Prenotazione annullata: le date sono tornate disponibili. ' . $esito['warning'],
                'warning'
            );
        }

        $this->redirect(self::LIST, 'Prenotazione annullata: le date sono tornate disponibili.');
    }
}
