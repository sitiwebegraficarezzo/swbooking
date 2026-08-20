<?php

/**
 * SW Booking - Notifiche automatiche
 *
 * Compone e invia i messaggi legati al ciclo di vita di una
 * prenotazione. Sa cosa scrivere e a chi; come spedirlo lo sa
 * Mailer.
 *
 * ==============================================================
 * UN GUASTO DELLA POSTA NON TOCCA NULLA
 * ==============================================================
 *
 * Nessun metodo solleva eccezioni, e chi li chiama non ne legge
 * l'esito. Una prenotazione pagata e confermata la cui email non e'
 * partita e' un fastidio; una prenotazione persa perche' il server
 * di posta non rispondeva sarebbe un danno.
 *
 * E' la stessa regola gia' applicata a Google Calendar.
 *
 * ==============================================================
 * OGNI MESSAGGIO PARTE UNA VOLTA SOLA
 * ==============================================================
 *
 * La colonna mails_sent registra i tipi gia' inviati. Un doppio
 * clic nel pannello, un incasso rigiocato o una sincronizzazione
 * ritentata non producono un secondo messaggio allo stesso cliente.
 *
 * IL MARCATORE SEGUE L'ESITO DELL'INVIO AL CLIENTE, non quello al
 * gestore. Se il messaggio all'ospite fallisce - casella piena,
 * dominio momentaneamente irraggiungibile - il tentativo successivo
 * riprova, e in quel caso il gestore riceve un secondo avviso.
 *
 * E' un compromesso accettato: le due email partono a pochi
 * millisecondi di distanza dallo stesso server, quindi o fallisce
 * il servizio (e non parte nulla) o e' un problema del destinatario
 * (e ne fallisce una sola). Un avviso in piu' al gestore vale meno
 * di un cliente che non riceve la sua conferma.
 *
 * ==============================================================
 * NESSUNA CREDENZIALE NEI MESSAGGI
 * ==============================================================
 *
 * Nelle email finiscono solo dati della prenotazione e coordinate
 * bancarie configurate apposta per essere comunicate. Credenziali
 * PayPal, chiavi Google e password non compaiono ne' nei messaggi
 * ne' nel registro.
 *
 * @package SWB\Services
 */

declare(strict_types=1);

namespace SWB\Services;

use SWB\Core\H;
use SWB\Core\Log;
use SWB\Core\Mailer;
use SWB\Core\Setting;
use SWB\Core\View;
use SWB\Models\Apartment;
use SWB\Models\Booking;
use Throwable;

defined('SWB') || exit;

final class MailService
{
    /** Tipi di messaggio, usati anche come marcatori in mails_sent. */
    public const CREATED   = 'created';
    public const CONFIRMED = 'confirmed';
    public const EXPIRED   = 'expired';
    public const CANCELLED = 'cancelled';

    private Booking $bookings;
    private Apartment $apartments;

    public function __construct()
    {
        $this->bookings = new Booking();
        $this->apartments = new Apartment();
    }

    // ==========================================================
    // EVENTI
    // ==========================================================

