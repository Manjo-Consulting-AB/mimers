<?php

namespace App\Http\Controllers;

use App\Actions\Audit\ListAuditEvents;
use App\Actions\Audit\PresentAuditEvents;
use App\Actions\Category\ListCategories;
use App\Actions\Field\ListFields;
use App\Actions\Item\CreateItem;
use App\Actions\Item\DeleteItem;
use App\Actions\Item\FindItemBacklinks;
use App\Actions\Item\ListItemLinks;
use App\Actions\Item\ListItems;
use App\Actions\Item\RecordRecentVisit;
use App\Actions\Item\RenderItemNotes;
use App\Actions\Item\ResolveContainerGraph;
use App\Actions\Item\ResolveFieldFilters;
use App\Actions\Item\ResolveItemCover;
use App\Actions\Item\ResolveItemLinks;
use App\Actions\Item\ResolveItemMap;
use App\Actions\Item\ResolveItemNeighbourhood;
use App\Actions\Item\ResolveItemPaths;
use App\Actions\Item\ResolveItemTree;
use App\Actions\Item\ResolveItemTreeRows;
use App\Actions\Item\ResolveVisibleDescendants;
use App\Actions\Item\SetItemNoteTask;
use App\Actions\Item\UpdateItem;
use App\Actions\Item\UpdateItemNotes;
use App\Actions\Schedule\ListItemTasks;
use App\Actions\Tag\ListTags;
use App\Actions\Transaction\ListCostSuppliers;
use App\Actions\Usage\CountFeatureUse;
use App\Exceptions\Api\ApiException;
use App\Http\Requests\Item\StoreItemRequest;
use App\Http\Requests\Item\UpdateItemNotesRequest;
use App\Http\Requests\Item\UpdateItemNoteTaskRequest;
use App\Http\Requests\Item\UpdateItemRequest;
use App\Http\Resources\AttachmentResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ContainerResource;
use App\Http\Resources\ItemFieldResource;
use App\Http\Resources\ItemLinkResource;
use App\Http\Resources\ItemResource;
use App\Http\Resources\ItemTransactionResource;
use App\Http\Resources\ItemVersionResource;
use App\Http\Resources\LoanResource;
use App\Http\Resources\ScheduleResource;
use App\Http\Resources\TagResource;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemLink;
use App\Models\ItemTransaction;
use App\Models\Loan;
use App\Models\Tag;
use App\Models\User;
use App\Support\Files\FileOrigin;
use App\Support\Frontend\ActiveContainer;
use App\Support\Frontend\ApiErrorTranslator;
use App\Support\Frontend\CreateTarget;
use App\Support\Item\ItemStatus;
use App\Support\Item\ItemTree;
use App\Support\Item\ItemTreeNode;
use App\Support\Plan\DormantContainers;
use App\Support\Sort\NameOrder;
use App\Support\Usage\Features;
use App\Support\Versioning\VersionLimit;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Webbens itemytor — listan och detaljvyn (issue 57a § Beslut 1, 2, 4, 5 och
 * 6), skapandet, redigeringen och raderingen (issue 57b § Beslut 1–9).
 *
 * **Containerns förstasida var itemlistan, till och med issue 88.** Sedan
 * issue 89 · [[ADR-0039 Containerns översikt]] ligger listan på
 * `GET /containers/{container}/items` och containerns egen URL svarar med
 * översikten, som bärs av App\Http\Controllers\ContainerController::show().
 * Flytten är hela ärendet för den issuen: containern hade fått kostnader,
 * bilagor, scheman, delning, export och en historik, och ingenting av det
 * syntes på den sida användaren mötte först.
 *
 * **Ingenting av `/api` görs om.** `ItemResource`, `ContainerResource`,
 * `StoreItemRequest` och `UpdateItemRequest` delas rakt av, och läsningen går
 * genom App\Actions\Item\ListItems — samma Action som
 * App\Http\Controllers\Api\ItemController::index() anropar (57a § Beslut 3).
 *
 * **Skrivningarna är grindar plus några rader** (57b). Skapandet och
 * ändringen ligger här och inte i en Action: den utbrytningen gjordes där den
 * behövdes (57a § Beslut 3), och en ny Action för webbens räkning hade varit
 * en andra väg till samma skrivning. `replaceTags()` är därför en medveten
 * andra kopia av `Api\ItemController`s — se PR:ens Frågor och antaganden.
 *
 * **Tre grindar, en per metod** (57b § Beslut 2). `store()` frågar
 * `ContainerPolicy::createItem()` på CONTAINERN — ett toppnivå-item har ingen
 * förälder att auktorisera mot. `update()` och `destroy()` frågar ITEMETS
 * `update` respektive `delete`, två skilda pinnar på laddern
 * ([[ADR-0028 Åtkomst på itemnivå]] § Beslut): en `write`-mottagare ändrar
 * itemet men tar inte bort det.
 *
 * **Kategorinamnet läggs BREDVID resursen** (57a Beslut 1 och 6, samma linje
 * som issue 54 § Beslut 9 och 56a § Beslut 6). `ItemResource` bär kategorins
 * ULID och ingenting mer, och `/api` har inte bett om namnet — så uppslaget
 * skickas som en egen prop, byggd ur de redan eager-laddade
 * `category`-relationerna. Noll extra frågor, och inget nytt fält inuti
 * resursen.
 *
 * **`can` är presentation.** Flaggorna räknas med `Gate::forUser()->allows()`
 * och styr om ytorna ritas; varje skrivande rutt auktoriserar ändå med
 * `Gate::authorize()` oavsett vad sidan visade. Detaljvyns tre flaggor ställs
 * mot ITEMET (Beslut 6), listans mot containern. Kostnaden är noll extra frågor
 * per rad — App\Actions\Access\ResolveItemScope är registrerad `scoped` och
 * memoiserar per `{user}:{container}`, se dess docblock.
 *
 * **Radens status är härledd och ligger BREDVID resursen** (issue 92 ·
 * [[ADR-0040 Underträdets summor]]), samma linje som kategorinamnet. `OK`
 * betyder noll förfallna förekomster i itemets underträd, och uppslaget
 * byggs av App\Support\Item\ItemStatus på ett konstant antal frågor — se
 * `statuses` i index().
 *
 * **Omslagsbilden ligger BREDVID resursen** (issue 93 · [[ADR-0041 Itemets
 * vy]] § Beslut), samma linje igen: `ItemResource` är `/api`:s format och har
 * inte bett om fältet — varken pekaren eller den upplösta bilden. Redigeringsvyn
 * får i stället `images`, itemets bilder i upplösningens egen ordning, och
 * `cover`, den VALDA bildens ULID uppslagen ur just den listan så att en pekare
 * på en mjukraderad bilaga blir null. Urvalet av vad som är en bild och i vilken
 * ordning de kommer bor i App\Actions\Item\ResolveItemCover och skrivs inte
 * om här; vyn varken väljer bland bilagorna eller sorterar dem.
 *
 * **Förekomsterna ligger BREDVID resursen** (issue 95 · [[ADR-0041 Itemets
 * vy]] § Beslut), samma linje en gång till: `paths` är alla vägar från en rot
 * ned till itemet, med den aktuella utmärkt, och `ItemResource` har fortfarande
 * inte bett om fältet. Ingen kolumn pekar ut en huvudplats — vägen står i
 * querysträngen (`?path=…`), som filtret i issue 59a § Beslut 1 och av samma
 * skäl: det gör vyn till en delbar länk. Upplösningen bor i
 * App\Actions\Item\ResolveItemPaths, och vyn varken vandrar eller sorterar.
 *
 * **Ingen behörighetslogik bor här.** Ett nekat svar kastar
 * `AuthorizationException`, som bootstrap/app.php renderar som felsidan för
 * 403 på webben. Det enda undantaget är medlemsprövningen i store(), se den
 * metodens docblock.
 *
 * **Relationerna är en sektion till på detaljvyn** (issue 58 § Beslut 2, 3,
 * 5 och 7). Listan kommer ur App\Actions\Item\ListItemLinks — samma Action
 * som `Api\ItemLinkController::index()` anropar — och motpartsväljaren ur
 * `ListItems` plus en `update`-grind per kandidat. Varken listan eller
 * väljaren formulerar ett eget omfångsfilter: den som ligger utanför
 * mottagarens omfång finns inte i någon av dem, och vyn lägger ingenting
 * ovanpå (issue 73 § Beslut 7). Skrivningarna bor i
 * App\Http\Controllers\ItemLinkController; barn-itemet är den här
 * kontrollerns `parent`-gren.
 */
