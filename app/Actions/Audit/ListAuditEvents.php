<?php

namespace App\Actions\Audit;

use App\Actions\Access\ResolveItemScope;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use App\Support\Plan\DormantContainers;
use App\Support\Sort\NameOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

/**
 * Händelseloggens läsregel — den ENDA platsen den bor på, se [[ADR-0043 Tre
 * loggar]] § Händelseloggen. Läsytan i AuditLogController gör ingen egen
 * urskiljning: den anropar den här actionen och litar på svaret, samma linje
 * som ADR-0024 och som App\Actions\Item\ListFavorites.
 *
 * En rad är läsbar för en användare när MINST ett av tre led gäller:
 *
 * 1. Användaren är medlem i kontot som ÄGER radens container. Då syns alla
 *    rader i containern och i dess items, vem som än handlade. Ägandet prövas
 *    mot containerns NUVARANDE ägarkonto och inte mot radens `account_id`:
 *    den som tagit över en container genom ett ägarbyte ska se hela dess
 *    historia, inte bara sin egen tid — annars försvann `container.transferred`
 *    (som skrivs på säljarkontot) ur köparens historik i samma stund den
 *    skapades. Samma ägande som App\Policies\ContainerPolicy::viewAuditLog()
 *    prövar, och samma som Container::scopeAccessibleBy().
 * 2. Raden är användarens EGEN, och användaren når fortfarande radens
 *    container — eller radens item, när raden gäller ett item. Omfånget
 *    prövas genom App\Actions\Access\ResolveItemScope, aldrig genom en egen
 *    vandring här: två formuleringar av "vilka items når hon" glider isär, och
 *    den ena hade blivit en väg runt ItemPolicy. En egen containerbred rad
 *    kräver att containern är obegränsad; en egen itemrad kräver att itemet
 *    ligger inom omfånget.
 * 3. Raden saknar container och gäller ett konto användaren är medlem i —
 *    kontoraderna (`account.deleted`) hör till kontot, inte till en container.
 *
 * Den som förlorat åtkomsten ser inte ens sina egna rader (led 2 faller när
 * omfånget är tomt): loggen får inte bli en väg tillbaka in i något som
 * stängts ([[ADR-0043 Tre loggar]] § Motivering).
 *
 * **Frågekostnaden är konstant** och växer inte med antalet rader: kontona i
 * ETT anrop, de nådda containrarna i ETT, omfånget i ETT över alla dem
 * (ResolveItemScope::forContainers, issue 70 § Beslut 2), loggraderna i EN
 * fråga och den handlande användaren eager-laddad i EN. En fråga per rad är
 * den N+1 ADR:en varnar för — `AuditLogResource` läser `user`, och utan
 * `with('user')` hade listan blivit en fråga per rad.
 *
 * **Ingen `Gate::authorize()`.** Behörigheten är urvalet självt, precis som i
 * ListFavorites: anroparen ansvarar för att frågan kommer från en inloggad
 * användare, och grinden mot containern (`viewAuditLog`) sitter kvar i
 * kontrollern. Grinden svarar på "når hon containern", den här actionen på
 * "vilka rader får hon läsa" — regel 2 är ett radfilter och inte en grind.
 *
 * **De hundra senaste, och ingen paginering.** Samma gräns som API:et alltid
 * har haft (issue 40 § Beslut 8), och samma som historikflikarna i issue 116
 * visar. Ingen paginering uppfinns här; ordningen `created_at` fallande med
 * `id` fallande som sekundär är stabil också för två rader skrivna i samma
 * transaktion.
 *
 * **Gränsen är en parameter och ingenting annat.** Dashboardens händelsepanel
 * (issue 126) vill ha en femma i stället för hundra, och den lägger den i
 * anropet: `forUser($user, 5)`. Läsregeln är densamma — de tre leden, i en
 * fråga — och en yta som vill se färre rader får klippa i SIN ände av
 * anropet, aldrig genom ett eget `where` bredvid. Ett eget filter i panelen
 * hade varit en andra formulering av läsregeln, och den hade glidit isär från
 * den här.
 *
 * **Filtren bor här av samma skäl** (issue 179 · [[ADR-0050 Desktopdesignen]]
 * § 17). `forContainer()` tar dem som en parameter och lägger dem OVANPÅ de
 * tre leden, i SAMMA fråga: ett `where` i kontrollern hade varit en andra
 * sanning om vad användaren får läsa, och en som filtrerade FÖRE läsregeln
 * hade dessutom kunnat vidga den — ett filter är ett urval av det läsbara, inte
 * en ny väg in i loggen. Ett filter på en användare vars rader man inte får
 * läsa ger därför en tom lista, och samma svar som en användare som inte finns.
 *
 * `facets()` svarar på den andra halvan av samma fråga — vilka VAL filtret får
 * bjuda — och läser dem ur samma läsregel, aldrig ur tabellen: en användare
 * som bara förekommer i rader man inte får läsa ska inte gå att välja.
 *
 * **`agent` är ett filter som `user`, och agenten en relation som `user`**
 * (issue 428 · [[ADR-0087 MCP-server för agenter]] Riktning 3 och 8). En rad
 * som en agent skrev bär agentens `agent_id`; filtret slår upp ULID:et till
 * ett löpnummer på samma sätt som `user` och prövar aldrig existensen, så en
 * borttagen agent ger samma tomma svar som en som aldrig funnits. `agents` i
 * `facets()` är de agenter som förekommer i läsbara rader, med sin persons
 * namn som `owner`.
 *
 * `statsForContainer()` räknar historikflitens diagram (issue 180) över samma
 * läsregel och samma filter, men UTAN gränsen på hundra: ett tal över de
 * senaste raderna vore ett annat tal än rubriken lovar.
 *
 * **Den globala historiken (issue 271) är samma läsregel utan container.**
 * `forUser()` tar samma filter som `forContainer()`, `facetsForUser()` samma
 * val, `statsForUser()` samma tre tal — och alla tre byggs ur
 * `readableQuery()` och `filtered()` precis som förut. Det som skiljer är
 * startpunkten: containerns flik lägger sitt eget `where('container_id', ...)`
 * ovanpå leden, `/history` gör det inte, och led 3 (kontoraderna utan
 * container) räknas därför in. Läsregeln är oförändrad; en andra formulering
 * av den hade varit en andra väg in i loggen.
 */