    /**
     * Nuova prenotazione: riepilogo al cliente, avviso al gestore.
     *
     * Con il bonifico il messaggio al cliente contiene anche le
     * coordinate e il termine: e' l'unico momento in cui riceve le
     * istruzioni per pagare, e cercarle altrove non deve servire.
     */
    public function bookingCreated(int $bookingId): void
    {
        $this->esegui($bookingId, self::CREATED, function (array $p, array $d): bool {
            $bonifico = (bool) $d['isBank'];

            $inviato = $this->inviaCliente($p, 'Richiesta ricevuta ' . $d['code'], $d + [
                'titolo'   => 'Abbiamo ricevuto la tua richiesta',
                'bonifico' => $bonifico,
                'apertura' => '<p>Ciao ' . H::e($d['customerName']) . ', grazie per la '
                    . 'richiesta. Ecco il riepilogo di quanto hai scelto.</p>',
                'aperturaTxt' => 'Ciao ' . $d['customerName'] . ', grazie per la richiesta. '
                    . 'Ecco il riepilogo di quanto hai scelto.',
                'avviso'      => $bonifico
                    ? '<strong>La prenotazione non e\' ancora confermata.</strong> '
                        . 'Lo sara\' quando riceveremo il pagamento.'
                    : '',
                'avvisoTxt'   => $bonifico
                    ? 'La prenotazione non e\' ancora confermata: lo sara\' quando '
                        . 'riceveremo il pagamento.'
                    : '',
                'avvisoTipo'  => 'attenzione',
                'chiusura'    => '<p>Per qualsiasi domanda puoi rispondere a questo '
                    . 'messaggio.</p>',
                'chiusuraTxt' => 'Per qualsiasi domanda puoi rispondere a questo messaggio.',
            ]);

            // L'avviso al gestore non incide sul marcatore: se
            // fallisse solo quello, il cliente ha comunque avuto il
            // suo messaggio e non va disturbato di nuovo.
            $this->inviaAdmin('Nuova prenotazione ' . $d['code'] . ' - ' . $d['apartmentName'],
                $d + [
                    'titolo'   => 'Nuova prenotazione ricevuta',
                    'bonifico' => false,
                    'apertura' => '<p>E\' arrivata una nuova richiesta.</p>',
                    'aperturaTxt' => 'E\' arrivata una nuova richiesta.',
                    'avviso'      => $bonifico
                        ? 'Pagamento con <strong>bonifico</strong>: la prenotazione resta '
                            . 'in attesa finche\' non registri l\'accredito dal pannello.'
                        : 'Pagamento con <strong>carta o PayPal</strong>: la conferma e\' '
                            . 'automatica al buon fine del pagamento.',
                    'avvisoTxt'   => $bonifico
                        ? 'Pagamento con bonifico: resta in attesa finche\' non registri '
                            . 'l\'accredito dal pannello.'
                        : 'Pagamento con carta o PayPal: conferma automatica.',
                    'avvisoTipo'  => 'neutro',
                    'chiusura'    => $this->contatti($d),
                    'chiusuraTxt' => $this->contattiTxt($d),
                ]);

            return $inviato;
        });
    }

    /**
     * Pagamento ricevuto e prenotazione confermata.
     */
    public function bookingConfirmed(int $bookingId): void
    {
        $this->esegui($bookingId, self::CONFIRMED, function (array $p, array $d): bool {
            $inviato = $this->inviaCliente($p, 'Prenotazione confermata ' . $d['code'], $d + [
                'titolo'   => 'La tua prenotazione e\' confermata',
                'bonifico' => false,
                'apertura' => '<p>Ciao ' . H::e($d['customerName']) . ', abbiamo ricevuto '
                    . 'il pagamento: le date sono tue.</p>',
                'aperturaTxt' => 'Ciao ' . $d['customerName'] . ', abbiamo ricevuto il '
                    . 'pagamento: le date sono tue.',
                'avviso'      => 'Conserva il codice <strong>' . H::e($d['code'])
                    . '</strong>: servira\' al momento dell\'arrivo.',
                'avvisoTxt'   => 'Conserva il codice ' . $d['code']
                    . ': servira\' al momento dell\'arrivo.',
                'avvisoTipo'  => 'ok',
                'chiusura'    => '<p>Ti aspettiamo. Per qualsiasi esigenza, rispondi pure '
                    . 'a questo messaggio.</p>',
                'chiusuraTxt' => 'Ti aspettiamo. Per qualsiasi esigenza, rispondi pure a '
                    . 'questo messaggio.',
            ]);

            $this->inviaAdmin('Confermata ' . $d['code'] . ' - ' . $d['apartmentName'], $d + [
                'titolo'   => 'Prenotazione confermata',
                'bonifico' => false,
                'apertura' => '<p>Il pagamento e\' stato registrato e le date sono '
                    . 'impegnate.</p>',
                'aperturaTxt' => 'Il pagamento e\' stato registrato e le date sono impegnate.',
                'avviso'      => '',
                'avvisoTxt'   => '',
                'avvisoTipo'  => 'ok',
                'chiusura'    => $this->contatti($d),
                'chiusuraTxt' => $this->contattiTxt($d),
            ]);

            return $inviato;
        });
    }

