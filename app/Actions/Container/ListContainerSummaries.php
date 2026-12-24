<?php

namespace App\Actions\Container;

use App\Actions\Access\ResolveItemScope;
use App\Actions\Schedule\ListTodo;
use App\Http\Resources\ContainerResource;
use App\Models\Container;
use App\Models\Item;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use App\Support\Sort\NameOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Dashboardens containerkort och dess två brickor, se issue 124 ·
 * [[ADR-0039 Containerns översikt]] och [[ADR-0036 Containerns art]].
 *
 * **Varje tal räknar det användaren SJÄLV når.** Kortets itembricka är
 * omfånget i den containern — en mottagare av en itemgrant ser antalet items
 * inom sitt omfång och aldrig containerns alla ([[ADR-0028 Åtkomst på
 * itemnivå]] § Konsekvenser, issue 73 § Beslut 6). Ingen totalsumma, ingen
 * *av N*, ingen rad om att något dolts: ett sådant tal är precis vad omfånget
 * stänger ute. Samma regel som App\Http\Controllers\ContainerController::show()
 * räknar containerns översikt efter.
 *
 * **Containerurvalet är `Container::scopeAccessibleBy()`** — exakt samma
 * villkor som App\Http\Controllers\ContainerController::index() ställer.
 * Formulera det aldrig en andra gång här.
 *
 * **Uppgiftstalen kommer ur `$todo`, och det är hela poängen.** Brickan räknar
 * det som är AKTUELLT NU — försenat plus i dag — och kortets uppgiftstal är
 * antalet sådana rader i den containern (issue 697). `$todo` är därför
 * ListTodo-svaret med `onlyCurrent: true`, inte panelens, och talet är inte
 * antalet rader bakom länken till `/tasks`. Alltså ställs ingen fråga om
 * uppgifter här alls: App\Actions\Schedule\ListTodo har redan svarat, och att
 * ställa samma fråga en gång till hade varit en andra sanning om urvalet — den
 * ena hade glömt omfånget eller `visible_from`, och ingen rad hade gett ett
 * fel. Raden bär containerns ULID och `overdue` beräknat mot serverns datum
 * (se TodoEntryResource), så både kortets tal och brickans underrad räknas ur
 * ett och samma svar.
 *
 * **Undantaget är brickans två nya tal (M146 · issue 2286).** `inbox` och
 * `next` kan inte läsas ur `$todo`, för de räknar listor som `$todo` med
 * `onlyCurrent: true` med flit inte bär. De ställs därför som två `COUNT`
 * genom App\Actions\Schedule\ListTodo::countList() — samma metod som
 * `gtdCounts()` använder för *Inbox* — och aldrig som de fem frågorna i
 * `gtdCounts()`. `overdue` kommer fortfarande ur `$todo`.
 *
 * **Frågekostnaden är konstant oberoende av antalet containrar** (issue 70
 * § Beslut 2). Containrarna är EN fråga, omfånget värms i ETT anrop genom
 * `ResolveItemScope::forContainers()` — som memoiserar per `{user, container}`
 * och därför aldrig kostar en upplösning per kort — och itemtalen är EN
 * grupperad fråga. De två nya talen är två fasta `COUNT`, oavsett antalet
 * kort. Ingen egen vandring över itemgrafer byggs: omfånget löses upp av
 * App\Actions\Access\ResolveItemScope och ingen annanstans.
 *
 * **Grupperingen är ADR-0036:s regel.** En art med minst två containrar får en
 * egen rubrik med artens namn — skrivet ORDAGRANT, för fältet är fritt och har
 * ingen översättningsnyckel (samma linje som
 * resources/js/pages/Containers/Overview.vue) — och resten ligger under en
 * rubrik som vyn formulerar. `kind` i svaret är därför `null` för den högen
 * och artens sträng för de andra, så att vyn kan se skillnaden: en sträng som
 * kommer ur användarens tangentbord ska aldrig slås upp i `lang/`.
 *
 * **Fotot kom med issue 159 · [[ADR-0047 Containerns bild]]**; undertitel och
 * framdriftsstapel finns fortfarande inte. Ingen av dem har en datakälla
 * (issue 124 § Klart när, [[ADR-0042 Designsystemet]]), och ett fält utan
 * källa är ett påstående om att något finns. Kortets `cover` är samma form som
 * containerlistans, ur App\Http\Resources\ContainerResource::cover() — se
 * `group()` nedan.
 */