class ListAuditEvents
{
    /**
     * De hundra senaste raderna — issue 40 § Beslut 8 och issue 116.
     */
    private const LIMIT = 100;

    /**
     * Antalet dagar `perDay` spänner över när inget datumfilter är satt
     * (issue 180 § Beslut 1).
     */
    private const DEFAULT_DAYS = 30;

    /**
     * De items *Senaste aktiva items* visar (issue 180 § Beslut 1).
     */
    private const TOP_ITEMS = 5;

    /**
     * Taket för hur många dagar `perDay` fyller ut — ett år och en dag, så
     * ett skottår ryms.
     *
     * **Utan taket vore intervallet en kostnad i sig.** `from` och `to`
     * prövas bara som datum (App\Http\Requests\Audit\ContainerHistoryFilterRequest
     * sätter ingen gräns för hur långt ifrån varandra de får ligga), så
     * `?from=0001-01-01&to=9999-12-31` hade byggt en lista på miljontals
     * dagar — och varje dag blir en `<rect>` och en tabellrad i vyn. Talet
     * hade då vuxit med INTERVALLET och inte med antalet händelser, tvärtemot
     * löftet att aggregaten kostar ett konstant antal frågor.
     */
    private const MAX_PERIOD_DAYS = 366;

    public function __construct(private readonly ResolveItemScope $resolveItemScope) {}

    /**
     * Raderna som hör till en container: containerns egna och dess items,
     * lästa genom läsregeln ovan.
     *
     * **`$limit` kom med issue 172 § Beslut 2 och är densamma som
     * `forUser()`s.** Läsregeln är oförändrad — de tre leden, i en fråga — och
     * en yta som vill se färre rader säger det i SIN ände av anropet:
     * containerns översikt ber om fem ([[ADR-0050 Desktopdesignen]] § 7),
     * historikfliken (issue 116) om hundra. Utan parametern hade panelen
     * klippt själv, och det hade varit en andra formulering av läsregeln
     * ([[ADR-0024 Tunna controllers och actions]]) — samma skäl som gjorde
     * `forUser()`s gräns till en parameter.
     *
     * **`$filters` kom med issue 179** och är historikflitens fyra: `type`,
     * `user`, `item`, `from` och `to`, alla i den form
     * App\Http\Requests\Audit\ContainerHistoryFilterRequest har prövat dem.
     * De läggs EFTER läsregeln och därför i samma fråga — se `filtered()` —
     * och gränsen på hundra rader står kvar över dem.
     *
     * @param  array{type?: string|null, user?: string|null, item?: string|null, from?: string|null, to?: string|null, agent?: string|null}  $filters
     * @return Collection<int, AuditLog>
     */
    public function forContainer(User $viewer, Container $container, int $limit = self::LIMIT, array $filters = []): Collection
    {
        return $this->filtered(
            $this->readable($viewer, $limit)->where('container_id', $container->id),
            $viewer,
            $filters,
        )->get();
    }

    /**
     * Containerns alla läsbara rader för exporten (M111 · [[ADR-0088
     * Versionshistorik för items]] § Tillägg 2026-11-30): samma läsregel och
     * samma ordning som `forContainer()`, nyast först, men utan `LIMIT`.
     * Raderna läses i bitar, så att en container med många händelser inte
     * ryms i minnet på en gång. Läsregeln formuleras inte en gång till här.
     *
     * @return LazyCollection<int, AuditLog>
     */
    public function forContainerExport(User $viewer, Container $container): LazyCollection
    {
        return $this->readable($viewer, null)
            ->where('container_id', $container->id)
            ->lazy(500);
    }

    /**
     * Valen historikflitens filter får bjuda på — issue 179 § Beslut 2.
     *
     * **Ur läsregeln och aldrig ur tabellen.** `types` är de `subject_type` som
     * förekommer i containerns läsbara rader, `users` de handlande i dem. En
     * användare eller en typ som bara finns i rader användaren inte får läsa
     * kan därför inte väljas, och valet avslöjar ingenting utöver det hon
     * redan ser: ett filter på en främmande användare hade gett samma tomma
     * svar som ett på en som inte finns.
     *
     * Tre frågor, alla med konstant kostnad: två `SELECT DISTINCT` över
     * containerns läsbara rader — en per kolumn, för ett gemensamt `DISTINCT`
     * över paret hade gett varje kombination och inte varje värde — och ett
     * uppslag av namnen i EN fråga. Att bygga listan ur de hundra raderna i
     * stället hade tystat ett val så fort ett filter klippte bort det — och en
     * meny man inte kan ta sig tillbaka ur är en meny utan återväg.
     *
     * @return array{types: list<string>, users: Collection<int, User>, agents: Collection<int, Agent>}
     */
    public function facets(User $viewer, Container $container): array
    {
        return $this->facetsFrom(
            $this->readableQuery($viewer)->where('container_id', $container->id),
            $viewer,
        );
    }

