<?php

namespace App\Actions\Schedule;

use App\Actions\Access\ResolveItemScope;
use App\Actions\Item\ResolveItemCover;
use App\Http\Resources\TodoEntryResource;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use App\Support\Sort\NameOrder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Todo-urvalet — "vad ska jag göra?", se issue 64, issue 122 och issue 123.
 *
 * **Frågan formulerades i App\Http\Controllers\TodoController och bröts ut hit
 * när todo-vyn flyttade till `/tasks`** (issue 122). Dashboardens
 * uppgiftspanel läser samma urval, och två sidor som formulerade samma fråga
 * var förr eller senare två sanningar om den: panelen skulle ha glömt omfånget
 * eller `visible_from`, och ingen rad hade gett ett fel.
 *
 * **Urvalet är `ScheduleOccurrence::scopeTodoFor()` och ingenting annat**
 * (Beslut 2). De tre villkoren — aktiv (`open` eller `in_progress`,
 * ADR-0052 § 1), inga öppna beroenden,
 * containern åtkomlig och itemet inom omfånget — formuleras EN gång, i
 * modellen (issue 24 § Beslut 2, issue 74 § Beslut 7). Den här klassen
 * formulerar inget eget `where`, och ingen av vyerna filtrerar: två
 * filtreringar är två sanningar, och den ena är alltid den som glömmer
 * omfånget. **`visible_from` räknas inte bland villkoren** (M24 · issue 698):
 * listan visar en öppen förekomst från att den skapas, och när den blir synlig
 * är numera en egen fråga (`scopeVisibleToday()`) som bara påminnelsen ställer.
 *
 * **Användarens växel lägger på ETT villkor till, och det bor också i
 * modellen** (issue 134). Är `user.show_upcoming_tasks` falsk visas bara det
 * som är aktuellt nu — försenat och i dag — genom
 * `ScheduleOccurrence::scopeDueTodayOrEarlier()`, bredvid `scopeTodoFor`.
 * Sedan `no_date` kom (M26 · issue 234, ADR-0052 § 4) bär det villkoret också
 * de odaterade raderna: en uppgift utan datum ligger inte i framtiden, och
 * växeln döljer bara *This week* och *Upcoming*. Klassens regel står kvar:
 * inget `where` formuleras här, bara valet om modellens villkor ska gälla.
 *
 * **Räknarna rörs aldrig av växeln, och aldrig av `no_date`** (issue 697,
 * ADR-0052 § 4): varje tal här är det som är aktuellt nu — försenat plus i
 * dag — och den enda vägen dit är att fråga med villkoret PÅ oavsett vad
 * användaren valt. `$onlyCurrent === true` är just den frågan, och den bär
 * dessutom `whereNotNull('due_at')`: en rad utan datum räknas inte i *Tasks
 * due*. Växeln AV ställer samma villkor men UTAN datumspärren, så att raderna
 * får *No date* med sig (se `handle()`, `forContainer()` och
 * `countForContainer()`).
 *
 * **Ordningen och grupperingen räknas på servern** (Beslut 3, ADR-0052 § 3).
 * Daterade rader sorteras `due_at` stigande med `ulid` stigande, och de
 * odaterade kommer efter dem, sorterade på `ulid` — `orderByRaw('due_at IS
 * NULL')` först, för både MySQL och sqlite sätter annars null först. Raden
 * hamnar i `overdue`, `today`, `this_week`, `upcoming` eller `no_date` efter
 * en jämförelse mot ANVÄNDARENS datum, `User::today()` (issue 135). Klienten
 * får fem listor och ritar dem i den ordning de kommer; den räknar aldrig en
 * grupp själv. Samma regel som `overdue` i 63b § Beslut 3: en klient med fel
 * klocka ska inte kunna flytta en uppgift till fel hög — och av samma skäl
 * räknas dagen i användarens tidszon och inte i serverns, som mellan midnatt
 * och klockan två svensk tid ännu är i går.
 *
 * **`this_week` är veckan som börjar i morgon och slutar på söndag** (M24 ·
 * issue 719, Tonys beslut 2026-10-04). Veckan är ISO 8601 och slutar på söndag
 * OBEROENDE av locale: `endOfWeek()` utan argument följer Carbons locale, och
 * `en_US` lägger veckoslutet på lördag, så `CarbonInterface::SUNDAY` skrivs ut.
 * På en söndag är gruppen tom, och det är rätt — det finns ingen dag kvar av
 * veckan.
 * Gruppen ritas överallt där grupperna ritas: `/tasks`, dashboardens panel,
 * översiktens panel och containerns uppgiftsflik.
 *
 * **`/tasks` är paginerad, dashboarden är det inte** (issue 123). `page()`
 * nedan ger en sida om högst `PER_PAGE` rader med en markör i querysträngen;
 * markören bär sin sektion sedan `no_date` kom (ADR-0052 § Konsekvenser):
 * `d_{due_at}_{ulid}` för en daterad rad och `n_{ulid}` för en odaterad, så
 * att ett null-`due_at` aldrig jämförs med ett datum. `handle()` ger hela
 * listan, ogrupperad i `rows`, och det är den dashboardens uppgiftspanel läser
 * och klipper sina fem ur. Panelen pagineras alltså inte, och frågan är den
 * samma för båda.
 *
 * **Pagineringen omprövade ett äldre beslut, och det hör hit.** Issue 64
 * § Beslut 3 och [[ADR-0005 Schema och förekomst]] motiverade den opaginerade
 * listan med att *"i april förfaller allt samtidigt"* — en premis om
 * båtpärmen och inte om produkten, se [[ADR-0033 Produktens omfång]].
 * ADR-0005 står kvar som historik enligt [[ADR-0032 Produktens ord]].
 *
 * **`rows` är samma rader i samma ordning, ogrupperade** — för panelen, som
 * tar de fem första. Gruppordningen (försenat, i dag, denna vecka, kommande,
 * utan datum) följer den ordning raderna kommer i, så de två fälten kan inte
 * glida ifrån varandra: den som behöver en grupprubrik tar `groups`, den som
 * bara ska visa en rad tar `rows`. Ordningen ställs av varje anropare:
 * `handle()` och `forContainer()` sätter samma (Beslut 2, ADR-0052 § 3) —
 * daterade före odaterade, `due_at` stigande med `ulid` stigande — och
 * `page()` sätter den själv och VÄNDER på den när `before` styr.
 *
 * **Flaggorna är presentation** (Beslut 4). `can.update` räknas per rad med
 * `ItemPolicy::update()` — samma grind som avbockningsrutten (63b) och
 * itemets skrivytor (issue 71) — och vyn ritar knappen bara när den är sann.
 * Rutten auktoriserar ändå; en postad avbockning utan rätt blir 403.
 * `can.move` (M28 · issue 784) räknas med `ItemPolicy::delete()`, samma grind
 * som flytten: en flytt tar bort något från källan ([[ADR-0053 Flytt och
 * kopiering]] § 2), och rutten prövar den på nytt.
 *
 * **Kontots förval räknas här** (Beslut 4, 63b § Beslut 4).
 * `CompleteOccurrenceRequest` kräver `account`, och regeln är 63b:s: containerns
 * ägarkonto när användaren är medlem i det, annars hennes första konto. Vyn
 * skickar bara tillbaka det ULID den fick — den väljer inget själv, och en
 * mottagare utanför ägarkontot får sitt eget konto och inte containerns.
 *
 * **Frågekostnaden är konstant** (Beslut 8). Förekomsterna hämtas med
 * `with(['schedule.item.category', 'schedule.item.container.account'])` —
 * samma eager load som `/api`, plus `account`, som `ItemPolicy::update()`
 * läser för kontospärren (regel 4), och `category`, som `row()` läser för
 * etiketten (M28 · issue 781) — båda hade annars blivit ett uppslag per rad.
 * Omfånget värms i ETT anrop för de containers listan faktiskt bär:
 * `ResolveItemScope` memoiserar per `{user, container}`, så utan värmningen
 * hade `can`-flaggan kostat en
 * upplösning per container och listan vuxit i frågor med antalet containers i
 * stället för att vara konstant (issue 70 § Beslut 2, samma grepp som
 * `App\Actions\Item\SearchAccessibleItems`). Sidan bär samma kostnad som hela
 * listan gjorde: den hämtar en rad mer än den visar och ingenting per rad.
 *
 * **`hasContainers` skiljer de två ärliga tomma lägena åt** (Beslut 6): den
 * som inte har någon container alls får en länk till att skapa en, den som har
 * containers utan öppna uppgifter får "inget att göra just nu". Ingen av
 * meningarna vet om något filtrerats bort, och ingen bär ett tal. Både
 * `/tasks` och `/dashboard` frågar efter samma flagga, och den kommer ur
 * samma fråga här — ingen av sidorna räknar containrar själv.
 *
 * **Filtren står i adressen bredvid listan och markören** (M28 · issue 782,
 * Tonys beslut 2026-10-07): `container=<ulid>`, `gtd=next|waiting|someday`,
 * `status=open|in_progress` och `sort=due_asc|due_desc`. Ett okänt värde
 * behandlas som inget värde, av samma skäl som `normalizeList()`: filtret
 * kommer ur ett adressfält någon klistrat i, och en klistrad adress ska ge
 * listan och inte ett fel. **Containerfiltret går genom samma urval som
 * allt annat** — `scopeTodoFor()` — så en container användaren inte når ger en
 * TOM lista och inte ett fel; åtkomsten formuleras på ett ställe och inte två.
 * **För containern är det FORMEN som avgör** (`normalizeContainer()`): ett
 * syntaktiskt giltigt ULID är alltid ett filter och ger en tom lista när
 * containern inte finns eller inte nås, och bara ett värde som inte är ett
 * ULID ignoreras. Ett uppslag hade svarat olika för "finns men inte din" och
 * "finns inte", och det avslöjar om en container finns hos någon annan.
 *
 * **Filtret som fliken redan bestämmer ritas inte och ignoreras** (Beslut 2):
 * `gtd` på *Inbox*, *Next*, *Waiting* och *Someday*, `status` på *In progress*
 * och *Done*. Fliken vinner, och `acceptsGtd()`/`acceptsStatus()` är den enda
 * formuleringen av vilken flik som äger vad. *Done* står utanför `gtd` av ett
 * andra skäl: raden där har ingen `gtd_list` alls (se `completed()`).
 *
 * **Sorteringen styr ordningen och markörens riktning** (Beslut 3). `sort` är
 * `due_at` med `ulid` som andra nyckel, och grupperna följer raderna — en
 * fallande lista ritar alltså *Upcoming* först. Sektionen står kvar: de
 * odaterade raderna ligger sist i BÅDA riktningarna, för en rad utan datum har
 * inget datum att vända på (ADR-0052 § 3).
 *
 * **Panelen räknar som förut** (Beslut 4): `gtdCounts()` känner inte filtren,
 * och en avgränsad lista ritar samma tal som en oavgränsad. Talet är
 * användarens hela GTD-läge och inte det hon valt att visa just nu — samma
 * regel som för växeln `show_upcoming_tasks`. Högerspalten bär två räknare
 * till (M28 · issue 783): `groupCounts()` — de öppna per datumgrupp — och
 * `containerCounts()` — de öppna per container. Ingen av dem känner filtren
 * heller, och ingen av dem räknar vyn.
 */
class ListTodo
{
    /**
     * Raden är försenad — `due_at` ligger före serverns idag.
     */
    public const GROUP_OVERDUE = 'overdue';

    /**
     * Raden förfaller idag.
     */
    public const GROUP_TODAY = 'today';

    /**
     * Raden förfaller senare i veckan — efter i dag och senast på söndag.
     */
    public const GROUP_THIS_WEEK = 'this_week';

    /**
     * Raden förfaller framåt i tiden, bortom innevarande vecka.
     */
    public const GROUP_UPCOMING = 'upcoming';

    /**
     * Raden har inget datum — `due_at IS NULL` (M26 · issue 234,
     * ADR-0052 § 3).
     *
     * Sista gruppen bland de öppna, efter `upcoming` och före *Done*: en
     * odaterad uppgift ligger inte i framtiden utan är något användaren ska
     * göra nu, och den får varken sorteras bland datumen eller försvinna.
     * Ordningen inom gruppen är `ulid` stigande — skapelseordningen — för en
     * uppgift utan datum jämförs aldrig som om den hade ett.
     */
    public const GROUP_NO_DATE = 'no_date';

    /**
     * Antalet rader per sida på `/tasks` (issue 123).
     */
    public const PER_PAGE = 50;

    /**
     * Filterradens fyra parametrar i querysträngen (M28 · issue 782).
     *
     * Namnen bor här av samma skäl som markörens: den som läser dem ur
     * adressen och den som skriver dem i nästa sidas länk ska läsa samma
     * konstant, och en kontroller som stavade dem själv hade varit en andra
     * sanning om vad ett filter heter.
     */
    public const FILTER_CONTAINER = 'container';

    /**
     * Se `FILTER_CONTAINER`.
     */
    public const FILTER_GTD = 'gtd';

    /**
     * Se `FILTER_CONTAINER`.
     */
    public const FILTER_STATUS = 'status';