class ListContainerSummaries
{
    public function __construct(
        private readonly ResolveItemScope $resolveItemScope,
        private readonly ListTodo $listTodo,
    ) {}

    /**
     * @param  array{
     *     rows: list<array<string, mixed>>,
     *     groups: array<string, list<array<string, mixed>>>,
     *     hasContainers: bool
     * }  $todo  App\Actions\Schedule\ListTodo::handle()s svar, orört
     * @return array{
     *     stats: array{containers: int, tasks: int, overdue: int, inbox: int, next: int},
     *     groups: list<array{
     *         kind: string|null,
     *         containers: list<array{
     *             ulid: string,
     *             name: string,
     *             items: int,
     *             todos: int,
     *             cover: array{ulid: string, variants: list<string>, focus: array{x: int, y: int}|null, zoom: int|null}|null,
     *             icon: string|null,
     *             icon_color: string|null
     *         }>
     *     }>
     * }
     */
    public function handle(User $user, array $todo): array
    {
        $accountIds = $user->accounts->pluck('id')->values()->all();

        // `cover_attachment_id` MÅSTE stå i urvalet: `ContainerResource::
        // cover()` läser pekaren, och en kolumn som inte hämtats är null —
        // korten hade tyst tappat sina bilder. Samma sak gäller
        // `cover_focus_x`/`cover_focus_y`/`cover_zoom`: `cover()` skickar
        // utsnittet ur dem, och är de inte hämtade svarar korten `focus: null`
        // och `zoom: null` även när ett utsnitt är satt — inte "inget utsnitt
        // valt" utan FEL data (arkitektsvaret på issue 210). De tre står på
        // samma rad som redan hämtas, så ingen ny fråga ställs. Bilden och dess derivat eager-loadas av samma skäl som
        // ägarkontot i API:et: utan det blir dashboarden N+1, och kravet är ett
        // KONSTANT antal frågor oavsett antal containrar (issue 159 § Klart
        // när, issue 70 § Beslut 2).
        //
        // `icon` och `icon_color` står i samma urval av samma skäl (issue 317
        // · [[ADR-0064 Containerns ikon]] § 5): kortet ritar containerns ikon
        // när bilden saknas, och en kolumn som inte hämtats hade tyst gett
        // lådan i stället för den valda ikonen.
        $containers = NameOrder::orderBy(
            Container::query()
                ->accessibleBy($user, $accountIds, includeLocked: true)
                ->listable()
                ->with(['account:id,require_two_factor', 'coverAttachment.storedFile.derivatives']),
            $user,
            'name',
        )
            ->get([
                'id',
                'ulid',
                'name',
                'kind',
                'icon',
                'icon_color',
                'cover_attachment_id',
                'cover_focus_x',
                'cover_focus_y',
                'cover_zoom',
                'account_id',
                'require_two_factor',
            ]);

        // Låsta containrar (ADR-0092, issue 449) visas men räknas inte: de
        // bär inga tal och ingår varken i brickan eller i itemfrågan.
        $locked = $containers->filter(
            fn (Container $container): bool => ContainerResource::isLocked($container, $user, $accountIds),
        )->pluck('id')->all();
        $open = $containers->reject(fn (Container $container): bool => in_array($container->id, $locked, true));

        // En vilande container står kvar som kort, men dess innehåll räknas
        // inte med: noll objekt, och den är inte med i siffran över containrar
        // ([[ADR-0138 Vilande containrar]] § 5). Uppgifterna är redan borta ur
        // `$todo`, som ListTodo svarar på.
        $dormant = app(DormantContainers::class)->idsForUser($user);
        $awake = $open->reject(fn (Container $container): bool => in_array($container->id, $dormant, true));

        $itemCounts = $this->itemCounts(
            $user,
            $awake->pluck('id')->all(),
        );

        $todoCounts = $this->todoCounts($todo['rows']);

        return [
            'stats' => [
                // Antalet containrar användaren når — samma urval som listan.
                'containers' => $awake->count(),
                // Det som är aktuellt nu — försenat plus i dag (issue 697) —
                // och inte antalet rader bakom länken till `/tasks`: talet
                // växer inte när listan börjar visa framtida rader. Inget
                // annat tal.
                'tasks' => count($todo['rows']),
                // Underraden. Grupperingen sker på serverns datum, i ListTodo
                // — den här filen jämför inget datum själv.
                'overdue' => count($todo['groups'][ListTodo::GROUP_OVERDUE]),
                // Brickans underrad (M146 · issue 2286): det användaren har att
                // bearbeta i inboxen respektive i *Next*, i samma form som
                // panelens tal. Två `COUNT` genom ListTodo::countList() — aldrig
                // de fem frågorna i gtdCounts() — och utan växeln, av samma
                // skäl som `tasks` ovan (ADR-0052 § Uppföljning 2026-12-10
                // § 6). Inboxen går före *Next* i vyn.
                'inbox' => $this->listTodo->countList($user, ListTodo::LIST_INBOX),
                'next' => $this->listTodo->countList($user, ScheduleOccurrence::GTD_NEXT),
            ],
            'groups' => $this->group($containers, $itemCounts, $todoCounts, $locked, $dormant),
        ];
    }