    /**
     * Valen den GLOBALA historikens filter får bjuda på — `/history`, issue
     * 271. Samma två frågor som `facets()`, ur samma läsregel, men utan
     * containervillkoret: valen speglar allt användaren får läsa, och en
     * användare som bara förekommer i en annan containers rader är därför
     * valbar här men inte på den containerns flik.
     *
     * @return array{types: list<string>, users: Collection<int, User>, agents: Collection<int, Agent>}
     */
    public function facetsForUser(User $viewer): array
    {
        return $this->facetsFrom($this->readableQuery($viewer, overview: true), $viewer);
    }

    /**
     * Kroppen `facets()` och `facetsForUser()` delar: de tre `SELECT
     * DISTINCT`-frågorna och namnuppslagen. Skillnaden mellan dem är bara
     * vilka läsbara rader som kommer in, och den formuleras av anroparen.
     *
     * **Kloner och inte samma byggare tre gånger.** `distinct()`, `orderBy()`
     * och `whereNotNull()` muterar byggaren de sätts på, så de andra frågorna
     * hade ärvt den förstas urval och sortering.
     *
     * @param  Builder<AuditLog>  $readable
     * @return array{types: list<string>, users: Collection<int, User>, agents: Collection<int, Agent>}
     */
    private function facetsFrom(Builder $readable, User $viewer): array
    {
        /** @var list<string> $types */
        $types = (clone $readable)
            ->whereNotNull('subject_type')
            ->distinct()
            ->orderBy('subject_type')
            ->pluck('subject_type')
            ->all();

        /** @var list<int> $userIds */
        $userIds = (clone $readable)
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id')
            ->all();

        /** @var list<int> $agentIds */
        $agentIds = (clone $readable)
            ->whereNotNull('agent_id')
            ->distinct()
            ->pluck('agent_id')
            ->all();

        return [
            'types' => array_map('strval', $types),
            // En tom lista ger `whereIn('id', [])`, alltså `0 = 1` och inga
            // rader — rätt svar utan ett specialfall (samma skydd som led 2
            // ovan).
            'users' => NameOrder::orderBy(User::query()->whereIn('id', $userIds), $viewer, 'name')->get(),
            // Agentens person följer med i EN fråga: `owner` i valet är hennes
            // namn, och en lazy-laddning hade gett en fråga per agent.
            'agents' => NameOrder::orderBy(Agent::query()->whereIn('id', $agentIds)->with('user'), $viewer, 'name')->get(),
        ];
    }

    /**
     * De tre talen historikflitens diagram ritar — issue 180 · [[ADR-0050
     * Desktopdesignen]] § 17.
     *
     * **Samma läsregel och samma filter som `forContainer()`** (Beslut 1).
     * Frågan byggs av `readableQuery()` och `filtered()`, alltså de tre leden
     * med filtren ovanpå, och ett filter kan därför aldrig vidga läsregeln
     * här hellre än i listan: en gäst räknar bara de händelser hon får se.
     * Det som skiljer är att `LIMIT` inte finns med. Ett tal över de hundra
     * senaste vore ett annat tal än rubriken lovar, och diagrammet svarar
     * över hela den läsbara mängden — listan ovanför är klippt, talen är det
     * inte.
     *
     * **Aggregaten räknas i databasen** med `GROUP BY` och `COUNT(*)`, aldrig
     * genom att hämta raderna och vika dem i PHP (som kontrollerns `days()`
     * gör med de hundra): fyra frågor — en per dag, en per typ och två för
     * topplistan — oavsett hur många händelser loggen bär.
     *
     * **Dagsgränsen räknas som i 179** ([[ADR-0044 Användarens dag]]).
     * `perDay` hinkas på MINUT i SQL — ett portabelt `substr`, samma grepp
     * och samma skäl som CostReport::groupByPeriod, eftersom sviten kör
     * sqlite och produktionen MariaDB och `DATE_FORMAT`/`strftime` inte finns
     * i båda — och minuten viks till användarens dag i PHP med
     * `setTimezone()`. Att hinka på dag i SQL hade gett UTC-dygn, och en
     * händelse 23:30 UTC hör till nästa dygn för en användare i Stockholm.
     *
     * **Minuten och inte timmen**, för att en hink måste ligga HELT inom en
     * lokal dag för att kunna vikas till en. En timhink som innehåller lokal
     * midnatt gör det inte, och för en zon med :30- eller :45-offset
     * (Asia/Kolkata, Asia/Kathmandu) infaller midnatt mitt i timmen varje
     * dygn: hinkens första ögonblick hamnar då på fel dag och dagssiffrorna
     * blir fel. Alla tidszoner har hela minuters offset, så minuthinken är
     * exakt för varje zon. Kostnaden är fler grupperade rader — högst antalet
     * distinkta minuter med händelser — men `COUNT(*)` görs fortfarande i
     * databasen och det är fortfarande EN fråga.
     *
     * **`perDay` och `perType` spänner olika fönster** när inget datumfilter
     * är satt: `perDay` fyller ut de senaste trettio dagarna (DEFAULT_DAYS),
     * `perType` räknar hela den läsbara mängden. Det följer Beslut 1 — grafen
     * över tid är till för att visa NÄR något hände, ringen för att visa
     * fördelningen — men de två talen är därför inte summan av varandra, och
     * ingen yta får förutsätta att de är det.
     *
     * `topItems` frågar efter items inom `ResolveItemScope` och utanför
     * papperskorgen genom `Item::inScope()` som underfråga — samma omfång som
     * varje annan listning, och SoftDeletes' globala scope filtrerar bort det
     * gallrade itemet. Ett item utanför omfånget eller i papperskorgen blir
     * därför ingen rad alls, inte en namnlös.
     *
     * @param  array{type?: string|null, user?: string|null, item?: string|null, from?: string|null, to?: string|null, agent?: string|null}  $filters
     * @return array{perDay: list<array{date: string, count: int}>, perType: list<array{type: string|null, count: int}>, topItems: list<array{ulid: string, name: string, count: int}>}
     */
    public function statsForContainer(User $viewer, Container $container, array $filters = []): array
    {
        $base = $this->filtered(
            $this->readableQuery($viewer)->where('container_id', $container->id),
            $viewer,
            $filters,
        );

        $scope = $this->resolveItemScope->handle($viewer, $container);

        return [
            'perDay' => $this->perDay(clone $base, $viewer, $filters),
            'perType' => $this->perType(clone $base),
            'topItems' => $this->topItems(clone $base, Item::query()->inScope($scope)->select('id'), $viewer),
        ];
    }