    /**
     * Se `FILTER_CONTAINER`.
     */
    public const FILTER_SORT = 'sort';

    /**
     * Ansvarigfiltret ([[ADR-0123 Ansvarig för en uppgift]] § 11). Värdena
     * är `me` — uppgifter där jag är ansvarig — och `none` — uppgifter utan
     * ansvarig. Utelämnad eller okänd betyder alla, som `normalizeStatus()`
     * gör för statusen: ett okänt värde tillämpas inte.
     *
     * Namnet står här av samma skäl som de andra filterkonstanterna.
     */
    public const FILTER_ASSIGNEE = 'assignee';

    /**
     * Se `FILTER_ASSIGNEE`.
     */
    public const ASSIGNEE_ME = 'me';

    /**
     * Se `FILTER_ASSIGNEE`.
     */
    public const ASSIGNEE_NONE = 'none';

    /**
     * Sorteringens förval (Beslut 1): `due_at` stigande — samma ordning
     * listan alltid haft.
     */
    public const SORT_DUE_ASC = 'due_asc';

    /**
     * Sorteringen som vänder på ordningen (Beslut 3).
     */
    public const SORT_DUE_DESC = 'due_desc';

    /**
     * Markörens två namn i querysträngen (issue 123).
     *
     * `after` pekar på raden FÖRE sidan och är exklusiv. `before` pekar på
     * sidans SISTA rad och är inklusiv — den är därför alltid en rad som
     * finns, också när en sida blivit tom därför att uppgifterna hann bli
     * avbockade innan länken klickades. En exklusiv markör hade pekat på en
     * rad som försvunnit och lämnat besökaren utan väg tillbaka.
     *
     * Namnen bor här och inte i kontrollern: den som läser dem och den som
     * skriver dem ska läsa samma konstant.
     */
    public const CURSOR_AFTER = 'after';

    /**
     * Se `CURSOR_AFTER`.
     */
    public const CURSOR_BEFORE = 'before';

    /**
     * Den härledda vyn *Calendar* (M26 · issue 237, ADR-0052 § 1): aktiva
     * förekomster med ett datum.
     *
     * **Inte ett värde i `gtd_list`.** *Calendar* och *Done* står i
     * `?list=`, men de lagras aldrig: de följer av `due_at` respektive
     * `status` (ADR-0052 § 1 — "lagra aldrig ett tillstånd som andra fält
     * redan avgör"). Den som läser dem ur kolumnen hade fått en tom lista som
     * såg ut som ett svar.
     */
    public const LIST_CALENDAR = 'calendar';

    /**
     * Den härledda vyn *Done* (M26 · issue 237, ADR-0052 § 1): avbockade
     * förekomster, nyast först. Inte heller ett värde i `gtd_list` — se
     * `LIST_CALENDAR`.
     */
    public const LIST_DONE = 'done';

    /**
     * Vyn *Inbox* (M27 · issue 244, [[ADR-0054 Inboxen]] § 5): aktiva
     * förekomster vars schema ligger på användarens inbox-item.
     *
     * **Inte ett värde i `gtd_list`.** Sedan ADR-0054 § 5 är inboxen en PLATS
     * och inte en lista — en förekomst där har `gtd_list = null` — precis som
     * *Calendar* och *Done* är härledda vyer. Den som läste `inbox` ur
     * kolumnen hade fått en tom lista som såg ut som ett svar.
     */
    public const LIST_INBOX = 'inbox';

    /**
     * Vyn *In progress* (M27 · issue 244, ADR-0054 § 5): förekomster med
     * `status = in_progress`. Inte heller ett värde i `gtd_list` — statusen
     * och listan är två egenskaper (ADR-0052 § 1).
     */
    public const LIST_IN_PROGRESS = 'in_progress';

    /**
     * Värdena i `?list=`, i flikradens ordning (M26 · issue 237, Beslut 1;
     * M27 · issue 244). *Active* är frånvaron av värde och står därför inte
     * här.
     *
     * De tre lagrade listorna HÄRLEDS ur modellens `GTD_LISTS` och skrivs inte
     * av: `gtd_list`-kolumnen är den enda sanningen om vilka listor som
     * lagras, och en fjärde lista ska följa med hit utan att någon kommer ihåg
     * den här raden. *Inbox* och *In progress* är de två härledda vyer
     * ADR-0054 § 5 lägger till.
     */
    public const LISTS = [
        self::LIST_INBOX,
        ...ScheduleOccurrence::GTD_LISTS,
        self::LIST_IN_PROGRESS,
        self::LIST_CALENDAR,
        self::LIST_DONE,
    ];

    /**
     * Hur långt bakåt panelens *Done*-tal räknar (M26 · issue 237, Beslut 3):
     * avbockade de senaste 30 dagarna, i användarens dag.
     *
     * **Gränsen gäller bara panelens TAL.** Fliken *Done* visar alla
     * avbockade, och en förekomst är `completed` oavsett ålder — talet är en
     * glimt av hur mycket som hänt på sistone, inte listans längd.
     */
    public const DONE_RECENT_DAYS = 30;

    public function __construct(
        private readonly ResolveItemScope $resolveItemScope,
        private readonly ResolveItemCover $resolveItemCover,
    ) {}

    /**
     * Användarens öppna uppgifter, grupperade och ogrupperade — HELA listan.
     *
     * Dashboardens uppgiftspanel läser den här formen och klipper sina fem i
     * PHP (issue 122): panelen pagineras inte (issue 123), och frågan är den
     * samma som `/tasks` ställer.
     *
     * **Växeln gäller raderna** (issue 134): är `show_upcoming_tasks` falsk
     * bär både `rows` och `groups` försenat, i dag OCH *No date*, och
     * `this_week` och `upcoming` är tomma listor (ADR-0052 § 4).
     * `$onlyCurrent` är anroparens svar på om villkoret ska läggas på: `null` —
     * förvalet — följer användarens växel, och `true` är "försenat plus i dag"
     * oavsett växeln, utan en rad utan datum. Den senare är räknarnas väg
     * (issue 697): dashboardens BRICKOR mäter det som är aktuellt nu, och
     * App\Http\Controllers\DashboardController frågar en gång med `null`
     * (panelen) och en gång med `true` (brickorna). `page()` har ingen
     * motsvarighet — `/tasks` visar alltid det användaren valt.
     *
     * **`$hideReadOnly` är dashboardens växel** (issue 2207): när den är sann
     * tas raderna där `can.update` är falsk bort ur både `rows` och varje
     * grupp i `groups`, efter `present()`. Flaggan räknas redan i `row()` med
     * samma grind som avbockningsknappen, så den här metoden formulerar ingen
     * egen åtkomstregel. Bara dashboardens panel skickar `true`; `/tasks`,
     * containerns ytor och API:et lämnar förvalet `false` och får samma svar
     * som i dag.
     *
     * **`$list` är GTD-filtret** (M26 · issue 237, Beslut 1 och 2): ett av
     * `LISTS`, eller `null` för *Active* — alla aktiva förekomster, som förut.
     * Ett okänt värde behandlas som inget värde (`normalizeList()`), för
     * filtret kommer ur ett adressfält och en klistrad adress ska ge *Active*
     * och inte ett fel. Dashboarden och API:et skickar inget och får *Active*;
     * *Done* går aldrig genom den här metoden, för den raden har en annan
     * form (se `completed()`).
     *
     * @return array{
     *     groups: array<string, list<array<string, mixed>>>,
     *     rows: list<array<string, mixed>>,
     *     hasContainers: bool,
     *     list: string|null
     * }
     */
    public function handle(User $user, Request $request, ?bool $onlyCurrent = null, ?string $list = null, bool $hideReadOnly = false): array
    {
        $list = $this->normalizeList($list);

        $accountIds = $user->accounts->pluck('id')->values()->all();

        // Containerna användaren når, i EN fråga — underlaget för `hasContainers`
        // och ingenting annat. Urvalet av rader ställs inte här: `todoFor()`
        // nedan formulerar åtkomsten själv, och en andra lista hade varit en
        // andra sanning om omfånget (Beslut 2).
        $dormant = $this->dormantIds($user);

        $containerIds = Container::query()
            ->accessibleBy($user, $accountIds)
            ->whereNotIn('container.id', $dormant)
            ->pluck('id')
            ->all();

        // `$onlyCurrent` skickas VIDARE orörd: `null` betyder "följ
        // användarens växel" och avgörs i `occurrences()`, medan `true` är
        // räknarnas fråga — som också spärrar för rader utan datum.
        //
        // Ordningen ställs här och inte i `occurrences()` (Beslut 2, ADR-0052
        // § 3): panelen klipper sina fem första ur `rows`, så utan den hade de
        // fem varit databasens urval i stället för listans första fem. Samma
        // ordning som `forContainer()` och `ListItemTasks` sätter: daterade
        // före odaterade, `due_at` stigande med `ulid` stigande.
        // `orderByRaw('due_at IS NULL')` är första nyckeln, för både MySQL och
        // sqlite sätter annars null först. Ordningen kan inte bo i
        // `occurrences()`: `page()` lägger sin egen på samma fråga och VÄNDER
        // på den baklänges, och en ordning inifrån hade vänt hela
        // pagineringen framåt.
        $occurrences = $this->occurrences($user, $accountIds, $onlyCurrent, list: $list)
            ->orderByRaw('due_at IS NULL')
            ->orderBy('due_at')
            ->orderBy('ulid')
            ->get();

        $presented = $this->present($user, $request, $occurrences);

        // **Dashboardens växel filtrerar de färdiga raderna** (issue 2207).
        // Flaggan `can.update` räknas redan i `row()` med
        // `ItemPolicy::update()`, alltså samma grind som ritar
        // avbockningsknappen — ingen ny åtkomstregel och ingen egen SQL här.
        // Filtret läggs på FÖRE dashboardens klippning, så att dolda rader ger
        // plats åt andra. `hasContainers` och `list` rörs inte.
        if ($hideReadOnly) {
            $presented = [
                'groups' => array_map(
                    fn (array $grupp): array => array_values(array_filter(
                        $grupp,
                        fn (array $rad): bool => ($rad['can']['update'] ?? false) === true,
                    )),
                    $presented['groups'],
                ),
                'rows' => array_values(array_filter(
                    $presented['rows'],
                    fn (array $rad): bool => ($rad['can']['update'] ?? false) === true,
                )),
            ];
        }

        return [
            ...$presented,
            'hasContainers' => $containerIds !== [],
            'list' => $list,
        ];
    }