    /**
     * Antalet items användaren når i var och en av containrarna, i EN fråga.
     *
     * Unionen är samma form som `ScheduleOccurrence::scopeTodoFor()` ställer
     * över items: de obegränsade containers som HELHET, och de begränsades
     * item-id:n var för sig. Att bygga den i PHP är nödvändigt och inte ett
     * val — omfånget skiljer sig mellan containrarna, så `Item::scopeInScope()`
     * (som tar ETT omfång) kan inte bära frågan. Den här filen är därför den
     * enda platsen utanför modellen som formulerar unionen, och formen är
     * lånad ordagrant.
     *
     * En container som varken är obegränsad eller bär ett item-id räknas som
     * noll, och när ingen container bär något item alls ställs ingen fråga.
     *
     * @param  list<int>  $containerIds
     * @return array<int, int> container_id → antal items inom omfånget
     */
    private function itemCounts(User $user, array $containerIds): array
    {
        if ($containerIds === []) {
            return [];
        }

        $unrestricted = [];
        $scopedItemIds = [];

        foreach ($this->resolveItemScope->forContainers($user, $containerIds) as $containerId => $scope) {
            if ($scope->isUnrestricted()) {
                $unrestricted[] = $containerId;

                continue;
            }

            foreach ($scope->itemIds() ?? [] as $itemId) {
                $scopedItemIds[] = $itemId;
            }
        }

        if ($unrestricted === [] && $scopedItemIds === []) {
            return [];
        }

        return Item::query()
            ->where(function (Builder $query) use ($unrestricted, $scopedItemIds): void {
                if ($unrestricted !== []) {
                    $query->whereIn('item.container_id', $unrestricted);
                }

                if ($scopedItemIds !== []) {
                    $unrestricted === []
                        ? $query->whereIn('item.id', $scopedItemIds)
                        : $query->orWhereIn('item.id', $scopedItemIds);
                }
            })
            ->selectRaw('item.container_id as container_id, COUNT(*) as item_count')
            ->groupBy('item.container_id')
            ->pluck('item_count', 'container_id')
            ->map(fn ($antal): int => (int) $antal)
            ->all();
    }

