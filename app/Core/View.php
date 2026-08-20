<?php

/**
 * SW Booking - Rendering dei template
 *
 * Unica classe del progetto che produce HTML.
 *
 * Riceve dati e li passa a un file di template. Non legge Setting,
 * non legge il database, non conosce il dominio: se un valore serve
 * in una pagina, e' il controller a metterlo nel contesto.
 *
 * Non esistono, e non devono esistere, scorciatoie come View::money()
 * o View::date(). Sembrano comode per nascondere due argomenti, ma
 * dopo qualche versione diventano View::time(), View::phone(),
 * View::address(), e la classe smette di avere una responsabilita'
 * sola. La formattazione appartiene ad H, i valori di
 * configurazione al controller.
 *
 * ==============================================================
 * COSA CONTIENE UN TEMPLATE
 * ==============================================================
 *
 * HTML, cicli ed echo. Nessuna query, nessun calcolo, nessuna
 * logica di dominio. Ogni variabile stampata passa da H::e().
 *
 *     <h1><?= H::e($apartment['name']) ?></h1>
 *     <p><?= H::money($price, $currency) ?></p>
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

use Throwable;

defined('SWB') || exit;

final class View
{
    /** Cartella dei template, senza barra finale. */
    private const PATH = '/app/Views';

    /**
     * Compone una pagina e la invia al browser.
     *
     * Il template viene eseguito in un buffer; il risultato diventa
     * la variabile $content del layout.
     *
     *     View::render('admin/apartments/index', ['items' => $items], 'admin');
     *
     * @param string               $template Percorso senza estensione,
     *                                       relativo a app/Views
     * @param array<string, mixed> $data     Variabili disponibili nel
     *                                       template
     * @param string|null          $layout   Nome del layout in
     *                                       Views/layouts, oppure null
     *                                       per nessun layout
     */
    public static function render(string $template, array $data = [], ?string $layout = null): void
    {
        $contenuto = self::capture($template, $data);

        if ($layout === null) {
            echo $contenuto;

            return;
        }

        $data['content'] = $contenuto;

        echo self::capture('layouts/' . $layout, $data);
    }

    /**
     * Inserisce un frammento dentro un altro template.
     *
     *     <?php View::partial('partials/calendar', ['days' => $days]) ?>
     *
     * Il frammento riceve solo le variabili che gli vengono passate,
     * non quelle del template chiamante: una dipendenza implicita dal
     * contesto esterno e' impossibile da seguire quando il frammento
     * viene riusato altrove.
     *
     * @param string               $template
     * @param array<string, mixed> $data
     */
    public static function partial(string $template, array $data = []): void
    {
        echo self::capture($template, $data);
    }

    /**
     * Esegue un template e ne restituisce il risultato.
     *
     * @param string               $template
     * @param array<string, mixed> $data
     *
     * @throws ViewException Se il template non esiste o solleva un errore
     *
     * Pubblico perche' serve anche fuori dal disegno di una pagina:
     * le notifiche di posta compongono il corpo del messaggio a
     * partire da un modello, senza stamparlo. E' la stessa
     * operazione, con una destinazione diversa.
     */
    public static function capture(string $template, array $data): string
    {
        $file = self::path($template);

        ob_start();

        try {
            self::execute($file, $data);
        } catch (Throwable $e) {
            // Il buffer va svuotato prima di propagare: senza, la
            // pagina di errore verrebbe stampata dopo l'HTML gia'
            // prodotto dal template interrotto a meta'.
            ob_end_clean();

            throw $e;
        }

        return (string) ob_get_clean();
    }

    /**
     * Include il file del template con le variabili estratte.
     *
     * Metodo separato per limitare la visibilita': dentro il template
     * esistono solo le variabili del contesto, non quelle locali di
     * capture().
     *
     * EXTR_SKIP protegge i due parametri: una chiave del contesto
     * chiamata "templateFile" viene ignorata e non puo' sostituire il
     * percorso del file.
     *
     * NOTA: extract() e' l'unico punto del progetto in cui si usa una
     * costruzione implicita del linguaggio. Il beneficio - template
     * che leggono $apartment invece di $context['apartment'] - supera
     * oggi il costo, ma e' il primo candidato da eliminare se un
     * domani le viste verranno ripensate.
     *
     * @param string               $templateFile
     * @param array<string, mixed> $context
     */
    private static function execute(string $templateFile, array $context): void
    {
        extract($context, EXTR_SKIP);

        require $templateFile;
    }

    /**
     * Percorso completo di un template, verificato.
     *
     * Il nome proviene sempre dal codice sorgente, mai da input
     * dell'utente. Il controllo sui caratteri ammessi costa nulla e
     * impedisce che una modifica distratta trasformi questo punto in
     * un'inclusione di file arbitraria: il punto non e' fra i
     * caratteri ammessi, quindi "../" non e' esprimibile.
     *
     * @throws ViewException Se il nome non e' valido o il file manca
     */
    private static function path(string $template): string
    {
        if (preg_match('#^[a-z0-9][a-z0-9_\-/]*$#i', $template) !== 1) {
            throw new ViewException('Nome di template non valido: ' . $template);
        }

        $file = SWB_ROOT . self::PATH . '/' . $template . '.php';

        if (!is_file($file)) {
            throw new ViewException('Template non trovato: ' . $template);
        }

        return $file;
    }
}
