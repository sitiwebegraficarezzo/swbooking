<?php

/**
 * SW Booking - Funzioni di servizio
 *
 * Nome corto perche' ricorre ovunque: H::money() si legge meglio di
 * Format::money() ripetuto trenta volte in una vista.
 *
 * ==============================================================
 * TUTTE LE FUNZIONI SONO PURE
 * ==============================================================
 *
 * Stesso ingresso, stessa uscita. Nessun metodo legge Config,
 * Setting, Session, Http o il database, e nessuno scrive da qualche
 * parte.
 *
 * Il vincolo non e' stilistico: una funzione pura si prova con una
 * riga, si legge senza sapere altro e non cambia comportamento
 * secondo lo stato dell'applicazione. Appena un metodo di questa
 * classe avesse bisogno di leggere un'impostazione, quel metodo non
 * apparterrebbe piu' qui.
 *
 * Per questo money() e formatDate() ricevono valuta e formato come
 * argomenti, con i valori predefiniti del prodotto: chi deve
 * rispettare la configurazione dell'utente li legge da Setting e li
 * passa.
 *
 * ==============================================================
 * LA REGOLA DELLE DATE
 * ==============================================================
 *
 * Il check-out e' ESCLUSIVO. Un soggiorno 10 -> 13 occupa le notti
 * del 10, 11 e 12: sono 3 notti, e il 13 e' libero.
 *
 * range() e' la funzione che concretizza questa regola. Se e'
 * corretta, le date sono corrette in tutto il programma.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

use DateTimeImmutable;

defined('SWB') || exit;

final class H
{
    /** Formato con cui le date viaggiano nel programma e nel database. */
    public const DATE = 'Y-m-d';

    // ==========================================================
    // DATE
    // ==========================================================

    /**
     * Verifica che una stringa sia una data reale in formato AAAA-MM-GG.
     *
     * Rifiuta il 31 febbraio: createFromFormat lo accetterebbe
     * traboccando al 3 marzo, e il confronto finale intercetta
     * proprio quel caso.
     */
    public static function validDate(string $date): bool
    {
        $d = DateTimeImmutable::createFromFormat('!' . self::DATE, $date);

        return $d !== false && $d->format(self::DATE) === $date;
    }

    /**
     * Data di oggi.
     */
    public static function today(): string
    {
        return date(self::DATE);
    }

    /**
     * Numero di notti fra due date.
     *
     * Il check-out e' escluso: 10 -> 13 sono 3 notti.
     * Restituisce 0 se le date non sono valide o non sono in ordine.
     */
    public static function nights(string $checkin, string $checkout): int
    {
        if (!self::validDate($checkin) || !self::validDate($checkout)) {
            return 0;
        }

        $da = new DateTimeImmutable($checkin);
        $a = new DateTimeImmutable($checkout);

        if ($a <= $da) {
            return 0;
        }

        return (int) $da->diff($a)->days;
    }

    /**
     * Elenco delle notti di un soggiorno.
     *
     *     range('2026-08-10', '2026-08-13')
     *     -> ['2026-08-10', '2026-08-11', '2026-08-12']
     *
     * La data di check-out NON e' compresa: e' il giorno della
     * partenza, non una notte occupata.
     *
     * E' la funzione che concretizza la regola del check-out
     * esclusivo. Tutto il programma la usa invece di ricalcolarla.
     *
     * @return array<int, string>
     */
    public static function range(string $checkin, string $checkout): array
    {
        $notti = self::nights($checkin, $checkout);

        if ($notti === 0) {
            return [];
        }

        $date = [];
        $giorno = new DateTimeImmutable($checkin);

        for ($i = 0; $i < $notti; $i++) {
            $date[] = $giorno->format(self::DATE);
            $giorno = $giorno->modify('+1 day');
        }

        return $date;
    }

    /**
     * Sposta una data di un numero di giorni, anche negativo.
     *
     * Restituisce la data di partenza se non e' valida: propagare una
     * stringa vuota renderebbe il problema visibile molto piu' avanti.
     */
    public static function addDays(string $date, int $days): string
    {
        if (!self::validDate($date)) {
            return $date;
        }

        return (new DateTimeImmutable($date))
            ->modify(($days >= 0 ? '+' : '') . $days . ' days')
            ->format(self::DATE);
    }

    /**
     * Indica se una data e' anteriore a oggi.
     *
     * Oggi non e' passato: una prenotazione con arrivo in giornata
     * deve restare possibile.
     */
    public static function isPast(string $date): bool
    {
        return self::validDate($date) && $date < self::today();
    }

    /**
     * Griglia di un mese per il calendario.
     *
     * Restituisce sempre righe complete da sette giorni, dal lunedi'
     * alla domenica, riempite con i giorni dei mesi adiacenti: una
     * griglia irregolare costringerebbe la vista a gestire celle
     * vuote, e le celle vuote diventano errori di allineamento.
     *
     * La settimana inizia di lunedi': e' la convenzione italiana ed
     * europea.
     *
     * Ogni voce:
     *     ['date' => '2026-08-01', 'day' => 1, 'current' => true]
     *
     * @return array<int, array<int, array{date: string, day: int, current: bool}>>
     */
    public static function monthGrid(int $year, int $month): array
    {
        $primo = DateTimeImmutable::createFromFormat(
            '!' . self::DATE,
            sprintf('%04d-%02d-01', $year, $month)
        );

        if ($primo === false) {
            return [];
        }

        // N restituisce 1 per lunedi' e 7 per domenica.
        $inizio = $primo->modify('-' . ((int) $primo->format('N') - 1) . ' days');

        $griglia = [];
        $giorno = $inizio;

        for ($settimana = 0; $settimana < 6; $settimana++) {
            $righe = [];

            for ($i = 0; $i < 7; $i++) {
                $righe[] = [
                    'date'    => $giorno->format(self::DATE),
                    'day'     => (int) $giorno->format('j'),
                    'current' => (int) $giorno->format('n') === $month,
                ];

                $giorno = $giorno->modify('+1 day');
            }

            $griglia[] = $righe;

            // Sesta riga solo quando serve davvero: un mese di 28
            // giorni che inizia di lunedi' ne occupa quattro.
            if ((int) $giorno->format('n') !== $month && $settimana >= 3) {
                break;
            }
        }

        return $griglia;
    }

    // ==========================================================
    // FORMATO
    // ==========================================================

    /**
     * Formatta una data per la lettura.
     *
     * Il formato e' un argomento e non viene letto da Setting: questa
     * classe non conosce la configurazione. Chi deve rispettare
     * l'impostazione dell'utente la legge e la passa.
     */
    public static function formatDate(string $date, string $format = 'd/m/Y'): string
    {
        if (!self::validDate($date)) {
            return '';
        }

        return (new DateTimeImmutable($date))->format($format);
    }

    /**
     * Formatta un importo.
     *
     *     H::money(370.0)        ->  "€ 370,00"
     *     H::money(1234.5, '$')  ->  "$ 1.234,50"
     *
     * Separatore decimale virgola e migliaia punto: sono le
     * convenzioni italiane, e sono i valori predefiniti del prodotto.
     */
    public static function money(float $amount, string $symbol = '€'): string
    {
        $numero = number_format($amount, 2, ',', '.');

        return $symbol === '' ? $numero : $symbol . ' ' . $numero;
    }

    // ==========================================================
    // TESTO
    // ==========================================================

    /**
     * Prepara un valore per l'inserimento in una pagina HTML.
     *
     * Ogni variabile stampata in una vista passa da qui, senza
     * eccezioni.
     *
     * ENT_QUOTES copre anche l'apice singolo, che con gli attributi
     * scritti fra apici e' altrettanto pericoloso delle virgolette.
     * ENT_SUBSTITUTE sostituisce le sequenze non valide invece di
     * restituire una stringa vuota: senza, un byte malformato farebbe
     * sparire l'intero testo dalla pagina.
     */
    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Converte un testo in una forma utilizzabile in un indirizzo.
     *
     *     H::slug('Casa degli Ulivi n° 3')  ->  'casa-degli-ulivi-n-3'
     *
     * Le lettere accentate diventano la vocale corrispondente: la
     * sostituzione e' esplicita e non usa iconv, che dipende dalla
     * localizzazione del sistema e su alcuni hosting elimina il
     * carattere invece di trasformarlo.
     */
    public static function slug(string $text): string
    {
        $accentate = [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss',
        ];

        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = strtr($text, $accentate);
        $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);

        return trim($text, '-');
    }
}