    /**
     * Samma tre tal över ALLA användarens läsbara rader — `/history`, issue
     * 271.
     *
     * **Basen är `filtered(readableQuery($viewer))` utan containervillkor**,
     * alltså exakt den mängd `forUser()` läser. `perDay` och `perType` anropas
     * som de är, och bär därför samma gränser som på fliken: `perDay` fyller
     * ut de senaste trettio dagarna (eller spannet filtret sätter) medan
     * `perType` räknar hela den läsbara mängden. De två talen är inte varandras
     * summa, och det gäller här lika lite som där.
     *
     * @param  array{container?: string|null, type?: string|null, user?: string|null, item?: string|null, from?: string|null, to?: string|null, agent?: string|null}  $filters
     * @return array{perDay: list<array{date: string, count: int}>, perType: list<array{type: string|null, count: int}>, topItems: list<array{ulid: string, name: string, count: int, container_ulid: string|null}>}
     */
    public function statsForUser(User $viewer, array $filters = []): array
    {
        $base = $this->filtered($this->readableQuery($viewer, overview: true), $viewer, $filters);

        return [
            'perDay' => $this->perDay(clone $base, $viewer, $filters),
            'perType' => $this->perType(clone $base),
            'topItems' => $this->topItems(clone $base, $this->itemsInScope($viewer), $viewer, withContainer: true),
        ];
    }

    /**
     * Itemens löpnummer över ALLA containrar användaren når, som underfråga —
     * omfånget `statsForUser()`s topplista prövas mot.
     *
     * **Klassificeringen kommer ur `reachable()`**, läsregelns egen: containrar
     * utan omfångsbegränsning (där varje item är nådd) och itemens löpnummer i
     * de begränsade. Åtkomsten formuleras alltså inte en andra gång här, och
     * ett item i en container där användaren bara har en itemgrant på ett
     * ANNAT item faller utanför.
     *
     * Två tomma listor ger `(0 = 1 or 0 = 1)` — ett tomt svar, inte hela
     * tabellen. Samma skydd som led 2 i `readableQuery()`.
     *
     * @return Builder<Item>
     */
    private function itemsInScope(User $viewer): Builder
    {
        $accountIds = $viewer->accounts->pluck('id')->values()->all();

        [$unrestrictedContainerIds, $itemIds] = $this->reachable($viewer, $accountIds);

        return Item::query()
            ->select('id')
            ->where(function (Builder $query) use ($unrestrictedContainerIds, $itemIds): void {
                $query->whereIn('container_id', $unrestrictedContainerIds)
                    ->orWhereIn('id', $itemIds);
            });
    }