class ItemController extends Controller
{
    /**
     * GET /containers/{container}/items — containerns itemflik, med filtren ur
     * querysträngen (issue 59a § Beslut 1–7).
     *
     * **Sidan svarar med trädet sedan issue 326** · [[ADR-0067 Itemfliken utan
     * listläge]] § 1, 2 och 8. Listläget är borta: raderna hämtas inte längre,
     * propparna `items`, `categories` och `covers` finns inte, och `statuses`
     * räknas bara i kartläget. Se `view()` nedan för lägena.
     *
     * **Rutten flyttade hit i issue 89** · [[ADR-0039 Containerns översikt]].
     * Ingenting i metoden ändrades av flytten: urvalet, filtren och propformerna
     * är 59a:s och 57a:s, och den enda skillnaden är att `{container}` numera
     * följs av `/items`. Querysträngen följer med oförändrad, precis som
     * [[ADR-0039 Containerns översikt]] § Beslut kräver — `q`, `tags[]` och
     * `category` betyder samma sak på den nya URL:en, och en filtrerad länk från
     * före flytten pekar därför fortfarande på rätt sida så snart sökvägen är
     * rättad.
     *
     * **Filtret är querysträng på den här sidan** (Beslut 1). Samma rutt,
     * samma sida, samma ruttnamn i `containers.items`-familjen; ett filtrerat
     * läge är en LÄNK som går att spara, dela och backa ur. Ingen egen söksida
     * och ingen ny rutt.
     *
     * **Servern gör hela jobbet** (Beslut 2). `tags[]` kräver VARJE angiven
     * tagg, `category` betyder kategorin och hela dess underträd, `q` är
     * fritext — och allt tre kombineras med OCH ovanpå omfånget. Den här
     * metoden räknar inte en rad själv: urvalet är `ListItems`, och vyn
     * filtrerar ingenting.
     *
     * **Webben är inte en valideringssida** (Beslut 3). I `/api` är ett okänt
     * filtervärde 422 (issue 15a § Beslut 7), och det kontraktet står orört —
     * `Api\ItemController::index()` anropar `IndexItemRequest` som förut. Här
     * är samma värde i stället en GAMMAL LÄNK: taggen är raderad sedan
     * bokmärket sparades, eller kategorin flyttad till en annan container. En
     * 422-sida hade varit fel svar på ett bokmärke, och en redirect tillbaka
     * till samma querysträng en oändlig sådan. `filter()` nedan löser därför
     * upp ULID:na mot de listor sidan ÄNDÅ hämtar — `ListTags` och
     * `ListCategories`, båda omfångsfiltrerade — och skickar bara det som
     * fanns kvar vidare. Det är en presentationsregel om en gammal URL och
     * ingen andra filtreringsregel: vilka RADER som får synas avgör
     * fortfarande bara `ListItems` (Beslut 2 och 3).
     *
     * **Omfånget filtrerar raderna, precis som i `/api`** (Beslut 5, issue 73
     * § Beslut 2). Den som når containern når inte nödvändigtvis allt i den: en
     * mottagare med en grant på motorn ser motorn och dess ättlingar, ingenting
     * annat — och filterraden listar bara de taggar och kategorier hon når,
     * eftersom de kommer ur samma två omfångsfiltrerade Actions. Att filtrera
     * på en tagg hon inte ser är inte ett fel hon kan göra.
     *
     * **Sidan får visa antalet rader den ritar** och ingenting mer (Beslut 4).
     * Ingen totalsumma, ingen "av N", ingen rad om att något dolts: ingenting
     * i svaret får bära ett tal som avslöjar hur många rader som filtrerats
     * bort (issue 73 § Beslut 6). Är listan tom UTAN filter säger sidan att
     * containern är tom; är den tom MED filter räknar vyn upp de filter
     * användaren själv satt — och en omfångsbegränsad mottagares tomma
     * träfflista är ordagrant identisk med en ägares, för meningen vet
     * ingenting om omfånget.
     *
     * **Två frågor, oavsett filter** (Beslut 7): `ListTags` och
     * `ListCategories`. `ListItems` är konstant sedan issue 15a § Beslut 9, och
     * inget filtervärde lägger till en fråga — uppslagen sker i minnet mot de
     * redan hämtade listorna.
     *
     * **Fliken har två lägen sedan issue 326** · [[ADR-0067 Itemfliken utan
     * listläge]] § 1, 2 och 8: *Träd*, som ritar containerns struktur, och
     * *Karta*, som ritar en mitt med föräldrar, barn och relaterade runt sig.
     * Listläget är borta, och `?view=list`, `?view=tree`, ett okänt läge och
     * inget läge alls ger trädet — ett bokmärke är inte ett misstag. Läget står
     * i querysträngen (`?view=map`, se `view()` nedan) och filtrerar ingenting:
     * trädet och kartan är containern som användaren når, och filtret gäller
     * dem båda.
     * Strukturen och kartan hämtas därför BARA i sina egna lägen — den yta
     * ingen ser ska inte kosta en fråga — och båda kostar sina två oavsett hur
     * många items containern har (App\Actions\Item\ResolveItemTree och
     * App\Actions\Item\ResolveItemMap). Trädläget bär sedan issue 292 även
     * kolumnerna ur App\Actions\Item\ResolveItemTreeRows — ett konstant antal
     * frågor för hela trädet, oavsett hur många noder det har, och ingen av dem
     * ställs i kartläget. Sedan issue 326 bär raden dessutom itemets omslag,
     * ur samma upplösning som listan använde
     * (App\Actions\Item\ResolveItemCover::thumbnails()).
     *
     * `can.create` är `ContainerPolicy::createItem()` — samma grind som
     * `Api\ItemController::store()` prövar för ett toppnivå-item, och bara en
     * presentationsflagga för 57b:s knapp. En omfångsbegränsad mottagare får
     * `false`: hon skapar barn-items under det hon nått, och den ytan hör till
     * detaljvyn.
     *
     * **`can.update` kom med issue 170** · [[ADR-0050 Desktopdesignen]] § 2–3:
     * itemlistan bär samma hjälte som översikten, i den låga formen, och
     * hjälten ritar *Redigera container* — vägen till inställningssidan, som
     * lämnade flikraden i samma issue. Flaggan räknas med samma policyfråga som
     * `ContainerController::show()` och `edit()` ställer, och den är
     * presentation: ruttens `update` prövas ändå.
     *
     * **Att öppna containern gör den till sessionens kontext** (issue 83).
     * `ActiveContainer::set()` har fem anropare, och den här är en av dem: de
     * tre andra är de tillfällen användaren just FÅTT en container, och den
     * femte är översikten — ContainerController::show(), som svarar på
     * containerns egen URL sedan issue 89. Båda sidorna sätter nyckeln med
     * flit: containerns sidor öppnar containern, vilken av dem hon än landar
     * på, och containerlistans namnlänk går till LISTAN ([[ADR-0039
     * Containerns översikt]] § Konsekvenser) — utan anropet här hade den som
     * öppnar en container ur listan fått en kontext som stod kvar på den
     * förra.
     *
     * Anropet ligger efter `Gate::authorize()` och det är bindande — `set()`
     * glömmer nyckeln när åtkomsten saknas, så ett nekat anrop får aldrig nå
     * hit: 403:an lämnar en kontext användaren redan hade orörd. Det finns
     * ingen rutt och ingen knapp som sätter kontexten för hand;
     * `PUT /containers/{container}/active` togs bort i issue 83.
     */
    public function index(
        Request $request,
        Container $container,
        ListItems $listItems,
        ListCategories $listCategories,
        ListTags $listTags,
        ListFields $listFields,
        ActiveContainer $activeContainer,
        ItemStatus $itemStatus,
        CreateTarget $createTarget,
        ResolveItemTree $resolveItemTree,
        ResolveItemTreeRows $resolveItemTreeRows,
        ResolveItemMap $resolveItemMap,
        ListItemLinks $listItemLinks,
        ResolveItemNeighbourhood $resolveItemNeighbourhood,
        ResolveContainerGraph $resolveContainerGraph,
    ): Response {
        Gate::authorize('view', $container);

        $container->loadMissing(['account', 'coverAttachment.storedFile.derivatives']);

        $user = $request->user();

        $activeContainer->set($user, $container);

        // Listorna hämtas FÖRE filtren: de är både filterradens innehåll och
        // det de inskickade tagg- och kategori-ULID:na löses upp mot (Beslut 3
        // och 5). Två frågor, oavsett hur många filtervärden som skickas.
        // Fälten (issue 424) löses mot ResolveFieldFilters i `filter()` —
        // samma kandidatmängd som API:et — och kostar ingenting utan
        // `field`/`sort`; `$containerFields` är panelens rader, inte
        // uppslagets.
        $tags = $listTags->handle($user, $container);
        $categories = $listCategories->handle($user, $container);
        $containerFields = $listFields->handle($container, null);
        $containerFieldResources = ItemFieldResource::collection($containerFields)->resolve($request);

        [$filter, $dropped, $fieldFilters, $fieldSort] = $this->filter(
            $request,
            $container,
            $tags,
            $categories,
            $user,
        );

        $view = $this->view($request);

        // Sidan hämtar inte längre listans rader (issue 326 · [[ADR-0067
        // Itemfliken utan listläge]] § 8). `ListItems` anropas bara när ett
        // filter eller en fältsortering är satt — i trädläget för träffarna
        // och ordningen, i kartläget för träfflistan — precis som tidigare i
        // de två lägena.
        //
        // Listorna ovan hämtas i BÅDA lägena: taggarna och kategorierna är
        // filterradens innehåll OCH det `filter()` löser upp de inskickade
        // ULID:na mot (Beslut 3 och 5); fälten är panelens innehåll, och
        // uppslaget av `field`/`sort` gör `filter()` mot samma kandidater som
        // API:et. `filter`-proppen bygger växelns adresser i vyn.

        // Kartan (issue 296 · [[ADR-0059 Kartan med en mitt]] § 1): mitten står
        // i querysträngen som `?focus=`, och upplösningen svarar med mitten och
        // de tre grupperna runt den. Bara i kartläget, samma linje som
        // `structure` nedan: en yta ingen ser ska inte kosta en fråga.
        // Upplösningen kostar sina två oavsett hur många grannar mitten har
        // (App\Actions\Item\ResolveItemMap).
        //
        // Ett okänt, raderat eller dolt `focus` ger containern som mitt, utan
        // fel: den som klickade på en gammal länk är inte här (issue 73
        // § Beslut 6). `?path=` läses inte längre i kartläget — det hör till
        // itemvyns förekomst (issue 95).
        $map = $view === 'map'
            ? $resolveItemMap->handle($user, $container, $this->requestedFocus($request))
            : null;

        // Grannskapet (issue 393 · [[ADR-0082 Kartan är relationernas yta]]
        // § 4 och 8, [[ADR-0083 Grannskapet är itemets släkt]] § 2): bara i
        // kartläget, med ett item som mitt och `depth=linked`. Andra
        // `depth`-värden, `depth=2` med, är *Focus* och kostar ingenting.
        // Kring containern är nivån inte definierad, så ett okänt `focus`
        // (mitten blev containern) ger ingen proppe heller.
        $neighbourhood = $view === 'map' && $map['centerItem'] !== null && $request->query('depth') === 'linked'
            ? $resolveItemNeighbourhood->handle($user, $container, $map['centerItem']->ulid)
            : null;

        // Hela containern (issue 394 · [[ADR-0082 Kartan är relationernas yta]]
        // § 6 och 8): bara i kartläget och med `depth=all`, med eller utan
        // `focus`. `{nodes, edges, truncated}`; andra `depth`-värden kostar
        // ingenting.
        $graph = $view === 'map' && $request->query('depth') === 'all'
            ? $resolveContainerGraph->handle($user, $container)
            : null;

        // Statusen hör till det som RITAS ([[ADR-0040 Underträdets summor]]
        // och issue 92): kartans mitt och noder i kartläget. Sedan issue 326 ·
        // [[ADR-0067 Itemfliken utan listläge]] § 8 räknas den BARA där —
        // trädet ritar inga statusar och svarar med en tom tabell, samma
        // avgränsning som förut och samma två frågor i kartan: en nod utanför
        // omfånget ritas inte och får därför ingen status att räknas i.
        // `drawn` bär mitten (när den är ett item) och bara de ritade noderna.
        $statuses = $view === 'map'
            ? $itemStatus->forItems($container, $user, array_values($map['drawn']))
            : [];

        // Mitten, för plusknappens mål och mittens menyrader nedan. Modellen
        // kommer ur kartans upplösning — en fråga som bara valde id, ulid och
        // namn — och `ItemPolicy::allows()` läser `$item->container->account`.
        // Containern är redan uppslagen och kontot laddat (`loadMissing()`
        // ovan), så att hänga den på modellen kostar inga frågor i stället för
        // två. Samma handgrepp och samma skäl som ScheduleController::store()
        // gör för sina kandidater.
        $center = $map['centerItem'] ?? null;
        $center?->setRelation('container', $container);

        // Relationerna i kartan (issue 1339 · [[ADR-0082 Kartan är
        // relationernas yta]] § 3): den utfällda gruppen, vilka kort som får
        // *Unlink* och underlaget till formuläret. Allt tre gäller bara när
        // mitten är ett item, och *Unlink* och formuläret bara när hon har
        // `update` på det.
        $relationSurface = $this->relationSurface($request, $user, $container, $map, $listItems, $listItemLinks);

        // Trädet och dess kolumner (issue 292 · [[ADR-0058 Trädet som tabell]]
        // § 1, 3 och 4). Trädet löses upp EN gång och båda propparna byggs ur
        // samma svar — annars hade sidan betalat två frågor för trädet.
        //
        // **Filtret gäller trädet** (issue 293 · [[ADR-0058 Trädet som tabell]]
        // § 5). Träffarna är `ListItems` med samma filter som listan, och
        // urvalet skickas till App\Actions\Item\ResolveItemTree, som behåller
        // träffarna och vägen ned till dem. Utan filter anropas `ListItems`
        // inte alls: hela trädet är då urvalet, och en yta ingen ser ska inte
        // kosta en fråga (samma linje som `structure` nedan). `null` och `[]`
        // betyder olika saker — inget filter respektive ett filter utan
        // träffar — och skillnaden är bindande.
        //
        // Kolumnerna bor i App\Actions\Item\ResolveItemTreeRows, bredvid
        // ResolveItemTree och inte inuti den: strukturpanelen och
        // föräldraväljaren anropar samma träd och ska inte betala för
        // kolumner de inte ritar. Upplösningen räknar exakt de items trädet
        // bär, så en omfångsbegränsad mottagare aldrig får en rad för ett
        // item utanför sitt omfång ([[ADR-0028 Åtkomst på itemnivå]]).
        //
        // `null` och inte en tom tabell utanför trädläget, samma form och
        // samma skäl som `structure` nedan: en tom tabell är ett svar servern
        // HAR gett, och vyn ska kunna skilja det från "inte hämtad".
        $hasFilter = $filter['q'] !== null
            || $filter['tags'] !== []
            || $filter['category'] !== null
            || $filter['fields'] !== [];

        // Träfflistan i kartläget (issue 299 · [[ADR-0059 Kartan med en mitt]]
        // § 10). Med ett filter väljer `ListItems` samma träffar som listan och
        // trädet, och de står bredvid kartan. **Filtret väljer mitten men gömmer
        // aldrig något runt den:** kartans `map`-svar är oförändrat och räknas
        // före den här grenen, så en förälder som inte matchar ritas ändå.
        //
        // Utan filter anropas `ListItems` inte alls: `hits` är `null`, och en
        // yta ingen ser ska inte kosta en fråga (samma linje som `structure`
        // och `map` ovan). `null` betyder "inget filter" och `{nodes: [],
        // total: 0}` ett filter utan träffar — skillnaden är bindande.
        //
        // `nodes` är de första tjugo i listans ordning och bär bara det
        // träfflistan ritar; `total` är hela antalet, så vyn kan säga *Show
        // all N in list* utan att räkna själv.
        $hits = null;

        if ($view === 'map' && $hasFilter) {
            $matches = $listItems->handle($user, $container, [
                'tags' => $filter['tags'],
                'category' => $filter['category'],
                'q' => $filter['q'],
                'fields' => $fieldFilters,
                'sort' => $fieldSort,
            ]);

            $hits = [
                'nodes' => $matches->take(20)->map(fn (Item $item): array => [
                    'ulid' => $item->ulid,
                    'name' => $item->name,
                ])->values()->all(),
                'total' => $matches->count(),
            ];
        }

        $tree = null;

        if ($view === 'tree') {
            $matches = $hasFilter
                ? array_map('intval', $listItems->handle($user, $container, [
                    'tags' => $filter['tags'],
                    'category' => $filter['category'],
                    'q' => $filter['q'],
                    'fields' => $fieldFilters,
                ])->pluck('id')->all())
                : null;

            // Fältsorteringen gäller trädet också (issue 424, åtgärdsvarv):
            // trädet är listan ritad som struktur, och en sortering på ett
            // containerfält ordnar syskonen på samma sätt som listan. Frågan
            // ställs UTAN filter, eftersom vägen ned till träffarna också
            // behöver sin plats i ordningen; `ListItems` lägger items utan
            // värde sist i båda riktningarna. Utan sortering behåller trädet
            // namnordningen och kostar ingen fråga.
            $order = $fieldSort === null
                ? null
                : array_map('intval', $listItems->handle($user, $container, [
                    'sort' => $fieldSort,
                ])->pluck('id')->all());

            $tree = $resolveItemTree->handle($user, $container, $matches, $order);
        }

        $treeRows = $tree === null
            ? null
            : $resolveItemTreeRows->handle($container, $tree, $request->user());

        // Registreringen i vyn (issue 1162 · [[ADR-0074 Registrering i vyn]]
        // § 1–3 och 7): `can_create` per nod ur EN `abilities()`-körning,
        // samma som `create()` bygger sin väljare på, så ingen fråga ställs
        // per nod. Formulärets underlag (kategorier, taxonomigrind, förval)
        // lämnas bara när anroparen får skapa något — på containern eller
        // under någon nod. En läsare får tomma listor och `false`.
        $createAbilities = $tree === null
            ? []
            : $this->abilities($user, $container, $tree)['create'];

        $canContainerCreate = Gate::forUser($user)->allows('createItem', $container);
        $canRegister = $canContainerCreate || in_array(true, $createAbilities, true);

        return Inertia::render('Containers/Items/Index', [
            'container' => ContainerResource::make($container)->resolve($request),

            // Statusen är HÄRLEDD och ligger BREDVID resursen (issue 92 ·
            // [[ADR-0040 Underträdets summor]]): `ItemResource` delas med
            // `/api`, som inte har bett om fältet, och `app/Http/Resources/**`
            // rörs inte. `item` har ingen `status`-kolumn och får ingen — det
            // som går att räkna fram lagras inte.
            //
            // Två frågor i kartan, oavsett antal noder: kanterna och
            // förekomsterna hämtas en gång och slutningen sker i minnet, se
            // App\Support\Item\ItemStatus. Se `$statuses` ovan för vad som
            // räknas i vilket läge; trädet svarar med en tom tabell.
            'statuses' => $statuses,

            'tags' => TagResource::collection($tags)->resolve($request),
            'categoryTree' => CategoryResource::collection($categories)->resolve($request),
            'filter' => [
                'q' => $filter['q'],
                'tags' => $filter['tags'],
                'category' => $filter['category'],
                // Egna fält (issue 424): ULID → `{eq, min, max}` med bara
                // de operatorer användaren faktiskt satte, och sorteringen
                // som `{sort, direction}`. Panel och chips byggs ur samma
                // form som `/api` tar emot.
                'fields' => $filter['fields'],
                'sort' => $filter['sort'],
                'direction' => $filter['direction'],
                'dropped' => $dropped,
            ],
            'can' => [
                'create' => $canContainerCreate,
                'manage_taxonomy' => $canRegister && $this->taxonomyAbilities($user, $container)['manage_taxonomy'],
                // `can.update` kom med issue 170 · [[ADR-0050 Desktopdesignen]]
                // § 2–3: hjälten ritar *Redigera container* ur samma flagga som
                // översikten och inställningssidan ritar sina ur, och den
                // läggs BREDVID resursen precis som där (issue 54 § Beslut 9).
                // Flaggan är presentation — ruttens `update` prövas ändå.
                'update' => Gate::forUser($user)->allows('update', $container),
            ],
            // Plusknappens mål (issue 152): i itemlistan skapar den ett item i
            // containern. Samma grind som `can.create` ovan — de två kommer
            // och går tillsammans, och flaggan är presentation medan
            // App\Support\Frontend\CreateTarget bär målet.
            //
            // **I trädet öppnar den flikens formulär** (issue 1400 ·
            // [[ADR-0074 Registrering i vyn]] § 7): `inline: true` svarar
            // `{ kind: 'inline', form: 'item' }`, och sidan fäller ut raden
            // ovanför trädet i stället för att lämna fliken. Formuläret i vyn
            // skapar på toppnivån.
            //
            // **I kartan skapar den under mitten** (issue 296 · [[ADR-0059
            // Kartan med en mitt]] § 4): `$center` är itemet i mitten, och
            // `forContainer()` lägger det på adressen som `?parent` och prövar
            // `create` på det i stället för `createItem` på containern — samma
            // två grenar som `ItemController::create()` prövar. Är mitten
            // containern är målet containern, precis som i trädet före issue
            // 1400. Kartans formulär finns inte i vyn, så där gäller dagens
            // mål.
            'create' => $createTarget->forContainer($user, $container, $center, inline: $view !== 'map'),

            // Läget i itemfliken (issue 154 och 157 · [[ADR-0046 Containerns
            // karta]], kartan omgjord i [[ADR-0059 Kartan med en mitt]], två
            // lägen sedan issue 326 · [[ADR-0067 Itemfliken utan listläge]]).
            // *Träd* är förvalet och ritar containerns struktur; *Karta* ritar
            // en mitt med sina grannar.
            // Läget står i querysträngen och ingenstans annat — vyn håller
            // inget eget tillstånd — och därför är proppen svaret på samma
            // fråga som `structure` och `map` nedan.
            'view' => $view,

            // Helskärmen (issue 575 · [[ADR-0111 Kartan i helskärm]] § 3):
            // läget står i adressen som `full=1`, på samma sätt som `focus`
            // och `depth`, så att ett nivåbyte och en omladdning behåller
            // det. Sant bara i kartläget: under `md:` och i trädet är `full`
            // utan betydelse, och vyn ritar då normalläget med adressen kvar.
            'fullscreen' => $view === 'map' && $request->query('full') === '1',

            // Strukturen, och BARA i trädläget (samma linje som historikens
            // rader i show(): en yta som inte ritas ska inte kosta en fråga).
            // Upplösningen är issue 94:s — App\Actions\Item\ResolveItemTree,
            // samma rotregel och samma omfångsfilter som detaljvyns
            // vänsterpanel, så de två inte kan säga olika saker om samma graf.
            //
            // `match` följer med i trädlägets noder (issue 293): sant på en
            // träff och på varje nod utan filter, falskt på en förfader som
            // bara är vägen ned till en träff. Detaljvyns panel ritar samma
            // träd utan fältet — `structure()` lägger det bara på begäran, så
            // panelens svar är ordagrant det det var.
            //
            // `null` och inte en tom lista utanför trädläget: en tom lista
            // är ett svar servern HAR gett — "hon når ingenting" — och vyn
            // ska kunna skilja det från "inte hämtad" (samma form och samma
            // skäl som `history`-proppen i show()).
            'structure' => $tree === null ? null : $this->structure($tree, true, $createAbilities),

            // Formulärets underlag på *Items*-fliken (issue 1162): samma
            // lista som `create()` ger, förvalet ur `?category=` och itemet
            // som just registrerades (med `parent`) så att trädet kan
            // markera raden.
            'categories' => $canRegister ? CategoryResource::collection($categories)->resolve($request) : [],
            // Registreringsradens formulär bär samma fält som skapandesidan
            // (issue 419 · [[ADR-0089 Egna fält på items]] § Riktning 1): det
            // är samma ItemForm, och en yta som ritar några av formulärets
            // fält men inte alla hade varit två formulär med ett namn.
            'fields' => $canRegister ? $containerFieldResources : [],
            // Filterpanelens fält (issue 424 · [[ADR-0089 Egna fält på items]]
            // § Riktning 1): containerns fält ritas för alla som når containern,
            // inte bara för den som får registrera. Samma rader som
            // registreringsformuläret använder — en fråga, inte två.
            'filterFields' => $containerFieldResources,
            'preselected' => $canRegister ? $this->defaultCategoryUlid($request, $categories) : null,
            'createdItem' => $canRegister ? $this->createdItem($request) : null,

            // Trädets kolumner, item-ULID → `{category, tags, documents,
            // tasks, updated_at}`, och BARA i trädläget — samma grind och
            // samma `null`-betydelse som `structure` ovan. Formen ägs av
            // App\Actions\Item\ResolveItemTreeRows; vyn ritar den inte än
            // (issue 294 gör tabellen), men svaret är sidans redan nu så att
            // tabellen kan läsas ur servern och inte räknas i klienten.
            'treeRows' => $treeRows,

            // Kartan, och BARA i kartläget (samma linje som `structure` ovan).
            // `center` är mitten — containern eller itemet — och `parent`,
            // `child` och `related` är grupperna runt den som `{nodes, total}`.
            // `nodes` är högst taket antal i namnordning och `total` hela
            // antalet i omfånget (App\Actions\Item\ResolveItemMap).
            //
            // `rows` är mittens menyrader ur App\Support\Frontend\CreateTarget,
            // och tom när mitten är containern: en container är ingen nod i
            // kartan och bär ingen meny.
            //
            // `null` och inte en tom lista när läget är ett annat: en tom lista
            // är ett svar servern HAR gett — hon når ingenting — och vyn ska
            // kunna skilja det från "inte hämtad".
            //
            // `centerItem` och `drawn` följer INTE med hit: de är
            // upplösningens arbetsmaterial — modellen bakom plusknappens mål
            // och statusfrågan.
            'map' => $map === null ? null : [
                'center' => $map['center'],
                // Vägen till mitten (issue 298 · [[ADR-0059 Kartan med en
                // mitt]] § 9) går från roten ned till mitten och är tom kring
                // containern. Containerns namn står först i sökvägen i vyn, och
                // containern är inget item — därför följer den med här. Ikonen
                // följer med sedan issue 1031: kring ett toppitem står
                // containern som kortet ovanför mitten.
                'container' => [
                    'ulid' => $container->ulid,
                    'name' => $container->name,
                    'icon' => $container->icon,
                    'icon_color' => $container->icon_color,
                ],
                'path' => $map['path'],
                'parent' => $map['parent'],
                'child' => $map['child'],
                'related' => $map['related'],
                'rows' => $center === null ? [] : $createTarget->forNode($user, $container, $center),
            ],

            // Träfflistan i kartläget (issue 299 · [[ADR-0059 Kartan med en
            // mitt]] § 10): `{nodes: [{ulid, name}], total}` med högst tjugo
            // noder i listans ordning, eller `null` när inget filter är satt.
            // `null` betyder "ingen träfflista ska ritas" och `{nodes: [],
            // total: 0}` ett filter utan träffar — samma skillnad som mellan
            // `structure`s `null` och `[]` ovan.
            'hits' => $hits,

            // Grannskapet som `{nodes, edges}`, eller `null` i alla andra lägen
            // (issue 393). Klienten ritar det bara från `md:`.
            'neighbourhood' => $neighbourhood,

            // Hela containern som `{nodes, edges, truncated}`, eller `null`
            // (issue 394). Klienten ritar den bara från `md:`.
            'graph' => $graph,

            // Relationerna i den fulla kartan (issue 1339 · [[ADR-0082 Kartan
            // är relationernas yta]] § 3). `expanded` är gruppen *+N till*
            // fällde ut, `unlinkable` ULID:erna på de kort och rader som får
            // *Unlink* och `linkForm` underlaget till formuläret — de två
            // sista bara för den som får `update` på mitten.
            'expanded' => $relationSurface['expanded'],
            'unlinkable' => $relationSurface['unlinkable'],
            'linkForm' => $relationSurface['linkForm'],
        ]);
    }

