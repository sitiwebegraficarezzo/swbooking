<?php

/**
 * SW Booking - Invio di posta
 *
 * Usa la funzione mail() di PHP, che su un hosting condiviso e' gia'
 * configurata e funziona senza chiedere nulla a nessuno. Un client
 * SMTP proprio arrivera' con la 0.3, per chi ha bisogno di un
 * servizio esterno: la firma di send() non cambiera'.
 *
 * ==============================================================
 * NON CONOSCE IL DOMINIO
 * ==============================================================
 *
 * Riceve destinatario, oggetto e corpo. Cosa scrivere, a chi e
 * quando sono domande di MailService: qui si spedisce e basta.
 *
 * Vale il test dell'officina (SPECIFICHE.md par. 1.12): questa
 * classe funzionerebbe identica in un gestionale di magazzino.
 *
 * ==============================================================
 * NON SOLLEVA MAI ECCEZIONI
 * ==============================================================
 *
 * Un guasto della posta non deve propagarsi a chi sta concludendo
 * una prenotazione. send() restituisce false e registra: sta a chi
 * chiama decidere se e' un problema, e nel nostro caso non lo e'.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

use Throwable;

defined('SWB') || exit;

final class Mailer
{
    /**
     * Indica se l'invio e' attivo.
     *
     * Spegnerlo e' utile in prova, o su un'installazione di
     * riferimento che non deve scrivere a clienti veri.
     */
    public static function isEnabled(): bool
    {
        return Setting::getBool('mail_enabled', true);
    }

    /**
     * Invia un messaggio in HTML con alternativa testuale.
     *
     * @param string $to      Destinatario
     * @param string $subject Oggetto
     * @param string $html    Corpo in HTML
     * @param string $text    Corpo testuale, per chi non legge HTML
     * @param string $replyTo Indirizzo a cui rispondere, facoltativo
     */
    public static function send(
        string $to,
        string $subject,
        string $html,
        string $text = '',
        string $replyTo = ''
    ): bool {
        if (!self::isEnabled()) {
            return false;
        }

        $to = trim($to);

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Log::warning('mail', 'Destinatario non valido: invio saltato');

            return false;
        }

        try {
            [$nome, $indirizzo] = self::from();

            // Due parti alternative: chi legge HTML vede la prima,
            // chi non puo' - o non vuole - vede la seconda. Non e'
            // una cortesia: alcuni programmi di posta e molti filtri
            // antispam trattano peggio i messaggi di solo HTML.
            $confine = 'swb-' . bin2hex(random_bytes(12));

            $intestazioni = [
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $confine . '"',
                'From: ' . self::encodeName($nome) . ' <' . $indirizzo . '>',
                'X-Mailer: SW Booking',
            ];

            if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                $intestazioni[] = 'Reply-To: ' . $replyTo;
            }

            if ($text === '') {
                $text = self::htmlToText($html);
            }

            $corpo = "--" . $confine . "\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                . $text . "\r\n\r\n"
                . "--" . $confine . "\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                . $html . "\r\n\r\n"
                . "--" . $confine . "--";

            $inviato = @mail(
                $to,
                self::encodeSubject($subject),
                $corpo,
                implode("\r\n", $intestazioni)
            );

            if (!$inviato) {
                // Il destinatario non finisce nel registro: e' un
                // dato personale, e sapere che un invio e' fallito
                // basta a intervenire.
                Log::warning('mail', 'Invio non riuscito', ['oggetto' => $subject]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Log::error('mail', 'Errore durante l\'invio', [
                'oggetto' => $subject,
                'errore'  => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Mittente configurato, con ripiego sui dati della struttura.
     *
     * @return array{0: string, 1: string}
     */
    private static function from(): array
    {
        $nome = trim((string) Setting::get('mail_from_name', ''));
        $indirizzo = trim((string) Setting::get('mail_from_email', ''));

        if ($nome === '') {
            $nome = (string) Setting::get('site_name', 'SW Booking');
        }

        if ($indirizzo === '' || !filter_var($indirizzo, FILTER_VALIDATE_EMAIL)) {
            $indirizzo = (string) Setting::get('site_email', '');
        }

        // Ultimo ripiego: un indirizzo del dominio su cui gira il
        // programma. Senza un mittente valido molti server rifiutano
        // il messaggio prima ancora di consegnarlo.
        if ($indirizzo === '' || !filter_var($indirizzo, FILTER_VALIDATE_EMAIL)) {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
            $indirizzo = 'noreply@' . preg_replace('/^www\./', '', $host);
        }

        return [$nome, $indirizzo];
    }

    /**
     * Codifica un oggetto che contiene accenti.
     *
     * Le intestazioni ammettono solo ASCII: senza codifica, "Confermata"
     * passa ma "Prenotazione più" no, e l'oggetto arriva illeggibile.
     */
    private static function encodeSubject(string $testo): string
    {
        if (preg_match('/[\x80-\xFF]/', $testo) !== 1) {
            return $testo;
        }

        return '=?UTF-8?B?' . base64_encode($testo) . '?=';
    }

    /**
     * Codifica il nome del mittente, e ne rimuove i caratteri di
     * controllo: una riga a capo in questo campo permetterebbe di
     * aggiungere intestazioni arbitrarie.
     */
    private static function encodeName(string $nome): string
    {
        $nome = str_replace(["\r", "\n", "\0"], '', $nome);

        return self::encodeSubject($nome);
    }

    /**
     * Versione testuale ricavata dall'HTML.
     *
     * Approssimativa per costruzione: serve a chi legge in solo
     * testo, non a riprodurre il messaggio. I modelli forniscono
     * comunque la propria versione.
     */
    private static function htmlToText(string $html): string
    {
        $testo = preg_replace('#<br\s*/?>#i', "\n", $html);
        $testo = preg_replace('#</(p|div|tr|h[1-6])>#i', "\n\n", (string) $testo);
        $testo = strip_tags((string) $testo);
        $testo = html_entity_decode($testo, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $testo = preg_replace("/\n{3,}/", "\n\n", (string) $testo);

        return trim((string) $testo);
    }
}
