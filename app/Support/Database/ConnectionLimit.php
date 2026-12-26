<?php

namespace App\Support\Database;

use PDOException;
use Throwable;

/**
 * Issue 2838 · Det enda stället som avgör om ett undantag betyder att
 * databasen saknar lediga anslutningar, se [[ADR-0079 Övervakning]].
 *
 * MariaDB-servern hos inleed delas med andra kunder. Felet åtgärdas där; här
 * svarar vi bara ärligt: 503 och försök igen om en stund.
 */
final class ConnectionLimit
{
    /**
     * 1040 serverns tak, 1203 användarens tak, 1226 en förbrukad
     * användarresurs.
     */
    private const CODES = [1040, 1203, 1226];

    /**
     * Sant om undantaget, eller något av dess `getPrevious()`, är ett
     * databasfel med något av numren. Bara numret avgör — MySQL-numren är
     * entydiga, och SQLSTATE skiljer sig mellan dem (HY000, 08004, 42000).
     * Felets text läses aldrig.
     */
    public static function matches(Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            // QueryException ärver PDOException. Ett annat undantag som råkar
            // bära koden 1040 är inte ett databasfel.
            if (! $current instanceof PDOException) {
                continue;
            }

            if (in_array((int) ($current->errorInfo[1] ?? 0), self::CODES, true)
                || in_array($current->getCode(), self::CODES, true)) {
                return true;
            }
        }

        return false;
    }
}