    /**
     * Öppna uppgifter per container, räknade ur todo-svaret och inte ur en
     * fråga — se klassens docblock.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int> container-ULID → antal öppna uppgifter
     */
    private function todoCounts(array $rows): array
    {
        $antal = [];

        foreach ($rows as $row) {
            $ulid = $row['container']['ulid'];

            $antal[$ulid] = ($antal[$ulid] ?? 0) + 1;
        }

        return $antal;
    }

    /**
     * Korten, grupperade enligt [[ADR-0036 Containerns art]]: en art med minst
     * två containrar får en egen rubrik, resten ligger i en hög.
     *
     * **Regeln bor i App\Actions\Container\ContainerKindGroups sedan issue
     * 169** och delas med skalets sidopanel
     * (App\Actions\Container\ListShellContainers). Skalet behöver samma
     * indelning med en annan rad — namn och ULID i stället för tal och bild —
     * och en regel som stod i två filer hade kunnat glida isär utan att något
     * prov blev rött. Den här metoden bygger bara kortet; ordningen, högen
     * först och arterna i bokstavsordning, står i hjälparen.
     *
     * **Svaret är oförändrat.** Nycklarna, formen på korten och ordningen är
     * desamma som före utbrytningen (issue 124), och `dashboard.containers`
     * ritar vidare ur det utan att veta att regeln flyttat.
     *
     * @param  Collection<int, Container>  $containers
     * @param  array<int, int>  $itemCounts
     * @param  array<string, int>  $todoCounts
     * @param  list<int>  $locked  löpnummer för de låsta containrarna
     * @param  list<int>  $dormant  löpnummer för de vilande containrarna
     * @return list<array{
     *     kind: string|null,
     *     containers: list<array{
     *         ulid: string,
     *         name: string,
     *         items: int,
     *         todos: int,
     *         cover: array{ulid: string, variants: list<string>, focus: array{x: int, y: int}|null, zoom: int|null}|null,
     *         icon: string|null,
     *         icon_color: string|null
     *     }>
     * }>
     */
    private function group(Collection $containers, array $itemCounts, array $todoCounts, array $locked = [], array $dormant = []): array
    {
        /** @var list<array{
         *     kind: string|null,
         *     containers: list<array{
         *         ulid: string,
         *         name: string,
         *         items: int,
         *         todos: int,
         *         cover: array{ulid: string, variants: list<string>, focus: array{x: int, y: int}|null, zoom: int|null}|null,
         *         icon: string|null,
         *         icon_color: string|null
         *     }>
         * }> $grupper
         */
        $grupper = ContainerKindGroups::byKind(
            $containers,
            fn (Container $container): array => in_array($container->id, $locked, true)
                ? ['ulid' => $container->ulid, 'name' => $container->name, 'locked' => true]
                : [
                    'locked' => false,
                    // Vilar containern (ADR-0138 § 5)? Kortet står kvar men
                    // bär märket och inga uppgiftstal; `locked` är tvåfaktor.
                    'dormant' => in_array($container->id, $dormant, true),
                    'ulid' => $container->ulid,
                    'name' => $container->name,
                    'items' => $itemCounts[$container->id] ?? 0,
                    'todos' => $todoCounts[$container->ulid] ?? 0,
                    // Bilden (issue 159). Formen kommer ur
                    // App\Http\Resources\ContainerResource::cover() och skrivs
                    // inte av här: kortet och containerlistan bär samma bild i
                    // samma form, och två formuleringar av den hade glidit isär.
                    'cover' => ContainerResource::cover($container),
                    // Ikonen och färgen (issue 317 · [[ADR-0064 Containerns
                    // ikon]] § 5), ur samma rad som namnet. Kortet skickar dem
                    // vidare till `ContainerCover` när bilden saknas.
                    'icon' => $container->icon,
                    'icon_color' => $container->icon_color,
                ],
        );

        return $grupper;
    }
}