    /**
     * Prenotazione scaduta per mancato pagamento.
     */
    public function bookingExpired(int $bookingId): void
    {
        $this->esegui($bookingId, self::EXPIRED, function (array $p, array $d): bool {
            $inviato = $this->inviaCliente($p, 'Prenotazione scaduta ' . $d['code'], $d + [
                'titolo'   => 'La tua prenotazione e\' scaduta',
                'bonifico' => false,
                'apertura' => '<p>Ciao ' . H::e($d['customerName']) . ', non abbiamo '
                    . 'ricevuto il pagamento entro il termine previsto, quindi la '
                    . 'richiesta e\' scaduta.</p>',
                'aperturaTxt' => 'Ciao ' . $d['customerName'] . ', non abbiamo ricevuto il '
                    . 'pagamento entro il termine previsto, quindi la richiesta e\' scaduta.',
                'avviso'      => '<strong>Le date sono tornate disponibili</strong> e '
                    . 'possono essere prenotate da altri ospiti.',
                'avvisoTxt'   => 'Le date sono tornate disponibili e possono essere '
                    . 'prenotate da altri ospiti.',
                'avvisoTipo'  => 'attenzione',
                'chiusura'    => '<p>Se hai gia\' effettuato il pagamento, o se le date '
                    . 'ti interessano ancora, scrivici: possiamo verificare insieme.</p>',
                'chiusuraTxt' => 'Se hai gia\' effettuato il pagamento, o se le date ti '
                    . 'interessano ancora, scrivici: possiamo verificare insieme.',
            ]);

            // Anche il gestore va avvisato: le date sono tornate
            // vendibili senza che nessuno abbia deciso nulla, e se
            // l'ospite si fa vivo dopo il termine serve sapere di
            // quale prenotazione stava parlando.
            $this->inviaAdmin('Scaduta ' . $d['code'] . ' - ' . $d['apartmentName'], $d + [
                'titolo'   => 'Prenotazione scaduta',
                'bonifico' => false,
                'apertura' => '<p>Il pagamento non e\' arrivato entro il termine: la '
                    . 'prenotazione e\' scaduta da sola.</p>',
                'aperturaTxt' => 'Il pagamento non e\' arrivato entro il termine: la '
                    . 'prenotazione e\' scaduta da sola.',
                'avviso'      => 'Le date sono <strong>tornate disponibili</strong> e '
                    . 'possono essere prenotate da altri.',
                'avvisoTxt'   => 'Le date sono tornate disponibili e possono essere '
                    . 'prenotate da altri.',
                'avvisoTipo'  => 'attenzione',
                'chiusura'    => $this->contatti($d),
                'chiusuraTxt' => $this->contattiTxt($d),
            ]);

            return $inviato;
        });
    }

    /**
     * Prenotazione annullata.
     */
    public function bookingCancelled(int $bookingId): void
    {
        $this->esegui($bookingId, self::CANCELLED, function (array $p, array $d): bool {
            $inviato = $this->inviaCliente($p, 'Prenotazione annullata ' . $d['code'], $d + [
                'titolo'   => 'La tua prenotazione e\' stata annullata',
                'bonifico' => false,
                'apertura' => '<p>Ciao ' . H::e($d['customerName']) . ', la prenotazione '
                    . 'indicata qui sotto e\' stata annullata.</p>',
                'aperturaTxt' => 'Ciao ' . $d['customerName'] . ', la prenotazione indicata '
                    . 'qui sotto e\' stata annullata.',
                'avviso'      => '',
                'avvisoTxt'   => '',
                'avvisoTipo'  => 'neutro',
                'chiusura'    => '<p>Se pensi si tratti di un errore, o vuoi prenotare '
                    . 'altre date, rispondi a questo messaggio.</p>',
                'chiusuraTxt' => 'Se pensi si tratti di un errore, o vuoi prenotare altre '
                    . 'date, rispondi a questo messaggio.',
            ]);

            // Un annullamento puo' partire dal pannello ma anche da
            // una richiesta dell'ospite: il messaggio serve come
            // conferma scritta di cio' che e' stato fatto.
            $this->inviaAdmin('Annullata ' . $d['code'] . ' - ' . $d['apartmentName'], $d + [
                'titolo'   => 'Prenotazione annullata',
                'bonifico' => false,
                'apertura' => '<p>La prenotazione e\' stata annullata e le date sono '
                    . 'tornate disponibili.</p>',
                'aperturaTxt' => 'La prenotazione e\' stata annullata e le date sono '
                    . 'tornate disponibili.',
                'avviso'      => '',
                'avvisoTxt'   => '',
                'avvisoTipo'  => 'neutro',
                'chiusura'    => $this->contatti($d),
                'chiusuraTxt' => $this->contattiTxt($d),
            ]);

            return $inviato;
        });
    }