    /**
     * GET /containers/{container}/items/{item} — detaljvyn.
     *
     * `{item}` binds på ULID via `#[RouteKey('ulid')]` på App\Models\Item och
     * löses genom `scopeBindings()` mot containerns `items()`-relation — en
     * item-ULID från en annan container blir 404, och en mjukraderad rad löser
     * aldrig upp.
     *
     * **Grinden är ITEMETS `view`, inte containerns** (Beslut 5). Ett item som
     * finns i containern men ligger utanför anroparens omfång ger **403**, inte
     * 404: "känd men utanför omfånget" har en kod över tio kontrollrar
     * (issue 73 § Beslut 3), och webben uppfinner inte en elfte regel.
     *
     * **Itemets egna fält, kategorin, taggarna, relationerna, bilagorna,
     * schemana och utlåningen** (Beslut 4 och 8, issue 58, issue 60
     * § Beslut 2). Bilagorna kommer med props — se `attachments` nedan — och
     * har ingen egen rutt. Schemana gjorde detsamma i issue 63a, se
     * `schedules` nedan, och utlåningen i issue 67a, se
     * `openLoan`, `loanHistory` och `openLoanOverdue`. Kostnaderna har en yta
     * sedan issue 168, se `costs`, `costDefaults` och `costSuppliers` nedan.
     *
     * `categories` bär kategorins NAMN bredvid resursen — se klassens
     * docblock. Ett item utan kategori får en tom uppslagstabell och vyn
     * utelämnar raden; den hittar aldrig på ett värde (Beslut 8).
     *
     * **Relationssektionen får tre propar** (issue 58 § Beslut 2, 3 och 5).
     * `links` är App\Actions\Item\ListItemLinks svar, grupperat i de tre
     * riktningarna och varje grupp sorterad som Actionen levererar den. `can`
     * bär redan `update`, som ritar formuläret och upp-knytningen, och
     * `create`, som ritar länken till barn-itemet. Att gruppera här och inte i
     * vyn är samma linje som `categoryNames()`: formatering, inte logik, och
     * gruppnycklarna är relationens tre värden.
     *
     * Motpartsväljaren bär bara `{ulid, name}` — samma form som
     * delningssidans omfångsväljare (issue 55b § Beslut 5), och den ritas bara
     * för `can.update`.
     *
     * **Bilagesektionen får en prop och ingen rutt** (issue 60 § Beslut 2).
     * `attachments` är itemets bilagor genom `AttachmentResource`, med samma
     * relationer och samma sortering som `Api\AttachmentController::index()`
     * ger — nyast först — och ett konstant antal frågor oavsett antal rader
     * (Beslut 10). Vyn ritar dem, `can.create` och `can.delete` styr ytorna,
     * och skrivningarna ligger i App\Http\Controllers\AttachmentController.
     *
     * **Förekomsterna i strukturen får en prop och en querysträng** (issue 95
     * · [[ADR-0041 Itemets vy]] § Beslut). `paths` bär alla vägar från en rot
     * ned till itemet — ett item med två föräldrar har två — och exakt en av
     * dem är märkt `current`. Vilken det är avgörs av `?path=`, en punktlista
     * av ULID:ar från roten ned till itemet, och en väg som inte längre finns
     * ignoreras till förmån för den första i ordningen: aldrig 404, aldrig
     * 422, ingen rad om varför (se `itemPaths()`).
     *
     * **ItemResource har inget nytt fält.** Vägarna bär ULID och namn och
     * ligger BREDVID resursen, samma linje som `categories`, `variants` och
     * `statuses`: `/api` har inte bett om dem, och upplösningen sker på
     * servern — en vy som själv vandrade i grafen vore en andra regel som
     * glider ifrån den första (samma resonemang som omslagsbilden i issue 93).
     *
     * **Strukturen får en prop ur samma upplösning** (issue 103 ·
     * [[M17 Designsystemet]] § 103). `structure` är trädet ur
     * App\Actions\Item\ResolveItemTree — containerns items som anroparen når,
     * med sina föräldrakanter och i namnets ordning — och det är vänsterpanelen
     * i trepanelslayouten. Panelen ställer ingen egen fråga: upplösningen är
     * issue 94:s, rotregeln är `paths` egen, och en panel som byggde en andra
     * vore den andra regeln [[ADR-0041 Itemets vy]] byggde en gemensam rot för
     * att slippa. Ingen räknare följer med, och ingen markering av vad som
     * filtrerats bort (issue 73 § Beslut 6).
     *
     * **Fokuskartan får en prop och ingen egen fråga** (issue 156 ·
     * [[M23 Mobilen och kartan]] § 156). `map` är itemet i mitten, föräldrarna
     * ovanför, barnen under och de relaterade på sidorna — noderna ÄR
     * App\Actions\Item\ListItemLinks svar, så en motpart utanför omfånget
     * finns inte i kartan heller (issue 73 § Beslut 7). Varje nod bär dessutom
     * sin egen plusmeny, ur App\Support\Frontend\CreateTarget::forNode(): de
     * rader anroparen får använda PÅ DEN NODEN, prövade mot samma policyer som
     * rutterna. Noderna ligger BREDVID resursen, samma linje som `paths` och
     * `structure`: `ItemResource` är `/api`:s format och har inte bett om
     * fältet.
     *
     * **Relationsflikens läge ligger i querysträngen** (issue 156): `?view=`
     * väljer *Fokus* eller *Lista* under `md:`, och proppen `linkView` är
     * serverns läsning av samma sträng — den väljer vilken yta fliken visar
     * och ingenting i svaret. Samma konstruktion som `?view=` i itemfliken
     * (issue 154) och `?path=` i issue 95.
     *
     * **`max_upload_bytes` är det TEKNISKA taket och en prop** (issue 60b
     * § Beslut 5). Det är samma tal som `StoreAttachmentRequest` prövar med
     * `max:` — vyn avvisar en för stor fil innan bytena lämnar webbläsaren,
     * så en 200 MB-fil inte reser över en mobil uppkoppling för att få 413 i
     * andra änden. Plangränserna (`max_file_bytes`, `storage_bytes`) skickas
     * INTE: de hör till det valda kontot, kontot går att byta i formuläret,
     * och en siffra i vyn hade varit fel så fort väljaren rördes. De prövas
     * där de hör hemma — på servern — och kommer tillbaka som fältfelet på
     * `file`.
     *
     * **Att öppna itemet är att besöka det** (issue 160 · [[ADR-0049 Nyligen
     * besökta]] § Beslut). Metoden skriver en rad i `recent_visit` efter
     * grinden, och det är den enda skrivningen här som inte är en
     * användarhandling: den följer med sidan. Listan den matar är en OPTIONAL
     * prop i skalet — `recentVisits` i App\Http\Middleware\
     * HandleInertiaRequests, hämtad med en partiell omladdning när menyn eller
     * sidopanelen ritas — så en vanlig sidladdning betalar ingenting för den,
     * och sidan här räknar varken frågor eller rader för den.
     */
    public function show(Request $request, Container $container, Item $item, ListItemLinks $listItemLinks, RecordRecentVisit $recordRecentVisit, ResolveItemPaths $resolveItemPaths, ResolveItemTree $resolveItemTree, ListAuditEvents $listAuditEvents, PresentAuditEvents $presentAuditEvents, CreateTarget $createTarget, ListCostSuppliers $listCostSuppliers, ListItemTasks $listItemTasks, ResolveItemCover $resolveItemCover, ItemStatus $itemStatus, ResolveItemMap $resolveItemMap, RenderItemNotes $renderItemNotes, ResolveVisibleDescendants $resolveVisibleDescendants, ListTags $listTags, FindItemBacklinks $findItemBacklinks): Response
    {
        // Issue 2887 · Saknad åtkomst är 404 på sidan, så att svaret inte
        // avslöjar att objektet finns. `/api` svarar 403 som förut.
        abort_unless(Gate::allows('view', $item), 404);

        $container->loadMissing(['account', 'coverAttachment.storedFile.derivatives']);

        // En enda rad, men ladda relationerna uttryckligen ändå så resursen
        // aldrig kör en oplanerad lazy-load — samma resonemang som
        // Api\ItemController::show().
        $item->loadMissing(['category', 'createdByAccount', 'tags', 'container.fields', 'latestFieldPoints', 'ownFields', 'fieldValues']);

        $user = $request->user();

        // Växeln *Include child items* (M24 · issue 227, Beslut 3; issue 1247
        // · [[ADR-0068 Itemets sida och skapandet]] § Uppföljning 2026-11-14
        // punkt 1): förvalet är PÅ, och bara `?children=0` stänger av det.
        // Läsningen bor här och inte i vyn — servern äger svaret — och den
        // görs EN gång: flikarna *Documents*, *Tasks*, *Costs* och *Loans*
        // delar svaret, och en flik som läser parametern själv hade kunnat
        // svara något annat än proppen den fick.
        //
        // **Växeln gäller per flik.** `?children=0` rör bara den AKTIVA
        // fliken, och flikradens `?tab=`-länkar bär aldrig parametern (se
        // `tabs` i resources/js/pages/Containers/Items/Show.vue), så att
        // stänga av på *Documents* inte påverkar *Costs*.
        $includeChildren = $request->boolean('children', true);

        // I en vilande container visas objektets egna kostnader men inte
        // underliggande objekts, varken som rader eller i summor
        // ([[ADR-0138 Vilande containrar]] § 5). Dokument och lån är oförändrade.
        $includeChildCosts = $includeChildren && ! app(DormantContainers::class)->isDormant($container);

        // Issue 391 · ADR-0079 § 4: någon stänger av växeln.
        if ($request->has('children') && ! $includeChildren) {
            app(CountFeatureUse::class)->handle(Features::ITEM_INCLUDE_CHILDREN_OFF, $user);
        }

        // Besöket skrivs EFTER grinden (issue 160 · [[ADR-0049 Nyligen
        // besökta]] § Beslut). Det är hela skillnaden mellan en visning och
        // ett försök: en nekad visning kastade ovan och lämnar varken en rad
        // eller ett spår, och anropet kan därför inte ligga före
        // `Gate::authorize()`.
        //
        // Skrivningen bor i App\Actions\Item\RecordRecentVisit: en upsert på
        // `(user_id, item_id)` — ett nytt besök flyttar `visited_at` i stället
        // för att skriva en andra rad — och städningen som håller personen vid
        // tjugo rader, i samma förfrågan. Ingen middleware gör det här: bara
        // itemsidan räknas, och containerns sidor, sökträffar och kartan är
        // andra ytor.
        //
        // En förhämtning är inget besök (issue 276 · [[ADR-0056 Flytande
        // navigering]]): Inertia märker den med `Purpose: prefetch`, och raden
        // skrivs bara när headern saknas. Svaret är detsamma som för ett
        // vanligt besök — grinden ovan prövades ändå, så en nekad förhämtning
        // gav 403 utan att skriva.
        if ($request->header('Purpose') !== 'prefetch') {
            $recordRecentVisit->handle($user, $item);
        }

        $links = $listItemLinks->handle($user, $container, $item);

        // Förekomsterna i strukturen (issue 95 · [[ADR-0041 Itemets vy]]
        // § Beslut): alla vägar från en rot ned till itemet, i serverns
        // ordning. Upplösningen bor i App\Actions\Item\ResolveItemPaths och
        // läses här — vyn vandrar aldrig själv, och den sorterar aldrig om
        // något (issue 57a § Beslut 8). Två frågor, oavsett antalet vägar.
        $paths = $resolveItemPaths->handle($user, $container, $item);

        // Strukturen (issue 103 · [[ADR-0042 Designsystemet]] § Beslut):
        // containerns items som användaren når, med sina föräldrakanter —
        // trädet i trepanelslayoutens vänsterpanel. Upplösningen är issue 94:s
        // och byggs inte på nytt: App\Actions\Item\ResolveItemTree, samma
        // rotregel som `paths` ovan vandrar efter, så panelen och
        // förekomstlistan inte kan säga olika saker om samma graf.
        //
        // Anropet ligger EFTER `paths` med flit: båda löser upp omfånget, och
        // ResolveItemScope är memoiserad per användare och container — den
        // andra frågan är alltså gratis, och trädet kostar sina egna två
        // (itemen, kanterna) oavsett trädets djup och bredd.
        $tree = $resolveItemTree->handle($user, $container);

        // Bilagorna kommer med detaljvyns props och aldrig ur ett eget anrop
        // (issue 60 § Beslut 2). Relationerna och sorteringen är
        // App\Http\Controllers\Api\AttachmentController::index()s egna —
        // nyast först, `created_at` fallande med `id` fallande, så två
        // bilagor uppladdade samma sekund ändå får en stabil ordning.
        // Mjukraderade bilagor kommer aldrig med; SoftDeletes' globala scope
        // sköter det.
        //
        // `storedFile` och `billedAccount` laddas eager eftersom
        // AttachmentResource läser `mime_type`/`byte_size` respektive
        // `billed_account` därifrån: listan kostar ett konstant antal frågor
        // oavsett antalet bilagor, aldrig en fråga per rad (Beslut 10).
        // `storedFile.derivatives` kom med issue 61b av samma skäl: vilka
        // varianter som finns är `variants`-propen nedan, och den får inte
        // kosta en fråga per rad. `transactions` kom med issue 573
        // ([[ADR-0109 Bilagor på transaktioner]] § Riktning 12): bilagefliken
        // ritar bilagans transaktioner, och AttachmentResource bär dem bara
        // när relationen är laddad.
        $attachments = $item->attachments()
            ->with(['storedFile.derivatives', 'billedAccount', 'transactions'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        // Ättlingarnas bilagor (issue 1247 · [[ADR-0068 Itemets sida och
        // skapandet]] § Uppföljning 2026-11-14 punkt 2 och 3). Bara när
        // *Documents* är den aktiva fliken OCH växeln är på — de kostar en
        // fråga var, och den som öppnar itemet för att se sina egna dokument
        // ska inte betala för ättlingarnas.
        //
        // Mängden är App\Actions\Item\ResolveVisibleDescendants svar: id:n
        // för de ättlingar anroparen når, med ett konstant antal frågor. Ett
        // item läsaren inte får `view` på ritas aldrig, precis som i
        // `ListItemTasks` (#696 Beslut 3).
        //
        // Sorteringen, relationerna och formen är `attachments` egna — nyast
        // först, `created_at` fallande med `id` fallande — så en ättlings rad
        // står i samma ordning som en egen hade gjort. `item` laddas eager
        // därför att raden bär sitt items namn och ULID; containern hängs på
        // för hand nedan, så `can`-grindarna inte slår upp den per rad.
        $descendantAttachments = $request->query('tab') === 'attachments' && $includeChildren
            ? Attachment::query()
                ->whereIn('item_id', $resolveVisibleDescendants->handle($user, $item)->all())
                // `transactions` av samma skäl som itemets egna bilagor ovan:
                // en ättlings rad ritar sina transaktioner med samma rad
                // (issue 573 · ADR-0109 § Riktning 12).
                ->with(['storedFile.derivatives', 'billedAccount', 'item', 'transactions'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
            : new EloquentCollection;

        // Bilagans ULID → de varianter som faktiskt finns (issue 61b
        // § Beslut 1). Räknas EN gång och bärs av både `variants` och
        // `cover` nedan. Ättlingarnas bilagor räknas med (issue 1247):
        // miniatyrerna på deras rader läses ur samma uppslag, och en
        // `?variant=thumb` mot en bilaga utan derivat är 404.
        $variants = $this->variants($attachments->concat($descendantAttachments));

        // Översiktens omslagsbild (issue 307 · [[M35 Itemets ikon och
        // kartans kort]] § 307). Upplösningen är samma Action som listan
        // använder — vald bilaga, annars den äldsta bilden, annars ingen —
        // och kostar EN fråga. Varianterna läses ur `$variants` och inte ur
        // den upplösta bilagan, så inga derivat frågas per bilaga: sidan
        // hade redan hämtat dem med `storedFile.derivatives` ovan.
        $cover = $resolveItemCover->handle($item);

        // Schemana kommer med detaljvyns props och aldrig ur ett eget anrop
        // (issue 63a § Beslut 1 och 9). Sorteringen är `title` stigande — den
        // `Api\ScheduleController::index()` använder — så tio scheman kostar
        // samma antal frågor som noll. Mjukraderade scheman faller ut genom
        // SoftDeletes' globala scope.
        //
        // Förekomsterna på itemet kommer inte härifrån: de ritas av
        // uppgiftsfliken ur `itemTasks` (issue 227), och den här proppen bär
        // bara schemats egen rad — flikens räknare läser listans längd.
        $schedules = $item->schedules()
            ->with('assignee')
            ->tap(fn ($query) => NameOrder::orderBy($query, $request->user(), 'title'))
            ->get();

        // Utlåningen kommer med detaljvyns props och aldrig ur ett eget anrop
        // (issue 67a § Beslut 1). Sorteringen är `Api\LoanController::index()`s
        // egna — `lent_at` fallande med `id` fallande, så det som lånades ut
        // senast står först och två lån med samma datum ändå får en stabil
        // ordning — och listan delas i den ÖPPNA och historiken här, inte i
        // vyn: `returned_at IS NULL` är den öppna (Beslut 2), och vilken rad
        // som är det är en domänfråga.
        //
        // Ett konstant antal frågor oavsett antal lån (Beslut 1):
        // LoanResource läser bara kolumner på raden själv, inga relationer att
        // ladda i förväg. Mjukraderade lån faller ut genom SoftDeletes'
        // globala scope.
        $loans = $item->loans()
            ->orderByDesc('lent_at')
            ->orderByDesc('id')
            ->get();

        $openLoan = $loans->first(fn (Loan $loan): bool => $loan->returned_at === null);
        $history = $loans->reject(fn (Loan $loan): bool => $loan->returned_at === null)->values();

        // Ättlingarnas lån (issue 1249 · [[ADR-0068 Itemets sida och
        // skapandet]] § Uppföljning 2026-11-14 punkt 1–3). Bara när *Loans*
        // är den aktiva fliken OCH växeln är på — raderna kostar en fråga, och
        // den som öppnar itemet för att se sina egna lån ska inte betala för
        // ättlingarnas.
        //
        // Mängden är App\Actions\Item\ResolveVisibleDescendants svar, samma
        // som *Documents* och *Costs* använder: id:n för de ättlingar
        // anroparen NÅR. Ett item läsaren inte får `view` på ritas aldrig,
        // precis som i `ListItemTasks` (#696 Beslut 3).
        //
        // Sorteringen är `$loans` egna — `lent_at` fallande med `id` fallande
        // — och delas i den öppna och historiken här, av samma skäl som
        // itemets egna rader: `returned_at IS NULL` är den öppna. `item`
        // laddas eager därför att raden bär sitt items namn och ULID;
        // containern hängs på för hand nedan, så `can`-grindarna inte slår upp
        // den per rad.
        $descendantLoans = $request->query('tab') === 'loans' && $includeChildren
            ? Loan::query()
                ->whereIn('item_id', $resolveVisibleDescendants->handle($user, $item)->all())
                ->with('item')
                ->orderByDesc('lent_at')
                ->orderByDesc('id')
                ->get()
            : new EloquentCollection;

        // Försenade först, sedan nyast utlånade (issue 1249). Sorteringen är
        // stabil (PHP 8), så ordningen inom varje grupp står kvar ur frågan
        // ovan: först de försenade, nyast först, sedan resten, nyast först.
        // Regeln är samma `isOverdue()` som itemets egen flagga, räknad på
        // användarens dag ([[ADR-0044 Användarens dag]]).
        $descendantOpenLoans = $descendantLoans
            ->filter(fn (Loan $loan): bool => $loan->returned_at === null)
            ->sortByDesc(fn (Loan $loan): bool => $this->isOverdue($loan, $user))
            ->values();

        // Historiken har samma sortering som itemets egen `history` —
        // `lent_at` fallande med `id` fallande — så en ättlings rad står i
        // samma ordning som en egen hade gjort.
        $descendantLoanHistory = $descendantLoans
            ->reject(fn (Loan $loan): bool => $loan->returned_at === null)
            ->values();

        // Kostnaderna kommer med detaljvyns props och aldrig ur ett eget
        // anrop (issue 168 § Beslut 3 · [[ADR-0050 Desktopdesignen]] § 8).
        // Sorteringen är `Api\CostEntryController::index()`s egen —
        // `incurred_on` fallande med `id` fallande, så den senaste kostnaden
        // står först och två kostnader samma dag ändå får en stabil ordning —
        // och `createdByAccount` laddas eager, så listan kostar ett konstant
        // antal frågor oavsett antal rader (issue 45a § Beslut 14).
        // Mjukraderade rader faller ut genom SoftDeletes' globala scope.
        $costs = $item->transactions()
            // `attachments` laddas eager så att ItemTransactionResource kan
            // bära transaktionens bilagor utan en fråga per rad (issue 572 ·
            // [[ADR-0109 Bilagor på transaktioner]] § Riktning 4 och 5).
            // `tags` av samma skäl ([[ADR-0124 Taggar på transaktioner]] § 8).
            ->with(['createdByAccount', 'attachments', 'tags'])
            ->orderByDesc('incurred_on')
            ->orderByDesc('id')
            ->get();

        // Ättlingarnas kostnadsrader (issue 1248 · [[ADR-0068 Itemets sida
        // och skapandet]] § Uppföljning 2026-11-14 punkt 2 och 4). Bara när
        // *Costs* är den aktiva fliken OCH växeln är på — raderna kostar en
        // fråga, och den som öppnar itemet för att se sina egna kostnader ska
        // inte betala för ättlingarnas.
        //
        // Mängden är App\Actions\Item\ResolveVisibleDescendants svar, samma
        // som *Documents* använder: id:n för de ättlingar anroparen NÅR. Ett
        // item läsaren inte får `view` på ritas aldrig — och räknas därför
        // heller aldrig i summorna nedan, eftersom de byggs ur samma rader.
        //
        // Sorteringen, relationerna och formen är `costs` egna —
        // `incurred_on` fallande med `id` fallande — så en ättlings rad står
        // i samma ordning som en egen hade gjort. `item` laddas eager därför
        // att raden bär sitt items namn och ULID; containern hängs på för
        // hand nedan, så `can`-grindarna inte slår upp den per rad.
        $descendantCosts = $request->query('tab') === 'costs' && $includeChildCosts
            ? ItemTransaction::query()
                ->whereIn('item_id', $resolveVisibleDescendants->handle($user, $item)->all())
                ->with(['createdByAccount', 'item', 'attachments', 'tags'])
                ->orderByDesc('incurred_on')
                ->orderByDesc('id')
                ->get()
            : new EloquentCollection;

        // Summorna på *Costs* räknar det som VISAS (issue 1248 ·
        // [[ADR-0068 Itemets sida och skapandet]] § Uppföljning 2026-11-14
        // punkt 4): itemets egna rader, och ättlingarnas när växeln är på.
        // Formen och regeln är App\Support\Transaction\CostReport::totals() —
        // `{currency, amount, count}` grupperat per valuta, aldrig en summa
        // över två — så talet här och talet på containerns kostnadsflik
        // räknas på samma sätt. `amount` är heltalet i minsta enhet, som
        // ItemTransactionResource bär det.
        //
        // Summan räknas ur SAMMA rader som propparna delar, aldrig ur en
        // egen fråga: en summa som inte stämmer med listan under sig är
        // precis den andra sanning [[ADR-0040 Underträdets summor]]
        // § Konsekvenser förbjuder.
        // `amount` och `count` är utgifterna, som förut; `income` och `net`
        // är tillägget (ADR-0102 § Riktning 5), räknade ur samma rader.
        $costTotals = $costs->concat($descendantCosts)
            ->groupBy('currency')
            ->map(function (Collection $rows, string $currency): array {
                $expenses = $rows->where('kind', ItemTransaction::KIND_EXPENSE);
                $income = (int) $rows->where('kind', ItemTransaction::KIND_INCOME)->sum('amount');

                return [
                    'currency' => $currency,
                    'amount' => (int) $expenses->sum('amount'),
                    'count' => $expenses->count(),
                    'income' => $income,
                    'net' => $income - (int) $expenses->sum('amount'),
                ];
            })
            ->sortKeys()
            ->values()
            ->all();

        // Historikfliken (issue 116 · [[ADR-0043 Tre loggar]]
        // § Händelseloggen). Raderna läses genom App\Actions\Audit\
        // ListAuditEvents — samma läsregel som containerns historiksida och
        // `GET /api/containers/{container}/audit-log` (issue 108), så en gäst
        // ser sina egna rader och ägaren allas. Formen kommer ur
        // App\Actions\Audit\PresentAuditEvents: `audit_log` bär identifierare
        // och inte namn, så namnen slås upp när raden läses och en gallrad
        // item- eller användarrad får sin neutrala ersättare i vyn.
        //
        // **Bara när fliken är aktiv.** Raderna kostar en egen fråga mot
        // `audit_log`, och den som öppnar itemet för att se bilagorna ska inte
        // betala för historiken. `?tab=history` är flikens egen adress (issue
        // 100 och 102), och utan den lämnar kontrollern proppen helt: nyckeln
        // finns inte i svaret och ingen fråga ställs.
        //
        // De hundra senaste, och ingen paginering: gränsen står i
        // ListAuditEvents och är API:ets egen (issue 40 § Beslut 8). Behövs mer
        // är det ett eget beslut.
        $auditRows = $request->query('tab') === 'history'
            ? $presentAuditEvents->handle($listAuditEvents->forItem($user, $item))
            : null;

        // Versionerna (issue 413 · [[ADR-0088 Versionshistorik för items]]
        // Riktning 5). Avsnittet *Earlier versions* står överst på
        // *History*-fliken, nyast först, och läses bara när fliken är aktiv —
        // samma skäl som `$auditRows` ovan: den som öppnar itemet för att se
        // bilagorna ska inte betala för historiken.
        //
        // **Avstängd historik ritar inget avsnitt.** `VersionLimit::for()`
        // frågas i stället för att gissa ur antalet rader: en container vars
        // tak sänkts till noll kan ännu bära versioner innan jobbet i issue
        // 414 har tagit bort dem, och de ska inte synas.
        //
        // **Bara så många som taket tillåter** (issue 414 · ADR-0088
        // Riktning 6). Ligger fler rader kvar — under en rättslig spärr tar
        // jobbet ingenting — visas de nyaste `$versionLimit`, aldrig
        // överskottet. `versions()` är nyast först.
        //
        // Formen är App\Http\Resources\ItemVersionResource — samma format som
        // `/api` svarar med — och `prepare()` laddar pekarna i ett fast antal
        // frågor.
        $versions = [];
        $itemCoverUlid = null;
        $versionCategoryNames = [];
        $versionsLoaded = $request->query('tab') === 'history';
        $versionLimit = $versionsLoaded ? VersionLimit::for($container) : 0;

        if ($versionLimit > 0) {
            $versionRows = $item->versions()->limit($versionLimit)->get();

            ItemVersionResource::prepare($versionRows);

            $versions = ItemVersionResource::collection($versionRows)->resolve($request);

            // Namnen på versionernas kategorier, även de som sedan dess
            // ligger i papperskorgen: dialogen visar versionens kategori vid
            // namn, och en mjukraderad kategori hade annars fallit tillbaka
            // på sitt ULID. Läggs BREDVID `categories`-proppen och inte i
            // resursen — resursen är `/api`:s format och bär ULID:en.
            $versionCategoryIds = $versionRows->pluck('category_id')->filter()->unique()->values()->all();

            $versionCategoryNames = $versionCategoryIds === []
                ? []
                : DB::table('category')->whereIn('id', $versionCategoryIds)->pluck('name', 'ulid')->all();

            // Omslagsbilden som den står NU, så att dialogen kan markera
            // fältet som ändrat. `ItemResource` bär inte pekaren, och
            // upplösningen (`cover`) är en annan fråga — den väljer en bild
            // när itemet inte valt någon.
            $itemCoverUlid = $item->cover_attachment_id === null
                ? null
                : DB::table('attachment')->where('id', $item->cover_attachment_id)->value('ulid');
        }

        // Den aktuella förekomsten, som en sträng eller ingenting. `?path[]=x`
        // är en array, och en array ska bli samma svar som en okänd väg: ingen
        // väg. Utan raden hade `forItem()` fått en array mot en `?string`.
        $path = $request->query('path');
        $path = is_string($path) ? $path : null;

        // Itemets karta (issue 312 · [[ADR-0063 Itemets karta i
        // containerkartans form]] § 2): samma upplösning som containerns
        // kartläge, med itemet som mitt i stället för containern. Sedan issue
        // 313 ritar ItemMap den i sin smala form i både högerpanelen och
        // relationsflikens fokusläge.
        //
        // Upplösningen kostar sina två frågor och statusen sina två,
        // oavsett hur många grannar itemet har
        // (App\Actions\Item\ResolveItemMap § Frågekostnaden). Omfånget är
        // redan löst av `paths` och `structure` ovan och memoiserat per
        // {user, container}.
        $itemMap = $resolveItemMap->handle($user, $container, $item->ulid);

        /*
         * Länkkartan för sidans alla textfält, förladdad EN gång (M134 ·
         * issue 651 · [[ADR-0120 Länkar mellan items i fler fält]] § 4):
         * transaktionernas beskrivningar, lånens anteckningar och bilagornas
         * transaktioner slås upp i ett fast antal frågor, och varje resurs
         * efteråt kostar noll. Utan det hade varje rad med en egen länk
         * kostat ett eget uppslag — också ättlingarnas rader, som löses upp
         * en och en och därför inte går genom resursens `collection()`.
         */
        $linkTexts = [];

        foreach ($attachments->concat($descendantAttachments) as $attachment) {
            foreach ($attachment->transactions as $transaction) {
                $linkTexts[] = (string) $transaction->description;
            }
        }

        foreach ($costs->concat($descendantCosts) as $cost) {
            $linkTexts[] = (string) $cost->description;
        }

        foreach ($loans->concat($descendantLoans) as $loan) {
            $linkTexts[] = (string) $loan->note;
        }

        app(ResolveItemLinks::class)->preload($user, $linkTexts);

        // Relationerna i sitt resursformat, EN gång: `links`-proppen grupperar
        // de här raderna, och `counterparts` bygger urvalet ur samma lista.
        $linkRows = ItemLinkResource::collection($links)->resolve($request);

        return Inertia::render('Containers/Items/Show', [
            'container' => ContainerResource::make($container)->resolve($request),
            'item' => (new ItemResource($item))->resolve($request),
            // Kategorins namn, ULID → namn. Versionernas egna kategorier
            // läggs till när *History* är aktiv — även mjukraderade — så att
            // dialogen kan visa versionens kategori vid namn och inte som en
            // ULID (issue 413). Den nuvarande kategorin vinner vid krock, som
            // före den här issuen.
            'categories' => [...$versionCategoryNames, ...$this->categoryNames([$item])],

            // Anteckningen ritad som HTML (M42 · issue 324 · [[ADR-0066
            // Itemets anteckning]] § 2). `item.notes` står kvar som rå text:
            // läsläget ritar den här formen, men fältet öppnas med den text
            // användaren skrev. Ligger BREDVID resursen av samma skäl som
            // `paths` och `cover` — `ItemResource` är `/api`:s format och har
            // inte bett om fältet.
            'notesHtml' => $renderItemNotes->handle($item->notes, $user),

            // Itemen som länkar hit (M167 · issue 2486 · [[ADR-0127
            // Anteckningens verktyg]] § 5), högst 20 och `more`. Åtkomsten är
            // SearchAccessibleItems::query()s. Ligger BREDVID resursen:
            // `ItemResource` är `/api`:s format och har inte bett om fältet.
            'backlinks' => $findItemBacklinks->handle($item, $user),

            // Sant när containern är en inbox (ADR-0054 § 1). Flaggan döljer
            // *Back to Inbox* på bilageraden — bilagan är redan där. Ligger
            // bredvid resursen och inte i den, samma linje som `paths` och
            // `categories`: `ContainerResource` är `/api`:s format och har
            // inte bett om ett vy-fält.
            'containerIsInbox' => $container->isInbox(),

            // Förekomsterna (issue 95 · [[ADR-0041 Itemets vy]] § Beslut):
            // varje väg som sina led, och exakt en av dem märkt som den
            // AKTUELLA. Vägen står i querysträngen — hela ledet från roten,
            // som `?path=<båtens ulid>.<motorns ulid>.<impellerns ulid>` — och
            // den ligger BREDVID resursen, inte i den: `ItemResource` är
            // `/api`:s format och har inte bett om fältet, samma linje som
            // `categories` ovan och `variants` i issue 61b.
            'paths' => $this->itemPaths($paths, $request),

            // Strukturen (issue 103): trädet ur samma upplösning som issue 94
            // byggde, som `{ulid, name, children}` — det panelen ritar och
            // navigerar med och ingenting mer. Ingen räknare och ingen
            // markering om att en gren är avklippt: svaret får inte avslöja hur
            // många items som filtrerats bort (issue 73 § Beslut 6), och en
            // omfångsbegränsad mottagares träd ska vara ordagrant det hon hade
            // sett om resten inte fanns.
            //
            // Ligger BREDVID resursen och inte i den, samma linje som `paths`
            // och `categories`: `ItemResource` är `/api`:s format och har inte
            // bett om fältet.
            'structure' => $this->structure($tree),

            // Trädet till flyttväljaren (issue 345 · [[ADR-0069 Flytta ett
            // item inom containern]] § 11): samma noder som `structure`, med
            // `can_create` och `can_update` per nod. BARA för den som får ändra
            // itemet — raden *Move* ritas bakom `can.update`, och en yta ingen
            // ser ska inte kosta en fråga. `null` annars.
            //
            // Egen prop och inte fler fält i `structure`: panelen i vänsterkolumnen
            // ska få ordagrant det den fick förut (issue 103).
            'moveStructure' => Gate::forUser($user)->allows('update', $item)
                ? $this->pickableStructure($tree->roots(), $this->abilities($user, $container, $tree))
                : null,

            // Containerraden i flyttväljaren: toppnivån, valbar bara med
            // `ContainerPolicy::createItem` — samma flagga och samma grind som
            // `can_create_root` i skapandet.
            'moveCanCreateRoot' => Gate::forUser($user)->allows('createItem', $container),

            'attachments' => AttachmentResource::collection($attachments)->resolve($request),
            'maxUploadBytes' => (int) config('files.max_upload_bytes'),

            // Bilagans ULID → de varianter som faktiskt finns (issue 61b
            // § Beslut 1). Ligger BREDVID resursen och inte i den: vilka
            // varianter som finns är vyens fråga, och AttachmentResource är
            // `/api`:s format som den här issuen inte rör.
            'variants' => $variants,

            // Itemets omslagsbild på översikten (issue 307):
            // `{ulid, variants}` eller null, med samma form och samma regel
            // som `variants` ovan. Ligger BREDVID resursen av samma skäl —
            // `ItemResource` är `/api`:s format och har inte bett om fältet
            // (samma linje som `cover` i redigeringsvyn, issue 93).
            'cover' => $cover === null ? null : [
                'ulid' => $cover->ulid,
                'variants' => $variants[$cover->ulid] ?? [],
            ],

            // Schemana ur App\Http\Resources\ScheduleResource — samma format
            // och samma sortering som `Api\ScheduleController::index()` — och
            // ingenting mer. Ligger BREDVID resursen, samma linje som
            // `categoryNames()` och `variants()`: resursen är `/api`:s format,
            // och flikens räknare läser listans längd.
            'schedules' => ScheduleResource::collection($schedules)->resolve($request),

            // Utlåningen (issue 67a § Beslut 1 och 2). `openLoan` är den rad
            // som `returned_at IS NULL` — itemets enda status en annan medlem
            // behöver se på en sekund — och `loanHistory` är de stängda
            // raderna, i samma ordning som `/api` ger dem. Båda ur
            // App\Http\Resources\LoanResource, samma format som
            // `Api\LoanController::index()` svarar med.
            'openLoan' => $openLoan === null
                ? null
                : (new LoanResource($openLoan))->resolve($request),
            'loanHistory' => LoanResource::collection($history)->resolve($request),

            // Försenad är härledd och räknas här, aldrig i vyn (Beslut 5,
            // samma regel som `overdue` i issue 63b § Beslut 3): en klient med
            // fel klocka ska inte kunna färga en utlåning röd, och en kolumn
            // hade krävt ett jobb som förr eller senare missar en körning
            // ([[ADR-0005 Schema och förekomst]]). Flaggan ligger BREDVID
            // resursen och inte i den: `app/Http/Resources/**` är `/api`:s
            // format och rörs inte av den här issuen — samma linje som
            // `variants()` ovan.
            'openLoanOverdue' => $openLoan !== null && $this->isOverdue($openLoan, $user),

            // Ättlingarnas lån (issue 1249): bara på *Loans* och bara med
            // växeln på. Propparna finns då alltid — en tom lista är ett svar
            // servern HAR gett (itemet saknar ättlingar med lån), medan en
            // utelämnad nyckel betyder att frågan aldrig ställdes.
            //
            // Varje rad är LoanResource plus `item: {ulid, name}` och radens
            // `can`. `item` ritar platsen och bygger radens adress — *Return*
            // och *Remove the row* går mot radens item (ADR-0068
            // § Uppföljning punkt 3) — och `can` är RADENS flaggor, prövade
            // med samma policyer som rutterna. `overdue` på de öppna raderna
            // är samma regel som `openLoanOverdue` ovan, så en ättlings rad
            // aldrig färgas röd av klientens klocka.
            ...($request->query('tab') === 'loans' && $includeChildren
                ? [
                    'descendantOpenLoans' => $descendantOpenLoans
                        ->map(fn (Loan $loan): array => $this->descendantLoanRow($loan, $user, $container, $request, true))
                        ->all(),
                    'descendantLoanHistory' => $descendantLoanHistory
                        ->map(fn (Loan $loan): array => $this->descendantLoanRow($loan, $user, $container, $request, false))
                        ->all(),
                ]
                : []),

            // Kostnaderna (issue 168 § Beslut 3 · [[ADR-0050 Desktopdesignen]]
            // § 8). `costs` är itemets rader i App\Http\Resources\
            // ItemTransactionResource — samma format och samma sortering som
            // `Api\CostEntryController::index()` svarar med, byggd ur samma
            // fråga som listan ovan.
            'costs' => ItemTransactionResource::collection($costs)->resolve($request),

            // Transaktionsformulärets taggar (issue 2368 · [[ADR-0124 Taggar
            // på transaktioner]] § 9): containerns levande taggar i
            // användarens omfång, och `[]` för den som inte kan skapa här.
            'transactionTags' => Gate::forUser($user)->allows('create', $item)
                ? $listTags->handle($user, $container)
                    ->map(static fn (Tag $tag): array => ['ulid' => $tag->ulid, 'name' => $tag->name, 'color' => $tag->color])
                    ->values()
                    ->all()
                : [],

            // Ättlingarnas kostnadsrader (issue 1248): bara på *Costs* och
            // bara med växeln på. Proppen finns då alltid — en tom lista är
            // ett svar servern HAR gett (itemet saknar ättlingar med
            // kostnader), medan en utelämnad nyckel betyder att frågan aldrig
            // ställdes.
            //
            // Varje rad är ItemTransactionResource plus `item: {ulid, name}` och
            // radens `can`. `item` ritar platsen och bygger radens adress —
            // *Change* och *Remove the row* går mot radens item (ADR-0068
            // § Uppföljning punkt 3) — och `can` är RADENS flaggor, prövade
            // med samma policyer som rutterna. Servern hängde containern på
            // itemet ovan, så grindarna kostar inga frågor per rad.
            ...($request->query('tab') === 'costs' && $includeChildCosts
                ? [
                    'descendantCosts' => $descendantCosts
                        ->map(function (ItemTransaction $cost) use ($user, $container, $request): array {
                            $rowItem = $cost->item;
                            $rowItem->setRelation('container', $container);

                            return [
                                ...(new ItemTransactionResource($cost))->resolve($request),
                                'item' => ['ulid' => $rowItem->ulid, 'name' => $rowItem->name],
                                'can' => [
                                    'update' => Gate::forUser($user)->allows('update', $rowItem),
                                    'delete' => Gate::forUser($user)->allows('delete', $rowItem),
                                ],
                            ];
                        })
                        ->values()
                        ->all(),
                ]
                : []),

            // Summorna på *Costs* (issue 1248 · ADR-0068 § Uppföljning
            // punkt 4): en post per valuta över exakt de rader fliken ritar —
            // egna alltid, ättlingarnas med växeln på. Formen är
            // CostReport::totals() och räknas i `$costTotals` ovan; vyn
            // summerar aldrig själv. Bara på *Costs*: ingen annan flik ritar
            // dem.
            ...($request->query('tab') === 'costs'
                ? ['costTotals' => $costTotals]
                : []),

            // Formulärets förval: containerns valuta enligt arvet
            // ([[ADR-0037 Valutans arv]]). Fältet är förifyllt och
            // ändringsbart, inte dolt — ett värde som ändå står i datan får
            // inte vara osynligt för den som skriver raden. Servern fyller
            // samma tomrum i App\Actions\Transaction\CreateItemTransaction när klienten
            // inte skickar någon valuta, så förvalet och arvet är ETT värde
            // och inte två.
            //
            // `allowed_currencies` kom med issue 1254 · [[ADR-0078 Valutor ur
            // ISO 4217]] § 4 och 5: containerns MARKERADE urval, tomt när
            // alla är tillåtna. Formuläret väljer väljare eller sökruta ur
            // listans längd, och lägger själv till standardvalutan — den är
            // alltid tillåten utan att stå i urvalet.
            'costDefaults' => [
                'currency' => $container->effectiveCurrency(),
                'allowed_currencies' => $container->allowedCurrencyCodes(),
            ],

            // Leverantörslistan är en OPTIONAL prop (issue 168 § Beslut 3):
            // den ritas först när kostnadsformuläret öppnas, och en vanlig
            // sidladdning ska inte bära den — samma konstruktion som
            // `recentVisits` och `notifications` i App\Http\Middleware\
            // HandleInertiaRequests. Uppslaget är App\Actions\Transaction\
            // ListCostSuppliers, samma action som `GET /api/containers/
            // {container}/costs/suppliers` svarar ur, så vyn och `/api` föreslår
            // bevisligen samma namn i samma ordning. Ingen `fetch` mot `/api`:
            // den hade varit en andra väg till samma läsning och burit med sig
            // autentiseringen dit.
            'costSuppliers' => Inertia::optional(
                fn (): array => $listCostSuppliers->handle(
                    $user,
                    $container,
                    in_array($request->query('kind'), ['expense', 'income'], true) ? $request->query('kind') : null,
                )
            ),

            // Användarens datum, av samma skäl: "Tillbaka idag" (Beslut 3)
            // sätter `returned_at` till dagens datum, och vilken dag det är
            // får komma ur samma klocka som avgör vad som är försenat — hennes
            // egen, inte serverns ([[ADR-0044 Användarens dag]] § Beslut 1).
            // Annars kunde en klient med fel datum registrera en återlämning
            // före utlåningen och få ett fältfel hon inte förstår, och mellan
            // midnatt och klockan två svensk tid vore "idag" gårdagen.
            'today' => $user->today()->toDateString(),

            // Sant när användarfiler levereras från en egen origin (Beslut 2).
            // Vyn ritar bildvisaren och PDF-ramen bara då; annars faller
            // leveransen tillbaka på `attachment` och en <img> eller <iframe>
            // mot samma URL vore i bästa fall tom. Flaggan räknas här och
            // läses aldrig ur window.location i klienten.
            'inlineEnabled' => FileOrigin::host() !== null,
            'links' => $this->groupLinks($linkRows),

            // Itemets karta (issue 312 · [[ADR-0063 Itemets karta i
            // containerkartans form]] § 2): containerkartans form med itemet
            // som mitt — `center`, `container`, `path`, `parent`, `child`,
            // `related` och `rows`, samma form som `map` i index() kartläge.
            //
            // `rows` är mittens menyrader ur App\Support\Frontend\CreateTarget
            // med sidans `?path=`, så att *Item under* hamnar i den förekomst
            // man står i. `containerns` ULID och namn följer med av samma skäl
            // som i index(): vägen från roten börjar vid containern, som inte
            // är en item-nod.
            //
            // `centerItem` och `drawn` följer INTE med: de är upplösningens
            // arbetsmaterial — modellen bakom menyraderna och statusfrågan.
            'itemMap' => [
                'center' => $itemMap['center'],
                // Samma form som `map.container` i kartläget, ikonen med
                // (issue 1031).
                'container' => [
                    'ulid' => $container->ulid,
                    'name' => $container->name,
                    'icon' => $container->icon,
                    'icon_color' => $container->icon_color,
                ],
                'path' => $itemMap['path'],
                'parent' => $itemMap['parent'],
                'child' => $itemMap['child'],
                'related' => $itemMap['related'],
                'rows' => $createTarget->forNode($user, $container, $item, $path),
            ],

            // Statusen för mitten och de ritade noderna (issue 312), samma
            // fråga och samma avgränsning som `statuses` i index() kartläge:
            // App\Support\Item\ItemStatus räknar bara det som ritas, så en nod
            // utanför omfånget får ingen status att räknas i. Två frågor,
            // oavsett antalet noder.
            'itemMapStatuses' => $itemStatus->forItems($container, $user, array_values($itemMap['drawn'])),

            // Är itemet en av användarens favoriter? Se issue 105 och
            // [[ADR-0042 Designsystemet]] § Konsekvenser. Frågan är per
            // ANVÄNDARE och besvaras här: markeringen är en rad i `favorite`,
            // och `ItemResource` bär inget fält för den med flit — ett faktum
            // om relationen mellan en person och ett item är inte ett faktum
            // om itemet, och en flagga på itemet hade gjort en användares
            // markering till allas i en delad container. Proppen ligger
            // därför BREDVID resursen, som `categories` och `paths` ovan.
            //
            // EN fråga, och samma par som FavoriteController skriver och
            // raderar: EXISTS mot det unika `(user_id, item_id)`. Stjärnan
            // läser svaret för att välja POST eller DELETE, så utan den här
            // raden står `isFavorite` på sin standard och stjärnan kan märka
            // men aldrig avmarkera — vyn kan inte sluta sig till tillståndet
            // själv, och `ItemResource` får det inte bära.
            // Issue 447: menyraden *Create PDF binder* ritas bara för en
            // Pro-container. Flaggan är presentation — POST-rutten prövar
            // planen ändå och nekar med `plan.feature_unavailable`.
            'binderAvailable' => $container->account->planLimit('pdf_binder') !== false,

            'isFavorite' => $item->favoritedBy()->where('user_id', $user->id)->exists(),

            'can' => [
                'update' => Gate::forUser($user)->allows('update', $item),
                'delete' => Gate::forUser($user)->allows('delete', $item),
                'create' => Gate::forUser($user)->allows('create', $item),
            ],

            // Plusknappens mål (issue 152 · [[ADR-0048 Mobilen och
            // plusknappen]] § 2): på ett item är det en MENY, och raderna är
            // de användaren får använda. `can` ovan ritar sidans skrivytor och
            // den här proppen ritar skalets knapp — samma policyer prövas i
            // båda fallen, men bara den här bär adresserna.
            //
            // `?path=` följer med ur adressen, av samma skäl som flikarnas
            // `href` bär den (issue 95 och 102): menyraden *Relation* och
            // *Bild eller dokument* pekar på flikar, och ett flikbyte ska
            // stanna på samma förekomst.
            'create' => $createTarget->forItem($user, $container, $item, $path),

            // Historikfliken (issue 116). Proppen finns BARA när fliken är
            // aktiv — se `$auditRows` ovan — och vyn ritar sin tomma rad när
            // listan är tom. Ligger BREDVID resursen och inte i den, samma
            // linje som `categories`, `variants` och `paths`: `ItemResource` är
            // `/api`:s format och har inte bett om fältet.
            ...($auditRows === null ? [] : ['history' => $auditRows]),

            // Versionernas avsnitt (issue 413 · [[ADR-0088 Versionshistorik
            // för items]] Riktning 5). Propparna finns BARA när *History* är
            // den aktiva fliken, som `history` ovan och av samma skäl — den
            // som öppnar itemet för att se bilagorna ska inte betala för
            // versionerna. `versions` är `[]` när historiken är avstängd, och
            // vyn ritar då inget avsnitt.
            //
            // `itemCover` är omslagsbildens ULID som den står NU, bredvid
            // resursen: `ItemResource` bär inte pekaren, och dialogen behöver
            // den för att markera fältet som ändrat.
            //
            // `restoredSkipped` är de fält en återställning hoppade över,
            // lästa ur sessionen efter omdirigeringen. `flash.status` bär en
            // kod och inga parametrar, så listan får en egen propp.
            ...($versionsLoaded
                ? [
                    'versions' => $versions,
                    'itemCover' => $itemCoverUlid,
                    'restoredSkipped' => array_values(array_filter(
                        (array) $request->session()->get('restored_skipped', []),
                        'is_string',
                    )),
                ]
                : []),

            // **Reglaget *Include child items* står i querysträngen** (M24 ·
            // issue 227 Beslut 3; issue 1247 · [[ADR-0068 Itemets sida och
            // skapandet]] § Uppföljning 2026-11-14 punkt 1): `?children=0`
            // stänger av det, och förvalet är PÅ — det testarna bad om i #696
            // får inte försvinna av ett utelämnat fält. `includeChildren`
            // följer med som en egen prop, så vyn ritar sin kontroll ur
            // serverns svar och inte ur ett klienttillstånd som kan gå isär
            // från adressen efter en bakåtknapp.
            //
            // Proppen delas av flikarna som BÄR växeln — *Documents*,
            // *Tasks*, *Costs* och *Loans* — och av ingen annan. *Tasks* äger
            // sedan tidigare `itemTasks`; *Costs* och *Loans* får proppen här
            // men ritar växeln först i sina egna issues (#1248, #1249).
            ...(in_array($request->query('tab'), ['attachments', 'schedules', 'costs', 'loans'], true)
                ? ['includeChildren' => $includeChildren]
                : []),

            // Ättlingarnas dokument (issue 1247): bara på *Documents* och
            // bara med växeln på. Proppen finns då alltid — en tom lista är
            // ett svar servern HAR gett (itemet saknar ättlingar med
            // bilagor), medan en utelämnad nyckel betyder att frågan aldrig
            // ställdes.
            //
            // Varje rad är `AttachmentResource` plus `item: {ulid, name}` och
            // radens `can`. `item` ritar platsen och bygger radens adress —
            // *Move…*, `Copy…`, *Back to Inbox* och *Delete* går mot radens
            // item (ADR-0068 § Uppföljning punkt 3) — och `can` är RADENS
            // flaggor, prövade med samma policyer som rutterna. Servern
            // hängde containern på itemet ovan, så grindarna kostar inga
            // frågor per rad.
            ...($request->query('tab') === 'attachments' && $includeChildren
                ? [
                    'descendantAttachments' => $descendantAttachments
                        ->map(function (Attachment $attachment) use ($user, $container, $request): array {
                            $rowItem = $attachment->item;
                            $rowItem->setRelation('container', $container);

                            return [
                                ...(new AttachmentResource($attachment))->resolve($request),
                                'item' => ['ulid' => $rowItem->ulid, 'name' => $rowItem->name],
                                'can' => [
                                    'update' => Gate::forUser($user)->allows('update', $rowItem),
                                    'delete' => Gate::forUser($user)->allows('delete', $rowItem),
                                ],
                            ];
                        })
                        ->values()
                        ->all(),
                ]
                : []),

            // Itemets uppgiftsflik (M24 · issue 227, Tonys beslut 2026-10-04).
            // Förekomsterna på itemet och — när reglaget är på — ättlingarna,
            // i samma grupper och med samma rad som containerns flik:
            // *Overdue → Today → This week → Upcoming → Done*. Frågan är
            // App\Actions\Schedule\ListItemTasks, och regellistan med pausa,
            // redigera och radera bor på schemats egen sida sedan issue 226.
            //
            // Proppen finns BARA när fliken är aktiv, samma konstruktion som
            // `history` ovan: ättlingarnas förekomster kostar egna frågor, och
            // den som öppnar itemet för att se bilagorna ska inte betala för
            // uppgifterna. Ligger BREDVID resursen och inte i den, samma linje
            // som `schedules`: `ItemResource` är
            // `/api`:s format och har inte bett om fältet.
            ...($request->query('tab') === 'schedules'
                ? ['itemTasks' => $listItemTasks->handle($user, $request, $container, $item, $includeChildren)]
                : []),

            // Översiktens händelsepanel (issue 213 · [[ADR-0050
            // Desktopdesignen]]): itemets fem senaste händelser, ur samma
            // action som historikfliken läser genom men med översiktens gräns
            // — containerns översikt visar samma panel med samma tal, och
            // gränsen är dess `ACTIVITY_LIMIT` och inte en ny konstant.
            //
            // **Proppen finns BARA utan `tab`**, samma konstruktion som
            // `history` ovan och av samma skäl: den som öppnar itemet för att
            // se bilagorna ska inte betala för historiken. En vald flik (också
            // `history`) lämnar nyckeln helt — nyckeln saknas och ingen fråga
            // ställs.
            ...($request->query('tab') === null
                ? ['events' => $presentAuditEvents->handle($listAuditEvents->forItem($user, $item, ContainerController::ACTIVITY_LIMIT))]
                : []),
        ]);
    }

    /**
     * GET /containers/{container}/items/create — formuläret, se issue 57b
     * § Beslut 1, 4 och 5, och issue 58 § Beslut 1 och 7.
     *
     * **Två vägar in, och grinden följer vägen.** Utan `?parent` är grinden
     * `ContainerPolicy::createItem()` på CONTAINERN — samma grind som `store()`
     * prövar och samma flagga listan ritar sin skapaknapp efter. Med
     * `?parent={ulid}` är grinden `ItemPolicy::create()` på FÖRÄLDERN, och
     * det är den enda väg en omfångsbegränsad mottagare har hit: hon når
     * ingen rot i containern och får 403 på den första vägen, men hon får lägga
     * in "impellerbyte 2026" under det hon redan nått ([[ADR-0028 Åtkomst på
     * itemnivå]] § Beslut: "create får skapa både inuti itemet och nya
     * barn-items"). Samma två grindar, i samma ordning, som `store()` prövar
     * — väljer någon olika svarar formuläret 200 och postningen 403.
     *
     * Föräldern slås upp INOM containern, precis som `store()` gör: en ULID ur en
     * annan container är 404, och en mjukraderad rad löser aldrig upp. Den skickas
     * som `{ulid, name}` och ritas som en rad text — föräldern kommer ur
     * länken och är inget val (§ Beslut 7).
     *
     * **Två väljare, två Actions** (§ Beslut 5). Kategorierna och taggarna
     * hämtas med `ListCategories` och `ListTags` — samma Actions som 56a:s
     * sidor anropar — och är därmed omfångsfiltrerade utan att den här
     * kontrollern formulerar ett filter. Båda skickas som samma resurser
     * deras egna sidor bär.
     *
     * **Kontolistan skickas INTE härifrån** (§ Beslut 4, samma linje som
     * issue 54 § Beslut 5). Den finns redan i den delade propen
     * `auth.accounts`, och en egen fråga för samma lista är en fråga för
     * mycket. Sidan förvalt containerns ägarkonto ur `container.account` när
     * användaren är medlem i det, annars hennes första konto.
     *
     * **Föräldern är ett VAL sedan issue 153** ([[ADR-0048 Mobilen och
     * plusknappen]] § 3). Raden med förälderns namn bär en *Ändra*-knapp, och
     * den öppnar en väljare som ritar containerns träd ur `structure` — samma
     * upplösning som detaljvyns vänsterpanel, alltså samma omfångsregel och
     * samma rotregel (App\Actions\Item\ResolveItemTree). Noderna bär därför
     * `can_create`, som är `ItemPolicy::create` prövad på itemet: ett item hon
     * får se men inte skapa under syns i trädet och går inte att välja.
     *
     * Flaggan är en bekvämlighet ovanpå grinden och inte en ny grind.
     * `store()` prövar samma policy på nytt, och ett förfalskat `parent`
     * avvisas där precis som förut — 404 när ULID:n ligger i en annan
     * container, 403 när hon inte får skapa under den.
     *
     * **`can_create_root` är containern som plats.** Den som kom med
     * `?parent` har `ItemPolicy::create` på föräldern och behöver inte ha
     * `ContainerPolicy::createItem` på containern — en omfångsbegränsad
     * mottagare når ingen rot. Väljarens översta rad är containern själv, och
     * den raden är valbar bara när den här flaggan är sann; annars hade
     * väljaren erbjudit ett val `store()` svarar 403 på.
     */
    public function create(Request $request, Container $container, ListCategories $listCategories, ListTags $listTags, ResolveItemTree $resolveItemTree, ListFields $listFields): Response
    {
        $parent = $this->parent($container, $this->parentUlid($request));

        $user = $request->user();

        // `?child` (issue 1298 · [[ADR-0080 Ny förälder från kartan]] § 2):
        // ett raderat eller okänt barn ignoreras, så en gammal länk ger ett
        // vanligt formulär. Ett barn som finns kräver `update`, samma grind som
        // `store()` prövar.
        $child = $this->childForForm($request, $container);

        if ($child !== null) {
            Gate::authorize('update', $child);
        }

        if ($parent !== null) {
            Gate::authorize('create', $parent);

            // Vägen in var en förälder, så containerns egen grind är inte
            // prövad: `can_create_root` står och faller med den.
            $canCreateRoot = Gate::forUser($user)->allows('createItem', $container);
        } else {
            Gate::authorize('createItem', $container);

            // Utan förälder ÄR `createItem` grinden ovan, och svaret är
            // därför givet — ingen andra prövning av samma policy.
            $canCreateRoot = true;
        }

        $container->loadMissing(['account', 'coverAttachment.storedFile.derivatives']);

        $tree = $resolveItemTree->handle($user, $container);

        $categories = $listCategories->handle($user, $container);

        return Inertia::render('Containers/Items/Create', [
            'container' => ContainerResource::make($container)->resolve($request),
            'categories' => CategoryResource::collection($categories)->resolve($request),
            'tags' => TagResource::collection($listTags->handle($user, $container))->resolve($request),
            'parent' => $parent === null ? null : ['ulid' => $parent->ulid, 'name' => $parent->name],
            'child' => $child === null ? null : ['ulid' => $child->ulid, 'name' => $child->name],
            'preselected' => $this->defaultCategoryUlid($request, $categories),
            'created' => $this->createdItem($request),
            'structure' => $this->pickableStructure($tree->roots(), $this->abilities($user, $container, $tree)),
            'can_create_root' => $canCreateRoot,
            // Containerns fält (issue 419 · [[ADR-0089 Egna fält på items]]
            // § Riktning 1). Ett nytt item har inga egna fält än, så listan
            // är containerns — samma rader som `/api` svarar med, och i
            // `position`-ordning. Formuläret ritar ett fält per typ och
            // skickar värdena med itemets POST.
            'fields' => ItemFieldResource::collection($listFields->handle($container, null))->resolve($request),
            'can' => $this->taxonomyAbilities($user, $container),
        ]);
    }

    /**
     * `?category=` på skapandeformuläret (issue 339 · [[ADR-0068 Itemets sida
     * och skapandet]] § 9): kategorin som formuläret förväljer efter *Save
     * and add another*.
     *
     * Värdet slås upp i listan `ListCategories` redan gav — containerns egna
     * och omfångsfiltrerade kategorier — så en ULID från en annan container,
     * en okänd ULID eller en kategori mottagaren inte når ger `null` och inget
     * förval. Allt annat än en sträng (`?category[]=…`) läses som "inget
     * förval", samma linje som `parentUlid()`.
     *
     * @param  Collection<int, Category>  $categories
     */
    private function defaultCategoryUlid(Request $request, Collection $categories): ?string
    {
        $ulid = $request->query('category');

        if (! is_string($ulid)) {
            return null;
        }

        return $categories->contains('ulid', $ulid) ? $ulid : null;
    }

    /**
     * Itemet som just skapades med *Save and add another*, ur sessionsflashen
     * `created_item` som `store()` sätter. Flashen lever en request, så
     * raden försvinner vid nästa sidladdning. Den delade flashen i
     * HandleInertiaRequests rörs inte.
     *
     * `parent` följer med när flashen bär den (`store()` med en godkänd
     * `return`, issue 1162): förälderns ULID eller `null` för ett toppitem.
     *
     * @return array{ulid: string, name: string, parent?: string|null}|null
     */
    private function createdItem(Request $request): ?array
    {
        $created = $request->session()->get('created_item');

        if (! is_array($created) || ! is_string($created['ulid'] ?? null) || ! is_string($created['name'] ?? null)) {
            return null;
        }

        $item = ['ulid' => $created['ulid'], 'name' => $created['name']];

        if (array_key_exists('parent', $created) && (is_string($created['parent']) || $created['parent'] === null)) {
            $item['parent'] = $created['parent'];
        }

        return $item;
    }

    /**
     * `can.manage_taxonomy` till väljaren (issue 337): får anroparen skapa en
     * tagg eller kategori? Det är `ContainerPolicy::update`, samma grind som
     * `TagController::store` och `CategoryController::store` prövar. Flaggan
     * styr bara om raden *Create "X"* ritas — ändpunkterna nekar som förut.
     *
     * @return array{manage_taxonomy: bool}
     */
    private function taxonomyAbilities(User $user, Container $container): array
    {
        return [
            'manage_taxonomy' => Gate::forUser($user)->allows('update', $container),
        ];
    }

    /**
     * Trädet till föräldraväljaren (issue 153): samma noder som
     * `structure()` ger detaljvyn, och varje nod bär dessutom `can_create` och
     * `can_update` (issue 345 · [[ADR-0069 Flytta ett item inom containern]]
     * § 11).
     *
     * Egen metod och inte en flagga på `structure()`, av samma skäl som
     * `structure()` själv är en avskrift av `ItemTreeNode`: detaljvyns svar
     * ska vara ordagrant det den var, och en nod som plötsligt bar en
     * behörighetsflagga hade ändrat en yta ingen issue rörde.
     *
     * @param  list<ItemTreeNode>  $nodes
     * @param  array{create: array<string, bool>, update: array<string, bool>}  $abilities  item-ULID → får anroparen skapa under / ändra itemet?
     * @return list<array{ulid: string, name: string, can_create: bool, can_update: bool, children: list<array<string, mixed>>}>
     */
    private function pickableStructure(array $nodes, array $abilities): array
    {
        return array_map(
            fn (ItemTreeNode $node): array => [
                'ulid' => $node->ulid(),
                'name' => $node->name(),
                'can_create' => $abilities['create'][$node->ulid()] ?? false,
                'can_update' => $abilities['update'][$node->ulid()] ?? false,
                'children' => $this->pickableStructure($node->children(), $abilities),
            ],
            $nodes,
        );
    }

    /**
     * item-ULID → får anroparen skapa ett barn under itemet (`create`, samma
     * policy som `store()` prövar på föräldern) och får hon ändra det
     * (`update`, som flytten prövar på den nya föräldern)? EN fråga för båda.
     *
     * Bara noderna i trädet prövas, aldrig containerns alla items: trädet är
     * redan omfångsfiltrerat, och frågan ställs därför inte om ett item
     * anroparen inte når.
     *
     * `container.account` laddas med flit: ItemPolicy::allows() läser
     * `$item->container->account` för regel 4, och en lat hämtning per nod
     * hade varit en fråga per nod. Omfånget självt kostar inga frågor —
     * ResolveItemScope memoiserar per `{user, container}` och
     * ResolveItemTree har redan löst upp det. `can_update` räknas i samma
     * varv som `can_create` och kostar därför ingen fråga till.
     *
     * @return array{create: array<string, bool>, update: array<string, bool>}
     */
    private function abilities(User $user, Container $container, ItemTree $tree): array
    {
        $ulids = $this->treeUlids($tree->roots());

        if ($ulids === []) {
            return ['create' => [], 'update' => []];
        }

        $items = Item::query()
            ->where('container_id', $container->id)
            ->whereIn('ulid', $ulids)
            ->with('container.account')
            ->get(['id', 'ulid', 'container_id']);

        $gate = Gate::forUser($user);
        $abilities = ['create' => [], 'update' => []];

        foreach ($items as $item) {
            $abilities['create'][$item->ulid] = $gate->allows('create', $item);
            $abilities['update'][$item->ulid] = $gate->allows('update', $item);
        }

        return $abilities;
    }

    /**
     * ULID:na i trädet, i den ordning noderna står — samma vandring som
     * `pickableStructure()`, och svaret används bara för att pröva policyn på
     * varje nod en gång.
     *
     * @param  list<ItemTreeNode>  $nodes
     * @return list<string>
     */
    private function treeUlids(array $nodes): array
    {
        $ulids = [];

        foreach ($nodes as $node) {
            $ulids[] = $node->ulid();

            foreach ($this->treeUlids($node->children()) as $ulid) {
                $ulids[] = $ulid;
            }
        }

        return $ulids;
    }

    /**
     * POST /containers/{container}/items — 302 till det nya itemets detaljvy.
     *
     * `StoreItemRequest` delas rakt av med `/api` och har redan bevisat att
     * `account` finns, att `category` (om någon) hör till DEN HÄR containern och
     * inte är mjukraderad, och samma sak för varje tagg-ULID och för
     * `parent`. `parent` filtreras bort ur `safe()` tillsammans med `account`,
     * `category` och `tags` — ingen av dem är en kolumn (App\Models\Item
     * § Fillable).
     *
     * **Två grindar, en per väg** (issue 58 § Beslut 7, samma par och samma
     * ordning som `Api\ItemController::store()` sedan issue 71 § Beslut 2).
     * Utan `parent` landar itemet på toppnivån och grinden är
     * `ContainerPolicy::createItem()` på CONTAINERN — ett toppnivå-item har ingen
     * förälder att auktorisera mot, och en omfångsbegränsad mottagare når
     * ingen rot. Med `parent` är grinden `ItemPolicy::create()` på
     * FÖRÄLDERN, och den som har `createItem` på containern men inte `create` på
     * föräldern får 403. Att blanda ihop dem ger en itemgrant rätt att lägga
     * en rot i containern.
     *
     * **Länkningen går genom `LinkItems`, i SAMMA transaktion som
     * skrivningen** (§ Beslut 7) — aldrig en handskriven `ItemLink`-rad, så
     * normaliseringen, dubbettspärren och cykelkontrollen från issue 14
     * gäller. Ingen egen cykelkontroll här: den finns på ett ställe.
     *
     * **Medlemsprövningen är inte en policyfråga** (§ Beslut 2 och 4). Att
     * användaren inte är medlem i det anropade kontot är 403 — samma prövning
     * och samma svar som `Api\ItemController::store()` ger. Den formuleras
     * INTE som `Gate::authorize('create', [Container::class, $account])`, som
     * handlar om att skapa containers.
     *
     * Itemet, taggknytningen och länken ligger i EN transaktion, precis som i
     * `Api\ItemController::store()`: ett item sparat med halv taggning — eller
     * utan sin förälder — är ett tillstånd användaren varken kan se eller
     * rätta.
     *
     * Sedan issue 109 bor den skrivningen i `App\Actions\Item\CreateItem`,
     * som båda ytorna använder — och som skriver händelseloggens rader i
     * samma transaktion. `parent` beskriver vad FÖRÄLDERN är för det nya
     * itemet, inte tvärtom: samma riktning som `Api\ItemController::store()`
     * och samma ord som `LinkItems::normalize()` förväntar sig.
     */
    public function store(StoreItemRequest $request, Container $container, CreateItem $createItem, ApiErrorTranslator $translator): RedirectResponse
    {
        $parent = $this->parent($container, $request->validated('parent'));

        if ($parent !== null) {
            Gate::authorize('create', $parent);
        } else {
            Gate::authorize('createItem', $container);
        }

        // Barnet skrivs när kanten skapas, så grinden är `update` på det
        // (issue 1298 · [[ADR-0080 Ny förälder från kartan]] § 4).
        $child = $this->parent($container, $request->validated('child'));

        if ($child !== null) {
            Gate::authorize('update', $child);
        }

        $account = Account::where('ulid', $request->validated('account'))->firstOrFail();

        if (! $account->users()->whereKey($request->user()->id)->exists()) {
            abort(403);
        }

        $category = $this->category($container, $request->validated('category'));

        // Taggarna slås upp EN gång: requesten har redan bevisat varje ULID,
        // så uppslaget är betrott — i klump, en fråga oavsett antal (issue
        // 13b § Beslut 6). Webben skickar alltid hela mängden, så en tom
        // lista betyder "inga taggar" och inte "rör dem inte" (§ Beslut 6).
        $tags = Tag::whereIn('ulid', $request->validated('tags') ?? [])->get();

        $item = new Item($request->safe()->except(['account', 'category', 'tags', 'parent', 'child', 'another', 'return', 'fields']));

        // En cykel eller självlänk rullar tillbaka hela skapandet och blir ett
        // fältfel på `child` (ADR-0080 § 5).
        try {
            $createItem->handle($container, $account, $request->user(), $item, $category, $tags, $parent, $child, $request->validated('fields') ?? []);
        } catch (ApiException $e) {
            // Textkvoten och familjens tak (issue 1303, ADR-0128) hör till namnfältet; cykelfelet till `child`.
            throw ValidationException::withMessages([
                (ApiErrorTranslator::isStorageQuota($e) ? 'name' : 'child') => $translator->message($e),
            ]);
        }

        if ($parent !== null) {
            app(CountFeatureUse::class)->handle(Features::ITEM_CREATE_CHILD, $request->user());
        }

        // *Save and add another* (issue 339): ett nytt formulär med samma plats
        // och samma kategori, och en flash som säger vilket item som skapades.
        if ($request->boolean('another')) {
            return redirect()
                ->route('containers.items.create', array_merge([$container], array_filter([
                    'parent' => $parent?->ulid,
                    'category' => $category?->ulid,
                ])))
                ->with('created_item', ['ulid' => $item->ulid, 'name' => $item->name]);
        }

        // Registreringen i vyn (issue 1162 · [[ADR-0074 Registrering i vyn]]
        // § 1): en godkänd `return` är ytan hon kom från, och svaret landar
        // där. `another` går före, en ogiltig adress faller tillbaka på
        // itemets sida.
        $return = TaskCreateController::safeReturn($request->validated('return'));

        if ($return !== null) {
            return redirect($return)
                ->with('status', 'item-created')
                ->with('created_item', ['ulid' => $item->ulid, 'name' => $item->name, 'parent' => $parent?->ulid]);
        }

        return redirect()
            ->route('containers.items.show', [$container, $item])
            ->with('status', 'item-created');
    }

    /**
     * GET /containers/{container}/items/{item}/edit — formuläret, se issue
     * 57b § Beslut 1, 4, 5 och 6.
     *
     * Grinden är ITEMETS `update`, inte containerns: en `create`-mottagare lägger
     * till, men rör aldrig något som redan står där (§ Beslut 2).
     *
     * **Samma två väljare som create(), och samma Actions.** Redigeringsytan
     * byter kategori och taggar, och listorna är containerns — hämtade, inte
     * omskrivna.
     *
     * **Inget `account` här** (§ Beslut 4). `UpdateItemRequest` tar inte emot
     * fältet och formuläret ritar det inte: vem som skapade raden är historik.
     */
    public function edit(Request $request, Container $container, Item $item, ListCategories $listCategories, ListTags $listTags, ResolveItemCover $resolveItemCover): Response
    {
        Gate::authorize('update', $item);

        $container->loadMissing(['account', 'coverAttachment.storedFile.derivatives']);

        // En enda rad, men ladda relationerna uttryckligen ändå så resursen
        // aldrig kör en oplanerad lazy-load — samma resonemang som show().
        $item->loadMissing(['category', 'createdByAccount', 'tags', 'container.fields', 'latestFieldPoints', 'ownFields', 'fieldValues']);

        $user = $request->user();

        // Itemets bilder, i upplösningens egen ordning — äldst först (issue
        // 93). EN fråga, och urvalet (`kind = 'image'`, mjukraderade bort)
        // bor i Actionen: kontrollern letar inte själv bland bilagorna, för en
        // andra regel om vad som är en bild glider ifrån den första. Listan är
        // både väljarens alternativ och uppslaget till `cover` nedan.
        $images = $resolveItemCover->images($item);

        // Derivaten behövs för `hasThumb` — en fråga för alla bilder, aldrig
        // en lazy-load per bild.
        (new EloquentCollection($images->all()))->loadMissing('storedFile.derivatives');

        return Inertia::render('Containers/Items/Edit', [
            'container' => ContainerResource::make($container)->resolve($request),
            'item' => (new ItemResource($item))->resolve($request),
            'categories' => CategoryResource::collection($listCategories->handle($user, $container))->resolve($request),
            'tags' => TagResource::collection($listTags->handle($user, $container))->resolve($request),

            // Väljarens alternativ: ULID och filnamn, i Actionens ordning.
            // Filnamnet är det enda som skiljer två bilder åt för användaren,
            // och ordningen är upplösningens egen — vyn sorterar den aldrig om
            // (samma regel som itemlistan, issue 57a § Beslut 8): två ordningar
            // av samma lista hade gjort "den äldsta" till två olika bilder.
            'images' => $this->imageOptions($images),

            // Det VALDA omslaget — pekaren och inte den upplösta bilden.
            // Skillnaden är hela "rensa": väljer användaren ingenting är
            // pekaren null och upplösningen gäller, och vyn ska då inte få det
            // foto regeln råkade peka ut (annars gick valet aldrig att ta
            // tillbaka).
            //
            // Pekaren kan stå kvar på en bilaga som mjukraderats; hon finns
            // inte i listan, och `firstWhere` svarar då null. Det är rätt svar:
            // valet är borta, och upplösningens steg 2 gäller.
            'cover' => $images->firstWhere('id', $item->cover_attachment_id)?->ulid,
            // Itemets egna fält (issue 419 · [[ADR-0089 Egna fält på items]]
            // § Riktning 2): formuläret bär knappen *Add field*, och taket
            // och typerna kommer ur samma config och samma modellkonstant
            // som App\Actions\Field\FieldRules prövar mot. Itemets fält med
            // värden följer redan i `item.fields` ur ItemResource — samma
            // lista som itemets vy ritar.
            'field_limit' => (int) config('fields.max_per_item'),
            'types' => ItemField::TYPES,
            'can' => $this->taxonomyAbilities($user, $container),
        ]);
    }

    /**
     * PATCH /containers/{container}/items/{item} — 302 till detaljvyn.
     *
     * **Grinden är `update` på ITEMET** (§ Beslut 2), aldrig `create`: en
     * `create`-mottagare får 403 här, och det gäller hela kroppen — det finns
     * ingen fältvis grind, för ingen del av ett befintligt item är något en
     * `create`-mottagare får ändra (issue 71 § Beslut 3).
     *
     * **Redigeringsformuläret skickar ALLTID `category` och `tags`**
     * (§ Beslut 6), men de rörs bara när nyckeln finns i requesten
     * (`$request->has()`, aldrig `filled()`), precis som i
     * `Api\ItemController::update()`: ett UTELÄMNAT fält är "rör det inte" och
     * ett uttryckligt `null`/`[]` är "töm det". Skillnaden behövs sedan issue
     * 342: *Use as cover* i fliken Documents skickar bara `cover`, och en
     * PATCH utan grenen hade rensat kategori och taggar. Formulärets
     * beteende är oförändrat.
     *
     * **`cover` följer samma regel** (issue 93): väljaren ritas bara när
     * itemet har bilder, så fältet kan saknas i kroppen helt — och då betyder
     * det "rör inte", se raden i metoden.
     *
     * `account` finns inte i `UpdateItemRequest` och inte i formuläret: vem
     * som skapade raden är historik (§ Beslut 4).
     *
     * **Omslagsbilden sätts, byts och RENSAS i samma PATCH** (issue 93 ·
     * [[ADR-0041 Itemets vy]] § Beslut). Fältet `cover` bär bilagans ULID,
     * `cover: null` tömmer valet och låter upplösningens steg 2 gälla, och
     * `UpdateItemRequest` har redan prövat att bilagan finns, hör till DET HÄR
     * itemet, är en bild och lever. Uppslaget till löpnummer går genom
     * App\Actions\Item\ResolveItemCover::images() — samma urval som
     * upplösningen själv använder — så en bilaga som hinner mjukraderas mellan
     * valideringen och skrivningen blir `null` i stället för en pekare till en
     * bild ingen kan visa (samma resonemang som kategorin: valideringen äger
     * regeln, kontrollern gör ett uppslag).
     *
     * Sedan issue 109 bor skrivningen i `App\Actions\Item\UpdateItem`, som
     * båda ytorna använder — och som loggar vilka fält som ändrades, eller
     * ingenting alls när formuläret skickades oförändrat.
     */
    public function update(UpdateItemRequest $request, Container $container, Item $item, ResolveItemCover $resolveItemCover, UpdateItem $updateItem, ApiErrorTranslator $translator): RedirectResponse
    {
        Gate::authorize('update', $item);

        $item->fill($request->safe()->except(['category', 'tags', 'cover', 'fields']));

        // Kategorin och omslaget rörs bara när nyckeln finns i requesten:
        // ett UTELÄMNAT fält lämnar värdet orörda medan ett uttryckligen
        // skickat `null` rensar det (UpdateItemRequest § docblock).
        // Redigeringsformuläret skickar alltid `category`; *Use as cover* i
        // fliken Documents skickar bara `cover`.
        if ($request->has('category')) {
            $item->category_id = $this->category($container, $request->validated('category'))?->id;
        }

        // Omslagsbilden: ett UTELÄMNAT `cover` lämnar pekaren orörd medan ett
        // uttryckligen skickat `cover: null` rensar den. Formuläret ritar
        // ingen väljare när itemet saknar bilder
        // — ett item vars enda bild ligger i papperskorgen är just det fallet —
        // och skickar då inte fältet alls. Utan grenen hade ett namnbyte där
        // rensat ett val som papperskorgen lovar ska gå att återställa.
        if ($request->has('cover')) {
            $cover = $request->validated('cover');
            $item->cover_attachment_id = $cover === null
                ? null
                : $resolveItemCover->images($item)->firstWhere('ulid', $cover)?->id;
        }

        // Taggmängden synkas bara när `tags` finns i requesten: `tags: []`
        // betyder "töm", ett utelämnat `tags` betyder "rör inte".
        // Actionen skriver itemet, taggarna och loggraderna i EN transaktion
        // (issue 13b § Beslut 7, issue 109).
        try {
            $updateItem->handle(
                $item,
                $request->user(),
                $request->has('tags'),
                Tag::whereIn('ulid', $request->validated('tags') ?? [])->get(),
                $request->validated('fields') ?? [],
            );
        } catch (ApiException $e) {
            // Textkvoten (issue 1303) hör till namnfältet.
            throw ValidationException::withMessages(['name' => $translator->message($e)]);
        }

        return redirect()
            ->route('containers.items.show', [$container, $item])
            ->with('status', 'item-updated');
    }

    /**
     * PATCH /containers/{container}/items/{item}/notes — JSON med anteckningen
     * och dess HTML, se [[ADR-0066 Itemets anteckning]] § 6 och 7.
     *
     * **Bara `notes` sparas.** Itemets övriga fält, kategorin, taggarna och
     * omslaget rörs inte, och ruttens request tar inte emot dem.
     *
     * **Grinden är `update` på ITEMET**, samma pinne som itemets vanliga
     * PATCH: den som får ändra itemet får skriva i anteckningen, och den som
     * inte får det får 403.
     *
     * **Ingen versionskontroll.** Den som sparar sist vinner (ADR-0066 § 7);
     * klienten skickar ingen `updated_at` och servern jämför ingen.
     *
     * Svaret bär båda formerna: den sparade råa texten och den ritade
     * HTML:en. Vyn byter till läsläget ur `notes_html` utan att rita
     * Markdown själv (ADR-0066 § 2 och 3).
     */
    public function updateNotes(UpdateItemNotesRequest $request, Container $container, Item $item, UpdateItemNotes $updateItemNotes, RenderItemNotes $renderItemNotes): JsonResponse
    {
        Gate::authorize('update', $item);

        $updateItemNotes->handle($item, $request->user(), $request->validated('notes'));

        return response()->json([
            'notes' => $item->notes,
            'notes_html' => $renderItemNotes->handle($item->notes, $request->user()),
        ]);
    }

    /**
     * PATCH /containers/{container}/items/{item}/notes/tasks — sätter en
     * kryssruta i anteckningen och svarar som `updateNotes()` ([[ADR-0127
     * Anteckningens verktyg]] § 4).
     */
    public function updateNoteTask(UpdateItemNoteTaskRequest $request, Container $container, Item $item, SetItemNoteTask $setItemNoteTask, RenderItemNotes $renderItemNotes): JsonResponse
    {
        Gate::authorize('update', $item);

        $setItemNoteTask->handle($item, $request->user(), $request->integer('index'), $request->boolean('checked'));

        return response()->json([
            'notes' => $item->notes,
            'notes_html' => $renderItemNotes->handle($item->notes, $request->user()),
        ]);
    }

    /**
     * DELETE /containers/{container}/items/{item} — 302 till containerns
     * förstasida, alltså ÖVERSIKTEN (issue 89 · [[ADR-0039 Containerns
     * översikt]]).
     *
     * `containers.show` pekar på containerns egen URL och gjorde det före
     * flytten också; det som bytte plats är vad som svarar där. Att raderingen
     * landar på översikten och inte i listan är issuens "Klart när" och inte
     * en slump: itemet är borta, och den som just raderat något möts av
     * containern snarare än av listan hon kom ifrån.
     *
     * **Grinden är ITEMETS `delete`, en egen pinne** (§ Beslut 2): en
     * `write`-mottagare ändrar itemet men tar inte bort det, och `can.delete`
     * var falskt för henne redan i 57a — det är den här grinden som faktiskt
     * gäller.
     *
     * Raderingen är MJUK. App\Models\Item använder SoftDeletes, så `delete()`
     * sätter `deleted_at` och ingenting annat ([[ADR-0008 Soft delete och
     * papperskorg]]); ingen fysisk gallring öppnas här och ingen kaskad —
     * itemets beroenden följer itemet. Papperskorgen som listar och
     * återställer är issue 62.
     *
     * Sedan issue 109 bor skrivningen i `App\Actions\Item\DeleteItem`, som
     * båda ytorna använder — och som skriver händelseloggen i samma
     * transaktion.
     */
    public function destroy(Request $request, Container $container, Item $item, DeleteItem $deleteItem): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $deleteItem->handle($item, $request->user());

        return redirect()
            ->route('containers.show', $container)
            ->with('status', 'item-deleted');
    }

    /**
     * Kategorin ur en ULID, uppslagen INOM containern — samma uppslag som `/api`
     * gör. `scopeBindings()` skyddar `{item}`, men `category` kommer ur
     * kroppen och StoreItemRequest/UpdateItemRequest har redan bevisat att
     * ULID:en finns i DEN HÄR containern och inte är mjukraderad.
     */
    private function category(Container $container, ?string $categoryUlid): ?Category
    {
        return $categoryUlid === null
            ? null
            : $container->categories()->where('ulid', $categoryUlid)->firstOrFail();
    }

    /**
     * Föräldern ur en ULID, uppslagen INOM containern — samma uppslag och samma
     * skäl som `category()` ovan, och samma som `Api\ItemController::store()`
     * gör. `StoreItemRequest` har redan bevisat att ULID:en finns i DEN HÄR
     * containern och inte är mjukraderad; uppslaget här är vad som ger 404 i
     * stället för 422 om raden hinner försvinna mellan de två.
     */
    private function parent(Container $container, ?string $parentUlid): ?Item
    {
        return $parentUlid === null
            ? null
            : $container->items()->where('ulid', $parentUlid)->firstOrFail();
    }

    /**
     * `?child` på skapandeformuläret (issue 1298): barnet slås upp i
     * containern, och en lista, en okänd eller en raderad ULID ger null.
     */
    private function childForForm(Request $request, Container $container): ?Item
    {
        $ulid = $request->query('child');

        return is_string($ulid)
            ? $container->items()->where('ulid', $ulid)->first()
            : null;
    }

    /**
     * `parent` ur query-strängen på skapandeformuläret (§ Beslut 7).
     *
     * Värdet är användarinput och kan komma som en lista (`?parent[]=…`) —
     * allt annat än en sträng läses som "ingen förälder". Formuläret är en
     * GET utan FormRequest (§ Beslut 7 i issue 58: ingen ny FormRequest), så
     * den enda gränsen mot en array finns här; `store()` får samma fält
     * färdigvaliderat av StoreItemRequest.
     */
    private function parentUlid(Request $request): ?string
    {
        $parent = $request->query('parent');

        return is_string($parent) ? $parent : null;
    }

    /**
     * Filtren ur querysträngen, lösta mot containerns EGNA taggar och kategorier —
     * issue 59a § Beslut 3.
     *
     * **Ingen FormRequest och ingen ny regel.** `IndexItemRequest` äger
     * reglerna och `/api` behåller dem orörda; här lånas bara FORMEN: `q` är
     * en sträng, `tags` är en lista av ULID och `category` ett enskilt. Allt
     * annat — `?q[]=…`, `?tags=x`, `?category[]=…` — läses som "inget
     * filter", samma linje som `parentUlid()` ovan.
     *
     * **Trädet är `ListCategories`:s, alltså det omfångsfiltrerade.** En
     * kategori mottagaren inte når finns inte i listan och blir därmed ett
     * bortfallet filter, precis som en raderad tagg. Att lösa upp mot
     * `container->categories()` i stället hade gett henne ett filter hon inte
     * kan se — och därmed ett svar som ser ut som en bugg.
     *
     * **Ett värde som inte finns kvar är ett BORTFALLET filter, inte ett
     * fel** (Beslut 3). Den som skickade länken är inte här, och svaret hon
     * får är listan UTAN det filtret plus en rad om att ett föll bort. `q`
     * trimmas som `IndexItemRequest::prepareForValidation()` gör, och en
     * blank `q` är samma sak som ingen `q`; detsamma gäller en blank
     * `category`, medan ett tomt taggvärde räknas som ett värde som inte
     * finns. Längdregeln på `q` (255) upprätthålls INTE här: en för lång
     * sökterm i ett gammalt bokmärke ska svara "inga träffar", inte en
     * felsida.
     *
     * Ordningen på de behållna taggarna är den inskickade — vyn ritar dem i
     * länkens ordning och inte i tagglistans.
     *
     * @param  Collection<int, Tag>  $tags  containerns taggar inom omfånget
     * @param  Collection<int, Category>  $categories  containerns kategoriträd inom omfånget
     * @return array{
     *     0: array{q: string|null, tags: list<string>, category: string|null, fields: array<string, array<string, mixed>>, sort: string|null, direction: string},
     *     1: bool,
     *     2: list<array{field_id: int, ulid: string, type: string, op: string, value: string, raw: mixed}>,
     *     3: array{field_id: int, ulid: string, type: string, direction: string}|null
     * } filtret, huruvida något föll bort, fältspecarna och sorteringen
     */
    private function filter(Request $request, Container $container, Collection $tags, Collection $categories, User $user): array
    {
        $q = $request->query('q');
        $q = is_string($q) ? trim($q) : null;

        if ($q === '') {
            $q = null;
        }

        $requestedTags = $request->query('tags');
        $requestedTags = is_array($requestedTags)
            ? array_values(array_filter($requestedTags, fn ($ulid) => is_string($ulid) && $ulid !== ''))
            : [];

        $visibleTags = $tags->pluck('ulid')->all();
        $keptTags = array_values(array_intersect($requestedTags, $visibleTags));

        $requestedCategory = $request->query('category');
        $requestedCategory = is_string($requestedCategory) && $requestedCategory !== ''
            ? $requestedCategory
            : null;

        $keptCategory = $requestedCategory !== null && $categories->contains('ulid', $requestedCategory)
            ? $requestedCategory
            : null;

        // Egna fält (issue 424). Webbens regel är 59a § Beslut 3: ett värde
        // som inte längre finns är ett BORTFALLET filter, inte ett fel.
        //
        // **Kandidaterna är desamma som API:ets** (issue 424, arkitektsvar):
        // `candidatesForContainer()` tar bara containerns egna fält
        // (`item_id IS NULL`), precis som App\Http\Requests\Item\
        // IndexItemRequest gör. Ett items eget fält, ett fält i en annan
        // container eller i papperskorgen faller därför bort här (webbens
        // gamla bokmärke), medan API:et och MCP svarar
        // `field.not_applicable`; skillnaden är 59a § Beslut 3.
        $resolver = app(ResolveFieldFilters::class);
        $requestedFields = $request->query('field');
        $requestedSort = $request->query('sort');
        $sortRequested = is_string($requestedSort) && trim($requestedSort) !== '';

        // Utan `field` och `sort` kostar uppslaget ingenting — samma regel som
        // IndexItemRequest: den vanliga listningen ska inte betala en fråga
        // den inte bad om.
        $candidates = $requestedFields === null && ! $sortRequested
            ? collect()
            : $resolver->candidatesForContainer($container);

        [$fieldDefinitions, $missingFields] = $resolver->match($candidates, $requestedFields);
        $fieldFilters = $resolver->specs($fieldDefinitions, $requestedFields, $user);

        $appliedFields = [];

        foreach ($fieldFilters as $spec) {
            $appliedFields[$spec['ulid']][$spec['op']] = $spec['raw'];
        }

        $sort = $resolver->sort($candidates, $requestedSort, $request->query('direction'));

        $dropped = $keptTags !== $requestedTags
            || ($requestedCategory !== null && $keptCategory === null)
            || $missingFields !== []
            || ($sortRequested && $sort === null);

        return [
            [
                'q' => $q,
                'tags' => $keptTags,
                'category' => $keptCategory,
                'fields' => $appliedFields,
                'sort' => $sort['ulid'] ?? null,
                'direction' => $sort['direction'] ?? 'asc',
            ],
            $dropped,
            $fieldFilters,
            $sort,
        ];
    }

    /**
     * Läget i itemfliken ur querysträngen — issue 154 ·
     * [[ADR-0046 Containerns karta]], två lägen sedan issue 326 ·
     * [[ADR-0067 Itemfliken utan listläge]] § 1 och 2.
     *
     * `tree` är containerns struktur ritad som träd och förvalet; `map` är en
     * mitt med föräldrar, barn och relaterade runt sig (issue 296 ·
     * [[ADR-0059 Kartan med en mitt]] § 1). Läget är en LÄNK och inget
     * tillstånd i vyn, samma konstruktion som filtret i issue 59a § Beslut 1
     * och förekomsten i issue 95: en flik man kan länka till är en flik man
     * kan dela, och den överlever en omladdning därför att servern läser samma
     * sträng igen.
     *
     * **Ett okänt värde är trädet, aldrig ett fel** — samma linje som
     * `filter()` ovan och av samma skäl: den som klickade på en gammal länk är
     * inte här. `list`, `?view[]=…`, `?view=` och skräp läses som trädet.
     *
     * Ingen FormRequest: värdet är en sträng ur adressen och regeln är en rad.
     */
    private function view(Request $request): string
    {
        return $request->query('view') === 'map' ? 'map' : 'tree';
    }

    /**
     * Vägarna från App\Actions\Item\ResolveItemPaths som vyens prop — varje
     * väg som sina led, och exakt en av dem märkt som den AKTUELLA
     * (issue 95 · [[ADR-0041 Itemets vy]] § Beslut).
     *
     * **Querysträngen väljer förekomsten, och det är samma regel som filtret i
     * issue 59a § Beslut 1:** samma rutt, samma sida, inget eget läge — ett
     * delat läge är en LÄNK som går att spara, dela och backa ur. Markeringen
     * räknas här och inte i vyn, av samma skäl som `filter()` löser upp sina
     * ULID:ar här: vyn ska inte bära en andra upplaga av en serverregel.
     *
     * **En väg som inte längre finns ignoreras, och den första i ordningen
     * används i stället. Aldrig ett fel.** Trädet har byggts om, ett led har
     * raderats, någon har delat en gammal länk: svaret är vyn med den första
     * förekomsten, utan en rad om varför. En delad länk som slutar fungera
     * för att någon flyttat ett item är en fälla, inte ett fel — och en 404
     * eller en 422 hade varit precis den fällan. Utan `?path` gäller samma
     * sak: den första i ordningen är den aktuella.
     *
     * **Ett okänt ULID, skräp och en lista behandlas likadant** — ingen av dem
     * matchar en väg, alltså gäller den första. Ingen validering, ingen
     * felkod: den som klickade på länken är inte här, och svaret hon får är
     * sidan hon bad om.
     *
     * MARKERINGEN LÄCKER INGENTING. Antalet vägar i svaret är antalet vägar
     * hon ser, och `current` säger vilken av DEM som är den aktuella —
     * ingenting om hur många som föll bort (issue 73 § Beslut 6).
     *
     * @param  list<list<array{ulid: string, name: string}>>  $paths
     * @return list<array{current: bool, nodes: list<array{ulid: string, name: string}>}>
     */
    private function itemPaths(array $paths, Request $request): array
    {
        $requested = $this->requestedPath($request);

        // Den första i ordningen är utgångsläget: den gäller utan `?path`, och
        // den gäller när den begärda vägen inte finns bland de upplösta.
        $current = 0;

        foreach ($paths as $index => $path) {
            if ($this->isRequestedPath($path, $requested)) {
                $current = $index;

                break;
            }
        }

        $occurrences = [];

        foreach ($paths as $index => $path) {
            $occurrences[] = ['current' => $index === $current, 'nodes' => $path];
        }

        return $occurrences;
    }

    /**
     * Mitten ur querysträngen i kartläget (issue 296 · [[ADR-0059 Kartan med
     * en mitt]] § 1).
     *
     * Värdet är användarinput och kan komma som en lista (`?focus[]=…`) — allt
     * annat än en icke-tom sträng läses som "ingen mitt", samma gräns och
     * samma form som `requestedPath()` och `filter()`. Ingen FormRequest och
     * ingen ny regel: formen lånas, precis som i 59a § Beslut 3.
     *
     * Ingen tolkning av innehållet sker här. Ett skräpvärde matchar inget item
     * i omfånget, och upplösningen svarar då med containern som mitt — aldrig
     * ett fel.
     */
    private function requestedFocus(Request $request): ?string
    {
        $focus = $request->query('focus');

        return is_string($focus) && $focus !== '' ? $focus : null;
    }

    /**
     * Vägen ur querysträngen, som en lista ULID:ar (issue 95).
     *
     * Värdet är användarinput och kan komma som en lista (`?path[]=…`) — allt
     * annat än en sträng läses som "ingen väg", samma gräns och samma form som
     * `parentUlid()` och `filter()`. Ingen FormRequest och ingen ny regel:
     * formen lånas, precis som i 59a § Beslut 3.
     *
     * Ingen tolkning av innehållet sker här. Ett skräpvärde ger en lista som
     * inte matchar någon väg, och det är hela behandlingen.
     *
     * @return list<string>
     */
    private function requestedPath(Request $request): array
    {
        $path = $request->query('path');

        if (! is_string($path) || $path === '') {
            return [];
        }

        return explode('.', $path);
    }

    /**
     * Är $requested den här vägen? Led för led, i ordning och i samma antal.
     *
     * Ingen prefixmatchning och ingen delmängd: en väg är hela ledet från
     * roten ned till itemet, och en kortare sträng är en annan väg — eller
     * ingen alls. Två led med samma ULID kan inte följa på varandra (en
     * cykel avbryts i upplösningen), så en jämförelse led för led är
     * tillräcklig.
     *
     * @param  list<array{ulid: string, name: string}>  $path
     * @param  list<string>  $requested
     */
    private function isRequestedPath(array $path, array $requested): bool
    {
        if (count($path) !== count($requested)) {
            return false;
        }

        foreach ($path as $index => $node) {
            if ($node['ulid'] !== $requested[$index]) {
                return false;
            }
        }

        return true;
    }

    /**
     * Relationerna i sina tre grupper (§ Beslut 9), i ordningen
     * överordnade–underordnade–relaterade. Nycklarna är relationens tre värden,
     * alltså samma ord som `ItemLinkResource` bär i `relation`, och
     * ordningen INOM varje grupp är den Actionen levererade (motpartens
     * namn) — grupperingen sorterar inte om något.
     *
     * @param  list<array{item: array{ulid: string, name: string}, relation: string}>  $links
     * @return array{parent: list<array<string, mixed>>, child: list<array<string, mixed>>, related: list<array<string, mixed>>}
     */
    private function groupLinks(array $links): array
    {
        $groups = ['parent' => [], 'child' => [], 'related' => []];

        foreach ($links as $link) {
            $groups[$link['relation']][] = $link;
        }

        return $groups;
    }

    /**
     * Relationerna i den fulla kartan (issue 1339 · [[ADR-0082 Kartan är
     * relationernas yta]] § 3), alla tre ur samma läsning av mitten.
     *
     * - `expanded` är gruppen som *+N till* fällde ut (`?expand=parent|child|
     *   related`): ALLA dess items ur App\Actions\Item\ListItemLinks, och inte
     *   de fyra, tolv eller sex som kartan ritar. Det är ett eget svar bredvid
     *   kartans, och App\Actions\Item\ResolveItemMap är oförändrad. Motparter
     *   utanför omfånget finns inte i svaret, av samma skäl som i kartan.
     * - `unlinkable` är ULID:erna på de kort och rader som får *Unlink*:
     *   samma grind som ItemLinkController::destroy(), `update` på BÅDA
     *   itemen. Mitten prövas först — utan `update` på den är listan tom.
     * - `linkForm` är formulärets underlag (`?add=relation`): motparterna ur
     *   `counterparts()`, bara när mitten är ett item och hon får ändra det.
     *
     * Allt är `null` eller tomt kring containern: den har inget att knyta.
     *
     * @param  array<string, mixed>|null  $map  ResolveItemMap:s svar, null utanför kartläget
     * @return array{expanded: ?array{kind: string, nodes: list<array<string, mixed>>}, unlinkable: list<string>, linkForm: ?array{counterparts: list<array{ulid: string, name: string}>}}
     */
    private function relationSurface(Request $request, ?User $user, Container $container, ?array $map, ListItems $listItems, ListItemLinks $listItemLinks): array
    {
        $none = ['expanded' => null, 'unlinkable' => [], 'linkForm' => null];

        $center = $map['centerItem'] ?? null;

        if ($user === null || ! $center instanceof Item) {
            return $none;
        }

        $gate = Gate::forUser($user);
        $canUpdate = $gate->allows('update', $center);

        $expand = $request->query('expand');
        $expand = is_string($expand) && in_array($expand, ['parent', 'child', 'related'], true) ? $expand : null;
        $adding = $canUpdate && $request->query('add') === 'relation';

        $links = $expand !== null || $adding ? $listItemLinks->handle($user, $container, $center) : collect();

        $expanded = null;

        if ($expand !== null) {
            $expanded = [
                'kind' => $expand,
                'nodes' => $links
                    ->filter(fn (ItemLink $link): bool => $link->getAttribute('relation_to_item') === $expand)
                    ->map(fn (ItemLink $link): array => [
                        'ulid' => $link->getAttribute('counterpart_ulid'),
                        'name' => $link->getAttribute('counterpart_name'),
                        'icon' => $link->getAttribute('counterpart_icon'),
                        'icon_color' => $link->getAttribute('counterpart_icon_color'),
                    ])
                    ->values()
                    ->all(),
            ];
        }

        $unlinkable = [];

        if ($canUpdate) {
            // Modellerna bakom korten och raderna. De ritade ligger redan i
            // `drawn`; den utfällda gruppens hämtas i en fråga.
            $models = collect($map['drawn'])->reject(fn (Item $item): bool => $item->id === $center->id);

            $extra = collect($expanded['nodes'] ?? [])->pluck('ulid')->diff($models->keys())->values()->all();

            if ($extra !== []) {
                $models = $models->merge(
                    $container->items()->whereIn('ulid', $extra)->get()->keyBy('ulid'),
                );
            }

            $unlinkable = $models
                ->each(fn (Item $item) => $item->setRelation('container', $container))
                ->filter(fn (Item $item): bool => $gate->allows('update', $item))
                ->keys()
                ->map(fn ($ulid): string => (string) $ulid)
                ->values()
                ->all();
        }

        $linkForm = $adding
            ? ['counterparts' => $this->counterparts(
                $user,
                $center,
                $links,
                $listItems->handle($user, $container)
                    ->each(fn (Item $candidate) => $candidate->setRelation('container', $container)),
            )]
            : null;

        return ['expanded' => $expanded, 'unlinkable' => $unlinkable, 'linkForm' => $linkForm];
    }

    /**
     * Motparterna som går att knyta det här itemet till (§ Beslut 5).
     * Kandidaterna är containerns items INOM användarens omfång — ListItems äger
     * det filtret och den här kontrollern formulerar inget eget — minus
     * itemet självt och de som redan är kopplade. Varje kandidat prövas
     * dessutom med `update`, för en relation kräver `write` i BÅDA ändar
     * (issue 71 § Beslut 4, issue 14 § Beslut 4).
     *
     * **Filtret är artighet och inte skydd.** Grinden i
     * App\Http\Controllers\ItemLinkController::store() är den som gäller,
     * och den prövar samma sak igen — en kandidat som slinker igenom här
     * nekas där.
     *
     * **Kandidaterna kommer färdiga och hämtas inte här** (issue 156).
     * `show()` läser dem en gång ur App\Actions\Item\ListItems — `container`
     * är redan satt på dem, så ItemPolicy slipper slå upp den per rad, och
     * App\Actions\Access\ResolveItemScope är memoiserad per
     * `{user}:{container}` — samma resonemang som `can`-flaggorna i klassen.
     *
     * @param  Collection<int, ItemLink>  $links
     * @param  Collection<int, Item>  $candidates  containerns items inom omfånget
     * @return list<array{ulid: string, name: string}>
     */
    private function counterparts(?User $user, Item $item, Collection $links, Collection $candidates): array
    {
        // $user är nollbar därför att Request::user() är det; rutten ligger
        // bakom `auth`, så i drift är svaret aldrig tomt av den anledningen.
        if ($user === null) {
            return [];
        }

        $linked = $links->pluck('counterpart_ulid')->all();

        return $candidates
            ->reject(fn (Item $candidate): bool => $candidate->id === $item->id
                || in_array($candidate->ulid, $linked, true))
            ->filter(fn (Item $candidate): bool => Gate::forUser($user)->allows('update', $candidate))
            ->map(fn (Item $candidate): array => ['ulid' => $candidate->ulid, 'name' => $candidate->name])
            ->values()
            ->all();
    }

    /**
     * Kategorins ULID → namn, för de kategorier raderna faktiskt pekar på.
     *
     * Byggd ur de eager-laddade relationerna: kategorin på en rad i listan är
     * per definition en kategori användaren ser (det är hennes items kategori,
     * och itemets beroenden följer itemet, [[ADR-0028 Åtkomst på itemnivå]]
     * § Beslut), så uppslaget läcker ingenting och kostar noll frågor.
     *
     * En tom tabell är rätt svar när ingen rad har en kategori — vyn ritar
     * då ingen kategorirad.
     *
     * @param  iterable<Item>  $items
     * @return array<string, string>
     */
    private function categoryNames(iterable $items): array
    {
        $names = [];

        foreach ($items as $item) {
            $category = $item->category;

            if ($category instanceof Category) {
                $names[$category->ulid] = $category->name;
            }
        }

        return $names;
    }

    /**
     * En ättlings lån som raden på *Loans* ritar den (issue 1249 ·
     * [[ADR-0068 Itemets sida och skapandet]] § Uppföljning 2026-11-14
     * punkt 2 och 3): App\Http\Resources\LoanResource plus `item` och radens
     * `can`, och — för en öppen rad — `overdue`.
     *
     * `item` bär bara `{ulid, name}` därför att det är allt raden ritar och
     * allt adressen behöver; containern hängs på för hand, så `can`-grindarna
     * kostar inga frågor per rad. `overdue` räknas av `isOverdue()` och
     * aldrig i vyn — samma regel som `openLoanOverdue`. Historikraden bär
     * också `can`, eftersom *Remove the row* på den raden prövas mot radens
     * item och ritas efter radens flagga.
     *
     * @return array<string, mixed>
     */
    private function descendantLoanRow(Loan $loan, User $user, Container $container, Request $request, bool $withOverdue): array
    {
        $rowItem = $loan->item;
        $rowItem->setRelation('container', $container);

        $row = [
            ...(new LoanResource($loan))->resolve($request),
            'item' => ['ulid' => $rowItem->ulid, 'name' => $rowItem->name],
            'can' => [
                'update' => Gate::forUser($user)->allows('update', $rowItem),
                'delete' => Gate::forUser($user)->allows('delete', $rowItem),
            ],
        ];

        if ($withOverdue) {
            $row['overdue'] = $this->isOverdue($loan, $user);
        }

        return $row;
    }

    /**
     * Är utlåningen försenad? Sant när `due_at` ligger i det förflutna och
     * raden fortfarande är öppen (issue 67a § Beslut 5).
     *
     * **Beräknad, aldrig lagrad** — samma regel som `overdue` i
     * App\Http\Resources\ScheduleOccurrenceResource: ett tillstånd klockan
     * ändrar kräver annars ett jobb som förr eller senare missar en körning.
     * Jämförelsen görs mot användarens kalenderdag, `$user->today()`
     * ([[ADR-0044 Användarens dag]] § Beslut 1), och aldrig mot klientens —
     * en telefon med fel datum ska inte kunna färga en utlåning röd. Serverns
     * datum vore fel mellan midnatt och klockan två svensk tid, då det ännu
     * är gårdagen i UTC.
     *
     * En öppen utlåning utan `due_at` är inte försenad: ingen har sagt när
     * den skulle tillbaka.
     */
    private function isOverdue(Loan $loan, User $user): bool
    {
        return $loan->due_at !== null && $loan->due_at->lessThan($user->today());
    }

    /**
     * Itemets bilder som väljarens alternativ — ULID och filnamn (issue 93 ·
     * [[ADR-0041 Itemets vy]] § Beslut).
     *
     * **Två fält och inte `AttachmentResource`.** Väljaren ritar ett filnamn
     * per rad, och resursen bär `mime_type`, `byte_size` och
     * `billed_account` — tre relationer att eager-ladda för en lista som inte
     * visar dem. Formen är `categoryNames()`s och `counterparts()`s: ett
     * uppslag BREDVID resursen, utan att resursen rörs
     * (`app/Http/Resources/**` är `/api`:s format).
     *
     * Filnamnet är det enda som skiljer två bilder åt för användaren, så det
     * är etiketten. Ordningen är Actionens egen — äldst först — och vyn
     * sorterar den aldrig om (samma regel som itemlistan, issue 57a
     * § Beslut 8): det är ordningen upplösningens steg 2 väljer ur, och två
     * ordningar av samma lista hade gjort "den äldsta" till två olika bilder.
     *
     * `hasThumb` säger om bilden har en miniatyr att rita (issue 342): väljaren
     * ritar en `<img>` bara då, och annars en ruta med filnamnet — samma regel
     * som `variants()` ovan, och av samma skäl.
     *
     * @param  Collection<int, Attachment>  $images
     * @return list<array{ulid: string, filename: string, hasThumb: bool}>
     */
    private function imageOptions(Collection $images): array
    {
        return $images
            ->map(fn (Attachment $image): array => [
                'ulid' => $image->ulid,
                'filename' => $image->filename,
                'hasThumb' => $image->storedFile->derivatives->contains('variant', 'thumb'),
            ])
            ->values()
            ->all();
    }

    /**
     * Bilagans ULID → de derivatvarianter som finns för dess stored_file,
     * så som vyn behöver dem för att rita en miniatyr (issue 61b § Beslut 1).
     *
     * **Uppslaget är det som gör en `<img>` ärlig.** `?variant=thumb` mot en
     * bilaga utan derivat svarar 404 (issue 19a § Beslut 5), och en `<img>`
     * som pekar på en 404 är en trasig bild i vyn. Derivaten genereras
     * dessutom i ett köat jobb (issue 18), så en bild som just laddats upp
     * har ännu ingen miniatyr. Vyn ritar därför en miniatyr bara när `thumb`
     * står i listan och en neutral filikon annars — ingen `onerror`-reparation
     * i komponenten.
     *
     * Byggd ur de eager-laddade relationerna, precis som `categoryNames()`:
     * noll extra frågor per rad, och uppslaget läcker ingenting — en bilaga
     * användaren ser är hennes att se.
     *
     * En bilaga utan derivat får en tom lista och inte en utelämnad nyckel:
     * vyns uppslag är detsamma för alla rader, och en nyckel som saknas hade
     * tvingat fram en andra gren i komponenten.
     *
     * @param  iterable<Attachment>  $attachments
     * @return array<string, list<string>>
     */
    private function variants(iterable $attachments): array
    {
        $variants = [];

        foreach ($attachments as $attachment) {
            // Sorterad: relationen har ingen egen ordning, och en prop vars
            // innehåll byter plats mellan två anrop mot samma rad är brus i
            // varje svar Inertia skickar.
            $variants[$attachment->ulid] = $attachment->storedFile->derivatives
                ->pluck('variant')
                ->sort()
                ->values()
                ->all();
        }

        return $variants;
    }

    /**
     * Trädet som panelen ritar: `{ulid, name, children}` per nod (issue 103 ·
     * [[M17 Designsystemet]] § 103).
     *
     * **Formen är nodens eget svar och ingenting mer.** ItemTreeNode bär ULID,
     * namn och barn — löpnumret stannar i upplösningen, och panelen får inte
     * fler fält än den behöver för att rita och navigera: ett `depth` eller en
     * föräldra-ULID hade frestat vyn att bygga en andra väg vid sidan av
     * `?path=`, och den vägen är issue 95:s.
     *
     * **`match` läggs bara på begäran** (issue 293). Trädläget i itemfliken
     * ritar ett filtrerat träd och behöver veta vilka noder som är träffar;
     * detaljvyns panel och föräldraväljaren ritar samma träd utan filtret och
     * ska inte få ett fält de inte använder. Standardvärdet `false` håller
     * deras svar ordagrant som förut.
     *
     * **Ett item med två föräldrar förekommer två gånger**, som två noder
     * (App\Support\Item\ItemTreeNode): panelen ritar dem båda, precis som
     * mockupen gör, och den som klickar på den ena landar på den förekomsten.
     *
     * Ett tomt träd är ett giltigt svar och serialiseras som `[]` — hon når
     * ingenting, eller containern är tom. De två går inte att skilja åt, med
     * flit (issue 73 § Beslut 6).
     *
     * @param  array<string, bool>|null  $canCreate  item-ULID → `can_create` på noden, eller null för ingen flagga
     * @return list<array{ulid: string, name: string, match?: bool, can_create?: bool, children: list<array<string, mixed>>}>
     */
    private function structure(ItemTree $tree, bool $withMatch = false, ?array $canCreate = null): array
    {
        return $this->structureNodes($tree->roots(), $withMatch, $canCreate);
    }

    /**
     * @param  list<ItemTreeNode>  $nodes
     * @param  array<string, bool>|null  $canCreate  item-ULID → `can_create` på noden, eller null för ingen flagga
     * @return list<array{ulid: string, name: string, match?: bool, can_create?: bool, children: list<array<string, mixed>>}>
     */
    private function structureNodes(array $nodes, bool $withMatch = false, ?array $canCreate = null): array
    {
        return array_map(
            fn (ItemTreeNode $node): array => [
                'ulid' => $node->ulid(),
                'name' => $node->name(),
                ...($withMatch ? ['match' => $node->match()] : []),
                ...($canCreate !== null ? ['can_create' => $canCreate[$node->ulid()] ?? false] : []),
                'children' => $this->structureNodes($node->children(), $withMatch, $canCreate),
            ],
            $nodes,
        );
    }
}
