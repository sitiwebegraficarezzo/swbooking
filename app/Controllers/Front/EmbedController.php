<?php

/**
 * SW Booking - Embed di un singolo appartamento
 *
 * Riceve un identificativo dalla pagina ospite e stampa il frammento
 * di prenotazione di quell'appartamento soltanto.
 *
 * ==============================================================
 * NON ESTENDE Controller
 * ==============================================================
 *
 * Controller compone un contesto pensato per una pagina intera -
 * layout, menu, barra - e i suoi metodi di risposta assumono di
 * possedere l'output. L'embed invece stampa un frammento dentro una
 * pagina che non gli appartiene: niente layout, niente redirect,
 * niente controllo dell'intera risposta.
 *
 * ==============================================================
 * STATO NELLA 0.1
 * ==============================================================
 *
 * La validazione dell'appartamento e la struttura del frammento sono
 * definitive. Il calendario vivo e il form arrivano con gli endpoint
 * della 0.2: fino ad allora la view mostra il contenitore e un
 * avviso, senza simulare una funzione assente (SPECIFICHE.md
 * par. 3.6).
 *
 * @package SWB\Controllers\Front
 */

declare(strict_types=1);

namespace SWB\Controllers\Front;

use SWB\Core\H;
use SWB\Core\Setting;
use SWB\Core\View;
use SWB\Models\Apartment;
use SWB\Services\PayPalClient;

defined('SWB') || exit;

final class EmbedController
{
    /**
     * Stampa il frammento dell'appartamento indicato.
     *
     * Un identificativo assente o non valido, o un appartamento
     * inesistente o disattivato, produce un messaggio neutro: la
     * pagina ospite non deve mostrare errori tecnici ai visitatori,
     * ne' rivelare quali identificativi esistono.
     *
     * @param int $apartmentId Identificativo passato dalla pagina ospite
     */
    public function render(int $apartmentId): void
    {
        if ($apartmentId < 1) {
            $this->unavailable();

            return;
        }

        $apartment = (new Apartment())->find($apartmentId);

        if ($apartment === null || (int) $apartment['is_active'] !== 1) {
            $this->unavailable();

            return;
        }

        View::render('front/embed', [
            'apartment' => $apartment,
            'currency'  => (string) Setting::get('currency_symbol', '€'),
            // Codice ISO, distinto dal simbolo: l'SDK di PayPal vuole
            // "EUR", non "€".
            'currencyCode' => strtoupper((string) Setting::get('currency', 'EUR')),
            'baseUrl'   => $this->baseUrl(),
            'metodi'    => $this->paymentMethods(),
            'griglia'   => $this->calendarShape(),
            'paypalId'  => PayPalClient::isUsable() ? PayPalClient::clientId() : '',
        ]);
    }

    /**
     * Forma del calendario, come configurata nel pannello.
     *
     * Righe e colonne distinte per schermo largo e telefono: il
     * browser sceglie quale usare, il server non prova a indovinare
     * il dispositivo da cui arriva la richiesta.
     *
     * I valori sono ricondotti entro i limiti anche qui: sono gia'
     * verificati al salvataggio, ma un'impostazione modificata a
     * mano nel database non deve produrre un calendario di trenta
     * mesi.
     *
     * @return array<string, int>
     */
    private function calendarShape(): array
    {
        $limita = static fn (int $v, int $min, int $max): int => max($min, min($v, $max));

        return [
            'desktopRows' => $limita(Setting::getInt('calendar_desktop_rows', 1), 1, 3),
            'desktopCols' => $limita(Setting::getInt('calendar_desktop_cols', 3), 1, 4),
            'mobileRows'  => $limita(Setting::getInt('calendar_mobile_rows', 1), 1, 3),
            'mobileCols'  => $limita(Setting::getInt('calendar_mobile_cols', 1), 1, 2),
            'monthsAhead' => $limita(Setting::getInt('calendar_months_ahead', 12), 1, 24),
            'showPrices'  => Setting::getBool('calendar_show_prices', true) ? 1 : 0,
        ];
    }

    /**
     * Metodi di pagamento offribili all'ospite.
     *
     * Un metodo disattivato, o attivo ma non configurato, non
     * compare: mostrarlo porterebbe il cliente a una pagina che non
     * puo' funzionare. PayPal richiede anche le credenziali, il
     * bonifico l'IBAN.
     *
     * @return array<string, string>
     */
    private function paymentMethods(): array
    {
        $metodi = [];

        if (
            Setting::getBool('payment_bank_enabled', false)
            && trim((string) Setting::get('bank_iban', '')) !== ''
        ) {
            $metodi['bank_transfer'] = 'Bonifico bancario';
        }

        if (PayPalClient::isUsable()) {
            $metodi['paypal'] = 'Carta o PayPal';
        }

        return $metodi;
    }

    /**
     * Indirizzo assoluto dell'installazione, senza barra finale.
     *
     * L'embed viene incluso da una pagina che sta in un'altra
     * cartella, spesso di un altro programma: un percorso relativo
     * come "assets/css/embed.css" verrebbe risolto rispetto a quella
     * pagina e non troverebbe nulla.
     *
     * L'indirizzo e' quello registrato dall'installer. Se manca -
     * installazione spostata di dominio, o configurazione incompleta -
     * si ricava dalla richiesta in corso, cosi' l'embed continua a
     * funzionare invece di mostrare un riquadro senza stile.
     */
    private function baseUrl(): string
    {
        $salvato = trim((string) Setting::get('site_url', ''));

        if ($salvato !== '') {
            return rtrim($salvato, '/');
        }

        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');

        return ($https ? 'https://' : 'http://') . $host;
    }

    /**
     * Messaggio neutro quando l'appartamento non e' mostrabile.
     */
    private function unavailable(): void
    {
        echo '<div class="swb-embed swb-embed-error">'
            . H::e('Il modulo di prenotazione non e\' al momento disponibile.')
            . '</div>';
    }
}
