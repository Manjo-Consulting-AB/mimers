<?php

namespace App\Actions\Item;

use App\Actions\Access\ResolveItemScope;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use App\Support\Sort\NameOrder;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Fritextsökningen över ALLA containers användaren når — kroppen som tidigare
 * stod i App\Http\Controllers\Api\ItemSearchController::index(), övertagen
 * oförändrad (issue 59b § Beslut 2).
 *
 * Frågan är global med flit: "var la jag den där?" är en fråga över allt
 * användaren har åtkomst till, inte inom en container hon redan valt (issue 15b
 * § Beslut 5). Det gör den till den enda ytan där en fråga går över alla
 * containers samtidigt, med olika omfång i var och en — och därför bär den
 * sitt eget åtkomstfilter i stället för rutt-nästlingens grind.
 * [[ADR-0012 Sök]] § Konsekvenser kallar ett sökindex som läcker mellan
 * konton för "en allvarlig incident".
 *
 * **Ingen `Gate::authorize()`.** Här finns ingen grind att anropa: urvalet
 * SJÄLVT är behörigheten, och det är därför den här utbrytningen är issue
 * 59b:s tyngdpunkt (Beslut 2). Den som anropar actionen ansvarar för att
 * frågan är ställd av en inloggad användare — båda anroparna
 * (`Api\ItemSearchController::index()` och
 * `App\Http\Controllers\SearchController::index()`) ligger bakom `auth`.
 *
 * Sökningen går över `name`, `description` och `notes` samt textvärdena i
 * `item_field_value` — formuleringen bor i
 * `Item::scopeMatchingText()` så att den här vägen och
 * App\Actions\Item\ListItems söker samma sak (issue 420). Träffarna sorteras
 * efter relevans (rang, namn, id), formulerad av `Item::scopeOrderByRelevance()`
 * ([[ADR-0122 Relevans i sökningen]] § 3–4). Taggarna laddas i förväg så
 * 13b § Beslut 10:s N+1-skydd inte förloras. `container` laddas däremot INTE
 * här: `/api` bad aldrig om containern, och att ladda den i den delade
 * `with([...])` är en extra fråga på en rutt som ska svara exakt som förut
 * (issue 59b Klart när). Behöver en anropare containern — webbens sida gör
 * det, varje träff ska kunna säga vilken container den ligger i — laddar
 * den den själv, riktat, efter anropet.
 *
 * Åtkomstvillkoret är utbrutet till `Container::scopeAccessibleBy()`
 * (Beslut 4) och appliceras här som en `whereHas('container', ...)` på
 * sökfrågan. whereHas valdes framför `whereIn('container_id', ...)`:
 * villkoret formuleras på Container-modellen och SoftDeletes' globala scope
 * gäller automatiskt i underfrågan — en mjukraderad container kan inte dyka
 * upp via en lista löpnummer som hämtats med `withTrashed()` (issue 15b
 * § Att se upp med).
 *
 * Sedan issue 73 § Beslut 4 räcker containeråtkomsten inte: den som når
 * containern når inte nödvändigtvis allt i den. Frågan går över ALLA
 * containers användaren når, och omfånget är olika i varje — hon kan äga sin
 * egen, ha `read` på hela sambons och en grant på motorn i båtklubbens.
 * Villkoret blir därför en OR över containers, byggt av ETT anrop till
 * ResolveItemScope::forContainers() (konstant frågekostnad, issue 70
 * § Beslut 2):
 *
 *     (container_id IN [containers där omfånget är obegränsat])
 *     OR (item.id IN [itemnummer ur de begränsade omfången])
 *
 * Den inledande `whereIn('item.id', [])` är INTE en optimering utan skyddet:
 * den kompilerar till `0 = 1`, så den nästlade gruppen har alltid minst ett
 * villkor. Är båda listorna tomma blir svaret därför tomt — i stället för en
 * OR-grupp som faller bort och lämnar `whereHas` ensam (issue 73 § Beslut 4:
 * det klassiska felet i en dynamiskt byggd orWhere är ett sökresultat över
 * hela databasen). Raden ligger kvar först i gruppen, i samma form som i
 * kontrollern den flyttade ur.
 *
 * `accessibleBy` står kvar i `whereHas` precis som förut: den avgör vilka
 * containers som får delta, och SoftDeletes' globala scope i underfrågan
 * hindrar en mjukraderad container från att dyka upp. Omfångsvillkoret ligger
 * BREDVID den, inte i stället för den.
 */
