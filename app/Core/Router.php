<?php

/**
 * SW Booking - Instradamento
 *
 * Traduce l'azione richiesta nella chiamata a un metodo di
 * controller, leggendo la mappa dal file di rotte corrispondente.
 *
 * Non e' un router con pattern matching: e' una tabella di
 * corrispondenze esplicite. Nessuna espressione regolare, nessuna
 * riflessione, nessuna convenzione implicita fra URL e nome di
 * classe. Ogni rotta del sistema si legge in app/Routes/.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

defined('SWB') || exit;

final class Router
{
    /** Gruppi di rotte ammessi, corrispondenti ai file in app/Routes/. */
    private const GROUPS = ['front', 'admin'];

    /**
     * Mappe gia' caricate, per non rileggere il file due volte nella
     * stessa richiesta.
     *
     * @var array<string, array<string, array{0: class-string, 1: string}>>
     */
    private static array $cache = [];

    /**
     * Instrada la richiesta corrente.
     *
     * @param string $group   'front' oppure 'admin'
     * @param string $default Azione usata quando il parametro manca
     */
    public static function dispatch(string $group, string $default): void
    {
        $routes = self::routes($group);
        $action = Http::str('r', $default);

        if (!isset($routes[$action])) {
            Http::abort(404, 'Pagina non trovata.');
        }

        [$class, $method] = $routes[$action];

        // Una rotta che punta a una classe o a un metodo inesistente
        // non e' un 404: l'utente ha chiesto una pagina prevista che
        // il programma non sa servire. E' un errore da correggere,
        // quindi va registrato e non nascosto.
        if (!class_exists($class) || !method_exists($class, $method)) {
            Log::error('app', 'Rotta non servibile', [
                'gruppo'      => $group,
                'azione'      => $action,
                'destinazione' => $class . '::' . $method,
            ]);

            Http::abort(500, 'Errore interno.');
        }

        (new $class())->{$method}();
    }

    /**
     * Carica la mappa delle rotte di un gruppo.
     *
     * @param  string $group
     * @return array<string, array{0: class-string, 1: string}>
     */
    private static function routes(string $group): array
    {
        if (isset(self::$cache[$group])) {
            return self::$cache[$group];
        }

        // Il gruppo proviene sempre dal codice sorgente, mai da input
        // dell'utente. Il controllo sulla lista chiusa costa nulla e
        // impedisce che un domani una modifica distratta trasformi
        // questo punto in un'inclusione di file arbitraria.
        if (!in_array($group, self::GROUPS, true)) {
            throw new ConfigException('Gruppo di rotte sconosciuto: ' . $group);
        }

        $file = SWB_ROOT . '/app/Routes/' . $group . '.php';

        if (!is_file($file)) {
            throw new ConfigException('File delle rotte mancante: ' . $group . '.php');
        }

        $routes = require $file;

        if (!is_array($routes)) {
            throw new ConfigException('Il file delle rotte ' . $group . '.php non restituisce un elenco.');
        }

        self::$cache[$group] = $routes;

        return $routes;
    }
}
