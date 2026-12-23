<?php

namespace App\Actions\Item;

use App\Actions\Category\ResolveCategoryDescendants;
use App\Models\Category;
use App\Models\Item;
use App\Models\Tag;
use App\Models\User;
use App\Support\Sort\NameOrder;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Kategori och taggar på NAMN över containrar — [[ADR-0121 Sökningens omfång
 * och filter]] § 5.
 *
 * Taggar och kategorier hör till EN container (`tag.container_id`,
 * `category.container_id`), så samma ord i två containrar är två rader (issue
 * 12 och 11). Webbens `/search` går över många containrar samtidigt och kan
 * därför inte filtrera på ULID:er som itemlistan gör; den filtrerar på namnet,
 * och namnet matchar i varje container. Containerns itemlista behåller sina
 * ULID:er — den här actionen rör den inte.
 *
 * **Jämförelsen följer databasens kollation**, aldrig en PHP-sidig
 * `strtolower`: `tag.name` bär `COLLATE NOCASE` i sqlite och
 * `utf8mb4_unicode_ci` i MariaDB, och `category.name` jämförs med
 * anslutningens kollation. Actionen grenar därför inte på drivrutinen;
 * testerna dokumenterar gapet (se tests/Feature/Search/SoktaxonomiTest.php).
 *
 * **Underkategorierna återanvänds, inte återuppfinns.** Ett kategorinamn
 * matchar kategorin OCH allt under den, i varje container där namnet finns
 * ([[ADR-0012 Sök]] § Konsekvenser). Trädvandringen bor i
 * App\Actions\Category\ResolveCategoryDescendants; hit läggs bara uppslaget
 * på namn och den batchade formen av samma vandring.
 *
 * **Ingen åtkomst formuleras här.** Containrarna som deltar kommer färdiga
 * från App\Actions\Item\SearchAccessibleItems::containers() — redan snittade
 * med åtkomst, omfång och urval (ADR-0121 § 1–2). Actionen smalnar bara av
 * ovanpå, precis som `$refine` i `SearchAccessibleItems::query()`: den läggs
 * efter åtkomstvillkoren och aldrig i stället för dem.
 */
class ResolveTaxonomyByName
{
    public function __construct(
        private readonly ResolveCategoryDescendants $resolveCategoryDescendants,
    ) {}

    /**
     * Filtret som en `$refine`-slutning för `SearchAccessibleItems::query()`,
     * eller `null` när inget kategori- eller taggnamn efterfrågades.
     *
     * Slutningen byggs EN gång och appliceras på både sidfrågan, totalen och
     * antalet per container, så uppslagen på namn kostar samma oavsett hur
     * många gånger frågan byggs.
     *
     * Ett namn som inte finns i någon av containrarna ger inget fel: taggens
     * `EXISTS` blir aldrig sann och kategorins id-lista tom (`0 = 1`), alltså
     * inga träffar från det filtret — inte en 422 och inte ett obegränsat
     * svar (ADR-0121 § 5).
     *
     * @param  list<int>  $containerIds  containrarna i omfånget och urvalet
     * @param  list<string>  $tagNames  namnen ur `tags[]`, alla måste matcha (OCH)
     * @return (Closure(Builder<Item>): void)|null
     */
    public function refine(array $containerIds, array $tagNames, ?string $categoryName): ?Closure
    {
        if ($tagNames === [] && $categoryName === null) {
            return null;
        }

        $categoryIds = $categoryName === null
            ? null
            : $this->categoryIds($containerIds, $categoryName);

        return function (Builder $query) use ($tagNames, $categoryIds): void {
            /** @var Builder<Item> $query */
            if ($categoryIds !== null) {
                $query->inCategoryTree($categoryIds);
            }

            // En EXISTS per namn — OCH mellan namnen, som i itemlistan. Ett
            // uppslag på id:n per namn hade krävt en fråga per namn, och en
            // `withAllTags()` över id:n från FLERA containrar hade krävt att
            // varje item bar alla containrars taggar. EXISTS prövar i stället
            // att itemet bär en tagg med namnet i SIN egen container.
            foreach ($tagNames as $name) {
                $query->whereExists(function (QueryBuilder $sub) use ($name): void {
                    $sub->selectRaw('1')
                        ->from('item_tag')
                        ->join('tag', 'tag.id', '=', 'item_tag.tag_id')
                        ->whereColumn('item_tag.item_id', 'item.id')
                        ->whereColumn('tag.container_id', 'item.container_id')
                        ->whereNull('tag.deleted_at')
                        ->where('tag.name', $name);
                });
            }
        };
    }

    /**
     * Alternativen till sidans filter: namnen i containrarna i omfånget och
     * urvalet, sorterade och utan dubbletter (ADR-0121 § 5).
     *
     * Bara containrarna som skickas in bidrar, och de är redan de användaren
     * når — en främmande container kan aldrig läcka ett namn hit. Mjukraderade
     * taggar och kategorier faller bort genom Modellens globala SoftDeletes-
     * scope. `distinct()` gör dedupliceringen i databasen, så att samma namn i
     * två containrar blir ett alternativ; det följer samma kollation som
     * filtret jämför med.
     *
     * Två frågor, oavsett antalet containrar.
     *
     * @param  list<int>  $containerIds
     * @return array{tags: list<string>, categories: list<string>}
     */
    public function options(array $containerIds, ?User $viewer = null): array
    {
        if ($containerIds === []) {
            return ['tags' => [], 'categories' => []];
        }

        return [
            'tags' => $this->names(Tag::query(), $containerIds, $viewer),
            'categories' => $this->names(Category::query(), $containerIds, $viewer),
        ];
    }

    /**
     * Kategoriernas löpnummer för ett namn: kategorin och hela dess underträd,
     * i varje container där namnet finns. Ett okänt namn ger en tom lista.
     *
     * Uppslaget på namn är EN fråga och vandringen är ResolveCategoryDescendants
     * batchade form — en fråga för alla berörda containrar, inte en per
     * container. Antalet frågor växer därför inte med antalet containrar
     * (ADR-0121 § 5 och Klart när).
     *
     * @param  list<int>  $containerIds
     * @return list<int>
     */
    private function categoryIds(array $containerIds, string $name): array
    {
        if ($containerIds === []) {
            return [];
        }

        $categories = Category::query()
            ->whereIn('container_id', $containerIds)
            ->where('name', $name)
            ->get();

        return $this->resolveCategoryDescendants->handleMany(array_values($categories->all()));
    }

    /**
     * De unika namnen i containrarna, sorterade — en fråga per modell.
     *
     * @param  Builder<Tag>|Builder<Category>  $query
     * @param  list<int>  $containerIds
     * @return list<string>
     */
    private function names(Builder $query, array $containerIds, ?User $viewer): array
    {
        $names = NameOrder::orderBy($query->whereIn('container_id', $containerIds)->distinct(), $viewer, 'name')
            ->pluck('name')
            ->all();

        return array_values(array_map(
            static fn (mixed $name): string => (string) $name,
            $names,
        ));
    }
}