class SearchAccessibleItems
{
    /** Omfånget `scope` — [[ADR-0121 Sökningens omfång och filter]] § 1. */
    public const SCOPE_ALL = 'all';

    public const SCOPE_OWNED = 'owned';

    public const SCOPE_SHARED = 'shared';

    public function __construct(
        private readonly ResolveItemScope $resolveItemScope,
        private readonly ResolveFieldFilters $resolveFieldFilters,
    ) {}

    /**
     * Alla items användaren når vars fritext matchar $q, sorterade efter
     * relevans: rang, namn, id ([[ADR-0122 Relevans i sökningen]] § 3–4).
     * Ordningen läggs på här och inte i `query()`, som är anroparens.
     *
     * **`$onlyContainerIds` kom med issue 403** (MCP-verktyget `items_search`).
     * Den begränsar sökningen till de containers i listan, i själva frågan:
     * dels bland containrarna omfånget löses upp för, dels som ett villkor på
     * `item.container_id`. Ett filter på svaret efteråt hade gjort sidindelning
     * och antal fel. En tom lista ger ett tomt svar, aldrig en obegränsad
     * sökning. Utan parametern (`null`) söker actionen som förut — appens
     * sökning är oförändrad. Listan vidgar aldrig åtkomsten: den skär bara
     * ner det användaren redan når.
     *
     * **`$refine` kom med samma issue** och lägger ytterligare filter (taggar,
     * kategori, uppgifter, utlåning) på sökfrågan, efter åtkomstvillkoren och
     * aldrig i stället för dem.
     *
     * **`$fieldFilters` kom med issue 424** — egna fälts filter, uppslagna av
     * App\Actions\Item\ResolveFieldFilters. De appliceras efter
     * åtkomstvillkoren, precis som `$refine`, och formuleras på samma ställe
     * som containerns listning använder.
     *
     * @param  list<int>|null  $onlyContainerIds
     * @param  (Closure(Builder<Item>): void)|null  $refine
     * @param  list<array{field_id: int, ulid: string, type: string, op: string, value: string, raw: mixed}>  $fieldFilters
     * @return Collection<int, Item>
     */
    public function handle(
        User $user,
        string $q,
        ?array $onlyContainerIds = null,
        ?Closure $refine = null,
        array $fieldFilters = [],
    ): Collection {
        return $this->query($user, $q, $onlyContainerIds, $refine, $fieldFilters)
            ->orderByRelevance($q, null, $user)
            ->get();
    }