    /**
     * Antal händelser per dag i användarens tidszon — `perDay`.
     *
     * Minuthinkarna kommer ur databasen och viks till dagar här, med SAMMA
     * `setTimezone()` som kontrollern gör för listan: en händelse 23:30 UTC
     * hör till nästa dygn för en användare i Stockholm, och en gruppering på
     * UTC-dygn hade lagt den på fel dag.
     *
     * **Minuten och inte timmen.** En hink måste ligga helt inom en lokal dag
     * för att kunna vikas till en, och en timhink som innehåller lokal midnatt
     * gör inte det. För en zon med :30- eller :45-offset (Asia/Kolkata,
     * Asia/Kathmandu) infaller midnatt mitt i timmen varje dygn, och
     * timhinkens första ögonblick hade då lagt hela hinken — och därmed
     * händelser på båda sidor om midnatt — på dagen före. Alla tidszoner har
     * hela minuters offset, så minuthinken är exakt för varje zon. Se
     * `statsForContainer()` om kostnaden.
     *
     * **Frågan är klippt till samma spann som `periodDays()` ritar.** Utan
     * datumfilter gäller de senaste trettio dagarna (DEFAULT_DAYS), men
     * `filtered()` lägger bara på `from` och `to` när användaren satt dem —
     * utan dem hade frågan hämtat minuthinkar ur HELA loggens historia och
     * kastat allt äldre än trettio dagar i PHP. Antalet rader hade då varit
     * antalet distinkta minuter med händelser i containerns hela historia, och
     * vuxit med varje år loggen bar: tiotusentals modeller för att räkna
     * trettio tal, tvärtemot löftet att kostnaden inte växer med loggen.
     * Samma sak när MAX_PERIOD_DAYS klipper `from`: raderna före det klippta
     * datumet hämtades ändå. Gränserna nedan är spannets lokala början och
     * slutet dagen efter sista dagen, översatta till UTC — exakt de dygn
     * `periodDays()` fyller ut, varken mer eller mindre.
     *
     * @param  Builder<AuditLog>  $base
     * @param  array{type?: string|null, user?: string|null, item?: string|null, from?: string|null, to?: string|null, agent?: string|null}  $filters
     * @return list<array{date: string, count: int}>
     */
    private function perDay(Builder $base, User $viewer, array $filters): array
    {
        $timezone = $viewer->preferredTimezone();

        $days = $this->periodDays($viewer, $filters, $timezone);

        // Ett `from` i framtiden (ensamt, utan `to`) ger ett spann utan dagar:
        // det finns inget att rita och inget att fråga efter.
        if ($days === []) {
            return [];
        }

        $from = Carbon::parse($days[0], $timezone)->startOfDay()->utc();
        $to = Carbon::parse($days[count($days) - 1], $timezone)->startOfDay()->addDay()->utc();

        $rows = $base
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->selectRaw('substr(created_at, 1, 16) AS minute_key')
            ->selectRaw('COUNT(*) AS count')
            ->groupBy('minute_key')
            ->get();

        $counts = [];
        $ritade = array_flip($days);

        // `getAttribute()` och inte egenskapsåtkomst: raden är en projektion
        // över `audit_log`, och `minute_key`/`count` är alias ur `selectRaw`
        // som varken finns som kolumn eller cast på App\Models\AuditLog. Samma
        // grepp och samma skäl som ListTags.
        foreach ($rows as $row) {
            $day = Carbon::parse($row->getAttribute('minute_key').':00', 'UTC')
                ->setTimezone($timezone)
                ->toDateString();

            // Skydd: frågan är redan klippt till spannet, men en hink utanför
            // det får inte skapa ett tal för en dag listan inte ritar.
            if (! isset($ritade[$day])) {
                continue;
            }

            $counts[$day] = ($counts[$day] ?? 0) + (int) $row->getAttribute('count');
        }

        return array_map(
            static fn (string $date): array => ['date' => $date, 'count' => $counts[$date] ?? 0],
            $days,
        );
    }

    /**
     * Dagarna diagrammet ritar: perioden i filtret, eller de senaste
     * trettio när inget datumfilter är satt (Beslut 1).
     *
     * Listan är SAMMANHÄNGANDE och stigande. En dag utan händelser får
     * räknaren noll i stället för att saknas: ett diagram över tid med hål
     * hade ritat två grannar som grannar även när de låg ett år isär, och
     * grafen är till för att visa när något hände.
     *
     * **Intervallens början klipps mot MAX_PERIOD_DAYS.** Datumfiltret sätter
     * ingen gräns för hur långt `from` och `to` får ligga ifrån varandra, och
     * `?from=0001-01-01&to=9999-12-31` hade annars fyllt ut miljontals dagar.
     * Änden står kvar och början flyttas fram: den som ber om ett orimligt
     * intervall får de senaste dagarna, inte de första, och de senaste är de
     * diagrammet är till för. Ett intervall inom taket rörs inte — också det
     * utan datumfilter, där DEFAULT_DAYS redan ligger under taket.
     *
     * @param  array{type?: string|null, user?: string|null, item?: string|null, from?: string|null, to?: string|null, agent?: string|null}  $filters
     * @return list<string>
     */
    private function periodDays(User $viewer, array $filters, string $timezone): array
    {
        $end = isset($filters['to'])
            ? Carbon::parse($filters['to'], $timezone)->startOfDay()
            : $viewer->today()->copy()->startOfDay();

        $start = isset($filters['from'])
            ? Carbon::parse($filters['from'], $timezone)->startOfDay()
            : $end->copy()->subDays(self::DEFAULT_DAYS - 1);

        $earliest = $end->copy()->subDays(self::MAX_PERIOD_DAYS - 1);

        if ($start->lessThan($earliest)) {
            $start = $earliest;
        }

        $days = [];

        for ($day = $start->copy(); $day->lessThanOrEqualTo($end); $day->addDay()) {
            $days[] = $day->toDateString();
        }

        return $days;
    }