    /**
     * Containerns todo-urval — panelen på containerns översikt (issue 172 ·
     * [[ADR-0050 Desktopdesignen]] § 7).
     *
     * **Samma fråga, samma gruppering och samma presentation som `handle()`.**
     * Den här metoden lägger bara containerns avgränsning och panelens gräns
     * ovanpå och går genom `occurrences()` och `present()` — samma kod, samma
     * `TodoEntryResource`, samma `can`-flagga. Skillnaden är avgränsningen och
     * gränsen, och ingenting annat (Beslut 1): två formuleringar av "containerns
     * uppgifter" hade glidit isär, och den ena hade glömt omfånget.
     *
     * **Avgränsningen är `schedule.item.container_id`** — samma väg till
     * containern som översiktens uppgiftsbricka alltid gått. En uppgift i en
     * annan container hör inte hit, även när användaren når den.
     *
     * **`$onlyCurrent` styr raderna och inte talet** (issue 134, issue 697,
     * ADR-0052 § 4), precis som på dashboarden: `rows` och `groups` följer
     * värdet, medan `count` är brickans tal — det som är aktuellt nu, försenat
     * plus i dag, och aldrig en rad utan datum — och räknar samma mängd
     * oavsett. `null` — förvalet — följer användarens växel, och växeln AV bär
     * *No date* med sig; `true` är räknarnas fråga; containerns uppgiftsflik
     * skickar `false` och släpper växeln (Beslut 2). Talet ställs därför alltid
     * i en egen fråga: raderna kan bära odaterade rader som talet inte räknar.
     *
     * **`hasContainers` finns inte i svaret.** Det är dashboardens flagga för
     * att skilja "ingen container alls" från "inget att göra" (Beslut 6), och
     * på en container finns containern per definition — frågan har inget svar
     * att ge här, och en fråga utan svar ska inte ställas.
     *
     * **`$limit` är valfri sedan issue 174** · [[ADR-0050 Desktopdesignen]]
     * § 16. Panelen på översikten klipper sina sex rader och skickar in sin
     * gräns; *Uppgifter*-fliken ritar en lista och vill ha HELA mängden, och
     * `null` — förvalet — är svaret "ingen gräns". Att klippa i vyn i stället
     * hade varit en andra sanning om hur många rader fliken bär.
     *
     * **`$maintenanceOnly` är underhållsfiltret** (Beslut 4), och det bor här
     * och inte i kontrollern av samma skäl som avgränsningen: den som
     * formulerar ett villkor äger det, och en kontroller som filtrerade hade
     * varit en andra sanning om vad frågan är. Flaggan kommer ur
     * querysträngen (`?maintenance=1`) och gäller de fyra öppna grupperna; den
     * avbockade listan tar samma flagga i `completedForContainer()`.
     *
     * **`$onlyCurrent` är flikens undantag** (M24 · issue 719, Beslut 2):
     * `null` — förvalet — följer användarens växel som i dag, och containerns
     * uppgiftsflik skickar `false`, för **en container beskriver containerns
     * tillstånd, inte användarens filter**. Fliken visar alltså alltid allt,
     * oavsett `show_upcoming_tasks`. Översiktens panel och dashboarden skickar
     * inget och följer växeln som förut.
     *
     * **`$list` är GTD-filtret** (M26 · issue 237, Beslut 1 och 2), samma
     * värden som `handle()`: de fyra lagrade listorna och *Calendar* i
     * datumgrupperna, *Done* i stället för grupperna, och `null` för
     * *Active*. Fliken *Done* ERSÄTTER den *Klart*-grupp som förr låg sist på
     * fliken (Beslut 4): de avbockade är nu en egen flik, och på *Active*
     * eller en lista ritas ingen *Klart*-grupp alls. Den avbockade raden
     * kommer ur samma fråga som förr (`completed()`), utan gränsen tjugo men
     * med paginering över `(completed_at, ulid)` (Beslut 1).
     *
     * @return array{
     *     groups: array<string, list<array<string, mixed>>>,
     *     rows: list<array<string, mixed>>,
     *     count: int,
     *     completed: list<array<string, mixed>>,
     *     list: string|null,
     *     previous: string|null,
     *     next: string|null
     * }
     */
    public function forContainer(
        User $user,
        Request $request,
        Container $container,
        ?int $limit = null,
        bool $maintenanceOnly = false,
        ?bool $onlyCurrent = null,
        ?string $list = null,
    ): array {
        $list = $this->normalizeList($list);

        // *Done* är en egen fråga med en egen radform (Beslut 1): de fyra
        // grupperna är tomma, och `completed` bär sidan. `count` — brickans
        // tal — hör till de öppna raderna och är 0 här; panelen ritar sitt
        // eget *Done*-tal ur `gtdCounts()`.
        if ($list === self::LIST_DONE) {
            $done = $this->completedForContainer($user, $request, $container, $maintenanceOnly);

            return [
                'groups' => $this->emptyGroups(),
                'rows' => [],
                'count' => 0,
                'completed' => $done['rows'],
                'list' => $list,
                'previous' => $done['previous'],
                'next' => $done['next'],
            ];
        }

        $accountIds = $user->accounts->pluck('id')->values()->all();

        // Ordningen ställs HÄR och inte i `occurrences()` (issue 174).
        // `page()` lägger sin egen på samma fråga — baklänges när `before` styr
        // — och en ordning inifrån hade vunnit över den och vänt hela
        // pagineringen framåt. `handle()` sätter samma ordning själv.
        //
        // Ordningen är `/tasks` egen: daterade före odaterade, `due_at`
        // stigande med `ulid` stigande. Utan den kom raderna i den ordning
        // databasen råkade ge dem, vilket gör panelen och tavlans kolumner
        // obestämt sorterade — och docblocken ovan har hela tiden PÅSTÅTT att
        // gruppordningen är `due_at`-ordningen. `orderByRaw('due_at IS NULL')`
        // är första nyckeln sedan `no_date` kom (ADR-0052 § Konsekvenser):
        // både MySQL och sqlite sätter annars null först. `ulid` är andra
        // nyckeln av samma skäl som i `page()`: två rader som delar
        // förfallodag — eller saknar den — ska ändå ha en fast ordning.
        $occurrences = $this->occurrences($user, $accountIds, $onlyCurrent, $container, $maintenanceOnly, $list)
            ->orderByRaw('due_at IS NULL')
            ->orderBy('due_at')
            ->orderBy('ulid')
            ->get();

        return [
            ...$this->present($user, $request, $limit === null ? $occurrences : $occurrences->take($limit)),
            // Talet ställs alltid i en egen fråga (issue 697, ADR-0052 § 4):
            // det är räknarnas mängd — försenat plus i dag, utan en rad utan
            // datum — och den är inte längre radernas, för växeln AV bär
            // *No date* med sig. Samma fråga som DashboardController ställer
            // för sina brickor.
            'count' => $this->occurrences($user, $accountIds, true, $container, $maintenanceOnly)->count(),
            'completed' => [],
            'list' => $list,
            'previous' => null,
            'next' => null,
        ];
    }

    /**
     * Antalet öppna uppgifter i containern (issue 679).
     *
     * **Samma tal som `forContainer()['count']` och översiktens
     * `counts.todos`**: villkoret `onlyCurrent` är `true` (issue 697) och
     * `maintenanceOnly` står kvar på sitt förval, så talet räknar det som är
     * aktuellt nu — försenat plus i dag, och aldrig en rad utan datum
     * (ADR-0052 § 4) — oberoende av växeln `show_upcoming_tasks`.
     * `forContainer()` själv är oförändrad; den här metoden är samma fråga utan
     * radhämtningen, för den som bara ska veta hur många.
     */
    public function countForContainer(User $user, Container $container): int
    {
        return $this->occurrences(
            $user,
            $user->accounts->pluck('id')->values()->all(),
            true,
            $container,
        )->count();
    }

    /**
     * Panelens tal: antalet aktiva förekomster per lista, plus *Calendar* och
     * *Done* (M26 · issue 237, Beslut 3; utökat med *Inbox* och *In progress*
     * i M27 · issue 244).
     *
     * **Fem frågor, oavsett antal rader.** En `GROUP BY gtd_list` för de tre
     * lagrade listorna, en för *Inbox* (förekomsterna på användarens
     * inbox-item), en för *In progress* (`status = in_progress`), en för
     * *Calendar* (`due_at IS NOT NULL`) och en för *Done* — de avbockade de
     * senaste `DONE_RECENT_DAYS` dagarna i användarens dag. Talet bor här och
     * inte i vyn: en klient som räknade själv hade behövt hela mängden, och
     * panelen hade blivit en andra fråga om samma sak.
     *
     * **Samma omfång som listan** (Beslut 3): `scopeTodoFor()` — aktiv,
     * åtkomlig och inom användarens item-omfång — och containern när en
     * sådan är satt. En mottagare med en itemgrant räknar alltså bara sina
     * egna items uppgifter, precis som hon bara ser dem i listan.
     *
     * **Växeln `show_upcoming_tasks` rör inte panelen** (Beslut 3): talen är
     * användarens hela GTD-läge och inte det hon valt att visa just nu.
     * `occurrences()` får därför `false` — släpp växeln — och inget
     * `dueTodayOrEarlier`, till skillnad från räknarna i
     * `forContainer()['count']`.
     *
     * **Gränsen på 30 dagar gäller bara det här talet** (Beslut 3). Fliken
     * *Done* visar alla avbockade, och en förekomst är `completed` oavsett
     * ålder; panelen är en glimt av hur mycket som hänt på sistone.
     *
     * @return array{inbox: int, next: int, waiting: int, someday: int, in_progress: int, calendar: int, done: int}
     */
    public function gtdCounts(User $user, ?Container $container = null): array
    {
        $accountIds = $user->accounts->pluck('id')->values()->all();

        $perLista = $this->occurrences($user, $accountIds, false, $container)
            ->selectRaw('gtd_list, COUNT(*) as antal')
            ->groupBy('gtd_list')
            ->pluck('antal', 'gtd_list');

        $inbox = $this->countList($user, self::LIST_INBOX, $container);

        $inProgress = $this->occurrences($user, $accountIds, false, $container, list: self::LIST_IN_PROGRESS)->count();

        $calendar = $this->occurrences($user, $accountIds, false, $container)
            ->whereNotNull('due_at')
            ->count();

        $done = $this->completedOccurrences($user, $container, false)
            ->where('completed_at', '>=', $user->today()->subDays(self::DONE_RECENT_DAYS)->startOfDay())
            ->count();

        return [
            self::LIST_INBOX => $inbox,
            ScheduleOccurrence::GTD_NEXT => (int) ($perLista[ScheduleOccurrence::GTD_NEXT] ?? 0),
            ScheduleOccurrence::GTD_WAITING => (int) ($perLista[ScheduleOccurrence::GTD_WAITING] ?? 0),
            ScheduleOccurrence::GTD_SOMEDAY => (int) ($perLista[ScheduleOccurrence::GTD_SOMEDAY] ?? 0),
            self::LIST_IN_PROGRESS => $inProgress,
            self::LIST_CALENDAR => $calendar,
            self::LIST_DONE => $done,
        ];
    }

    /**
     * Antalet aktiva förekomster i EN lista, för en container eller hela
     * användarens omfång — en `COUNT` och ingenting annat (M146 · issue 2286).
     *
     * **Samma fråga som `gtdCounts()` ställer, formulerad på ett ställe.**
     * `gtdCounts()` räknar *Inbox* genom den här metoden, så talet i panelen
     * och talet i brickans underrad aldrig kan glida isär. `list:` bär
     * listans filter precis som fliken, och `false` släpper växeln
     * `show_upcoming_tasks`: talet är användarens hela GTD-läge och inte det
     * hon valt att visa just nu (ADR-0052 § Uppföljning 2026-12-10 § 6).
     *
     * **En lista i taget.** Den som behöver flera tal ska inte anropa den här
     * i en slinga om `gtdCounts()` redan svarar — men en yta som bara ritar
     * *Inbox* eller *Next* ska inte betala för de fem frågor `gtdCounts()`
     * ställer.
     */
    public function countList(User $user, string $list, ?Container $container = null): int
    {
        return $this->occurrences(
            $user,
            $user->accounts->pluck('id')->values()->all(),
            false,
            $container,
            list: $list,
        )->count();
    }

    /**
     * Översiktens tal: antalet ÖPPNA uppgifter per datumgrupp, plus *Done*
     * (M28 · issue 783, Beslut 1).
     *
     * **Samma urval som fliken *Active*** (Beslut 1): `occurrences()` med
     * `$onlyCurrent` som `null` följer användarens växel
     * `show_upcoming_tasks` precis som `page()` gör när den ritar *Active* —
     * är växeln av blir *This week* och *Upcoming* noll. `todoFor()` är
     * alltjämt det enda urvalet.
     *
     * **Grupperna räknas med `group()`** och ingenting annat, så en rad
     * hamnar i samma grupp här som i listan: gränserna — veckans slut på
     * söndag, jämförelsen mot `User::today()` och `no_date` för en rad utan
     * datum — formuleras på ETT ställe. En egen `CASE` i SQL hade varit den
     * andra sanningen om var veckan slutar och hade glidit isär utan att
     * något prov blev rött.
     *
     * **Talet räknas på servern och aldrig i vyn** (Beslut 1): vyn ritar sex
     * färdiga tal och summerar dem inte ur rader. Summan av de fem öppna
     * grupperna är antalet öppna rader på *Active* utan bläddring — `page()`
     * visar en sida, den här räknar hela mängden.
     *
     * **Bara `due_at` hämtas** (granskningsfynd på issue 783): raden behövs
     * för sitt datum och ingenting annat, så frågan plockar kolumnen och
     * hydrerar inga modeller. `setEagerLoads([])` tar bort de fyra
     * relationsfrågorna som `occurrences()` sätter på för listans skull — de
     * hör till radens presentation och en räkning läser dem aldrig. Annars
     * växte minnet och tiden med användarens antal öppna uppgifter, utan tak.
     * Grupperingen sker alltjämt med `group()` per datum, så gränserna står
     * kvar på ett ställe.
     *
     * **`$done` kommer från anroparen** (granskningsfynd på issue 783):
     * kontrollern räknar `gtdCounts()` en gång och skickar in `done` här, så
     * samma tal inte ställs i två frågor. Talet är `gtdCounts()['done']`
     * (Beslut 1) — de avbockade de senaste `DONE_RECENT_DAYS` dagarna, samma
     * tal som *Lists*-panelen ritar, och aldrig en sjätte datumgrupp.
     * Nycklarna står i ritningsordning — grupperna först, *Done* sist.
     *
     * @return array{overdue: int, today: int, this_week: int, upcoming: int, no_date: int, done: int}
     */
    public function groupCounts(User $user, int $done): array
    {
        $accountIds = $user->accounts->pluck('id')->values()->all();

        $dueDates = $this->occurrences($user, $accountIds, null)
            ->setEagerLoads([])
            ->pluck('due_at');

        $today = $user->today();

        $antal = [
            self::GROUP_OVERDUE => 0,
            self::GROUP_TODAY => 0,
            self::GROUP_THIS_WEEK => 0,
            self::GROUP_UPCOMING => 0,
            self::GROUP_NO_DATE => 0,
        ];

        foreach ($dueDates as $dueAt) {
            $antal[$this->group($dueAt, $today)]++;
        }

        return [
            ...$antal,
            self::LIST_DONE => $done,
        ];
    }

