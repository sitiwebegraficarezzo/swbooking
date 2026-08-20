<?php

/**
 * SW Booking - Requisiti del server
 *
 * Cosa offre l'ambiente in cui il programma sta girando: versione di
 * PHP, estensioni disponibili, cartelle scrivibili.
 *
 * Due chiamanti con scopi diversi:
 *
 *   l'installer  elenca tutto, e blocca l'avanzamento se manca
 *                qualcosa di indispensabile
 *
 *   la dashboard mostra solo cio' che si e' rotto dopo, come una
 *                cartella diventata non scrivibile a seguito di un
 *                trasferimento o di un cambio di permessi
 *
 * Prima esistevano due elenchi separati, uno per ciascuno, con
 * messaggi diversi per lo stesso problema.
 *
 * Non conosce il dominio: parla di PHP e di cartelle.
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

defined('SWB') || exit;

final class Environment
{
    /** Manca qualcosa senza cui il programma non funziona. */
    public const ERROR = 'error';

    /** Funziona, ma peggio. */
    public const WARNING = 'warning';

    /** Tutto a posto. */
    public const OK = 'ok';

    /** Versione minima di PHP. */
    private const PHP_MIN = '8.2.0';

    /**
     * Estensioni richieste e gravita' della loro assenza.
     *
     * Tutte indispensabili. gd non compare piu': serviva alle
     * immagini, che il programma non gestisce (le fornisce il sito
     * che incorpora l'embed). Chiederla farebbe credere che manchi
     * qualcosa.
     */
    private const EXTENSIONS = [
        'pdo_mysql' => self::ERROR,
        'curl'      => self::ERROR,
        'openssl'   => self::ERROR,
        'mbstring'  => self::ERROR,
        'json'      => self::ERROR,
    ];

    /**
     * Cartelle che il programma deve poter scrivere, e cosa smette
     * di funzionare se non puo'.
     */
    private const WRITABLE = [
        '/storage/logs'  => 'gli errori non vengono registrati su file',
        '/storage/cache' => 'le informazioni temporanee non possono essere conservate',
    ];

    /**
     * Elenco completo dei controlli.
     *
     * @return array<int, array{level: string, label: string, detail: string}>
     */
    public static function check(): array
    {
        $controlli = [];

        $phpOk = version_compare(PHP_VERSION, self::PHP_MIN, '>=');

        $controlli[] = [
            'level'  => $phpOk ? self::OK : self::ERROR,
            'label'  => 'PHP ' . self::PHP_MIN . ' o superiore',
            'detail' => $phpOk
                ? 'versione in uso: ' . PHP_VERSION
                : 'versione in uso: ' . PHP_VERSION . '. Chiedi al tuo hosting di aggiornarla.',
        ];

        foreach (self::EXTENSIONS as $nome => $gravita) {
            $presente = extension_loaded($nome);

            $controlli[] = [
                'level'  => $presente ? self::OK : $gravita,
                'label'  => 'Estensione ' . $nome,
                'detail' => $presente
                    ? 'disponibile'
                    : 'assente: chiedi al tuo hosting di attivarla',
            ];
        }

        foreach (self::WRITABLE as $cartella => $conseguenza) {
            $scrivibile = self::isWritable($cartella);

            $controlli[] = [
                'level'  => $scrivibile ? self::OK : self::ERROR,
                'label'  => 'Cartella ' . $cartella,
                'detail' => $scrivibile
                    ? 'scrivibile'
                    : 'non scrivibile: ' . $conseguenza
                        . '. Imposta i permessi a 755 oppure 775.',
            ];
        }

        $radice = is_writable(SWB_ROOT);

        $controlli[] = [
            'level'  => $radice ? self::OK : self::WARNING,
            'label'  => 'Cartella principale',
            'detail' => $radice
                ? 'scrivibile'
                : 'non scrivibile: dovrai creare config.php a mano, '
                    . 'il contenuto ti sara\' mostrato alla fine',
        ];

        return $controlli;
    }

    /**
     * Indica se manca qualcosa di indispensabile.
     */
    public static function hasBlockers(): bool
    {
        foreach (self::check() as $controllo) {
            if ($controllo['level'] === self::ERROR) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cartelle che dovrebbero essere scrivibili e non lo sono.
     *
     * Usato dalla dashboard, che non elenca tutto l'ambiente ma
     * segnala cio' che si e' rotto dopo l'installazione.
     *
     * @return array<string, string> Percorso => conseguenza
     */
    public static function unwritableDirs(): array
    {
        $problemi = [];

        foreach (self::WRITABLE as $cartella => $conseguenza) {
            if (!self::isWritable($cartella)) {
                $problemi[$cartella] = $conseguenza;
            }
        }

        return $problemi;
    }

    /**
     * Verifica una cartella relativa alla radice.
     */
    private static function isWritable(string $relativa): bool
    {
        $percorso = SWB_ROOT . $relativa;

        return is_dir($percorso) && is_writable($percorso);
    }
}
