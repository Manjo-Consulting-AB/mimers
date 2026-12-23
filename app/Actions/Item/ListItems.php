<?php

namespace App\Actions\Item;

use App\Actions\Access\ResolveItemScope;
use App\Actions\Category\ResolveCategoryDescendants;
use App\Models\Container;
use App\Models\Item;
use App\Models\Tag;
use App\Models\User;
use App\Support\Access\ItemScope;
use App\Support\Sort\NameOrder;
use Illuminate\Support\Collection;

/**
 * Containerns items, sorterade på namn — se issue 57a § Beslut 3, issue 13a
 * § Beslut 10, issue 15a, issue 15b § Beslut 3 och issue 73 § Beslut 2.
 *
 * Kroppen är `App\Http\Controllers\Api\ItemController::index()`s, övertagen
 * oförändrad: omfångsupplösningen överst, tagguppslaget, kategorins ättlingar,
 * fritextgrenen när `q` finns och den raka Eloquent-grenen annars, allt med
 * `with(['category', 'createdByAccount', 'tags'])`. Fritextgrenen sorteras på
 * relevans när användaren inte valt ett fält
 * ([[ADR-0122 Relevans i sökningen]] § 4); annars gäller `orderBy('name')`.
 * Filtren flyttade med redan nu, trots att webben inte använder dem förrän
 * issue 59a — att bryta ut halva metoden och komma tillbaka om två issues är
 * att göra samma riskabla flytt två gånger.
 *
 * **Omfånget filtrerar RADERNA** (issue 73 § Beslut 2). Det löses upp EN gång
 * överst och appliceras i BÅDA grenarna nedan — fritextgrenen när `q` finns,
 * rak Eloquent annars. Att bara filtrera den ena är precis den symmetri som
 * glöms bort, och den som glöms läcker.
 *
 * `$filters` är de nycklar `IndexItemRequest` validerar, och varje nyckel är
 * valfri:
 *
 * - `tags` (list av tagg-ULID) — VARJE tagg krävs, kombineras med OCH
 * - `category` (kategori-ULID eller null) — kategorin och hela dess underträd
 * - `q` (söksträng eller null) — fritext över itemets textkolumner och
 *   `item_field_value.value_text`, formulerad i `Item::scopeMatchingText()`
 *   (issue 420)
 * - `fields` (lista av specar ur App\Actions\Item\ResolveFieldFilters) —
 *   ett `EXISTS`-villkor per fält, alltså OCH (issue 424)
 * - `sort` (fält-spec eller null) — sortering på ett containerfält, med
 *   items utan värde sist i båda riktningarna (issue 424)
 *
 * `IndexItemRequest` har redan bevisat att varje ULID finns i DEN HÄR
 * containern och inte är mjukraderad — ett okänt värde är 422
 * `validation.failed`, aldrig ett tomt resultat (issue 15a § Beslut 7). Ett
 * filter som inte matchar något är ändå ett tomt resultat, inte ett fel.
 *
 * **`$user` är nollbar** därför att `Illuminate\Http\Request::user()` är det.
 * Rutterna som når hit ligger bakom `auth` respektive `auth:sanctum`, så i
 * drift är den aldrig null; skulle den ändå vara det blir omfånget
 * `restricted([])` — "når ingenting". Ett saknat omfång får aldrig bli ett
 * obegränsat, samma linje som App\Actions\Category\ListCategories.
 *
 * **Ingen `Gate::authorize()`.** Behörigheten prövas av anroparen — samma
 * linje som issue 54 § Beslut 3, 55a § Beslut 8, 55b § Beslut 7 och 56a
 * § Beslut 7.
 */
class ListItems
{
    public function __construct(
        private readonly ResolveItemScope $resolveItemScope,
        private readonly ResolveCategoryDescendants $resolveCategoryDescendants,
        private readonly ResolveFieldFilters $resolveFieldFilters,
    ) {}

    /**
     * @param  array{tags?: list<string>|null, category?: string|null, q?: string|null, fields?: list<array{field_id: int, ulid: string, type: string, op: string, value: string, raw: mixed}>, sort?: array{field_id: int, ulid: string, type: string, direction: string}|null}  $filters
     * @return Collection<int, Item>
     */
    public function handle(?User $user, Container $container, array $filters = []): Collection
    {
        $scope = $this->scope($user, $container);

        $fieldFilters = $filters['fields'] ?? [];
        $sort = $filters['sort'] ?? null;

        $tagUlids = $filters['tags'] ?? null;
        $tagIds = [];

        if ($tagUlids !== null && $tagUlids !== []) {
            // IndexItemRequest has already proved each ULID exists in THIS
            // container and is not soft-deleted; the container-scoped
            // lookup below is what keeps the query correct even without
            // that gate (issue 15a § Att se upp med).
            $tagIds = Tag::whereIn('ulid', $tagUlids)
                ->where('container_id', $container->id)
                ->whereNull('deleted_at')
                ->pluck('id')
                ->all();
        }

        $categoryUlid = $filters['category'] ?? null;
        $categoryIds = null;

        if ($categoryUlid !== null) {
            $category = $container->categories()->where('ulid', $categoryUlid)->firstOrFail();
            $categoryIds = $this->resolveCategoryDescendants->handle($category);
        }

        $q = $filters['q'] ?? null;

        if ($q !== null && $q !== '') {
            $query = Item::query()
                ->matchingText($q)
                ->where('container_id', $container->id)
                ->inScope($scope)
                ->with(['category', 'createdByAccount', 'tags']);

            if ($tagIds !== []) {
                $query->withAllTags($tagIds);
            }

            if ($categoryIds !== null) {
                $query->inCategoryTree($categoryIds);
            }

            $this->resolveFieldFilters->apply($query, $fieldFilters);
            $this->resolveFieldFilters->order($query, $sort, $user);

            // Med ett sökord och utan vald sortering följer listan rangen
            // ([[ADR-0122 Relevans i sökningen]] § 3–4). Har användaren valt
            // ett fält går den sorteringen före, och då är namnordningen som
            // förut.
            if ($sort === null) {
                return $query->orderByRelevance($q, null, $user)->get();
            }

            return NameOrder::orderBy($query, $user, 'name')->get();
        }

        $query = $container->items()->inScope($scope)->with(['category', 'createdByAccount', 'tags']);

        if ($tagIds !== []) {
            $query->withAllTags($tagIds);
        }

        if ($categoryIds !== null) {
            $query->inCategoryTree($categoryIds);
        }

        $this->resolveFieldFilters->apply($query, $fieldFilters);
        $this->resolveFieldFilters->order($query, $sort, $user);

        return NameOrder::orderBy($query, $user, 'name')->get();
    }

    /**
     * Antalet items användaren når i containern (issue 679).
     *
     * **Samma mängd som `handle()` utan filter**, men en `COUNT(*)` i stället
     * för att hämta alla rader med sina ivriga laddningar. Omfånget är det
     * samma — `scope()` och `inScope()` — så de två svaren kan inte glida
     * isär: den som räknar och den som listar ställer samma fråga.
     */
    public function count(User $user, Container $container): int
    {
        return $container->items()->inScope($this->scope($user, $container))->count();
    }

    /**
     * Omfånget för $user i $container, eller "når ingenting" när ingen
     * användare finns — se klassens docblock.
     */
    private function scope(?User $user, Container $container): ItemScope
    {
        return $user === null
            ? ItemScope::restricted([])
            : $this->resolveItemScope->handle($user, $container);
    }
}