    /**
     * Frågan bakom `handle()`, byggd men INTE körd — [[ADR-0121 Sökningens
     * omfång och filter]] § 4.
     *
     * Sidindelningen behöver köra samma fråga både för en räknande och en
     * hämtande läsning: `count()` för totalen, `limit(51)->get()` för sidan.
     * Att formulera om åtkomstvillkoren i kontrollern för att kunna göra det
     * vore en andra formulering av dem, och det är precis vad klassens
     * docblock förbjuder. Ordningen (relevans, namn, id) läggs på av
     * anroparen, eftersom en `ORDER BY` i en aggregatfråga bara är
     * bortkastad.
     *
     * Signatur och beteende i övrigt är `handle()`s: parametrarna smalnar av
     * exakt som där, och en tom `$onlyContainerIds` ger fortfarande ett tomt
     * svar, aldrig en obegränsad sökning.
     *
     * @param  list<int>|null  $onlyContainerIds
     * @param  (Closure(Builder<Item>): void)|null  $refine
     * @param  list<array{field_id: int, ulid: string, type: string, op: string, value: string, raw: mixed}>  $fieldFilters
     * @return Builder<Item>
     */
    public function query(
        User $user,
        string $q,
        ?array $onlyContainerIds = null,
        ?Closure $refine = null,
        array $fieldFilters = [],
    ): Builder {
        $accountIds = $user->accounts->pluck('id')->values()->all();

        $containerIds = Container::query()
            ->accessibleBy($user, $accountIds)
            // En vilande container är med i ingen sammanställning
            // ([[ADR-0138 Vilande containrar]] § 5).
            ->whereNotIn('container.id', app(DormantContainers::class)->idsForUser($user))
            ->listable()
            ->when($onlyContainerIds !== null, fn (Builder $query) => $query->whereIn('id', $onlyContainerIds))
            ->pluck('id')
            ->all();

        $unrestrictedContainerIds = [];
        $itemIds = [];

        foreach ($this->resolveItemScope->forContainers($user, $containerIds) as $containerId => $scope) {
            if ($scope->isUnrestricted()) {
                $unrestrictedContainerIds[] = $containerId;

                continue;
            }

            foreach ($scope->itemIds() ?? [] as $itemId) {
                $itemIds[] = $itemId;
            }
        }

        $query = Item::query()
            ->matchingText($q)
            ->when($onlyContainerIds !== null, fn (Builder $query) => $query->whereIn('item.container_id', $onlyContainerIds))
            ->whereHas('container', function (Builder $query) use ($user, $accountIds) {
                /** @var Builder<Container> $query */
                $query->accessibleBy($user, $accountIds);
            })
            ->where(function (Builder $query) use ($unrestrictedContainerIds, $itemIds) {
                $query->whereIn('item.id', []);

                if ($unrestrictedContainerIds !== []) {
                    $query->orWhereIn('item.container_id', $unrestrictedContainerIds);
                }

                if ($itemIds !== []) {
                    $query->orWhereIn('item.id', $itemIds);
                }
            })
            ->with(['category', 'createdByAccount', 'tags']);

        if ($refine !== null) {
            $refine($query);
        }

        // Egna fält (issue 424), efter åtkomstvillkoren och aldrig i stället
        // för dem — samma ordning som `$refine`.
        if ($fieldFilters !== []) {
            $this->resolveFieldFilters->apply($query, $fieldFilters);
        }

        return $query;
    }

    /**
     * Containrarna i omfånget, sorterade på namn — sidan sökningens kolumn
     * och det underlag som `container[]` tas i snitt med
     * ([[ADR-0121 Sökningens omfång och filter]] § 1–3 och 8).
     *
     * **Samma nådda mängd som `query()`**: `accessibleBy()` + `listable()`,
     * alltså aldrig en egen formulering av åtkomsten. `$scope` smalnar bara
     * av ovanpå den — `owned` är containrar ägda av ett av användarens
     * konton, `shared` är de hon når genom en grant men inte äger. Ett okänt
     * värde är `all`, utan fel (§ 1).
     *
     * **Ingen `includeLocked`** (§ 8): en container som kräver tvåfaktor
     * (ADR-0092) och som användaren annars bara når genom en grant ska
     * varken stå i kolumnen eller ge träffar — och `query()` utesluter den
     * redan med samma standardvärde. Inboxen faller bort redan i
     * `listable()`.
     *
     * @return Collection<int, Container>
     */
    public function containers(User $user, ?string $scope = null): Collection
    {
        $accountIds = $user->accounts->pluck('id')->values()->all();

        return NameOrder::orderBy(
            Container::query()
                ->accessibleBy($user, $accountIds)
                ->whereNotIn('container.id', app(DormantContainers::class)->idsForUser($user))
                ->listable()
                ->when($scope === self::SCOPE_OWNED, fn (Builder $query) => $query->whereIn('account_id', $accountIds))
                ->when($scope === self::SCOPE_SHARED, fn (Builder $query) => $query->whereNotIn('account_id', $accountIds)),
            $user,
            'name',
        )
            ->orderBy('id')
            ->get(['id', 'ulid', 'name', 'kind']);
    }
}