    /**
     * Antal händelser per `subject_type` — `perType`.
     *
     * Raden utan `subject_type` räknas som sin egen post och inte bort: den
     * är en händelse som alla andra, och diagrammet summerar till samma tal
     * som rubriken visar. Vyn ger den sitt eget ord ([[ADR-0043 Tre loggar]]
     * § Händelseloggen — `subject_type` är ett öppet namnrum, och en rad
     * behöver inte ha något).
     *
     * @param  Builder<AuditLog>  $base
     * @return list<array{type: string|null, count: int}>
     */
    private function perType(Builder $base): array
    {
        $rows = $base
            ->selectRaw('subject_type AS subject_type')
            ->selectRaw('COUNT(*) AS count')
            ->groupBy('subject_type')
            ->orderByDesc('count')
            ->orderBy('subject_type')
            ->get();

        // `getAttribute()` av samma skäl som i `perDay(): `count` är ett alias
        // ur `selectRaw` och ingen egenskap på App\Models\AuditLog.
        return $rows->map(static function ($row): array {
            $type = $row->getAttribute('subject_type');

            return [
                'type' => $type === null ? null : (string) $type,
                'count' => (int) $row->getAttribute('count'),
            ];
        })->values()->all();
    }

    /**
     * De fem items med flest händelser — `topItems` (Beslut 1).
     *
     * **Omfånget och papperskorgen prövas FÖRE `LIMIT`**, i `whereIn`-under-
     * frågan: ett item användaren inte når, eller ett gallrat, får inte ta en
     * av de fem platserna och tränga ut ett item hon ser. Underfrågan kommer
     * från anroparen (issue 271): containerns flik skickar `Item::inScope()`
     * med containerns omfång, `/history` skickar `itemsInScope()` över alla
     * containrar användaren når. Omfånget formulerades alltså på ett ställe —
     * i `ResolveItemScope` — och den här metoden prövar det bara. SoftDeletes'
     * globala scope filtrerar bort det gallrade på samma gång: en item i
     * papperskorgen blir ingen rad alls, inte en namnlös.
     *
     * **Namnen hämtas i en andra fråga** och inte genom att joina `item` i
     * den första. En join hade varit möjlig — CostReport::groupByItem gör
     * precis så — men `readableQuery()` skriver `container_id` okvalificerat,
     * och `item` bär samma kolumn: joinen gör den tvetydig och får MariaDB
     * att vägra. Att kvalificera läsregelns kolumner för en presentations
     * skull är en ändring i den fråga som avgör vad användaren får LÄSA, och
     * den byts hellre mot ett uppslag av högst fem namn. Antalet frågor är
     * fortfarande konstant.
     *
     * **Urvalet har en annan sekundärnyckel än presentationen.** `LIMIT 5`
     * ligger i SQL och prövas före namnen, så vid lika antal på femte plats
     * avgör `item_id` stigande vilken post som kommer med. Först därefter,
     * bland de fem utvalda, sorteras listan om på antal fallande med namnet
     * stigande. De två ordningarna är alltså inte samma, och det är avsiktligt:
     * att välja på namn hade krävt en join mot `item` före `LIMIT` — samma
     * join som motiverats bort ovan — och namnet är en presentationsuppgift som
     * inte bör styra vilka fem rader läsregeln lämnar ifrån sig. Urvalet är
     * deterministiskt (item_id är unikt), och de fem posterna presenteras i
     * namnordning.
     *
     * **`container_ulid` kom med issue 271 och bärs bara av den globala
     * historiken.** Där kommer raderna från flera containrar, och itemets rad
     * måste kunna länka till rätt en (Tonys krav). Containerns flik känner sin
     * container — varje rad i topplistan hör till samma — så fältet hade bara
     * upprepat sidans egen rubrik, och `$withContainer` håller det borta där.
     * En container som gallrats ger `null`, samma neutrala svar som namnen
     * ovan; uppslaget är EN fråga för högst fem rader.
     *
     * @param  Builder<AuditLog>  $base
     * @param  Builder<Item>  $itemsInScope
     * @return list<array{ulid: string, name: string, count: int, container_ulid?: string|null}>
     */
    private function topItems(Builder $base, Builder $itemsInScope, User $viewer, bool $withContainer = false): array
    {
        $rows = $base
            ->whereIn('item_id', $itemsInScope)
            ->selectRaw('item_id AS item_id')
            ->selectRaw('COUNT(*) AS count')
            ->groupBy('item_id')
            ->orderByDesc('count')
            ->orderBy('item_id')
            ->limit(self::TOP_ITEMS)
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $items = Item::query()
            ->whereIn('id', $rows->pluck('item_id')->all())
            ->get(['id', 'ulid', 'name', 'container_id'])
            ->keyBy('id');

        /** @var array<int, string> $containerUlids */
        $containerUlids = [];

        if ($withContainer) {
            /** @var list<int> $containerIds */
            $containerIds = $items->pluck('container_id')->filter()->unique()->values()->all();

            foreach (Container::query()->whereIn('id', $containerIds)->get(['id', 'ulid']) as $container) {
                $containerUlids[(int) $container->id] = (string) $container->ulid;
            }
        }

        $top = [];

        foreach ($rows as $row) {
            $item = $items->get((int) $row->getAttribute('item_id'));

            if ($item === null) {
                continue;
            }

            $post = [
                'ulid' => (string) $item->ulid,
                'name' => (string) $item->name,
                'count' => (int) $row->getAttribute('count'),
            ];

            if ($withContainer) {
                $post['container_ulid'] = $containerUlids[(int) $item->container_id] ?? null;
            }

            $top[] = $post;
        }

        $byName = NameOrder::comparator($viewer);
        usort($top, static fn (array $a, array $b): int => ($b['count'] <=> $a['count']) ?: $byName($a['name'], $b['name']));

        return $top;
    }