    /**
     * Containerkortets tal: antalet ÖPPNA uppgifter per container användaren
     * når, i namnordning (M28 · issue 783, Beslut 2).
     *
     * **Samma containerurval som filterradens meny** (`page()`):
     * `Container::scopeAccessibleBy()` och `scopeListable()`, i namnordning —
     * meningen och panelen ska peka på samma mängd, så en rad i kortet finns
     * också i väljaren. **Inboxen står inte med** (Beslut 2): den har sin
     * egen flik, och `listable()` är modellens egen formulering av "en
     * container som får synas i en lista" ([[ADR-0054 Inboxen]] § 2).
     *
     * **Talen är EN grupperad fråga** (Beslut 2): `item.container_id` och
     * `COUNT(*)`, grupperat i databasen. En fråga per container hade vuxit
     * med antalet containrar, och kortet hade blivit dyrare ju fler hon har.
     * Villkoret är `todoFor()` — samma urval som listan — och `$onlyCurrent`
     * är `false`, så växeln `show_upcoming_tasks` rör inte talet: kortet visar
     * användarens hela läge, precis som `gtdCounts()`.
     *
     * **En container utan öppna uppgifter står kvar med noll.** Kortet är en
     * förteckning över vad hon har och inte bara över det som har något att
     * göra — en container som försvinner när den blir tom vore ett svar på en
     * annan fråga än panelen ställer.
     *
     * @return list<array{ulid: string, name: string, count: int}>
     */
    public function containerCounts(User $user): array
    {
        $accountIds = $user->accounts->pluck('id')->values()->all();

        $containers = NameOrder::orderBy(
            Container::query()
                ->accessibleBy($user, $accountIds)
                ->whereNotIn('container.id', $this->dormantIds($user))
                ->listable(),
            $user,
            'name',
        )
            ->get();

        // `pluck` hämtar bara de två kolumnerna och hydrerar inga modeller —
        // ingen ivrig laddning körs, och svaret är en karta container_id →
        // antal. `item.container_id` är kvalificerad: både `schedule` och
        // `item` är med i frågan, och en naken `container_id` hade varit
        // tvetydig.
        $antal = $this->occurrences($user, $accountIds, false)
            ->join('schedule', 'schedule.id', '=', 'schedule_occurrence.schedule_id')
            ->join('item', 'item.id', '=', 'schedule.item_id')
            ->selectRaw('item.container_id as container_id, COUNT(*) as antal')
            ->groupBy('item.container_id')
            ->pluck('antal', 'container_id');

        return $containers
            ->map(fn (Container $container): array => [
                'ulid' => $container->ulid,
                'name' => $container->name,
                'count' => (int) ($antal[$container->id] ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * Användarens AVBOCKADE förekomster över ALLA containrar hon når —
     * *Done*-fliken på `/tasks` (M26 · issue 237, Beslut 1), en sida i taget.
     *
     * **Villkoret är `status = 'completed'`, och `skipped` står utanför**
     * (arkitektsvar på issue 174). [[Scheman och uppgifter]] §
     * schedule_occurrence håller `completed` och `skipped` som två egna
     * statusvärden, och det ena är inte det andra: en överhoppad förekomst
     * påstår ett byte som inte gjordes. Samma avsnitt säger att de avklarade
     * förekomsterna är svaret på "när bytte jag impellern senast", och en
     * överhoppad rad under *Done* hade svarat fel på den frågan. De
     * överhoppade syns i historiken i stället (issue 179).
     *
     * **Omfånget är det samma som de öppna radernas** — containern OCH
     * användarens item-omfång — för en avbockad rad är samma uppgift som den
     * öppna var, och en gäst med en itemgrant ska inte få läsa vad hon inte
     * får se för att raden hunnit bli klar (issue 74 § Beslut 7).
     * `schedule.is_active` prövas däremot INTE: en pausad förekomst lämnar
     * den öppna listan, men det som redan är gjort är gjort. Med `$container`
     * osatt är omfånget användarens, över alla containrar hon når.
     *
     * **`$container` är containerns avgränsning och `$containerUlid` är
     * filterradens** (M28 · issue 782): den förra är containerns egen flik och
     * bär modellen, den senare kommer ur adressen och är ett ULID — samma
     * avgränsning, men formen avgör och en container som inte finns ger en tom
     * lista. Ett filter som står i adressen gäller alltså fliken man står på
     * och inte bara grannflikarna.
     *
     * **`$sort` gäller avbockningsdatumet** (Beslut 3). Flikens naturliga
     * ordning är nyast först och står kvar som förval — det är den ordning
     * fliken alltid haft — och `due_desc` VÄNDER den. Att vända den naturliga
     * ordningen i stället för att byta namn på den är vad som håller
     * `/tasks?list=done` oförändrad för den som inte rör sorteringen.
     *
     * **`$assignee` följer med från filterraden** ([[ADR-0123 Ansvarig för en
     * uppgift]] § 11): filtret tillämpas på de avbockade som på de öppna, så
     * `?list=done&assignee=me` inte visar allas avklarade medan svaret säger
     * att filtret gäller.
     *
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     previous: string|null,
     *     next: string|null
     * }
     */
    public function completed(
        User $user,
        Request $request,
        ?Container $container = null,
        bool $maintenanceOnly = false,
        string $sort = self::SORT_DUE_ASC,
        ?string $containerUlid = null,
        ?string $assignee = null,
    ): array {
        return $this->completedPage(
            $user,
            $request,
            $this->completedOccurrences($user, $container, $maintenanceOnly, $containerUlid, $assignee),
            $sort,
        );
    }

    /**
     * Containerns AVBOCKADE förekomster — *Done*-fliken på containerns
     * uppgiftsflik (M26 · issue 237, Beslut 1 och 4), en sida i taget.
     *
     * **Samma fråga och samma paginering som `/tasks`**, bara avgränsad till
     * containern. Metoden är den tunna ingången och ingenting annat: två
     * formuleringar av "containerns avbockade" hade glidit isär, och den ena
     * hade glömt item-omfånget (Beslut 1). Den gamla gränsen tjugo är borta —
     * *Done* är inte längre en glimt sist i en annan lista utan en egen lista,
     * och den bläddras över `(completed_at, ulid)`.
     *
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     previous: string|null,
     *     next: string|null
     * }
     */
    public function completedForContainer(
        User $user,
        Request $request,
        Container $container,
        bool $maintenanceOnly = false,
    ): array {
        return $this->completed($user, $request, $container, $maintenanceOnly);
    }

    /**
     * En sida av den avbockade listan — högst `PER_PAGE` rader, nyast först,
     * och markörerna till nästa och föregående sida (M26 · issue 237,
     * Beslut 1).
     *
     * **Markören är `c_{sekunder}_{ulid}`**, där sekunderna är `completed_at`
     * som Unix-tid. Formen skiljer sig från `/tasks` egen (`d_`/`n_`) med
     * flit: nycklarna är andra — `completed_at` i stället för `due_at` — och
     * en markör som såg likadan ut för två olika frågor hade varit en
     * inbjudan att läsa den med fel parser. Listan står i adressen bredvid
     * markören (`?list=done`), så markören behöver inte bära den (Beslut 2).
     *
     * **Ordningen är `completed_at` fallande med `ulid` fallande**, samma
     * andra nyckel och samma skäl som `ListAuditEvents`: två rader som
     * stängdes i samma sekund ska ändå ha en ordning som inte beror på
     * databasens nyckfulla returordning. Bakåt hämtas raderna i stigande
     * ordning och vänds, samma grepp som `page()`: den sida som SLUTAR på
     * markören är den föregående, och den ritas nyast först som de andra.
     *
     * **Raden är `row()`, plus `completed_at`** (Beslut 3). Samma
     * `TodoEntryResource`, samma kontoförval och samma `can`-flagga, och
     * tidsstämpeln BREDVID resursen — samma mönster som `account` och `can`
     * följer: ett fält bara webben behöver hör inte inuti `/api`:s svar.
     *
     * **`$sort` vänder ordningen** (M28 · issue 782, Beslut 3). Den visade
     * ordningen är nyast först, och jämförelserna nedan är skrivna i den
     * ordningen: "efter markören" betyder äldre. Vänder `due_desc` på listan
     * vänder jämförelserna med — `$newestFirst` är den enda skillnaden, och
     * markörens inklusiva ände (`before` pekar på en rad som FINNS) står kvar.
     *
     * @param  Builder<ScheduleOccurrence>  $base
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     previous: string|null,
     *     next: string|null
     * }
     */
    private function completedPage(User $user, Request $request, Builder $base, string $sort = self::SORT_DUE_ASC): array
    {
        // Nyast först är flikens naturliga ordning; `due_desc` vänder den.
        $newestFirst = $sort !== self::SORT_DUE_DESC;

        $before = $this->completedCursor($request->query(self::CURSOR_BEFORE));
        $after = $this->completedCursor($request->query(self::CURSOR_AFTER));

        $backwards = $before !== null;

        if ($before !== null) {
            $at = $this->completedAt($before['seconds']);

            // Bakåt: raderna från och med markören och framåt i den visade
            // ordningen, alltså nyare när nyast står först. Den sida som
            // slutar på markören är den föregående.
            $base->where(fn (Builder $query) => $query
                ->where('completed_at', $newestFirst ? '>' : '<', $at)
                ->orWhere(fn (Builder $query) => $query
                    ->where('completed_at', '=', $at)
                    ->where('ulid', $newestFirst ? '>=' : '<=', $before['ulid'])));
        } elseif ($after !== null) {
            $at = $this->completedAt($after['seconds']);

            // Framåt: raderna strikt efter markören i den visade ordningen.
            $base->where(fn (Builder $query) => $query
                ->where('completed_at', $newestFirst ? '<' : '>', $at)
                ->orWhere(fn (Builder $query) => $query
                    ->where('completed_at', '=', $at)
                    ->where('ulid', $newestFirst ? '<' : '>', $after['ulid'])));
        }

        $occurrences = $base
            ->orderBy('completed_at', $backwards === $newestFirst ? 'asc' : 'desc')
            ->orderBy('ulid', $backwards === $newestFirst ? 'asc' : 'desc')
            ->limit(self::PER_PAGE + 1)
            ->get();

        $hasMore = $occurrences->count() > self::PER_PAGE;

        $page = $occurrences->take(self::PER_PAGE);

        if ($backwards) {
            $page = $page->reverse()->values();
        }

        return [
            'rows' => $this->completedRows($user, $page),
            'previous' => $backwards
                ? ($hasMore ? $this->completedMark($occurrences->last()) : null)
                : ($after === null ? null : $this->completedCursorString($after['seconds'], $after['ulid'])),
            'next' => $before !== null
                ? $this->completedCursorString($before['seconds'], $before['ulid'])
                : ($hasMore ? $this->completedMark($page->last()) : null),
        ];
    }

    /**
     * Raderna ur de avbockade förekomsterna — samma `row()`, plus
     * tidsstämpeln.
     *
     * @param  Collection<int, ScheduleOccurrence>  $occurrences
     * @return list<array<string, mixed>>
     */
    private function completedRows(User $user, Collection $occurrences): array
    {
        // Resursen behöver en request för användarens dag, och den avbockade
        // raden har varken markör eller filter att läsa ur en: den enda fråga
        // `TodoEntryResource` ställer är vem som är inloggad. Requesten byggs
        // därför ur användaren i stället för att en parameter läggs på för en
        // upplysning som redan finns i den första.
        $request = $this->requestFor($user);

        $accountUlids = $user->accounts->pluck('ulid')->all();

        // Omslagen räknas på de rader som faktiskt visas — sidan är redan
        // klippt, så en avbockad rad utanför den kostar ingen bild.
        $covers = $this->covers($occurrences);
        $reopenable = $this->reopenable($occurrences);

        return $occurrences
            ->map(fn (ScheduleOccurrence $occurrence): array => [
                ...$this->row($user, $request, $occurrence, $accountUlids, $covers, $reopenable),
                'completed_at' => $occurrence->completed_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * En sida av todo-listan — högst `PER_PAGE` rader, och markörerna till
     * nästa och föregående sida.
     *
     * **Markören bär sin sektion** (ADR-0052 § Konsekvenser). Formen är
     * `d_{due_at}_{ulid}` för en daterad rad och `n_{ulid}` för en odaterad,
     * och den står i querysträngen som `after` eller `before`. Två rader som
     * delar `due_at` — eller saknar den — skiljs av `ulid`, så en sidgräns kan
     * aldrig hamna mitt i ett dött lopp: nästa sida börjar på raden efter den
     * förra sidans sista. Den gamla formen `{due_at}_{ulid}`, utan sektion,
     * läses fortfarande som `d_…`, så en adress som redan är sparad fungerar.
     *
     * **Ett null-`due_at` jämförs aldrig med ett datum.** Frågan byggs som två
     * delar — `due_at IS NOT NULL` och `due_at IS NULL` — och varje jämförelse
     * ligger inuti sin del. Framåt från en daterad markör: daterade rader efter
     * `(due_at, ulid)`, och därefter alla odaterade. Framåt från en odaterad:
     * bara odaterade med större `ulid`. Bakåt spegelvänt: från en odaterad
     * först odaterade med mindre eller lika `ulid`, sedan alla daterade; från
     * en daterad bara daterade. Därför `whereNull()` och `whereNotNull()` runt
     * varje `whereDate()`, som aldrig får ett null att jämföra.
     *
     * **Grupperingen räknas per rad, på den här sidans rader** — `due_at` mot
     * användarens datum och ingenting annat. En sida som börjar mitt i en grupp
     * får därför gruppens rubrik en gång till, och en rad hamnar i samma grupp
     * vilken sida den än står på. Klienten räknar aldrig en grupp själv, och
     * servern minns ingen föregående sida: det finns inget att minnas, för
     * gruppen följer av raden.
     *
     * **Frågekostnaden är konstant** (Beslut 8). Sidan hämtar `PER_PAGE + 1`
     * rader i EN fråga, och den extra raden är svaret på "finns det mer" — den
     * visas aldrig. Omfånget, de ivriga laddningarna och `can`-flaggorna
     * kostar vad de kostade för hela listan, oavsett hur många rader sidan bär.
     *
     * Bär adressen båda markörerna vinner `before`: den är inklusiv och pekar
     * på en rad som finns, och en sida som slutar där är alltid ett svar.
     * Går markören inte att läsa alls förbigås den — en klistrad adress ska ge
     * första sidan, inte ett fel.
     *
     * **`$list` är GTD-filtret** (M26 · issue 237, Beslut 1 och 2): ett av
     * `LISTS`, eller `null` för *Active*. De fyra listorna och *Calendar*
     * filtrerar raderna i datumgrupperna precis som `handle()`. *Done* är en
     * EGEN väg: raden har en annan form, nycklarna är `completed_at` i
     * stället för `due_at`, och sidan bläddras av `completedPage()`. Den
     * här metoden lämnar då `groups` tomma och lägger raderna i `completed`.
     * Markören bär inte listan (Beslut 2) — den står i adressen bredvid.
     *
     * **Växeln `show_upcoming_tasks` gäller bara *Active*** (M30 · issue 270,
     * Tonys beslut 2026-10-09): bara `$list === null` följer användarens växel,
     * och varje annan flik skickar `false` och släpper den, så *Inbox*, *Next*,
     * *Waiting*, *In progress*, *Calendar* och *Someday* visar HELA sitt urval
     * oavsett datum. Fyndet var att flikarna förr följde växeln medan panelen
     * *Lists* inte gjorde det: med växeln av var *In progress* tom fast panelen
     * sa ett, för den påbörjade uppgiften hade ett framtida datum. Beslutet
     * rör bara `page()` — containerns uppgiftsflik släppte växeln redan (issue
     * 719), och dashboarden och API:et går genom `handle()` och är oförändrade.
     *
     * **Filtren läses ur samma request som markörerna** (M28 · issue 782):
     * `container`, `gtd`, `status` och `sort`, normaliserade av
     * `normalizeGtd()` med flera så att ett okänt värde blir inget värde. De
     * följer med tillbaka i `filters` — normaliserade, så att kontrollern kan
     * bygga nästa sidas adress ur dem utan att tolka dem en gång till — och
     * `containers` bär menyens alternativ (Beslut 5). Filtret som fliken redan
     * bestämmer står som `null` i `filters`: det tillämpades inte, och det ska
     * varken ritas eller följa med i nästa länk.
     *
     * @return array{
     *     groups: array<string, list<array<string, mixed>>>,
     *     completed: list<array<string, mixed>>,
     *     list: string|null,
     *     hasContainers: bool,
     *     filters: array{container: string|null, gtd: string|null, status: string|null, assignee: string|null, sort: string},
     *     containers: list<array{ulid: string, name: string}>,
     *     previous: string|null,
     *     next: string|null
     * }
     */
    public function page(User $user, Request $request, ?string $list = null): array
    {
        $list = $this->normalizeList($list);

        $accountIds = $user->accounts->pluck('id')->values()->all();

        // Containrarna användaren når, i EN fråga (Beslut 8) — underlaget för
        // `hasContainers` OCH för filterradens meny (Beslut 5). Inboxen är
        // åtkomlig men inte ett VAL (Beslut 1): den har sin egen flik, och
        // `isInbox()` tar bort den ur menyn utan att ta bort den ur urvalet.
        $containers = NameOrder::orderBy(Container::query()->accessibleBy($user, $accountIds)->whereNotIn('container.id', $this->dormantIds($user)), $user, 'name')
            ->get();

        $options = $containers
            ->reject(fn (Container $container): bool => $container->isInbox())
            ->map(fn (Container $container): array => ['ulid' => $container->ulid, 'name' => $container->name])
            ->values()
            ->all();

        // Filtren (Beslut 1 och 2). List- och statusfiltret ignoreras på de
        // flikar som redan bestämmer samma sak — fliken vinner, och det som
        // står kvar i adressen ritas inte och följer inte med i nästa länk.
        $container = $this->normalizeContainer($request->query(self::FILTER_CONTAINER));

        $gtd = $this->acceptsGtd($list)
            ? $this->normalizeGtd($request->query(self::FILTER_GTD))
            : null;

        $status = $this->acceptsStatus($list)
            ? $this->normalizeStatus($request->query(self::FILTER_STATUS))
            : null;

        $assignee = $this->normalizeAssignee($request->query(self::FILTER_ASSIGNEE));

        $sort = $this->normalizeSort($request->query(self::FILTER_SORT));

        $filters = [
            self::FILTER_CONTAINER => $container,
            self::FILTER_GTD => $gtd,
            self::FILTER_STATUS => $status,
            self::FILTER_ASSIGNEE => $assignee,
            self::FILTER_SORT => $sort,
        ];

        // *Done* går sin egen väg (Beslut 1): frågan är en annan och raden
        // bär `completed_at`. Grupperna lämnas tomma, så vyn ritar `completed`
        // i stället för datumgrupperna.
        if ($list === self::LIST_DONE) {
            // Ansvarigfiltret gäller även de avbockade: det står i `filters`
            // och ska därför tillämpas, precis som containerfiltret
            // ([[ADR-0123 Ansvarig för en uppgift]] § 11).
            $done = $this->completed(
                $user,
                $request,
                containerUlid: $container,
                sort: $sort,
                assignee: $assignee,
            );

            return [
                'groups' => $this->emptyGroups($sort === self::SORT_DUE_DESC),
                'completed' => $done['rows'],
                'list' => $list,
                'hasContainers' => $containers->isNotEmpty(),
                'filters' => $filters,
                'containers' => $options,
                'previous' => $done['previous'],
                'next' => $done['next'],
            ];
        }

        $before = $this->cursor($request->query(self::CURSOR_BEFORE));
        $after = $this->cursor($request->query(self::CURSOR_AFTER));

        // Baklänges när `before` styr: raden markören pekar på är sidans sista,
        // och frågan hämtar de femtio som slutar där.
        $backwards = $before !== null;

        // Fallande ordning vänder på den daterade sektionen (Beslut 3).
        // Sektionen själv står kvar: en rad utan datum ligger sist i båda
        // riktningarna.
        $descending = $sort === self::SORT_DUE_DESC;

        // Växeln gäller BARA *Active* (M30 · issue 270, Tonys beslut
        // 2026-10-09): `$list === null` är *Active* och följer användarens
        // växel genom `null`, medan varje annan flik skickar `false` och
        // släpper den — fliken visar hela sitt urval oavsett datum, samma svar
        // som containerns uppgiftsflik ger (issue 719). `false` bär dessutom
        // *No date* med sig (ADR-0052 § 4). Växeln rör inte markören:
        // sidgränsen är `(due_at, ulid)` över de rader frågan bär, och en
        // avgränsning mot dagens datum flyttar varken nycklarna eller deras
        // ordning (issue 134, issue 123). Filtren är villkor ovanpå urvalet,
        // precis som containerns avgränsning (Beslut 1): åtkomsten formuleras
        // alltjämt i `scopeTodoFor()`, aldrig här.
        $query = $this->occurrences($user, $accountIds, $list === null ? null : false, list: $list, gtd: $gtd, status: $status, containerUlid: $container, assignee: $assignee);

        // `whereDate()` och inte en rå kolumnjämförelse, av samma skäl som
        // `scopeTodoFor()` väljer det: `due_at` är en DATE-kolumn, men värdet
        // lagras med en tidsdel — `2026-06-15 00:00:00`. MariaDB klipper den
        // till kolumnens typ, sqlite gör det inte, så `due_at > '2026-06-15'`
        // hade räknat in samma dag i sviten och inte i drift. Varje jämförelse
        // står inuti sin sektion, så `whereDate()` aldrig får ett null.
        //
        // Jämförelserna är skrivna i STIGANDE riktning; `$descending` byter
        // tecken på dem. Den odaterade sektionens `ulid` följer samma vändning,
        // för sektionen är en lista som alla andra.
        if ($before !== null) {
            $query->where(function (Builder $query) use ($before, $descending): void {
                if ($before['due_at'] === null) {
                    // Bakåt från en odaterad rad: de odaterade före och med
                    // markören, och därefter alla daterade.
                    $query->where(fn (Builder $query) => $query
                        ->whereNull('due_at')
                        ->where('ulid', $descending ? '>=' : '<=', $before['ulid']))
                        ->orWhereNotNull('due_at');

                    return;
                }

                // Bakåt från en daterad rad: bara daterade, före och med
                // markören.
                $query->whereNotNull('due_at')
                    ->where(fn (Builder $query) => $query
                        ->whereDate('due_at', $descending ? '>' : '<', $before['due_at'])
                        ->orWhere(fn (Builder $query) => $query
                            ->whereDate('due_at', '=', $before['due_at'])
                            ->where('ulid', $descending ? '>=' : '<=', $before['ulid'])));
            });
        } elseif ($after !== null) {
            $query->where(function (Builder $query) use ($after, $descending): void {
                if ($after['due_at'] === null) {
                    // Framåt från en odaterad rad: bara odaterade med större
                    // `ulid`.
                    $query->whereNull('due_at')->where('ulid', $descending ? '<' : '>', $after['ulid']);

                    return;
                }

                // Framåt från en daterad rad: daterade efter markören, och
                // därefter alla odaterade.
                $query->where(fn (Builder $query) => $query
                    ->whereNotNull('due_at')
                    ->where(fn (Builder $query) => $query
                        ->whereDate('due_at', $descending ? '<' : '>', $after['due_at'])
                        ->orWhere(fn (Builder $query) => $query
                            ->whereDate('due_at', '=', $after['due_at'])
                            ->where('ulid', $descending ? '<' : '>', $after['ulid']))))
                    ->orWhereNull('due_at');
            });
        }

        // Den visade ordningen är sorteringens, och frågan vänder på den när
        // `before` styr: den sida som SLUTAR på markören är den föregående, så
        // de närmaste raderna hämtas först och vänds efteråt.
        $order = $backwards !== $descending ? 'desc' : 'asc';

        $occurrences = $query
            // Första nyckeln är sektionen: daterade före odaterade framåt,
            // odaterade före daterade bakåt. Utan den sätter både MySQL och
            // sqlite null först.
            ->orderByRaw('due_at IS NULL'.($backwards ? ' desc' : ''))
            ->orderBy('due_at', $order)
            ->orderBy('ulid', $order)
            ->limit(self::PER_PAGE + 1)
            ->get();

        // Den extra raden är bara till för det här svaret. Bakåt ligger den
        // först i svaret och är raden före sidan; framåt ligger den sist och är
        // raden efter den.
        $hasMore = $occurrences->count() > self::PER_PAGE;

        $page = $occurrences->take(self::PER_PAGE);

        if ($backwards) {
            $page = $page->reverse()->values();
        }

        return [
            ...$this->present($user, $request, $page, $descending),
            // Den aktiva vägen bär ingen avbockad rad: *Done* är en egen flik
            // och en egen väg (Beslut 1).
            'completed' => [],
            'list' => $list,
            'hasContainers' => $containers->isNotEmpty(),
            'filters' => $filters,
            'containers' => $options,
            // Föregående sida slutar på raden före den här sidans första rad.
            // Framåt är det markören vi kom in med; bakåt är det den
            // femtioförsta raden, den vi hämtade men inte visar.
            'previous' => $backwards
                ? ($hasMore ? $this->mark($occurrences->last()) : null)
                : ($after === null ? null : $this->cursorString($after)),
            // Nästa sida börjar efter den här sidans sista rad. Bakåt är det
            // markören vi kom in med — den ÄR sidans sista rad.
            'next' => $before !== null
                ? $this->cursorString($before)
                : ($hasMore ? $this->mark($page->last()) : null),
        ];
    }

    /**
     * Förekomstfrågan: urvalet, de ivriga laddningarna och den ordning
     * markören vilar på. Ordningen ställs av anroparen, för sidan vänder på
     * den.
     *
     * **Växeln lägger på ett villkor och inget `where`** (issue 134): är
     * `$onlyCurrent` sann begränsas frågan av
     * `ScheduleOccurrence::scopeDueTodayOrEarlier()`, bredvid `scopeTodoFor`
     * i modellen. Den här klassen formulerar fortfarande inget eget `where` —
     * den väljer bara om modellens villkor ska gälla.
     *
     * **`$onlyCurrent` är trevärt sedan `no_date` kom** (ADR-0052 § 4):
     * `null` — förvalet — följer användarens växel, och växeln AV bär
     * *No date* med sig; `true` är räknarnas fråga och lägger dessutom på
     * `whereNotNull('due_at')`, så att en rad utan datum aldrig räknas i
     * *Tasks due*; `false` släpper växeln helt (containerns uppgiftsflik).
     * Att `true` och "växeln AV" inte längre är samma fråga är hela poängen:
     * de visar samma daterade rader men bara växeln bär den odaterade.
     *
     * **`$container` är containerns avgränsning** (issue 172): satt läggs
     * `schedule.item.container_id` på, samma väg till containern som
     * `scopeTodoFor()` själv går — och samma villkor som översiktens
     * uppgiftsbricka alltid ställt. Osatt är frågan användarens, över alla
     * containrar. Ingen tredje gren och ingen egen fråga: avgränsningen är ett
     * villkor ovanpå urvalet, inte ett urval bredvid det.
     *
     * **`$containerUlid` är filterradens container** (M28 · issue 782), ett
     * ULID ur adressen i stället för en modell. Formen avgör och uppslaget
     * sker genom relationen: ett ULID som inte matchar någon container ger en
     * TOM lista, i stället för att filtret faller bort och listan blir hel —
     * "finns inte" och "finns men inte din" ska svara lika, annars avslöjar
     * svaret om en container finns hos någon annan.
     *
     * **`$maintenanceOnly` är underhållsfiltret** (issue 174 § Beslut 4):
     * schemats `recurrence_type` ska vara `fixed` eller `interval`, alltså
     * `Schedule::RECURRENCE_TYPES` utom `none` — listan HÄRLEDS ur modellens
     * konstant och skrivs inte av här, så en fjärde återkommandetyp följer
     * med automatiskt. Villkoret ligger på `schedule` och inte på raden:
     * återkommandetypen är schemats, och förekomsten ärver den.
     *
     * **`$list` är filtret** (M26 · issue 237, Beslut 1 och 2; M27 · issue
     * 244). De tre lagrade listorna går genom modellens `inGtdList()`, och de
     * tre härledda vyerna formulerar sina egna villkor: *Inbox* är
     * användarens inbox-item, *In progress* är `status = in_progress`, och
     * *Calendar* är `whereNotNull('due_at')` (ADR-0052 § 1 och ADR-0054 § 5).
     * `null` och ett okänt värde lämnar frågan orörd: *Done* kommer aldrig
     * hit, för den har sin egen fråga och sin egen radform.
     *
     * **`$gtd` och `$status` är filterradens villkor** (M28 · issue 782,
     * Beslut 1). De är normaliserade av anroparen och läggs på som de är: den
     * lagrade listan genom modellens `inGtdList()`, statusen som en jämförelse
     * mot kolumnen. `$list` och `$gtd` kan alltså bära samma värde samtidigt —
     * fliken *Next* OCH filtret `gtd=next` — och det är rätt: fliken bestämmer
     * vad som gäller, och `acceptsGtd()` ser till att de aldrig pekar olika.
     *
     * @param  list<int>  $accountIds
     * @return Builder<ScheduleOccurrence>
     */
    private function occurrences(
        User $user,
        array $accountIds,
        ?bool $onlyCurrent,
        ?Container $container = null,
        bool $maintenanceOnly = false,
        ?string $list = null,
        ?string $gtd = null,
        ?string $status = null,
        ?string $containerUlid = null,
        ?string $assignee = null,
    ): Builder {
        $query = ScheduleOccurrence::query()
            ->todoFor($user, $accountIds)
            ->with(['schedule.assignee', 'schedule.item.category', 'schedule.item.container.account']);

        // En vilande container syns inte i någon sammanställning, inte heller
        // i sin egen (ADR-0138 § 5). Filtret sitter här och inte i
        // `scopeTodoFor()`: påminnelsegeneratorn ska fortfarande hitta
        // förekomsterna och skapa notisen tyst (§ 8).
        ExcludeDormantOccurrences::apply($query, $this->dormantIds($user));

        if ($list !== null && in_array($list, ScheduleOccurrence::GTD_LISTS, true)) {
            $query->inGtdList($list);
        } elseif ($list === self::LIST_INBOX) {
            // *Inbox* är en plats (ADR-0054 § 5): förekomster vars schema
            // ligger på användarens inbox-item. Uppslaget SKAPAR ingenting —
            // att läsa vyn ska inte skapa en inbox — och utan en inbox finns
            // inget item att peka på: vyn är tom.
            $inboxItemId = $this->inboxItemId($user);

            if ($inboxItemId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('schedule', fn (Builder $query) => $query->where('item_id', $inboxItemId));
            }
        } elseif ($list === self::LIST_IN_PROGRESS) {
            // *In progress* är statusen, inte listan (ADR-0052 § 1): en
            // förekomst kan stå i *Next* och *In progress* samtidigt.
            $query->where('status', ScheduleOccurrence::STATUS_IN_PROGRESS);
        } elseif ($list === self::LIST_CALENDAR) {
            $query->whereNotNull('due_at');
        }

        // `true` är räknarnas fråga: försenat plus i dag, och aldrig en rad
        // utan datum (ADR-0052 § 4). `null` — följ användarens växel — och
        // `false` bär raden utan datum, i *No date*.
        if ($onlyCurrent === true) {
            $query->whereNotNull('due_at');
        }

        if ($onlyCurrent ?? $this->onlyCurrent($user)) {
            $query->dueTodayOrEarlier($user);
        }

        if ($container !== null) {
            $query->whereHas('schedule.item', fn (Builder $query) => $query->where('container_id', $container->id));
        }

        // Filterradens container (M28 · issue 782) är ett ULID ur adressen och
        // inte en modell: formen avgör, och en container som inte finns ger en
        // TOM lista i stället för att filtret faller bort. Uppslagningen sker
        // genom relationen, så en mjukraderad container (SoftDeletes' globala
        // scope) matchar aldrig heller — och åtkomsten står alltjämt i
        // `scopeTodoFor()` och ingen annanstans.
        if ($containerUlid !== null) {
            $query->whereHas('schedule.item.container', fn (Builder $query) => $query->where('ulid', $containerUlid));
        }

        // `$gtd` och `$status` är filterradens två villkor (M28 · issue 782,
        // Beslut 1). De är redan prövade mot sina värden av anroparen
        // (`normalizeGtd()`/`normalizeStatus()`), så de läggs på som de är:
        // `inGtdList()` kastar på ett värde kolumnen inte kan bära, och en
        // tyst tom lista hade sett ut som ett svar.
        //
        // Containern ovan är samma sorts villkor och går samma väg — filtret
        // är ett `where` ovanpå urvalet, aldrig ett urval bredvid det.
        if ($gtd !== null) {
            $query->inGtdList($gtd);
        }

        if ($status !== null) {
            $query->where('status', $status);
        }

        // Ansvarigfiltret ([[ADR-0123 Ansvarig för en uppgift]] § 11) är
        // samma sorts villkor som containern, listan och statusen: ett
        // `where` ovanpå urvalet, aldrig ett urval bredvid det. Värdet är
        // redan prövat av `normalizeAssignee()`.
        $this->applyAssigneeFilter($query, $assignee, $user);

        if ($maintenanceOnly) {
            $query->whereHas('schedule', fn (Builder $query) => $query->whereIn(
                'recurrence_type',
                $this->maintenanceTypes(),
            ));
        }

        return $query;
    }

    /**
     * Användarens inbox-item, eller null när hon inte har någon (M27 · issue
     * 244).
     *
     * **Uppslaget SKAPAR ingenting.** Att läsa vyn *Inbox* ska inte skapa en
     * inbox — till skillnad från de handlingar som faktiskt lägger något där
     * (App\Actions\Inbox\ResolveInbox, som skapar containern och itemet).
     * Frågan är därför två läsningar i stället för ett anrop till ResolveInbox:
     * containern på `inbox_user_id` — samma nyckel som ResolveInbox använder
     * (ADR-0054 § 1) — och containerns första item, samma ordning som
     * ResolveInbox::itemFor().
     */
    private function inboxItemId(User $user): ?int
    {
        $containerId = Container::query()->where('inbox_user_id', $user->id)->value('id');

        if ($containerId === null) {
            return null;
        }

        return Item::query()->where('container_id', $containerId)->orderBy('id')->value('id');
    }

    /**
     * Frågan bakom *Done* (issue 174 § Beslut 3, M26 · issue 237): de stängda
     * förekomsterna, nyast först. Ordningen ställs av anroparen — sidan vänder
     * på den baklänges, samma skäl som i `occurrences()`.
     *
     * **Omfånget är inte `scopeTodoFor()`.** Det scopet svarar på "vad ska
     * jag göra?" och kräver aktiv (`open` eller `in_progress`), ett aktivt
     * schema och inga öppna
     * beroenden — villkor som alla är fel fråga om en rad som redan är gjord.
     * Det som GÄLLER
     * därifrån är åtkomsten, och den formuleras här på samma sätt som i
     * `scopeTodoFor()`: containrarna användaren når och hennes item-omfång, i
     * EN fråga. Ett `scopeTodoFor()` med `status` utbytt hade varit en fjärde
     * gren i modellen för en fråga som bara de här ytorna ställer.
     *
     * **`$container` osatt är alla containrar användaren når** (M26 · issue
     * 237, Beslut 1): *Done* på `/tasks` är samma fråga som på containern,
     * utan avgränsningen — och samma omfång, så en gäst med en itemgrant ser
     * sina avbockade och inga andras.
     *
     * **`$containerUlid` är filterradens container** (M28 · issue 782): den
     * slås upp utan åtkomstprövning, för scopet nedan är det enda som avgör
     * vad användaren når. Ett ULID utan container bakom ger en tom
     * `$containerIds` och därmed en tom lista — samma svar som en container
     * användaren inte når, så svaret avslöjar inte om containern finns.
     *
     * **Statusen prövas och är `completed`** (arkitektsvar på issue 174):
     * `skipped` är en egen status och hör i historiken, inte under *Done*
     * — se `completedForContainer()`.
     *
     * **Omfånget löses på den `scoped`-bundna instansen.** Den är samma
     * instans som `ItemPolicy` frågar per rad när `can`-flaggan räknas, så
     * upplösningen härvärmer memon i stället för att bli en andra — en
     * upplösning per container, inte en per rad (issue 70 § Beslut 2).
     *
     * **`$assignee` är filterradens ansvarige** ([[ADR-0123 Ansvarig för en
     * uppgift]] § 11): samma `applyAssigneeFilter()` som de öppna raderna
     * använder, så `me` och `none` betyder samma sak på *Done* som på
     * *Active*.
     *
     * @return Builder<ScheduleOccurrence>
     */
    private function completedOccurrences(
        User $user,
        ?Container $container,
        bool $maintenanceOnly,
        ?string $containerUlid = null,
        ?string $assignee = null,
    ): Builder {
        $accountIds = $user->accounts->pluck('id')->values()->all();

        // `$containerUlid` är filterradens container (M28 · issue 782) och
        // slås upp på FORMEN, utan åtkomstprövning: scopet nedan avgör vad
        // användaren når, och ett ULID utan container bakom ger en tom
        // `$containerIds` — alltså en tom lista, inte hela listan.
        $containerIds = match (true) {
            $container !== null => [$container->id],
            $containerUlid !== null => Container::query()->where('ulid', $containerUlid)->pluck('id')->all(),
            default => Container::query()->accessibleBy($user, $accountIds)->pluck('id')->all(),
        };

        // Vilande containrar är med i ingen sammanställning, inte ens sin egen
        // (ADR-0138 § 5).
        $containerIds = array_values(array_diff($containerIds, $this->dormantIds($user)));

        $scopes = $this->resolveItemScope->forContainers($user, $containerIds);

        $unrestrictedContainers = [];
        $scopedItemIds = [];

        foreach ($scopes as $containerId => $scope) {
            if ($scope->isUnrestricted()) {
                $unrestrictedContainers[] = $containerId;

                continue;
            }

            $scopedItemIds = array_merge($scopedItemIds, $scope->itemIds() ?? []);
        }

        $query = ScheduleOccurrence::query()
            ->where('status', ScheduleOccurrence::STATUS_COMPLETED)
            ->with(['schedule.assignee', 'schedule.item.category', 'schedule.item.container.account'])
            ->whereHas('schedule', function (Builder $query) use ($unrestrictedContainers, $scopedItemIds, $maintenanceOnly): void {
                // Det begränsade omfånget är en `whereIn` mot itemens
                // löpnummer — och en TOM lista betyder "når ingenting", aldrig
                // "når allt" (ItemScope). Ett obegränsat omfång lägger
                // container-id:t i den första grenen i stället för att
                // materialisera varje item i containern.
                $query->whereHas('item', function (Builder $query) use ($unrestrictedContainers, $scopedItemIds): void {
                    $query->whereIn('item.container_id', $unrestrictedContainers)
                        ->orWhereIn('item.id', $scopedItemIds);
                });

                if ($maintenanceOnly) {
                    $query->whereIn('recurrence_type', $this->maintenanceTypes());
                }
            });

        // Samma villkor som de öppna raderna ([[ADR-0123 Ansvarig för en
        // uppgift]] § 11): den som valt `assignee` på *Done* ska få de
        // avbockade som matchar, inte alla.
        $this->applyAssigneeFilter($query, $assignee, $user);

        return $query;
    }

    /**
     * Användarens vilande containrar, också de delade (ADR-0138 § 6).
     *
     * @return list<int>
     */
    private function dormantIds(User $user): array
    {
        return app(DormantContainers::class)->idsForUser($user);
    }

    /**
     * Underhållets återkommandetyper (issue 174 § Beslut 4) — `fixed` och
     * `interval`, alltså `Schedule::RECURRENCE_TYPES` utom `none`.
     *
     * Härlett och inte avskrivet: `none` är en återkommandetyp som betyder
     * "ingen återkomst", och den dag modellen får en femte typ ska filtret
     * följa med utan att någon kommer ihåg den här raden.
     *
     * @return list<string>
     */
    private function maintenanceTypes(): array
    {
        return array_values(array_diff(Schedule::RECURRENCE_TYPES, ['none']));
    }

    /**
     * En request som bär användaren och ingenting annat — för
     * `completedForContainer()`, vars signatur inte har någon (Beslut 3).
     *
     * `TodoEntryResource` frågar requesten efter den inloggade, och svaret
     * avgör `overdue` och `upcoming` (issue 133). Att bygga en request i
     * stället för att kräva en av anroparen är inte en genväg runt regeln: det
     * är samma användare, given i den första parametern, och den dag resursen
     * behöver något MER av requesten faller det här på att den som bygger den
     * inte har något mer att ge.
     */
    private function requestFor(User $user): Request
    {
        $request = Request::create('/');
        $request->setUserResolver(fn (): User => $user);

        return $request;
    }

    /**
     * De fem grupperna, tomma, i ritningsordning (ADR-0052 § 3).
     *
     * `present()` fyller dem; `page()` och `forContainer()` lämnar dem tomma
     * när *Done* valts, så att vyns loop över `groups` ritar ingenting och
     * `completed` ritar listan i stället. Att returnera en tom array i
     * stället för samma fem nycklar hade tvingat vyn att pröva formen.
     *
     * **Ordningen är sorteringens** (M28 · issue 782, Beslut 3): grupperna
     * följer raderna, så en fallande lista ritar *Upcoming* först. *No date*
     * ligger sist i BÅDA riktningarna — en rad utan datum har inget datum att
     * vända på, och den gruppen är listans sista oavsett åt vilket håll de
     * daterade raderna pekar. Nycklarna är desamma; bara ordningen skiljer.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function emptyGroups(bool $descending = false): array
    {
        if ($descending) {
            return [
                self::GROUP_UPCOMING => [],
                self::GROUP_THIS_WEEK => [],
                self::GROUP_TODAY => [],
                self::GROUP_OVERDUE => [],
                self::GROUP_NO_DATE => [],
            ];
        }

        return [
            self::GROUP_OVERDUE => [],
            self::GROUP_TODAY => [],
            self::GROUP_THIS_WEEK => [],
            self::GROUP_UPCOMING => [],
            self::GROUP_NO_DATE => [],
        ];
    }

    /**
     * `?list=`-värdet, eller `null` för *Active* (M26 · issue 237,
     * Beslut 1).
     *
     * **Ett okänt värde behandlas som inget värde** (Beslut 1): filtret kommer
     * ur ett adressfält någon klistrat i, och *Active* är det ärliga svaret på
     * en adress som inte pekar ut en lista — ett 404 eller en tom tavla hade
     * varit ett svar på fel fråga. Kontrollerna skickar värdet vidare orörd
     * och tolkar det inte (Beslut 2); tolkningen bor här.
     */
    private function normalizeList(?string $list): ?string
    {
        return $list !== null && in_array($list, self::LISTS, true) ? $list : null;
    }

    /**
     * Containerfiltret ur adressen, som ett ULID (M28 · issue 782, Beslut 1).
     *
     * **Formen avgör, inte uppslaget.** Ett syntaktiskt giltigt ULID är alltid
     * ett filter: containern kan finnas och vara nåbar, finnas men vara
     * onåbar, vara mjukraderad eller inte finnas alls — och alla fallen utom
     * det första ger en TOM lista. Urvalet går genom `scopeTodoFor()` och
     * ingen annanstans, så åtkomsten formuleras på ett ställe. Att i stället
     * slå upp containern hade svarat olika för "finns men inte din" (tom
     * lista) och "finns inte" (hela listan), och det svaret avslöjar om en
     * container finns hos någon annan. Uppslaget behövs inte heller: en
     * container som inte finns är för användaren samma sak som en hon inte
     * når.
     *
     * **Bara ett värde som inte är ett ULID ignoreras** — det är vad "ett
     * okänt värde ignoreras" betyder för den här parametern, och samma regel
     * som `normalizeList()`: en klistrad adress ska ge listan och inte ett
     * fel. Väljaren hittar då inget matchande alternativ och visar *All
     * containers*, medan *Clear filters* ritas eftersom parametern är satt —
     * så användaren kan ta sig ur läget.
     *
     * `listable()` läggs INTE på här: den egna inboxen ÄR en container
     * användaren når, och `?container=<inboxens ulid>` är samma svar som
     * fliken *Inbox*. Scopet hör till menyerna, som inte ska erbjuda den
     * (Beslut 5), och inte till tolkningen av ett värde någon redan skickat.
     */
    private function normalizeContainer(mixed $value): ?string
    {
        return is_string($value) && Str::isUlid($value) ? $value : null;
    }

    /**
     * Listfiltret ur adressen (M28 · issue 782, Beslut 1): en av de TRE
     * lagrade listorna, eller `null`.
     *
     * *Inbox*, *Calendar*, *In progress* och *Done* är härledda vyer och inte
     * värden i `gtd_list` — de har egna flikar, och en `gtd=inbox` hade varit
     * en andra väg till samma lista.
     */
    private function normalizeGtd(mixed $value): ?string
    {
        return is_string($value) && in_array($value, ScheduleOccurrence::GTD_LISTS, true) ? $value : null;
    }

    /**
     * Statusfiltret ur adressen (M28 · issue 782, Beslut 1): `open` eller
     * `in_progress`. `ACTIVE_STATUSES` är listans två värden och skrivs inte av
     * här — en status som inte är aktiv har ingen flik att filtrera.
     */
    private function normalizeStatus(mixed $value): ?string
    {
        return is_string($value) && in_array($value, ScheduleOccurrence::ACTIVE_STATUSES, true) ? $value : null;
    }

    /**
     * Ansvarigfiltret ur adressen ([[ADR-0123 Ansvarig för en uppgift]]
     * § 11): `me`, `none` eller `null`. Normaliseringen följer
     * `normalizeStatus()` — ett okänt värde blir `null` och tillämpas inte,
     * så en klistrad adress ger listan och inte ett fel.
     *
     * Publik därför att `GET /api/todo` ställer samma fråga som `/tasks` och
     * ska tolka värdet på samma sätt, utan en andra formulering av det.
     */
    public function normalizeAssignee(mixed $value): ?string
    {
        return is_string($value) && in_array($value, [self::ASSIGNEE_ME, self::ASSIGNEE_NONE], true) ? $value : null;
    }

    /**
     * Lägger ansvarigfiltret på en fråga — den ENDA formuleringen.
     *
     * **`me`** är schemats `assignee_user_id = inloggad användare` (§ 11), och
     * **`none`** är `IS NULL`. Ansvarig sitter på schemat (§ 2), så villkoret
     * går genom relationen och aldrig mot en kolumn på förekomsten.
     * `null` lägger ingenting på — filtret tillämpades inte.
     *
     * Publik av samma skäl som `normalizeAssignee()`: `/api/todo` anropar
     * den, så webbens lista och API:et inte kan formulera `me` olika.
     *
     * @param  Builder<ScheduleOccurrence>  $query
     */
    public function applyAssigneeFilter(Builder $query, ?string $assignee, User $user): void
    {
        if ($assignee === self::ASSIGNEE_ME) {
            $query->whereHas('schedule', fn (Builder $query) => $query->where('assignee_user_id', $user->id));
        } elseif ($assignee === self::ASSIGNEE_NONE) {
            $query->whereHas('schedule', fn (Builder $query) => $query->whereNull('assignee_user_id'));
        }
    }

    /**
     * Sorteringen ur adressen (M28 · issue 782, Beslut 1), med `due_asc` som
     * förval. Ett okänt värde blir förvalet, för frågan är bara vilken av de
     * två ordningarna som gäller — det finns ingen tredje att falla tillbaka
     * på och inget att ignorera.
     */
    private function normalizeSort(mixed $value): string
    {
        return $value === self::SORT_DUE_DESC ? self::SORT_DUE_DESC : self::SORT_DUE_ASC;
    }

    /**
     * Bestämmer fliken listfiltret? (Beslut 2.)
     *
     * *Inbox*, *Next*, *Waiting* och *Someday* ritar ingen listväljare: fliken
     * ÄR listan, och två val för samma sak hade kunnat peka olika. Övriga
     * flikar — *Active*, *Calendar* och *In progress* — bär filtret.
     * *Done* står utanför av ett annat skäl: dess rader kommer ur en egen
     * fråga utan `gtd_list` (se `completed()`).
     */
    private function acceptsGtd(?string $list): bool
    {
        return $list === null || $list === self::LIST_CALENDAR || $list === self::LIST_IN_PROGRESS;
    }

    /**
     * Bestämmer fliken statusfiltret? (Beslut 2.)
     *
     * *In progress* ÄR statusen och *Done* är dess motsats; på dem hade
     * väljaren varit en andra sanning om samma sak.
     */
    private function acceptsStatus(?string $list): bool
    {
        return $list !== self::LIST_IN_PROGRESS && $list !== self::LIST_DONE;
    }

    /**
     * Användarens växel, som ett svar på "bara det aktuella nu?" —
     * `show_upcoming_tasks` sann betyder "visa även framtida", alltså att
     * inget villkor läggs på (issue 134). Läsningen bor här så att `handle()`,
     * `page()` och `Api\TodoController::index()` svarar likadant på samma
     * kolumn: API:et följer webben (M24 · issue 701), och växeln läses på ETT
     * ställe i stället för en gång per yta.
     */
    public function onlyCurrent(User $user): bool
    {
        return ! $user->show_upcoming_tasks;
    }

    /**
     * Omslagen för förekomsternas items, nycklade på item-`id` (M24 · issue
     * 229, Beslut 2).
     *
     * **Samma form som `/containers/{container}/items` bär**, och den kommer
     * ur App\Actions\Item\ResolveItemCover::thumbnails(): regeln och formen
     * bor där och inte i vyn. Här plockas bara de UNIKA itemen ur raderna — en
     * förekomst per item är vanligt, och samma item ska inte frågas två gånger.
     *
     * Ett anrop per LISTA, inte per rad: resultatet skickas till varje
     * `row()`, och `thumbnails()` hämtar bilderna i EN fråga för hela
     * samlingen. Det är samma konstanta frågekostnad som resten av listan
     * vilar på (Beslut 8) — en fråga per rad hade varit den N+1 listan
     * byggdes för att undvika.
     *
     * Publik sedan issue 229: itemets uppgiftsflik
     * (App\Actions\Schedule\ListItemTasks) ritar samma rad och behöver samma
     * omslag, och en egen uppslagning där hade varit en andra sanning om
     * vilken bild ett item bär.
     *
     * @param  Collection<int, ScheduleOccurrence>  $occurrences
     * @return array<int, array{ulid: string, hasThumb: bool}|null> item-`id` → omslaget, eller null
     */
    public function covers(Collection $occurrences): array
    {
        return $this->resolveItemCover->thumbnails(
            $occurrences->pluck('schedule.item')->unique('id')->values(),
        );
    }

    /**
     * Vilka av de avbockade förekomsterna som går att återöppna (issue 1120),
     * nycklat på förekomstens `id`. Regeln är ReopenOccurrence::blocker():
     * ingen senare förekomst i schemat, eller exakt en som är `open`.
     *
     * **EN fråga per sida, inte per rad.** Förekomsterna med högre `id` i
     * sidans scheman hämtas samlat (bara `id`, `schedule_id`, `ulid` och
     * `status`, ingen modell) och grupperas per schema, på samma sätt som
     * `covers()` hämtar omslagen för hela sidan. Flaggan är presentation;
     * rutten prövar samma regel på nytt.
     *
     * @param  Collection<int, ScheduleOccurrence>  $occurrences
     * @return array<int, bool>
     */
    public function reopenable(Collection $occurrences): array
    {
        $completed = $occurrences->where('status', ScheduleOccurrence::STATUS_COMPLETED);

        if ($completed->isEmpty()) {
            return [];
        }

        $later = ScheduleOccurrence::query()
            ->whereIn('schedule_id', $completed->pluck('schedule_id')->unique()->values())
            ->where('id', '>', $completed->min('id'))
            ->orderBy('id')
            ->get(['id', 'schedule_id', 'ulid', 'status'])
            ->groupBy('schedule_id');

        $result = [];

        foreach ($completed as $occurrence) {
            $after = ($later->get($occurrence->schedule_id) ?? collect())
                ->filter(fn (ScheduleOccurrence $other): bool => $other->id > $occurrence->id)
                ->values();

            $result[$occurrence->id] = ReopenOccurrence::blocker($after) === null;
        }

        return $result;
    }

    /**
     * Raderna ur förekomsterna, grupperade och ogrupperade.
     *
     * Grupperingen räknas per rad mot användarens datum (Beslut 3). En sida kan
     * därför börja mitt i en grupp, och rubriken upprepas på nästa sida — den
     * följer av raderna på just den sidan och aldrig av en räknare som minns
     * föregående sida.
     *
     * **`$descending` är gruppordningen** (M28 · issue 782, Beslut 3):
     * nycklarna skapas i den ordning raderna ska ritas, och vyn itererar dem
     * som de kommer. Radernas egen ordning står i frågan — den här metoden
     * lägger dem bara i sina grupper.
     *
     * @param  Collection<int, ScheduleOccurrence>  $occurrences
     * @return array{
     *     groups: array<string, list<array<string, mixed>>>,
     *     rows: list<array<string, mixed>>
     * }
     */
    private function present(User $user, Request $request, Collection $occurrences, bool $descending = false): array
    {
        // Värm omfånget för de containers listan bär, i ETT anrop. `forContainers`
        // med en tom lista ställer inga frågor alls, så en tom todo-vy kostar
        // ingenting extra.
        $this->resolveItemScope->forContainers(
            $user,
            $occurrences->pluck('schedule.item.container.id')->unique()->values()->all(),
        );

        $today = $user->today();
        $accountUlids = $user->accounts->pluck('ulid')->all();

        // Fem nycklar, i ritningsordning (ADR-0052 § 3): *No date* sist bland
        // de öppna, efter *Upcoming* och före *Done*. Vyn itererar `groups`
        // och ritar rubriken för varje icke-tom grupp, så ordningen här ÄR
        // ordningen på sidan.
        $groups = $this->emptyGroups($descending);

        $covers = $this->covers($occurrences);

        $rows = [];

        foreach ($occurrences as $occurrence) {
            $row = $this->row($user, $request, $occurrence, $accountUlids, $covers);

            $groups[$this->group($occurrence->due_at, $today)][] = $row;
            $rows[] = $row;
        }

        return [
            'groups' => $groups,
            'rows' => $rows,
        ];
    }

    /**
     * En rad, färdig för webben — den ENDA formuleringen av den.
     *
     * `present()` ritar de öppna raderna med den, `completedForContainer()`
     * de avbockade; skillnaden mellan de två ytorna är gruppen och
     * tidsstämpeln, och ingen av dem har en egen rad. Två formuleringar av
     * samma rad hade glidit isär, och den ena hade tappat `can`-flaggan —
     * alltså ritat en avbockningsknapp för den som inte får bocka av.
     *
     * **Publik sedan issue 227** (M24): itemets uppgiftsflik bygger samma rad
     * genom App\Actions\Schedule\ListItemTasks, och två formuleringar av samma
     * rad hade glidit isär — den ena hade tappat `can`-flaggan. Ingen egen rad
     * där, alltså.
     *
     * **`$covers` är radens omslag** (M24 · issue 229, Beslut 2), nycklat på
     * item-`id` och räknat EN gång per lista av `covers()`. Det läggs BREDVID
     * resursen som `account` och `can` — ett fält bara webben behöver hör inte
     * inuti `/api`:s svar (Beslut 3). Förvalet `[]` betyder "inget omslag
     * uppslaget", och en rad utan bild bär `cover: null` i stället för att
     * nyckeln saknas, så vyns uppslag är detsamma för alla rader.
     *
     * **`in_inbox` säger att raden ligger i användarens inbox** (M28 · issue
     * 774, [[ADR-0054 Inboxen]] § 1 och § 7). Containern är det enda som
     * avgör — `Container::isInbox()` — och den är redan laddad för raden, så
     * frågekostnaden står still. Fältet läggs BREDVID resursen som
     * `account`, `can` och `cover`: `/api` ändras inte, och vyn ritar platsen
     * *Inbox* i stället för det dolda itemet och den dolda containern.
     *
     * **`category` är itemets kategori som etikett** (M28 · issue 781, Tonys
     * beslut 2026-10-07): `{ name }` när itemet har en, annars `null` — samma
     * form som `cover` bär, och nyckeln finns på varje rad så vyns uppslag är
     * detsamma för alla. Uppgifter får ingen egen tagg- eller kategorimodell;
     * etiketten är itemets kategori och ingenting annat. Kategorin läses ur
     * den ivriga laddningen — inte med ett uppslag per rad — och fältet läggs
     * BREDVID resursen som `account`, `can`, `cover` och `in_inbox`: `/api`
     * ändras inte.
     *
     * **`recurring` väljer radens ikonroll** (M32 · issue 287, [[ADR-0057
     * Ikoner och typsnitt]] § 3): sant för `fixed` och `interval`, falskt för
     * `none` — samma gräns som underhållsfiltret. Flaggan läggs BREDVID
     * resursen som `in_inbox`, så `/api` förblir orörd; den som ritar raden
     * jämför aldrig återkommetypen själv.
     *
     * @param  list<string>  $accountUlids
     * @param  array<int, array{ulid: string, hasThumb: bool}|null>  $covers
     * @param  array<int, bool>  $reopenable  förekomst-`id` → går att återöppna (`reopenable()`)
     * @return array<string, mixed>
     */
    public function row(
        User $user,
        Request $request,
        ScheduleOccurrence $occurrence,
        array $accountUlids,
        array $covers = [],
        array $reopenable = [],
    ): array {
        $item = $occurrence->schedule->item;
        $canUpdate = Gate::forUser($user)->allows('update', $item);

        return [
            // Resursen, med allt den bär, och de fyra nycklarna BREDVID
            // den — samma mönster som App\Http\Controllers\
            // SearchController lägger containern bredvid ItemResource: ett
            // fält som bara webben behöver hör inte inuti `/api`:s svar.
            ...TodoEntryResource::make($occurrence)->resolve($request),
            'account' => $this->account($item->container->account->ulid, $accountUlids),
            'can' => [
                'update' => $canUpdate,
                // Återöppningen (issue 1120): `update`, en avbockad rad och
                // en serie där nästa förekomst är orörd. Alltid false på en
                // öppen rad.
                'reopen' => $canUpdate && ($reopenable[$occurrence->id] ?? false),
                // Flytten (M28 · issue 784, [[ADR-0053 Flytt och kopiering]]
                // § 2 och § 6): `delete` på radens item — samma grind som
                // flytten på uppgiftens sida (issue 243). En flytt tar bort
                // något från källan, och `update` räcker inte där. Rutten
                // prövar samma grind på nytt; flaggan är presentation och
                // ritar radmenyns *Move…*.
                'move' => Gate::forUser($user)->allows('delete', $item),
            ],
            'cover' => $covers[$item->id] ?? null,
            'category' => $item->category === null ? null : ['name' => $item->category->name],
            'in_inbox' => $item->container->isInbox(),
            'recurring' => $occurrence->schedule->recurrence_type !== 'none',
        ];
    }

    /**
     * Markören ur querysträngen, eller null när den saknas eller inte går att
     * läsa. En trasig markör ger första sidan i stället för ett fel: den
     * kommer ur ett adressfält någon klistrat i, och ett 500 hade varit ett
     * svar på fel fråga.
     *
     * Formen är `d_{due_at}_{ulid}` för en daterad rad och `n_{ulid}` för en
     * odaterad (ADR-0052 § Konsekvenser). Understrecket finns inte i någon av
     * delarna: datumet bär bindestreck och ULID:n är Crockfords alfabet. Den
     * gamla formen `{due_at}_{ulid}`, utan sektion, läses som `d_…`, så en
     * adress som redan är sparad fungerar.
     *
     * @return array{due_at: string|null, ulid: string}|null
     */
    private function cursor(mixed $value): ?array
    {
        if (! is_string($value)) {
            return null;
        }

        if (preg_match('/^n_([0-9A-Za-z]{26})$/', $value, $träffar) === 1) {
            return ['due_at' => null, 'ulid' => $träffar[1]];
        }

        if (preg_match('/^(?:d_)?(\d{4}-\d{2}-\d{2})_([0-9A-Za-z]{26})$/', $value, $träffar) === 1) {
            return ['due_at' => $träffar[1], 'ulid' => $träffar[2]];
        }

        return null;
    }

    /**
     * Markören för en rad — daterad eller odaterad (ADR-0052 § Konsekvenser).
     */
    private function mark(ScheduleOccurrence $occurrence): string
    {
        return $this->cursorString([
            'due_at' => $occurrence->due_at?->toDateString(),
            'ulid' => $occurrence->ulid,
        ]);
    }

    /**
     * Markören som den står i querysträngen — `cursor()`:s motpart.
     *
     * @param  array{due_at: string|null, ulid: string}  $cursor
     */
    private function cursorString(array $cursor): string
    {
        return $cursor['due_at'] === null
            ? 'n_'.$cursor['ulid']
            : 'd_'.$cursor['due_at'].'_'.$cursor['ulid'];
    }

    /**
     * Markören för *Done* ur querysträngen (M26 · issue 237, Beslut 1), eller
     * null när den saknas eller inte går att läsa. Formen är
     * `c_{sekunder}_{ulid}`, där sekunderna är `completed_at` som Unix-tid —
     * samma tre delar som `cursor()`, men en EGEN bokstav, för nycklarna är
     * andra och en delad parser hade läst en `due_at` som en `completed_at`.
     *
     * En trasig markör ger första sidan i stället för ett fel, av samma skäl
     * som `cursor()`: den kommer ur ett adressfält någon klistrat i.
     *
     * @return array{seconds: int, ulid: string}|null
     */
    private function completedCursor(mixed $value): ?array
    {
        if (is_string($value) && preg_match('/^c_(\d+)_([0-9A-Za-z]{26})$/', $value, $träffar) === 1) {
            return ['seconds' => (int) $träffar[1], 'ulid' => $träffar[2]];
        }

        return null;
    }

    /**
     * Unix-sekunderna som en datetime-sträng, för jämförelsen mot kolumnen.
     * `completed_at` lagras i UTC utan tidsdel (schemat har sekundprecision),
     * så `toDateTimeString()` är exakt den form kolumnen bär.
     */
    private function completedAt(int $seconds): string
    {
        return Carbon::createFromTimestamp($seconds, 'UTC')->toDateTimeString();
    }

    /**
     * Markören för en avbockad rad — `completedCursor()`:s motpart.
     */
    private function completedMark(ScheduleOccurrence $occurrence): string
    {
        return $this->completedCursorString($occurrence->completed_at->getTimestamp(), $occurrence->ulid);
    }

    /**
     * Markören som den står i querysträngen, `c_{sekunder}_{ulid}`.
     */
    private function completedCursorString(int $seconds, string $ulid): string
    {
        return 'c_'.$seconds.'_'.$ulid;
    }

    /**
     * Radens grupp. Jämförelsen görs mot användarens datum, `User::today()` —
     * den enda klocka som får avgöra vad som är försenat (Beslut 3, issue 135).
     *
     * **Veckan slutar på söndag, oberoende av locale** (M24 · issue 719).
     * `endOfWeek()` utan argument följer Carbons locale, och `en_US` lägger
     * veckoslutet på lördag — därför skrivs `CarbonInterface::SUNDAY` ut.
     * Jämförelsen är `<=`: en rad som förfaller på söndagen hör till veckan,
     * och en rad som förfaller i morgon är den första dagen i den.
     *
     * **Publik sedan issue 227** (M24): `ListItemTasks` grupperar sina rader
     * med samma metod, så en förekomst hamnar i samma grupp på itemets flik som
     * på `/tasks` och containerns flik. En egen jämförelse där hade varit den
     * andra sanningen om var veckan slutar.
     *
     * **`null` är `no_date`** (ADR-0052 § 3): en rad utan `due_at` jämförs
     * aldrig mot ett datum, den har sin egen grupp. Signaturen är därför
     * `?CarbonInterface` — den som bär en rad utan datum ska inte behöva
     * gissa ett datum åt den.
     */
    public function group(?CarbonInterface $dueAt, CarbonInterface $today): string
    {
        if ($dueAt === null) {
            return self::GROUP_NO_DATE;
        }

        if ($dueAt->lessThan($today)) {
            return self::GROUP_OVERDUE;
        }

        if ($dueAt->equalTo($today)) {
            return self::GROUP_TODAY;
        }

        return $dueAt->lessThanOrEqualTo($today->copy()->endOfWeek(CarbonInterface::SUNDAY))
            ? self::GROUP_THIS_WEEK
            : self::GROUP_UPCOMING;
    }

    /**
     * Kontot avbockningen tillskrivs om användaren klickar direkt i listan:
     * containerns ägarkonto när hon är medlem i det, annars hennes första konto —
     * 63b § Beslut 4, samma förval som formuläret på schemats sida.
     *
     * @param  list<string>  $accountUlids
     */
    private function account(string $containerAccountUlid, array $accountUlids): ?string
    {
        return in_array($containerAccountUlid, $accountUlids, true)
            ? $containerAccountUlid
            : ($accountUlids[0] ?? null);
    }
}