    /**
     * Recapiti dell'ospite, per il messaggio al gestore.
     *
     * @param array<string, mixed> $d
     */
    private function contatti(array $d): string
    {
        return '<p style="font-size:14px;color:#647382;">Contatti: '
            . H::e((string) $d['customerEmail'])
            . ((string) $d['customerPhone'] !== ''
                ? ' &middot; ' . H::e((string) $d['customerPhone'])
                : '')
            . '</p>'
            . ((string) $d['customerNotes'] !== ''
                ? '<p style="font-size:14px;"><strong>Note del cliente:</strong><br>'
                    . nl2br(H::e((string) $d['customerNotes'])) . '</p>'
                : '');
    }

    /**
     * @param array<string, mixed> $d
     */
    private function contattiTxt(array $d): string
    {
        $testo = 'Contatti: ' . $d['customerEmail']
            . ((string) $d['customerPhone'] !== '' ? ' / ' . $d['customerPhone'] : '');

        if ((string) $d['customerNotes'] !== '') {
            $testo .= "\n\nNote del cliente:\n" . $d['customerNotes'];
        }

        return $testo;
    }

    // ==========================================================
    // MOTORE
    // ==========================================================

    /**
     * Esegue un invio, una volta sola, senza mai propagare errori.
     *
     * @param callable(array<string, mixed>, array<string, mixed>): bool $azione
     */
    private function esegui(int $bookingId, string $tipo, callable $azione): void
    {
        try {
            if (!Mailer::isEnabled()) {
                return;
            }

            $prenotazione = $this->bookings->find($bookingId);

            if ($prenotazione === null) {
                return;
            }

            if ($this->giaInviata($prenotazione, $tipo)) {
                return;
            }

            $dati = $this->comporreDati($prenotazione);

            if ($azione($prenotazione, $dati)) {
                $this->segnaInviata($bookingId, $prenotazione, $tipo);
            }
        } catch (Throwable $e) {
            // Rete di sicurezza: qualunque cosa accada nella
            // composizione o nell'invio, chi ha chiamato prosegue.
            Log::error('mail', 'Notifica non riuscita', [
                'ref_id' => $bookingId,
                'tipo'   => $tipo,
                'errore' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $prenotazione
     */
    private function giaInviata(array $prenotazione, string $tipo): bool
    {
        $inviate = explode(',', (string) ($prenotazione['mails_sent'] ?? ''));

        return in_array($tipo, array_map('trim', $inviate), true);
    }

    /**
     * @param array<string, mixed> $prenotazione
     */
    private function segnaInviata(int $bookingId, array $prenotazione, string $tipo): void
    {
        $inviate = array_filter(array_map(
            'trim',
            explode(',', (string) ($prenotazione['mails_sent'] ?? ''))
        ));

        $inviate[] = $tipo;

        $this->bookings->update($bookingId, [
            'mails_sent' => mb_substr(implode(',', array_unique($inviate)), 0, 180),
        ]);
    }

    // ==========================================================
    // INVIO
    // ==========================================================

    /**
     * @param array<string, mixed> $p
     * @param array<string, mixed> $dati
     */
    private function inviaCliente(array $p, string $oggetto, array $dati): bool
    {
        return Mailer::send(
            (string) $p['customer_email'],
            $oggetto,
            View::capture('mail/message', $dati),
            View::capture('mail/message-txt', $dati),
            // Rispondendo, l'ospite scrive alla struttura e non a un
            // indirizzo automatico che nessuno legge.
            (string) Setting::get('site_email', '')
        );
    }

    /**
     * @param array<string, mixed> $dati
     */
    private function inviaAdmin(string $oggetto, array $dati): bool
    {
        $destinatario = trim((string) Setting::get('admin_email', ''));

        if ($destinatario === '') {
            $destinatario = trim((string) Setting::get('site_email', ''));
        }

        if ($destinatario === '') {
            return false;
        }

        return Mailer::send(
            $destinatario,
            $oggetto,
            View::capture('mail/message', $dati),
            View::capture('mail/message-txt', $dati),
            (string) $dati['customerEmail']
        );
    }

    // ==========================================================
    // DATI DEL MESSAGGIO
    // ==========================================================

    /**
     * Tutto cio' che i modelli possono mostrare.
     *
     * Composto qui una volta sola: i modelli ricevono valori gia'
     * pronti e non interrogano nulla.
     *
     * @param  array<string, mixed> $p
     * @return array<string, mixed>
     */
    private function comporreDati(array $p): array
    {
        $appartamento = $this->apartments->find((int) $p['apartment_id']);

        $simbolo = (string) Setting::get('currency_symbol', '€');
        $formato = (string) Setting::get('date_format', 'd/m/Y');

        $metodo = (string) ($p['payment_method'] ?? '');

        $etichetteMetodo = [
            'bank_transfer' => 'Bonifico bancario',
            'paypal'        => 'Carta o PayPal',
        ];

        $etichetteStato = [
            'pending'   => 'In attesa',
            'confirmed' => 'Confermata',
            'expired'   => 'Scaduta',
            'cancelled' => 'Annullata',
        ];

        return [
            'siteName'      => (string) Setting::get('site_name', 'SW Booking'),
            'siteEmail'     => (string) Setting::get('site_email', ''),
            'sitePhone'     => (string) Setting::get('site_phone', ''),

            'code'          => (string) $p['code'],
            'apartmentName' => (string) ($appartamento['name'] ?? 'Appartamento'),
            'customerName'  => trim(
                (string) $p['customer_first_name'] . ' ' . (string) $p['customer_last_name']
            ),
            'customerEmail' => (string) $p['customer_email'],
            'customerPhone' => (string) $p['customer_phone'],
            'customerNotes' => (string) $p['customer_notes'],

            'checkin'       => H::formatDate((string) $p['checkin'], $formato),
            'checkout'      => H::formatDate((string) $p['checkout'], $formato),
            'nights'        => (int) $p['nights'],
            'guests'        => (int) $p['guests'],

            'total'         => H::money((float) $p['total'], $simbolo),
            'deposit'       => H::money((float) $p['deposit_amount'], $simbolo),
            'balance'       => H::money((float) $p['balance_amount'], $simbolo),
            'hasDeposit'    => (float) $p['deposit_amount'] > 0,

            'paymentMethod' => $etichetteMetodo[$metodo] ?? 'Da concordare',
            'isBank'        => $metodo === 'bank_transfer',
            'statusLabel'   => $etichetteStato[(string) $p['status']] ?? (string) $p['status'],

            // Coordinate bancarie: sono configurate per essere
            // comunicate al cliente, e senza di esse il bonifico non
            // sarebbe eseguibile.
            'bankHolder'    => (string) Setting::get('bank_account_holder', ''),
            'bankName'      => (string) Setting::get('bank_name', ''),
            'bankIban'      => (string) Setting::get('bank_iban', ''),
            'bankBic'       => (string) Setting::get('bank_bic', ''),
            'bankNotes'     => (string) Setting::get('bank_instructions', ''),
            'payBy'         => $this->termine($p, $formato),
            'amountDue'     => (float) $p['deposit_amount'] > 0
                ? H::money((float) $p['deposit_amount'], $simbolo)
                : H::money((float) $p['total'], $simbolo),
        ];
    }

    /**
     * Termine entro cui pagare, in forma leggibile.
     *
     * @param array<string, mixed> $p
     */
    private function termine(array $p, string $formato): string
    {
        $scadenza = trim((string) ($p['expires_at'] ?? ''));

        if ($scadenza === '') {
            return '';
        }

        return H::formatDate(substr($scadenza, 0, 10), $formato)
            . ' alle ' . substr($scadenza, 11, 5);
    }
}