    /**
     * Raderna som hör till ett item — varje händelse med itemets `item_id`,
     * oavsett subjekt (issue 107). Lästa genom samma läsregel: en mottagare
     * ser sina egna rader om itemet, ägarkontots medlem allas.
     *
     * **`$limit` kom med issue 213 och är densamma som `forContainer()`s och
     * `forUser()`s.** Utan den vore hundra reserven: itemets historikflik
     * (issue 116) anropar utan gräns och ser de hundra senaste, medan
     * översiktens händelsepanel ber om fem i SIN ände av anropet — samma
     * läsregel, samma fråga, olika klipp.
     *
     * @return Collection<int, AuditLog>
     */
    public function forItem(User $viewer, Item $item, int $limit = self::LIMIT): Collection
    {
        return $this->readable($viewer, $limit)
            ->where('item_id', $item->id)
            ->get();
    }

    /**
     * Användarens läsbara rader över ALLA containrar — startpunkten är
     * användaren själv. Ägarkontorens rader (led 1), hennes egna rader inom
     * kvarvarande omfång (led 2) och kontoraderna utan container (led 3), i en
     * fråga.
     *
     * `$limit` är dashboardens femma (issue 126) och har hundredra som reserv,
     * som förut.
     *
     * **`$filters` kom med issue 271** och är den globala historikens sex:
     * `container`, `type`, `user`, `item`, `from` och `to`, i den form
     * App\Http\Requests\Audit\HistoryFilterRequest har prövat dem. De läggs
     * genom `filtered()` och alltså OVANPÅ de tre leden i samma fråga — ett
     * filter är ett urval av det läsbara, aldrig en ny väg in i loggen.
     * Dashboardens anrop utan filter ger därför exakt samma svar som förut.
     *
     * @param  array{container?: string|null, type?: string|null, user?: string|null, item?: string|null, from?: string|null, to?: string|null, agent?: string|null}  $filters
     * @return Collection<int, AuditLog>
     */
    public function forUser(User $viewer, int $limit = self::LIMIT, array $filters = []): Collection
    {
        return $this->filtered($this->readable($viewer, $limit, overview: true), $viewer, $filters)->get();
    }

