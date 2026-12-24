<?php

namespace App\Http\Controllers;

use App\Actions\Item\ResolveFieldFilters;
use App\Actions\Item\ResolveTaxonomyByName;
use App\Actions\Item\SearchAccessibleItems;
use App\Http\Resources\ItemResource;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use App\Support\Sort\NameOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Webbens globala sökning, `GET /search?q=...` — issue 59b § Beslut 1–8.
 *
 * **Frågan är global med flit.** Sidan ligger på toppnivå och inte under en
 * container: "var la jag den där?" är en fråga över allt användaren har åtkomst
 * till, inte inom en container hon redan valt (issue 15b § Beslut 5). Den är
 * syster till `GET /api/items?q=...` och frågar med SAMMA villkor — urvalet
 * är App\Actions\Item\SearchAccessibleItems, som `Api\ItemSearchController::
 * index()` också anropar (Beslut 2). Ingen andra formulering av åtkomstfiltret
 * bor här: en andra formulering är en andra chans att glömma ett villkor, och
 * den som glöms läcker ([[ADR-0012 Sök]] § Konsekvenser).
 *
 * **Ingen ny FormRequest och ingen ändrad regel** (Beslut 4).
 * `IndexItemRequest` äger `q` på sina två rutter, och `/api`s kontrakt — `q`
 * är obligatorisk, en global lista över allt användaren äger är inte en
 * sökning — står orört. Här lånas regelns FORM (`string`, `max:255`); den
 * enda skillnaden är att tomt är tillåtet, för på webben betyder `/search`
 * utan `q` att någon klickat på sökfältet: sidan renderas i UTGÅNGSLÄGET och
 * kör ingen fråga alls. Varken 422 eller redirect.
 *
 * En `q` över 255 tecken klipps inte tyst — den ger ett vanligt
 * valideringsfel vid fältet, som varje annat webbformulär. `q` trimmas som
 * `IndexItemRequest::prepareForValidation()` gör, och en enbart blank `q` är
 * samma sak som ingen.
 *
 * **Varje träff säger vilken container den ligger i** (Beslut 3). `ItemResource`
 * bär ingen `container`-nyckel med flit — rutten bär den redan — och den får
 * den inte heller: `/api` har inte bett om containernamnet
 * ([[ADR-0021 Frontendteknik]] § Konsekvenser om drift mellan webbens behov
 * och API:ets kontrakt). Containerns ULID, namn och `kind` läggs därför BREDVID
 * resursen, i samma form som `can` läggs bredvid `ContainerResource` i
 * App\Http\Controllers\ContainerController::index(). Actionen laddar INTE
 * containern — `/api` bad aldrig om den — så sidan laddar den själv, riktat,
 * efter anropet: en enda extra fråga, konstant över antalet träffar.
 *
 * **Tomt resultat säger vad som söktes — ingenting annat** (Beslut 6). Sidan
 * spänner över flera containers med olika omfång i var och en, och texten nämner
 * sökordet och slutar där: aldrig ett tal om hur många rader som fanns,
 * aldrig en antydan om att det kan finnas mer, aldrig en uppräkning av vilka
 * containers som genomsöktes. En användare utan åtkomst till någonting alls får
 * därför ordagrant samma tomma svar som en vars sökord inte matchar; ingen av
 * texterna vet om omfånget.
 *
 * Rutten ligger bakom `auth` (routes/web.php) — en utloggad besökare skickas
 * till /login av middlewaren och når aldrig den här metoden.
 */
class SearchController extends Controller
{
    /** Träffar per sida — [[ADR-0121 Sökningens omfång och filter]] § 4. */
    private const PER_PAGE = 50;

    /** Omfången `scope` känner igen; allt annat är `all` (§ 1). */
    private const SCOPES = [
        SearchAccessibleItems::SCOPE_ALL,
        SearchAccessibleItems::SCOPE_OWNED,
        SearchAccessibleItems::SCOPE_SHARED,
    ];

