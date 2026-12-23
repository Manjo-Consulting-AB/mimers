<?php

namespace App\Support\Sort;

use App\Models\User;
use App\Support\Notification\LocaleResolver;
use Collator;
use Illuminate\Contracts\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilderContract;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Grammar;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Enda stället som väljer ordningen för ett namn en användare har skrivit
 * ([[ADR-0134 Ordningen i listor och bokstäverna i sökningen]] § 1–2).
 *
 * Ordningen följer användarens `format_locale`; utan valt format avgör
 * `LocaleResolver::forUser()`, och utan användare gäller den internationella
 * ordningen, som är databasens egen (`utf8mb4_unicode_ci`).
 *
 * | Ordning | Språk i `Collator` | Kollation i databasen |
 * |---|---|---|
 * | internationell | `root` | (ingen — kolumnens egen) |
 * | svensk | `sv` | `utf8mb4_swedish_ci` |
 * | dansk | `da` | `utf8mb4_danish_ci` |
 * | spansk | `es` | `utf8mb4_spanish_ci` |
 *
 * Kollationsnamnet läggs i SQL-texten och kommer därför ur den fasta listan
 * här, aldrig ur indata. Jämförelsen sker på bokstavsnivå (`PRIMARY`), som
 * `_ci` i databasen: *apa* och *Apa* är lika och behåller sin inbördes
 * ordning, eller avgörs av `id` där listan redan gör det.
 */
final class NameOrder
{
    public const INTERNATIONAL = 'international';

    /** Ordning → [Collator-språk, kollation i databasen]. */
    private const ORDERS = [
        self::INTERNATIONAL => ['root', null],
        'swedish' => ['sv', 'utf8mb4_swedish_ci'],
        'danish' => ['da', 'utf8mb4_danish_ci'],
        'spanish' => ['es', 'utf8mb4_spanish_ci'],
    ];

    /** `format_locale` → ordning. Övriga format ger den internationella. */
    private const BY_FORMAT = [
        'sv-SE' => 'swedish',
        'fi-FI' => 'swedish',
        'nb-NO' => 'danish',
        'da-DK' => 'danish',
        'es-ES' => 'spanish',
    ];

    /** @var array<string, Collator> */
    private static array $collators = [];

    /** Ordningens namn för användaren: en nyckel i `ORDERS`. */
    public static function orderFor(?User $user): string
    {
        if ($user === null) {
            return self::INTERNATIONAL;
        }

        $format = $user->format_locale;

        if ($format !== null && $format !== '') {
            return self::BY_FORMAT[$format] ?? self::INTERNATIONAL;
        }

        return app(LocaleResolver::class)->forUser($user) === 'sv' ? 'swedish' : self::INTERNATIONAL;
    }

    /**
     * Lägger ordningen på en fråga: `ORDER BY kolumn [COLLATE …] riktning`.
     *
     * @template TBuilder of EloquentBuilder|QueryBuilderContract|Relation
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function orderBy(mixed $query, ?User $user, string $column, string $direction = 'asc'): mixed
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        $collation = self::ORDERS[self::orderFor($user)][1];

        if ($collation === null) {
            return $query->orderBy($column, $direction);
        }

        $grammar = self::grammarOf($query);

        return $query->orderByRaw($grammar->wrap($column).' collate '.$collation.' '.$direction);
    }

    /**
     * ` COLLATE …` för en rå `ORDER BY`-text, eller tom sträng för den
     * internationella ordningen. Namnet ur den fasta listan, aldrig ur indata.
     */
    public static function collateClause(?User $user): string
    {
        $collation = self::ORDERS[self::orderFor($user)][1];

        return $collation === null ? '' : ' collate '.$collation;
    }

    /**
     * Sorterar en samling på en nyckel (ett fältnamn eller en closure). Stabil:
     * lika namn behåller sin inbördes ordning.
     *
     * @template TKey of array-key
     * @template TValue
     *
     * @param  Collection<TKey, TValue>  $items
     * @param  string|callable(TValue): string  $key
     * @return Collection<TKey, TValue>
     */
    public static function sortBy(Collection $items, ?User $user, string|callable $key, bool $descending = false): Collection
    {
        $get = is_callable($key) ? $key : fn (mixed $row): mixed => data_get($row, $key);
        $compare = self::comparator($user);

        // `sort()` på en samling är stabil (PHP 8.0+): lika rader behåller sin plats.
        return $items->sort(function (mixed $a, mixed $b) use ($get, $compare, $descending): int {
            $result = $compare((string) $get($a), (string) $get($b));

            return $descending ? -$result : $result;
        });
    }

    /**
     * Jämförelsen för `usort()` och samlingar: `fn (string, string): int`.
     *
     * @return \Closure(string, string): int
     */
    public static function comparator(?User $user): \Closure
    {
        $collator = self::collator(self::orderFor($user));

        return static fn (string $a, string $b): int => $collator->compare($a, $b);
    }

    /**
     * Jämförelsen i databasens ordning, för en markör som bär ett namn
     * ([[ADR-0134 Ordningen i listor och bokstäverna i sökningen]] § 3):
     * `$column <operator> ?` med samma kollation som `orderBy()`.
     *
     * @param  '<'|'>'|'='  $operator
     * @return array{0: string, 1: list<string>} SQL och bindningar
     */
    public static function compareSql(Builder|EloquentBuilder|Relation $query, ?User $user, string $column, string $operator, string $value): array
    {
        $collation = self::ORDERS[self::orderFor($user)][1];
        $sql = self::grammarOf($query)->wrap($column).($collation === null ? '' : ' collate '.$collation).' '.$operator.' ?';

        return [$sql, [$value]];
    }

    /**
     * Registrerar ordningarna på en sqlite-anslutning, med samma namn som i
     * MariaDB, så att samma SQL fungerar i proven. Gäller bara sqlite.
     */
    public static function registerSqliteCollations(Connection $connection): void
    {
        if ($connection->getDriverName() !== 'sqlite') {
            return;
        }

        $pdo = $connection->getPdo();

        foreach (self::ORDERS as $name => [, $collation]) {
            if ($collation === null) {
                continue;
            }

            $collator = self::collator($name);

            // `PDO::sqliteCreateCollation()` är utfasad i PHP 8.5, men Laravel
            // skapar en vanlig `PDO` och inte `Pdo\Sqlite`.
            @$pdo->sqliteCreateCollation($collation, static fn (string $a, string $b): int => $collator->compare($a, $b));
        }
    }

    private static function collator(string $order): Collator
    {
        if (! isset(self::$collators[$order])) {
            $collator = new Collator(self::ORDERS[$order][0]);
            $collator->setStrength(Collator::PRIMARY);
            self::$collators[$order] = $collator;
        }

        return self::$collators[$order];
    }

    private static function grammarOf(mixed $query): Grammar
    {
        return $query->getGrammar();
    }
}