    /**
     * Läsregeln som byggare: de tre leden i EN fråga, med ordning och gräns.
     * Startpunkterna lägger bara sitt eget villkor ovanpå — samma regel, samma
     * fråga, oavsett varifrån läsningen börjar.
     *
     * @return Builder<AuditLog>
     */
    private function readable(User $viewer, ?int $limit = self::LIMIT, bool $overview = false): Builder
    {
        $query = $this->readableQuery($viewer, $overview)
            ->with(['user', 'agent'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return $limit === null ? $query : $query->limit($limit);
    }

    /**
     * De tre leden, utan ordning och utan gräns — den form `facets()` behöver,
     * där `SELECT DISTINCT` står ensamt och en `ORDER BY created_at` hade varit
     * ogiltig SQL jämte det (MariaDB vägrar sortera på en kolumn som inte står
     * i urvalet när `DISTINCT` är satt).
     *
     * @return Builder<AuditLog>
     */
    private function readableQuery(User $viewer, bool $overview = false): Builder
    {
        $accountIds = $viewer->accounts->pluck('id')->values()->all();

        [$unrestrictedContainerIds, $itemIds] = $this->reachable($viewer, $accountIds);

        $dormant = $overview ? app(DormantContainers::class)->idsForUser($viewer) : [];

        return AuditLog::query()
            // Bara den samlade historiken (`$overview`): containerns egen går
            // genom `forContainer()` och är oförändrad. Den vilande containerns
            // rader hör inte hemma i den samlade historiken, inte heller de i ägarens egna led nedan
            // ([[ADR-0138 Vilande containrar]] § 5). Rader utan container, på
            // kontot, står kvar.
            ->when($dormant !== [], fn (Builder $query) => $query->where(function (Builder $query) use ($dormant): void {
                $query->whereNull('container_id')->orWhereNotIn('container_id', $dormant);
            }))
            ->where(function (Builder $query) use ($viewer, $accountIds, $unrestrictedContainerIds, $itemIds): void {
                // Led 1: containern ägs av ett av användarens konton. En
                // underfråga och inte en lista av löpnummer — antalet
                // containers får inte bli en parameterlista. SoftDeletes'
                // globala scope gäller i underfrågan: en gallrad container
                // äger ingenting.
                $query->whereIn('container_id', Container::query()
                    ->select('id')
                    ->whereIn('account_id', $accountIds));

                // Led 2: hennes EGNA rad, inom det omfång hon fortfarande når.
                // Två tomma listor ger `(0 = 1 or 0 = 1)` — ett tomt svar, inte
                // ett svar över hela tabellen. Samma skydd som ListFavorites.
                $query->orWhere(function (Builder $query) use ($viewer, $unrestrictedContainerIds, $itemIds): void {
                    $query->where('user_id', $viewer->id)
                        ->where(function (Builder $query) use ($unrestrictedContainerIds, $itemIds): void {
                            $query->whereIn('container_id', $unrestrictedContainerIds)
                                ->orWhereIn('item_id', $itemIds);
                        });
                });

                // Led 3: raden saknar container och hör till ett av hennes
                // konton. `whereNull` behövs: en containerlös rad har inget
                // containerägande att pröva.
                $query->orWhere(function (Builder $query) use ($accountIds): void {
                    $query->whereNull('container_id')
                        ->whereIn('account_id', $accountIds);
                });
            });
    }

    /**
     * Filtren OVANPÅ läsregeln, i samma fråga — issue 179 · [[ADR-0050
     * Desktopdesignen]] § 17.
     *
     * **Ett filter kan inte vidga läsregeln.** Det läggs efter leden och
     * snävar bara in: `type` mot `subject_type`, `user`, `agent` och `item`
     * mot radens identifierare, `from`/`to` mot `created_at`. Att filtrera
     * FÖRE leden hade inte varit möjligt ens av misstag — frågan är byggd
     * uppifrån och ned — men kommentaren står här för att det är den
     * egenskapen Beslut 2 vilar på.
     *
     * **Användaren, agenten och itemet slås upp till löpnummer och får aldrig
     * ett `exists`-krav.** Ett filter på en användare vars rader man inte får
     * läsa ska ge en TOM lista, och samma svar som en användare som inte finns
     * (Beslut 2) — alltså får existensen inte prövas någonstans, varken i
     * valideringen eller här. Ett ULID som inte finns ger `user_id = 0`, och
     * ingen rad har löpnummer noll. Agenten prövas på samma sätt mot
     * `agent_id` (issue 428): en borttagen agent ger `agent_id = 0` och en tom
     * lista. Itemet slås upp på samma sätt, med
     * `withTrashed()`: loggen överlever itemet ([[ADR-0043 Tre loggar]]
     * § Händelseloggen), och en fråga om ett item i papperskorgen är precis
     * den fråga en historik finns för.
     *
     * **`container` kom med issue 271** och är den globala historikens eget
     * fält: den bokstavliga strängen `account` betyder kontohändelserna utan
     * container (led 3), alltså `whereNull('container_id')`, och ett ULID
     * betyder den containern. Existensen prövas inte här heller — en container
     * användaren inte når, eller en som inte finns, ger `container_id = 0` och
     * en tom lista, samma svar och samma skäl som för `user` (Beslut 3).
     * Containerns flik skickar aldrig `container`, så den är oförändrad.
     *
     * **Datumgränserna räknas i användarens tidszon** ([[ADR-0044 Användarens
     * dag]]). `from` är midnatt den dagen och `to` är midnatt dagen EFTER —
     * övre gränsen är öppen, så hela `to`-dagen ingår. En händelse 23:30 UTC
     * hör till nästa dygn för en användare i Stockholm, och en jämförelse mot
     * UTC-dygn hade lagt den på fel dag.
     *
     * @param  Builder<AuditLog>  $query
     * @param  array{container?: string|null, type?: string|null, user?: string|null, item?: string|null, from?: string|null, to?: string|null, agent?: string|null}  $filters
     * @return Builder<AuditLog>
     */
    private function filtered(Builder $query, User $viewer, array $filters): Builder
    {
        if (($container = $filters['container'] ?? null) !== null) {
            if ($container === 'account') {
                $query->whereNull('container_id');
            } else {
                $query->where('container_id', Container::query()->where('ulid', $container)->value('id') ?? 0);
            }
        }

        if (($type = $filters['type'] ?? null) !== null) {
            $query->where('subject_type', $type);
        }

        if (($user = $filters['user'] ?? null) !== null) {
            $query->where('user_id', User::query()->where('ulid', $user)->value('id') ?? 0);
        }

        if (($agent = $filters['agent'] ?? null) !== null) {
            $query->where('agent_id', Agent::query()->where('ulid', $agent)->value('id') ?? 0);
        }

        if (($item = $filters['item'] ?? null) !== null) {
            $query->where('item_id', Item::withTrashed()->where('ulid', $item)->value('id') ?? 0);
        }

        $timezone = $viewer->preferredTimezone();

        if (($from = $filters['from'] ?? null) !== null) {
            $query->where('created_at', '>=', Carbon::parse($from, $timezone)->startOfDay()->utc());
        }

        if (($to = $filters['to'] ?? null) !== null) {
            $query->where('created_at', '<', Carbon::parse($to, $timezone)->startOfDay()->addDay()->utc());
        }

        return $query;
    }

    /**
     * Vad användaren når, i de två former läsregeln behöver: containrar utan
     * omfångsbegränsning (där varje rad i containern är nådd) och itemens
     * löpnummer i de containrar som är begränsade.
     *
     * Klassificeringen är densamma som ListFavorites gör, och av samma skäl:
     * `forContainers` svarar per container, och ett obegränsat omfång
     * materialiserar aldrig sina item — `itemIds()` är `null` där, inte en
     * lista.
     *
     * @param  list<int>  $accountIds
     * @return array{0: list<int>, 1: list<int>} [containrar utan omfångsbegränsning, item inom omfånget]
     */
    private function reachable(User $viewer, array $accountIds): array
    {
        $containerIds = Container::query()
            ->accessibleBy($viewer, $accountIds)
            ->pluck('id')
            ->all();

        $unrestrictedContainerIds = [];
        $itemIds = [];

        foreach ($this->resolveItemScope->forContainers($viewer, $containerIds) as $containerId => $scope) {
            if ($scope->isUnrestricted()) {
                $unrestrictedContainerIds[] = $containerId;

                continue;
            }

            foreach ($scope->itemIds() ?? [] as $itemId) {
                $itemIds[] = $itemId;
            }
        }

        return [$unrestrictedContainerIds, $itemIds];
    }
}