    /**
     * GET /search?q=... — 200, alltid. Utan `q` (eller med en blank) är
     * svaret utgångsläget: sökrutan, en rad om vad man kan söka på, och
     * containerkolumnen utan antal (ADR-0121 § 3 och 7).
     *
     * **`scope` och `container[]` smalnar bara av** (ADR-0121 § 1–2).
     * Åtkomsten formuleras fortfarande EN gång, i
     * App\Actions\Item\SearchAccessibleItems: containrarna hämtas ur
     * `containers()` och skickas tillbaka som `$onlyContainerIds`, så omfång
     * och urval är ett snitt med åtkomstvillkoren och aldrig en ersättning
     * för dem. Ett okänt `scope` är `all`, en `container[]`-ULID som
     * användaren inte når — eller som ligger utanför omfånget — faller bort
     * utan fel; svaret blir detsamma som för en ULID som inte finns.
     *
     * **Valet kommer ihåg** (ADR-0121 § 7). Bär adressen `scope` eller
     * `container[]` skrivs det som gällde efter § 1–2 på `user.search_filter`,
     * och `scope=all` utan urval skriver `NULL`. Saknar adressen båda läses
     * det sparade valet i stället, och en sparad container användaren inte
     * längre når faller bort utan fel. Skrivningen sker bara när värdet
     * ändras.
     *
     * **Sidorna** är 50 träffar, ordning rang, `name` och sedan `id`, med en
     * markör i samma form som papperskorgen men med rangen i nyckeln (§ 4,
     * [[ADR-0122 Relevans i sökningen]] § 3–4). `total` räknas över alla
     * sidor och `containers[].count` med alla filter UTOM containerurvalet,
     * i en grupperad fråga (§ 6) — frågeantalet växer inte med antalet
     * träffar eller containrar. Räkningarna är oförändrade av rangordningen.
     *
     * **Kategori och taggar filtreras på namn** (§ 5): `tags[]` och
     * `category` bär användarens ord, inte ULID:er, och matchar i varje
     * container. Uppslaget och alternativen bor i
     * App\Actions\Item\ResolveTaxonomyByName; filtret läggs på som `$refine`
     * efter åtkomstvillkoren, och `taxonomy` skickas till sidan ur samma
     * containrar som frågan snittas med.
     */
    public function index(
        Request $request,
        SearchAccessibleItems $searchAccessibleItems,
        ResolveTaxonomyByName $resolveTaxonomyByName,
    ): Response {
        // Trimning sker FÖRE validering, som IndexItemRequest::
        // prepareForValidation() gör: annars prövas `max:255` mot det råa
        // värdet och en q som är kort nog efter trim nekas ändå.
        if (is_string($request->query('q'))) {
            $request->merge(['q' => trim($request->query('q'))]);
        }

        // Lånad form av IndexItemRequest:s regel, utan dess `required` — se
        // klassens docblock. `nullable` gör ett saknat fält till ett giltigt
        // värde; `q` är ett fält i ett formulär och ett fel hamnar vid det.
        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
        ]);

        $q = $this->query($request);
        $user = $request->user();

        // Valet kommer ur ADRESSEN när den bär `scope` eller `container[]`,
        // och ur det sparade filtret annars ([[ADR-0121 Sökningens omfång och
        // filter]] § 7). Det är det enda avsteget från att en GET inte
        // skriver: adressen bär det val sidan just visar, och ett separat
        // anrop hade kunnat komma i otakt med visningen.
        //
        // `array_key_exists` och inte ett sanningsvärde: `?scope=` är ett
        // närvarande val även när det är tomt, och `scope()` normaliserar det
        // till `all` — samma regel som för ett okänt värde.
        $filterInAddress = array_key_exists('scope', $request->query->all())
            || array_key_exists('container', $request->query->all());

        if ($filterInAddress) {
            $scope = $this->scope($request);
            $requestedUlids = $this->containerFilter($request->query('container'));
        } else {
            [$scope, $requestedUlids] = $this->savedFilter($user);
        }

        // Containrarna i omfånget — underlaget för kolumnen OCH för snittet
        // med `container[]`. Urvalet är alltid en delmängd av den här listan;
        // en ULID utanför den faller bort utan uppslag och utan fel.
        $containers = $searchAccessibleItems->containers($user, $scope);
        $scopeContainerIds = array_map('intval', $containers->pluck('id')->all());

        $selectionActive = $requestedUlids !== [];
        $containersByUlid = $containers->keyBy('ulid');

        $selectedUlids = [];
        $selectedIds = [];

        if ($selectionActive) {
            foreach ($requestedUlids as $ulid) {
                /** @var Container|null $container */
                $container = $containersByUlid->get($ulid);

                if ($container === null) {
                    continue;
                }

                $selectedUlids[] = $ulid;
                $selectedIds[] = (int) $container->getKey();
            }
        }

        // Ett SPARAT urval är ett minne och inte en begäran: en ULID hon
        // förlorat åtkomst till faller bort (§ 7), och blir inget kvar finns
        // inget urval — då gäller hela omfånget. Ett urval i ADRESSEN är
        // däremot en begäran: föll det bort helt ger det ett tomt svar, aldrig
        // en obegränsad sökning (§ 2).
        if (! $filterInAddress) {
            $selectionActive = $selectedUlids !== [];
        }

        // Inget urval = alla i omfånget (§ 2). Ett urval som föll bort helt
        // blir en tom lista, och en tom lista ger ett tomt svar — aldrig en
        // obegränsad sökning.
        $effectiveContainerIds = $selectionActive ? $selectedIds : $scopeContainerIds;

        $filter = ['scope' => $scope, 'containers' => $selectedUlids];

        // Skrivs när adressen bar valet (§ 7), med det som faktiskt gällde
        // efter § 1–2 — alltså utan ULID:er som föll bort. Ingen skrivning när
        // värdet redan är detsamma.
        if ($filterInAddress) {
            $this->rememberFilter($user, $scope, $selectedUlids);
        }

        // Kategori och taggar på namn — [[ADR-0121 Sökningens omfång och
        // filter]] § 5. Namnen ur adressen, och alternativen ur SAMMA
        // containrar som frågan snittas med: omfånget och urvalet, redan
        // filtrerat genom åtkomsten i `containers()`. Alternativen skickas
        // även i utgångsläget, där filterkolumnen ritas men ingen fråga körs.
        $tagNames = $this->tagFilter($request->query('tags'));
        $categoryName = $this->categoryFilter($request->query('category'));
        // Alternativen följer SIDANS urval, inte kolumnens omfång (§ 5:
        // "omfånget och urvalet"): kryssar man i en container visar
        // filterkolumnen bara namnen i den. Antalet per container nedan är
        // det motsatta fallet — det räknas över hela omfånget — och de två
        // mängderna skiljer sig därför med flit.
        $taxonomy = $resolveTaxonomyByName->options($effectiveContainerIds, $user);

        // Antalet vilande containrar användaren når: de är inte med i sökningen
        // och raden under träffarna säger det ([[ADR-0138 Vilande containrar]]
        // § 5). Räknat över alla hon når, inte över urvalet i filtret.
        $dormantCount = count(app(DormantContainers::class)->idsForUser($user));

        if ($q === null) {
            return Inertia::render('Search', [
                'q' => null,
                'results' => [],
                'filter' => $filter,
                'containers' => $this->containerList($containers, null),
                'dormantCount' => $dormantCount,
                'taxonomy' => $taxonomy,
                'total' => null,
                'nextCursor' => null,
            ]);
        }

        $fieldFilters = $this->fieldFilters($request);

        // Filtren läggs OVANPÅ åtkomsten, som `$fieldFilters`: de skickas in
        // i `query()` och appliceras efter åtkomstvillkoren, aldrig i stället
        // för dem (§ 5 och konsekvenslistan).
        //
        // Sid- och totalfrågan snittas med URVALET, så kategorinamnet löses
        // där i urvalets containrar. Antalet per container räknas däremot
        // med alla filter UTOM urvalet (§ 3) och går över hela omfånget —
        // löses namnet bara i urvalet skulle en kategori i en icke-vald
        // container saknas i id-listan och kolumnen visa 0 trots träffar.
        // Därför en egen slutning över omfånget när ett urval är aktivt;
        // annars är mängderna identiska och samma slutning återanvänds.
        // Uppslaget är en fråga per lista, aldrig en per container.
        $refine = $resolveTaxonomyByName->refine($effectiveContainerIds, $tagNames, $categoryName);

        $countsRefine = $selectionActive
            ? $resolveTaxonomyByName->refine($scopeContainerIds, $tagNames, $categoryName)
            : $refine;

        $query = $searchAccessibleItems->query($user, $q, $effectiveContainerIds, $refine, $fieldFilters);

        // Totalen över alla sidor. Klonad så att `count()` inte lämnar kvar
        // sina aggregatkolumner på sidfrågan. Rangen läggs på först efter
        // det här, så att totalen räknas utan en kolumn den inte använder
        // ([[ADR-0122 Relevans i sökningen]] § 4).
        $total = (clone $query)->count();

        $cursor = $this->decodeCursor($request->query('cursor'));

        // Rangen som kolumn bredvid `item.*`, så att markören kan bära den
        // (§ 3–4). `select('item.*')` krävs när `selectRaw` lägger till en
        // kolumn: annars hade modellerna hydrerats utan sina egna fält.
        [$relevanceSql, $relevanceBindings] = Item::relevanceSql($q);

        // 51 för att veta om det finns en sida till; 50 ritas. Ordningen är
        // rang, namn, id — samma som markören pekar ut (§ 4).
        $items = $query
            ->select('item.*')
            ->selectRaw("($relevanceSql) as relevance", $relevanceBindings)
            ->orderByRelevance($q, null, $user)
            ->when($cursor !== null, fn (Builder $query) => $this->afterCursor($query, $cursor, $q, $user))
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $items->count() > self::PER_PAGE;
        $page = $hasMore ? $items->take(self::PER_PAGE)->values() : $items;
        $last = $page->last();

        $nextCursor = $hasMore && $last !== null
            ? $this->encodeCursor($last)
            : null;

        // Antalet per container räknas med ALLA filter utom containerurvalet
        // (§ 6), över samma nådda mängd som listan — en grupperad fråga, inte
        // en per container. `$countsRefine` löser kategori- och taggnamnen
        // över OMFÅNGET, till skillnad från sidans urval ovan. Containrar
        // utan träffar får 0; `null` betyder "ingen fråga körd".
        $counts = $searchAccessibleItems
            ->query($user, $q, $scopeContainerIds, $countsRefine, $fieldFilters)
            ->selectRaw('item.container_id as container_id, count(*) as aggregate')
            ->groupBy('item.container_id')
            ->pluck('aggregate', 'container_id')
            ->all();

        // Riktad eager load HÄR, inte i actionens delade with([...]): /api
        // bad aldrig om containern och ska svara med samma antal frågor som förut
        // (Beslut 2, Klart när). Webbsidan får sin container i en enda extra fråga,
        // konstant över antalet träffar.
        //
        // Fältens relationer laddas av samma skäl (issue 418): ItemResource
        // bär `fields` och hade annars gjort en lazy-load per träff, så
        // frågeantalet växte med antalet resultat.
        $page->loadMissing(['container.fields', 'latestFieldPoints', 'ownFields', 'fieldValues']);

        // Länkarna i fältens text förladdas EN gång för hela sidan (M134 ·
        // issue 648 · [[ADR-0120 Länkar mellan items i fler fält]] § 4). Utan
        // det här anropet hade `ItemResource::make($item)->resolve()` nedan
        // gjort ett uppslag per träff, eftersom `map` bygger raderna själv i
        // stället för att gå genom `ItemResource::collection()`.
        // `ResolveItemLinks` är scoped och minns svaren per läsare, så
        // `resolve()` per rad kostar noll frågor efter det här.
        ItemResource::preloadItemLinks($page);

        return Inertia::render('Search', [
            'q' => $q,
            'results' => $page
                ->map(fn (Item $item): array => [
                    ...ItemResource::make($item)->resolve($request),
                    // BREDVID resursen, aldrig inuti den — se klassens
                    // docblock. Ingen fråga: `container` laddades ovan.
                    'container' => [
                        'ulid' => $item->container->ulid,
                        'name' => $item->container->name,
                        'kind' => $item->container->kind,
                    ],
                ])
                ->all(),
            'filter' => $filter,
            'containers' => $this->containerList($containers, $counts),
            'dormantCount' => $dormantCount,
            'taxonomy' => $taxonomy,
            'total' => $total,
            'nextCursor' => $nextCursor,
        ]);
    }

    /**
     * Sökordet ur querysträngen, trimmat — eller null när inget finns.
     *
     * Samma normalisering som `IndexItemRequest::prepareForValidation()` gör
     * för `/api`: en enbart blank `q` är samma sak som ingen `q` (Beslut 4).
     * Ett värde av annan typ än en sträng kan inte nå hit — `validate()` ovan
     * har redan nekat `?q[]=…` som ett vanligt valideringsfel.
     */
    private function query(Request $request): ?string
    {
        $q = $request->query('q');
        $q = is_string($q) ? trim($q) : null;

        return $q === '' ? null : $q;
    }

    /**
     * Egna fälts filter på sökningen (issue 424), uppslagna över de
     * containers användaren når. Sidan har ingen filterpanel för fälten —
     * den hör till containerns lista — men adressen tar samma
     * `field[<ULID>][eq|min|max]` som `/api`, och ett värde som inte finns
     * faller bort utan fel, samma regel som `q` på den här sidan. Bara
     * containernas egna fält (`item_id IS NULL`) deltar: ett items eget fält
     * faller bort här, medan `/api` svarar `field.not_applicable`
     * (issue 424 § arkitektsvar).
     *
     * @return list<array{field_id: int, ulid: string, type: string, op: string, value: string, raw: mixed}>
     */
    private function fieldFilters(Request $request): array
    {
        $user = $request->user();
        $input = $request->query('field');

        if (! $user instanceof User || ! is_array($input)) {
            return [];
        }

        $resolver = app(ResolveFieldFilters::class);

        [$fields] = $resolver->match($resolver->candidatesForSearch($user), $input);

        return $resolver->specs($fields, $input, $user);
    }

    /**
     * `tags[]` ur querysträngen, normaliserad till en lista med namn —
     * [[ADR-0121 Sökningens omfång och filter]] § 5.
     *
     * Samma form som `containerFilter()`: en sträng blir en lista med ett
     * element, listan dedupliceras, och ett tomt värde faller bort. Ett namn
     * som inte finns i någon av containrarna faller bort i filtreringen, inte
     * här — det ger varken 422 eller någon träff (§ 5). Jämförelsen mot
     * databasen sker i App\Actions\Item\ResolveTaxonomyByName och följer
     * databasens kollation.
     *
     * @return list<string>
     */
    private function tagFilter(mixed $value): array
    {
        if (is_string($value)) {
            $value = [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $names = [];

        foreach ($value as $val) {
            if (! is_string($val)) {
                continue;
            }

            $val = trim($val);

            if ($val !== '') {
                $names[] = $val;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * `category` ur querysträngen — namnet, eller null när inget angavs
     * ([[ADR-0121 Sökningens omfång och filter]] § 5).
     *
     * Ett tomt värde är samma sak som inget filter. Ett namn som inte finns
     * faller bort i filtreringen utan fel; ett värde av annan typ än en
     * sträng kan inte bära ett namn och behandlas som inget filter.
     */
    private function categoryFilter(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Omfånget ur querysträngen, normaliserat till `all`, `owned` eller
     * `shared` — ADR-0121 § 1. Ett okänt värde är `all`, utan fel: sidan
     * behandlar ett okänt fältfilter på samma sätt.
     */
    private function scope(Request $request): string
    {
        $scope = $request->query('scope');

        return is_string($scope) && in_array($scope, self::SCOPES, true)
            ? $scope
            : SearchAccessibleItems::SCOPE_ALL;
    }

    /**
     * Det sparade valet, normaliserat till ett omfång och en lista ULID:er —
     * [[ADR-0121 Sökningens omfång och filter]] § 7.
     *
     * Läses bara när adressen saknar både `scope` och `container[]`. Formen är
     * `{"scope": …, "containers": [ULID, …]}`; `NULL`, en trasig form och ett
     * okänt omfång blir `all` utan urval, utan fel — samma regel som för
     * adressen. ULID:erna slås inte upp här: om användaren fortfarande når dem
     * avgörs mot `containers()`, och de som föll bort tas bort ur valet.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function savedFilter(?User $user): array
    {
        $saved = $user?->search_filter;

        if (! is_array($saved)) {
            return [SearchAccessibleItems::SCOPE_ALL, []];
        }

        $scope = $saved['scope'] ?? null;
        $scope = is_string($scope) && in_array($scope, self::SCOPES, true)
            ? $scope
            : SearchAccessibleItems::SCOPE_ALL;

        $containers = $saved['containers'] ?? [];
        $containers = is_array($containers)
            ? array_values(array_filter(
                $containers,
                static fn (mixed $ulid): bool => is_string($ulid) && Str::isUlid($ulid),
            ))
            : [];

        return [$scope, $containers];
    }

    /**
     * Sparar valet på personen — [[ADR-0121 Sökningens omfång och filter]]
     * § 7. Skrivs bara när adressen bar valet, och aldrig när värdet redan är
     * detsamma: en sökning som upprepas ska inte kosta en UPDATE.
     *
     * `scope=all` utan urval sparar `NULL`, för det är samma sak som inget
     * sparat val. Kolumnen ligger utanför `#[Fillable]` på App\Models\User —
     * den här metoden är den enda skrivvägen.
     *
     * @param  list<string>  $selectedUlids
     */
    private function rememberFilter(?User $user, string $scope, array $selectedUlids): void
    {
        if (! $user instanceof User) {
            return;
        }

        $value = $scope === SearchAccessibleItems::SCOPE_ALL && $selectedUlids === []
            ? null
            : ['scope' => $scope, 'containers' => $selectedUlids];

        if ($user->search_filter == $value) {
            return;
        }

        $user->search_filter = $value;
        $user->save();
    }

    /**
     * `container[]` ur querysträngen, normaliserad till en lista med
     * ULID:er — ADR-0121 § 2.
     *
     * Både `container=<ulid>` och `container[]=<ulid>&container[]=<ulid>`
     * tas emot, som dokumentlistan: en sträng blir en lista med ett element,
     * listan dedupliceras, och ett värde som inte har ULID-form faller bort.
     * Ingenting slås upp här — om ULID:en finns i omfånget avgörs mot
     * `containers()`. En tom lista är inget urval.
     *
     * @return list<string>
     */
    private function containerFilter(mixed $value): array
    {
        if (is_string($value)) {
            $value = [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $giltiga = array_filter(
            $value,
            static fn (mixed $val): bool => is_string($val) && Str::isUlid($val),
        );

        return array_values(array_unique($giltiga));
    }

    /**
     * Containerkolumnens rader — ADR-0121 § 3 och 5.
     *
     * `$counts` är `container_id => antal`; `null` betyder att ingen fråga
     * körts, och då är varje `count` `null`. En container utan träffar får
     * `0` (vyn ritar den utan tal).
     *
     * @param  Collection<int, Container>  $containers
     * @param  array<int|string, mixed>|null  $counts
     * @return list<array{ulid: string, name: string, kind: string|null, count: int|null}>
     */
    private function containerList(Collection $containers, ?array $counts): array
    {
        return $containers
            ->map(fn (Container $container): array => [
                'ulid' => $container->ulid,
                'name' => $container->name,
                'kind' => $container->kind,
                'count' => $counts === null
                    ? null
                    : (int) ($counts[(int) $container->getKey()] ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * Nästa sidas villkor: allt som sorterar efter markörens
     * `(rang, namn, id)` — samma ordning som `orderByRelevance()`, så att en
     * markör aldrig hoppar över eller upprepar en rad
     * ([[ADR-0122 Relevans i sökningen]] § 3–4).
     *
     * Rangen är ett uttryck och inte en kolumn: `WHERE` får inte läsa ett
     * `SELECT`-alias i MariaDB, så uttrycket skrivs ut med sina bindningar
     * vid varje förekomst. Med en gammal markör utan `rank` kommer vi aldrig
     * hit — `decodeCursor()` ger då null och första sidan.
     *
     * @param  Builder<Item>  $query
     * @param  array{rank: int, name: string, id: int}  $cursor
     */
    private function afterCursor(Builder $query, array $cursor, string $q, User $user): void
    {
        [$relevanceSql, $relevanceBindings] = Item::relevanceSql($q);

        // Namnet jämförs i listans ordning (ADR-0134 § 3): med databasens egen
        // jämförelse skulle `Ö` hamna före `Z` i markören men efter i listan.
        [$afterSql, $afterBindings] = NameOrder::compareSql($query, $user, 'item.name', '>', $cursor['name']);
        [$sameSql, $sameBindings] = NameOrder::compareSql($query, $user, 'item.name', '=', $cursor['name']);

        $query->where(function (Builder $query) use ($cursor, $relevanceSql, $relevanceBindings, $afterSql, $afterBindings, $sameSql, $sameBindings): void {
            $query->whereRaw("($relevanceSql) > ?", [...$relevanceBindings, $cursor['rank']])
                ->orWhere(function (Builder $query) use ($cursor, $relevanceSql, $relevanceBindings, $afterSql, $afterBindings): void {
                    $query->whereRaw("($relevanceSql) = ?", [...$relevanceBindings, $cursor['rank']])
                        ->whereRaw($afterSql, $afterBindings);
                })
                ->orWhere(function (Builder $query) use ($cursor, $relevanceSql, $relevanceBindings, $sameSql, $sameBindings): void {
                    $query->whereRaw("($relevanceSql) = ?", [...$relevanceBindings, $cursor['rank']])
                        ->whereRaw($sameSql, $sameBindings)
                        ->where('item.id', '>', $cursor['id']);
                });
        });
    }

    /**
     * Markören — samma form som papperskorgen (ADR-0121 § 4): base64url av
     * radens sorteringsnyckel. JSON bär rangen, namnet och id:t
     * ([[ADR-0122 Relevans i sökningen]] § 4); namnet kan innehålla vilka
     * tecken som helst och rangen är ett heltal 0–11.
     */
    private function encodeCursor(Item $item): string
    {
        $payload = (string) json_encode(
            [
                // `getAttribute()`: `relevance` är ett alias ur `selectRaw`
                // och ingen kolumn på App\Models\Item.
                'rank' => (int) $item->getAttribute('relevance'),
                'name' => $item->name,
                'id' => (int) $item->getKey(),
            ],
            JSON_UNESCAPED_UNICODE,
        );

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
    }

    /**
     * Markören ur querysträngen. En trasig markör ger null — första sidan —
     * i stället för ett fel, som i ListAllTrash
     * ([[ADR-0121 Sökningens omfång och filter]] § 4).
     *
     * `rank` krävs som ett heltal 0–11: en markör i den gamla formen
     * `{name, id}` saknar rang och räknas som trasig, alltså första sidan
     * ([[ADR-0122 Relevans i sökningen]] § 4).
     *
     * @return array{rank: int, name: string, id: int}|null
     */
    private function decodeCursor(mixed $cursor): ?array
    {
        if (! is_string($cursor) || $cursor === '') {
            return null;
        }

        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);

        if ($decoded === false) {
            return null;
        }

        $payload = json_decode($decoded, true);

        if (! is_array($payload)
            || ! isset($payload['rank'], $payload['name'], $payload['id'])
            || ! is_int($payload['rank'])
            || $payload['rank'] < 0
            || $payload['rank'] > 11
            || ! is_string($payload['name'])
            || ! is_int($payload['id'])) {
            return null;
        }

        return ['rank' => $payload['rank'], 'name' => $payload['name'], 'id' => $payload['id']];
    }
}
