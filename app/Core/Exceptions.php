<?php

/**
 * SW Booking - Eccezioni del Core
 *
 * Tutte in un file solo: sono classi vuote, e un file ciascuna
 * significherebbe sei file da venti righe con piu' intestazione che
 * contenuto (SPECIFICHE.md par. 10).
 *
 * ==============================================================
 * QUANDO SERVE UNA CLASSE E QUANDO BASTA PHP
 * ==============================================================
 *
 * Si dichiara una classe qui solo quando chi cattura deve poter
 * distinguere questo errore dagli altri.
 *
 * Per gli errori di programmazione si usano invece le eccezioni
 * native, che hanno gia' la semantica giusta e non vanno mai
 * catturate:
 *
 *   LogicException    un errore nel codice, come una proprieta'
 *                     obbligatoria non definita o un nome di colonna
 *                     non ammesso
 *   RuntimeException  un guasto che non ha una gestione specifica
 *
 * Le eccezioni delle release successive - pagamenti, disponibilita',
 * sincronizzazione - nasceranno insieme al codice che le solleva,
 * non prima (par. 1.9).
 *
 * @package SWB\Core
 */

declare(strict_types=1);

namespace SWB\Core;

use RuntimeException;

defined('SWB') || exit;

/**
 * Configurazione assente, illeggibile o non valida.
 *
 * Sollevata da Config quando manca una chiave obbligatoria, e da
 * Router quando un file di rotte non e' utilizzabile.
 *
 * Non viene catturata: indica che l'applicazione non puo' partire.
 */
final class ConfigException extends RuntimeException
{
}

/**
 * Errore nell'accesso al database.
 *
 * Sollevata da Db al posto di PDOException, il cui messaggio puo'
 * contenere host e nome utente e non deve raggiungere il browser
 * ne' un registro condiviso.
 */
final class DbException extends RuntimeException
{
}

/**
 * Template mancante o non valido.
 *
 * Sollevata da View. E' un errore di programmazione - un nome
 * sbagliato, un file non caricato - ma ha una classe propria perche'
 * l'handler puo' distinguerlo e registrare quale template manca.
 */
final class ViewException extends RuntimeException
{
}
