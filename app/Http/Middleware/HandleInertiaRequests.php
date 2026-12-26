<?php

namespace App\Http\Middleware;

use App\Actions\Container\ListShellContainers;
use App\Actions\Dashboard\HeroFigures;
use App\Actions\Item\ListCreatableItems;
use App\Actions\Item\ListFavorites;
use App\Actions\Item\ListItems;
use App\Actions\Item\ListRecentVisits;
use App\Actions\Notification\CountUnreadInAppNotifications;
use App\Actions\Plan\ReadPlanUsage;
use App\Actions\Schedule\ListTodo;
use App\Actions\Storage\ReadContainerStorageShare;
use App\Actions\Storage\ReadStorageBreakdown;
use App\Http\Controllers\ContainerAgentController;
use App\Http\Controllers\Settings\AgentController;
use App\Http\Resources\AccountResource;
use App\Http\Resources\AuthUserResource;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Invitation;
use App\Models\Item;
use App\Models\Loan;
use App\Models\Notification;
use App\Models\Plan;
use App\Models\RecentVisit;
use App\Models\ScheduleOccurrence;
use App\Models\UsageCounter;
use App\Models\User;
use App\Support\Frontend\ActiveContainer;
use App\Support\Invitation\PendingInvitation;
use App\Support\Notification\NotificationTarget;
use App\Support\Plan\DormantContainers;
use App\Support\Plan\FamilyPool;
use App\Support\PublicLanguage;
use App\Support\Transaction\Currencies;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Inertia\Inertia;
use Inertia\Middleware;

/**
 * De delade propsen — det enda som når varje webbsida, se issue 51
 * § Beslut 2 och 3.
 *
 * Tjugosju nycklar, och ingen av dem byggs för hand: `auth.user` och
 * `auth.accounts` kommer ur samma API Resource-klasser som `/api` använder
 * ([[ADR-0021 Frontendteknik]] § "Inertia-props renderas ur samma API
 * Resource-klasser som /api"), `activeContainer` ur
 * App\Support\Frontend\ActiveContainer och `flash.status`/`flash.attachment`
 * ur sessionen.
 * `containerCounts` och `containerMonthCosts` är de enda som är nullbara av
 * ett skäl som inte är "gäst" — se respektive metod.
 *
 * **`today` och `timezone` kom med issue 137.** Frontenden ska inte räkna sin
 * egen dag ([[ADR-0044 Användarens dag]] § Beslut 4): servern skickar
 * användarens kalenderdatum som `Y-m-d` och hennes IANA-zon, och
 * `useRelativeDate()` räknar relativa datum och klockslag mot dem i stället
 * för mot webbläsarens klocka. Regeln bor i User::today() och
 * User::preferredTimezone(); middlewaren läser den bara. `null` för en gäst,
 * så komposabeln faller tillbaka på webbläsarens dag på en utloggad sida —
 * samma form som för en inloggad, och samma regel som `auth()` och
 * `favorites()`.
 *
 * De ligger direkt efter `auth` med flit: `preferredTimezone()` läser
 * `user.accounts` när användaren inte valt en egen zon, och `auth()` har
 * redan laddat kontona med sina planer — de två kostar därför ingen egen
 * fråga på en sidladdning.
 *
 * **`favorites` kom med issue 106** — sidopanelens `FAVORITER`-sektion,
 * se [[M17 Designsystemet]] § 106 och [[ADR-0042 Designsystemet]]
 * § Konsekvenser. Listan byggs av App\Actions\Item\ListFavorites, som
 * filtrerar den genom ResolveItemScope som varje annan listning: en favorit
 * användaren förlorat åtkomsten till försvinner i stället för att bli en
 * trasig länk, och ingenting i svaret berättar hur många som föll bort
 * (issue 73 § Beslut 6).
 *
 * Raden bär `name` och `url` och ingenting mer. Adressen byggs HÄR och inte i
 * JavaScript: den innehåller två ULID:n som bara servern känner, och skalets
 * egen regel är att en sådan URL skickas som prop (issue 51 § Beslut 7).
 * Ingen `ItemResource`: sektionen visar ett namn och en länk, och resurserna
 * under `app/Http/Resources/` rörs inte av den här issuen.
 *
 * **Notisklockan kom med issue 127**, och de två nycklarna är med flit olika
 * slags props. `unreadNotificationCount` är en SIFFRA och delas som allt
 * annat: den ritas i sidhuvudet på varje sida, och den kostar EN fråga för
 * notiserna — indexet `(user_id, created_at)` finns för den. Sedan 131
 * tillkommer en fråga för de väntande inbjudningarna, se nedan.
 * `notificationList` är LISTAN, och den är `Inertia::optional()`: den hämtas
 * först när klockan öppnas, genom en partiell omladdning av just den nyckeln,
 * och en vanlig sidladdning rör den aldrig. Skillnaden är hela poängen —
 * siffran är billig och behövs överallt, raderna är dyra och behövs sällan.
 * Sedan issue 647 har de två propsen också var sin tidsstämpel på
 * användarraden: siffran styrs av `notifications_read_at` (issue 127) och
 * listan av `notifications_cleared_at` — klockans Clear sätter båda.
 *
 * **Klockan är ingen kanal.** Den läser `notification` som tabellen redan är
 * ([[Notiser]] § notification) och rör varken `notification_delivery`,
 * preferenserna eller de tysta timmarna — den som öppnar klockan har redan
 * fått sina mejl. De sex typer som faktiskt skrivs är de klockan visar ur
 * `notification` (issue 127 § Beslut).
 *
 * **`notifications` kom med M60 · issue 383, och den gamla listan bytte
 * namn.** Den nya notislistan ([[ADR-0077 Notislistan i appen]] § 7) läser
 * antalet olästa `in_app`-rader ur `notifications.unread` — en liten karta
 * som delas på varje sida och räknas i App\Actions\Notification\
 * CountUnreadInAppNotifications. Klockans gamla lista låg också på
 * `notifications`; två props med samma nyckel går inte, och att kapsla in
 * listan under märket hade gjort varje partiell omladdning av siffran till en
 * hämtning av tjugo rader. Listan heter därför `notificationList` tills ytan
 * i 385 ersätter den. Det är en namnändring utan beteendeändring — raderna är
 * desamma.
 *
 * **Inbjudningarna kom med issue 131, och de läses ur `invitation`.** En
 * väntande inbjudan är ingen notisrad — en inbjudan har ingen notistyp alls
 * sedan issue 146, eftersom mejlet går direkt — så klockan får sin rad per
 * väntande inbjudan ur inbjudningstabellen i stället, och
 * `pendingInvitations` är den andra optionala proppen. Raden ritar
 * `inbox.invitation.received` och länkar till `/invitations`, där svaret går.
 *
 * **Siffran räknar dem också**, och det är därför `unreadNotificationCount`
 * numera kan kosta TVÅ frågor på en sidladdning i stället för en: frågan går
 * på `invitation`s index `(email, status)`, och en inbjudan är något
 * användaren faktiskt behöver svara på. Att öppna klockan nollställer bara
 * notisraden av de två — `notifications_read_at` är en tidsstämpel på
 * användaren, och en inbjudan är obesvarad till dess att den besvarats, inte
 * till dess att den setts (App\Http\Controllers\NotificationInboxController).
 *
 * **`recentVisits` kom med issue 160** — skalets sektion *Nyligen besökta*,
 * se [[ADR-0049 Nyligen besökta]] och [[M23 Mobilen och kartan]] § 160. Listan
 * byggs av App\Actions\Item\ListRecentVisits, som filtrerar den genom
 * ResolveItemScope som varje annan listning: ett item användaren förlorat
 * åtkomsten till — eller som ligger i papperskorgen — försvinner i stället för
 * att bli en trasig länk, och ingenting i svaret berättar hur många som föll
 * bort (issue 73 § Beslut 6). Raden står kvar, så en återfådd åtkomst gör den
 * synlig igen.
 *
 * Proppen är den TREDJE optionala, och av samma skäl som de två första: raden
 * behövs bara när ytan som bär den ritas. På mobilen är det sidomenyn bakom
 * *Meny*, över `md:` är det sidopanelen — och en sida där ingen av dem ritas
 * frågar aldrig efter listan. Skrivningen som matar den ligger i
 * App\Http\Controllers\ItemController::show(), efter grinden.
 *
 * **`shellContainers` kom med issue 169** — skalets containerlista, se
 * [[ADR-0050 Desktopdesignen]] § 1 och [[ADR-0036 Containerns art]]. Listan
 * byggs av App\Actions\Container\ListShellContainers ur SAMMA urval som
 * `ContainerController::index()` och dashboardens kort
 * (`Container::scopeAccessibleBy()`), och grupperas per art med samma regel
 * som korten: en art med minst två containrar får en egen grupp, resten
 * ligger i högen. Regeln bor i App\Actions\Container\ContainerKindGroups och
 * står inte i två filer.
 *
 * Proppen är den FJÄRDE optionala och följer de tre andras mönster: raden
 * behövs bara där ytan som bär den ritas — sidopanelen över `md:`, sidomenyn
 * under — och hämtas genom en partiell omladdning av just den här nyckeln.
 * Till skillnad från favoriterna, som följer med varje sida, kostar den
 * alltså ingenting på en sida där ingen av de två ytorna ritas.
 *
 * **`itemTargets` kom med issue 242** — items användaren får skapa i,
 * grupperade per container, se App\Actions\Item\ListCreatableItems. Proppen är
 * den FEMTE optionala och följer de fyra andras mönster: listan är dyr — den
 * prövar `ItemPolicy::create` per item i varje container användaren når — och
 * behövs bara när målväljaren öppnas (issue 243, 245 och 246), så en vanlig
 * sidladdning bär den aldrig. Innehållet skiljer sig från `shellContainers`
 * ovan: den listar containrar som mål, den här listar ITEMS, och en container
 * utan valbara items utelämnas.
 *
 * **`currencies` kom med issue 1253** — de aktiva ISO 4217-koderna med namn
 * på användarens språk, ur App\Support\Transaction\Currencies
 * ([[ADR-0078 Valutor ur ISO 4217]] § 1 och 2). Proppen är den SJÄTTE
 * optionala och följer de fem andras mönster: listan behövs bara när ett
 * valutafält får fokus, och sökrutan hämtar den med en partiell omladdning av
 * just den här nyckeln. En vanlig sidladdning bär den aldrig — de tre
 * formulären som använder fältet ritas på sidor där få fält öppnas, och
 * `ResourceBundle`-uppslaget per kod är inte gratis.
 *
 * **`heroFigures` kom med M71 · issue 437** — hjältens siffror, se
 * App\Actions\Dashboard\HeroFigures och [[ADR-0090 Dashboardens hjälte]]
 * § Tillägg 2026-11-22. Proppen är den SJUNDE optionala och följer de sex
 * andras mönster: brickorna och kostnadssummeringen ritas bara på en sida som
 * ritar hjälten, och sidan hämtar dem med en partiell omladdning av just den
 * här nyckeln. En vanlig sidladdning bär dem aldrig, så talen räknas bara när
 * de visas.
 *
 * `locale` och `translations` kom med issue 52: locale sätts av
 * App\Http\Middleware\SetLocale, som ligger FÖRE den här middlewaren i
 * `web`-gruppen, så `App::getLocale()` är redan rätt när `share()` körs.
 * `translations` är `lang/{locale}/ui.php` och ingenting annat — notiser.php
 * och export.php är serverrenderat innehåll (mejl, ICS, PDF) och levereras
 * aldrig som prop.
 *
 * Allt är closures. Inertias middleware anropar share() på varje webbanrop
 * — även POST-rutter som bara svarar med en omdirigering — och löser först
 * senare upp det som faktiskt ska serialiseras, så en closure är skillnaden
 * mellan "frågan ställs när sidan renderas" och "frågan ställs på varje
 * anrop". `auth` är därför också lazy, inte bara `activeContainer`.
 *
 * `errors` delas medvetet INTE här. Inertia lägger redan sessionens
 * valideringsfel i propsen (Inertia\Middleware::share()), och en egen
 * version skuggar den — se issue 51 § Beslut 9.
 *
 * Middlewaren bara LÄSER kontexten och delar ut den (issue 83). Den som gör
 * en container till kontext är den kontroller som ÖPPNAR den —
 * App\Http\Controllers\ItemController::index(). Att skriva sessionstillstånd
 * här hade gjort utdelningen ordningsberoende och tvingat skalet att känna
 * igen ett ruttnamn, och då hade en framtida rutt in i containern satt
 * kontexten tyst utan att något test i närheten blev rött.
 */
class HandleInertiaRequests extends Middleware
{
    /**
     * @return array{dsn: string, environment: string, release: string, user: ?string}|null
     */
    private function sentry(Request $request): ?array
    {
        $dsn = config('sentry.tracing.js_dsn');

        if (! is_string($dsn) || $dsn === '') {
            return null;
        }

        $ulid = $request->user()?->ulid;

        return [
            'dsn' => $dsn,
            'environment' => (string) config('sentry.environment'),
            'release' => (string) config('app.version'),
            'user' => is_string($ulid) && $ulid !== '' ? ScrubSentryEvent::pseudonym($ulid) : null,
        ];
    }

    /** Klockan visar de tjugo senaste — se klassens docblock (issue 127). */
    private const INBOX_LIMIT = 20;

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private readonly ActiveContainer $activeContainer,
        private readonly CountUnreadInAppNotifications $countUnreadInAppNotifications,
        private readonly HeroFigures $heroFigures,
        private readonly ListCreatableItems $listCreatableItems,
        private readonly ListFavorites $listFavorites,
        private readonly ListItems $listItems,
        private readonly ListRecentVisits $listRecentVisits,
        private readonly ListShellContainers $listShellContainers,
        private readonly ListTodo $listTodo,
        private readonly NotificationTarget $notificationTarget,
        private readonly PendingInvitation $pendingInvitation,
        private readonly ReadContainerStorageShare $readContainerStorageShare,
        private readonly ReadPlanUsage $readPlanUsage,
        private readonly ReadStorageBreakdown $readStorageBreakdown,
    ) {}

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // Appens version och årtal (issue 655) — två skalära värden, inte
            // lata och inte optionala: footern ritas på varje sida och läsningen
            // kostar ingenting. Versionen kommer ur `VERSION` via config
            // (config/app.php), årtalet ur serverns klocka så footern inte
            // åldras med en hårdkodad text.
            'app' => [
                'version' => config('app.version'),
                'year' => (int) now()->format('Y'),
            ],
            'auth' => fn (): array => $this->auth($request),
            // M189 · issue #2770: menyn och sidfoten ritar inga länkar till
            // startsidans avsnitt eller prissidan när startsidan är avstängd.
            'landingEnabled' => fn (): bool => (bool) config('pricing.landing_enabled'),
            // M193 · issue #2869: start- och prissidans adresser på sidans
            // språk, och länken till det andra språket.
            'publicPaths' => fn (): array => app(PublicLanguage::class)->paths($request),
            // Issue 407: ritar menyn länken till /settings/agents? Pro eller Pro+
            // och `mcp.enabled`, samma regel som sidan själv (AgentController).
            'mcpAvailable' => fn (): bool => AgentController::available($request->user()),
            // Användarens dag och tidszon ([[ADR-0044 Användarens dag]]
            // § Beslut 4) — se klassens docblock om varför de står här.
            'today' => fn (): ?string => $request->user()?->today()->toDateString(),
            'timezone' => fn (): ?string => $request->user()?->preferredTimezone(),
            'activeContainer' => fn (): ?string => $this->activeContainer->forUser($request->user()),
            // Containerns två tal (issue 679) — se containerCounts() om varför
            // de är en delad prop och varför de är null utanför en container.
            'containerCounts' => fn (): ?array => $this->containerCounts($request),
            // Containerns månadskostnader till hjälten (issue 475) — se
            // containerMonthCosts() om varför de är en delad prop och varför
            // de är null utanför en container.
            'containerMonthCosts' => fn (): ?array => $this->containerMonthCosts($request),
            // Ritar containerns inställningsmeny raden *Agents*? (issue 1483)
            // Se containerAgentsAvailable() om varför den är en delad prop
            // och varför den är false utanför en container.
            'containerAgentsAvailable' => fn (): bool => $this->containerAgentsAvailable($request),
            'favorites' => fn (): array => $this->favorites($request),
            'unreadNotificationCount' => fn (): int => $this->unreadNotificationCount($request)
                + $this->pendingInvitationCount($request),
            // Notislistans märke (M60 · issue 383): antalet olästa
            // `in_app`-rader. En liten karta och inte ett heltal, eftersom
            // ytan (385) läser `notifications.unread` — samma plats som
            // klockan får sin siffra ur. Gästen får noll utan en fråga.
            'notifications' => fn (): array => $this->notificationsSummary($request),
            // Inboxens tal (M27 · issue 245) — se inboxCount() om varför det är
            // en delad prop och varför det räknas utan ResolveInbox.
            'inboxCount' => fn (): int => $this->inboxCount($request),
            // Ingen closure runt OptionalProp: den är redan lat, och en
            // kapslad closure hade fått resolvern att packa upp den i två
            // steg i stället för att filtrera den som den prop den är.
            //
            // Klockans lista heter `notificationList` sedan M60 · issue 383:
            // `notifications` togs av notislistans märke, och de två är olika
            // saker med olika kostnad. Namnet byttes i stället för att
            // kapslas in under märket, så att en partiell omladdning av
            // `notifications` (385) bara hämtar siffran — inte tjugo rader.
            // Kvotmodulen längst ned i mobilmenyn (issue 459 · M79) och
            // hjältarnas lagringskort (issue 477), med sin uppdelning — se
            // storageContext() om varför kontexten kommer ur rutten.
            'storageQuota' => fn (): ?array => $this->storageQuota($request),
            'storageBreakdown' => Inertia::optional(fn (): ?array => $this->storageBreakdown($request)),
            'notificationList' => Inertia::optional(fn (): array => $this->notifications($request)),
            // Den andra optionala proppen, av samma skäl som den första: en
            // rad per väntande inbjudan behövs bara när klockan är öppen, och
            // en vanlig sidladdning rör den aldri — se klassens docblock.
            'pendingInvitations' => Inertia::optional(fn (): array => $this->pendingInvitations($request)),
            // Den tredje optionala proppen, av samma skäl som de två andra:
            // listan ritas först när menyn eller sidopanelen ritas, och en
            // vanlig sidladdning ska inte bära den — se klassens docblock.
            'recentVisits' => Inertia::optional(fn (): array => $this->recentVisits($request)),
            // Den fjärde optionala proppen, av samma skäl som de tre andra:
            // containerlistan ritas i sidopanelen och i sidomenyn och ingen
            // annanstans, och en vanlig sidladdning ska inte bära den — se
            // klassens docblock.
            'shellContainers' => Inertia::optional(fn (): array => $this->shellContainers($request)),
            // Den femte optionala proppen, av samma skäl som de fyra andra:
            // mållistan behövs bara när målväljaren öppnas, och en vanlig
            // sidladdning ska inte bära den — se klassens docblock.
            'itemTargets' => Inertia::optional(fn (): array => $this->itemTargets($request)),
            // Den sjätte optionala proppen, av samma skäl som de fem andra:
            // valutalistan behövs bara när ett valutafält får fokus, och en
            // vanlig sidladdning ska inte bära den — se klassens docblock.
            'currencies' => Inertia::optional(fn (): array => Currencies::options(App::getLocale())),
            // Den sjunde optionala proppen, av samma skäl som de sex andra:
            // hjältens brickor och kostnadssummering behövs bara på en sida
            // som ritar hjälten, och en vanlig sidladdning ska inte räkna dem
            // — se heroFigures() och [[ADR-0090 Dashboardens hjälte]]
            // § Tillägg 2026-11-22.
            'heroFigures' => Inertia::optional(fn (): array => $this->heroFigures($request)),
            // Personens format för tal och datum ([[ADR-0114 Format för tal
            // och datum]] § 2), `null` när hon följer webbläsaren och för en
            // gäst. Egen nyckel med flit: `locale` är fortfarande språket,
            // och formatet är skilt från det (§ 1). Webben tillämpar § 2:s
            // fallback; servern läser aldrig `Accept-Language`.
            'formatLocale' => fn (): ?string => $request->user()?->format_locale,
            'locale' => fn (): string => App::getLocale(),
            // Webbläsarens Sentry (issue 388): DSN, miljö och release kommer
            // från servern, inte från bygget, eftersom samma artefakt rullas
            // ut i staging och produktion. `null` utan DSN. DSN:en är offentlig
            // av design. `user` är samma pseudonym som serverns (ScrubSentryEvent).
            'sentry' => fn (): ?array => $this->sentry($request),
            // Engelskan underst och den aktiva katalogens texter ovanpå, nyckel
            // för nyckel, så att en text som inte är översatt visas på
            // engelska ([[ADR-0133 Svenska som andra språk]] § 6).
            'translations' => fn (): array => array_replace_recursive(
                Lang::get('ui', [], 'en'),
                Lang::get('ui'),
            ),
            'flash' => [
                'status' => fn (): ?string => $request->session()->get('status'),
                // Den nya bilagans ULID efter en lyckad uppladdning (issue 572
                // · [[ADR-0109 Bilagor på transaktioner]] § Riktning 4), så
                // att transaktionsformuläret kan lägga den bland sina val.
                'attachment' => fn (): ?string => $request->session()->get('attachment'),
            ],
        ];
    }

    /**
     * Kvotmodulens tal i mobilmenyn och hjältarnas lagringskort, eller `null`
     * för en gäst och för någon utan konto (issue 459 · M79 och issue 477).
     *
     * `usedBytes`, `limitBytes` och `percent` är ReadPlanUsage:s — filer plus
     * text ur `usage_counter`, `null` för ett obegränsat tak — och
     * klienten räknar ingenting. `fileBytes` och `textBytes` är de två
     * kolumnerna var för sig, så att hjälten kan visa *Files* och *Text* utan
     * en egen summering (issue 476 · [[ADR-0081 All lagrad data räknas mot
     * kvoten]]). `barPercent` är stapelns bredd med två decimaler, så att en
     * liten andel inte avrundas till noll. `container` är containerns andel av
     * kontot (ReadContainerStorageShare) i containerkontexten, annars `null`;
     * hjälten ritar sin containerform bara när den finns. `otherAccounts` är
     * personens övriga konton, var och ett med sitt förbrukade och sitt tak.
     *
     * @return array<string, mixed>|null
     */
    private function storageQuota(Request $request): ?array
    {
        $context = $this->storageContext($request);

        if ($context === null) {
            return null;
        }

        [$account, $container, $others] = $context;

        $storage = $this->readPlanUsage->handle($account)['usage']['storage'];
        $containerBytes = $container === null ? 0 : $this->readContainerStorageShare->handle($container);
        $limit = $storage['limitBytes'];
        $usedBytes = (int) $storage['usedBytes'];

        return [
            'account' => ['ulid' => $account->ulid, 'name' => $account->name],
            'usedBytes' => $usedBytes,
            'fileBytes' => (int) $storage['fileBytes'],
            'textBytes' => (int) $storage['textBytes'],
            'limitBytes' => $storage['limitBytes'],
            'percent' => $storage['percent'],
            // Stapelns bredd räknas här och inte i klienten, som containerns
            // segment: två decimaler, så att 17 MB av 10 GB blir 0,17 och inte
            // avrundas till 0. `null` för ett obegränsat tak — då ritas ingen
            // stapel.
            'barPercent' => is_int($limit) && $limit > 0
                ? min(100.0, round($usedBytes / $limit * 100, 2))
                : null,
            'container' => $container === null ? null : [
                'ulid' => $container->ulid,
                'name' => $container->name,
                'bytes' => $containerBytes,
                // Segmentets bredd räknas här och inte i klienten; en decimal,
                // så att en liten andel inte blir 0. `null` för ett obegränsat tak.
                'percent' => is_int($limit) && $limit > 0
                    ? min(100.0, round($containerBytes / $limit * 100, 1))
                    : null,
            ],
            'otherAccounts' => $this->otherAccountsUsage($others),
        ];
    }

    /**
     * Övriga konton med förbrukning och tak — konstant antal frågor oavsett
     * hur många konton personen har: räknarraderna läses i EN fråga och
     * planerna ur de förladdade prenumerationerna, med gratisplanen slagen
     * upp högst en gång. Samma två läsningar som ReadPlanUsage gör, men utan
     * dess nedgraderingsfrågor, som ett konto i en lista inte behöver.
     *
     * @param  Collection<int, Account>  $accounts
     * @return list<array{ulid: string, name: string, usedBytes: int, limitBytes: int|null}>
     */
    private function otherAccountsUsage(Collection $accounts): array
    {
        $pool = app(FamilyPool::class);

        // Alla konton som behövs för potterna — kontona och, för en familj,
        // betalaren och medlemmarna — i EN fråga, så att antalet frågor inte
        // växer med antalet konton.
        $familyIds = $accounts
            ->flatMap(fn (Account $account): array => $pool->accountIds($account))
            ->unique()
            ->values();

        $counters = UsageCounter::query()
            ->whereIn('account_id', $familyIds)
            ->get(['account_id', 'storage_bytes', 'metadata_bytes'])
            ->keyBy('account_id');

        return $accounts->map(function (Account $account) use ($counters, $pool): array {
            $plan = $account->currentPlan();
            $limit = $plan->planLimit('storage_bytes');

            $usedBytes = 0;

            foreach ($pool->accountIds($account) as $accountId) {
                $counter = $counters->get($accountId);
                $usedBytes += $counter === null ? 0 : (int) $counter->storage_bytes + (int) $counter->metadata_bytes;
            }

            return [
                'ulid' => $account->ulid,
                'name' => $account->name,
                'usedBytes' => $usedBytes,
                'limitBytes' => is_int($limit) ? $limit : null,
            ];
        })->values()->all();
    }

    /**
     * Uppdelningen panelen visar, för samma konto som `storageQuota.account`.
     * Optional: hämtas när panelen öppnas.
     *
     * @return array<string, mixed>|null
     */
    private function storageBreakdown(Request $request): ?array
    {
        $context = $this->storageContext($request);

        return $context === null ? null : $this->readStorageBreakdown->handle($context[0]);
    }

    /**
     * Kvotmodulens kontext: kontot, containern (om någon) och övriga konton.
     *
     * **Kontexten kommer ur RUTTEN och inte ur sessionen.** `activeContainer`
     * ligger kvar i sessionen när personen lämnat containern och får inte
     * användas här. Containerkontexten gäller när rutten bär `container` (en
     * Container) eller `item` (dess container) och personen har åtkomst enligt
     * `Container::scopeAccessibleBy()`; då är kontot containerns ägarkonto.
     * Annars gäller kontokontexten: kontot där personen är `owner` med lägst
     * `id`, annars medlemskapet med lägst `id`.
     *
     * @return array{0: Account, 1: Container|null, 2: Collection<int, Account>}|null
     */
    private function storageContext(Request $request): ?array
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        // Familjens relationer förladdas så att currentPlan() och FamilyPool
        // inte kostar en fråga per konto (DeladePropsTest).
        $accounts = $user->accounts()->with([
            'subscription.plan',
            'familyMembership.payer.subscription.plan',
            'familyMembership.payer.familyMembers',
            'familyMembers',
        ])->get()->sortBy('id')->values();

        if ($accounts->isEmpty()) {
            return null;
        }

        $ownedIds = $user->accounts()->wherePivot('role', 'owner')->pluck('account.id');
        $default = $accounts->first(fn (Account $account): bool => $ownedIds->contains($account->id))
            ?? $accounts->first();

        $container = $request->route('container');
        $item = $request->route('item');

        if (! $container instanceof Container && $item instanceof Item) {
            $container = $item->container;
        }

        if ($container instanceof Container
            && Container::query()
                ->accessibleBy($user, $accounts->pluck('id')->all())
                ->whereKey($container->getKey())
                ->exists()
            // En gäst med bara en grant är inte medlem i ägarkontot: då gäller
            // kontokontexten, så att ägarkontots tal, uppdelning och
            // 403-länken till /settings/storage aldrig når henne.
            && Gate::forUser($user)->allows('viewStorage', $container->account)
        ) {
            $account = $container->account;

            return [$account, $container, $accounts->reject(fn (Account $other): bool => $other->is($account))];
        }

        return [$default, null, $accounts->reject(fn (Account $other): bool => $other->is($default))];
    }

    /**
     * Containerns två tal — antalet items och antalet öppna uppgifter — eller
     * `null` utanför en container (issue 679).
     *
     * **En delad prop och inte en rad i varje kontroller.** Hjälten ritas på
     * fjorton sidor som renderas av tretton kontrollermetoder; en rad i var
     * och en hade varit tretton ändrade filer och en lista som glöms när en
     * flik tillkommer. Här ligger den i samma lata form som `activeContainer`.
     *
     * **`null` utom när alla tre gäller**: `$request->user()` finns,
     * `{container}`-parametern är en Container, och grinden `view` släpper in
     * henne. Grinden är nödvändig: felsidan (`Inertia::render('Error')` i
     * bootstrap/app.php) delar samma props, och en 403 på en främmande
     * container får inte bära dess tal. Annars `['items' => int, 'todos' =>
     * int, 'next' => int]`, ur App\Actions\Item\ListItems::count(),
     * App\Actions\Schedule\ListTodo::countForContainer() och
     * App\Actions\Schedule\ListTodo::countList().
     *
     * **Kostnaden bärs på varje rutt med `{container}`**, också de som inte
     * ritar någon hjälte — tre `COUNT`-frågor plus omfångsupplösningen. Det är
     * priset för att talen finns där de behövs utan att tretton kontroller
     * behöver komma ihåg dem, och Inertia utvärderar inte closuren vid en
     * partiell omladdning som inte ber om den.
     *
     * @return array{items: int, todos: int, next: int}|null
     */
    private function containerCounts(Request $request): ?array
    {
        $user = $request->user();
        $container = $request->route('container');

        if ($user === null || ! $container instanceof Container) {
            return null;
        }

        if (! Gate::forUser($user)->allows('view', $container)) {
            return null;
        }

        return [
            'items' => $this->listItems->count($user, $container),
            'todos' => $this->listTodo->countForContainer($user, $container),
            // Hjältens underrad (M146 · issue 2286): containerns *Next*, samma
            // tal som `gtdCounts($user, $container)['next']`. En `COUNT` genom
            // samma metod som panelen, och ingen inbox-nyckel — inboxen är
            // användarens plats och hör aldrig till en container
            // (ADR-0054 § 5, ADR-0052 § Uppföljning 2026-12-10 § 3).
            'next' => $this->listTodo->countList($user, ScheduleOccurrence::GTD_NEXT, $container),
        ];
    }

    /**
     * Månadens kostnader för containern i rutten, till hjälten — eller `null`
     * utanför en container (issue 475).
     *
     * **En delad prop av samma skäl som `containerCounts` ovan.** Hjälten ritas
     * på varje containervy — översikten, flikarna och itemvyerna — och en rad i
     * varje kontroller hade varit samma lista att glömma som talen. Proppen är
     * lat på samma sätt: Inertia utvärderar inte closuren vid en partiell
     * omladdning som inte ber om den.
     *
     * **`null` utom när alla tre gäller**: `$request->user()` finns,
     * `{container}`-parametern är en Container, och grinden `view` släpper in
     * henne. Grinden är nödvändig av samma skäl som `containerCounts` anger:
     * felsidan delar samma props, och en 403 på en främmande container får
     * inte bära dess kostnader.
     *
     * **Beräkningen bor i App\Actions\Dashboard\HeroFigures**, samma
     * `currentMonth()`, samma `ResolveItemScope::forContainers()` och samma
     * `CostReport`-väg som dashboardens totaler (issue 474). Här prövas bara
     * grinden; ingen summa formuleras i middlewaren, och mottagarens omfång
     * gäller i actionen.
     *
     * @return list<array{currency: string, amount: int, count: int}>|null
     */
    private function containerMonthCosts(Request $request): ?array
    {
        $user = $request->user();
        $container = $request->route('container');

        if ($user === null || ! $container instanceof Container) {
            return null;
        }

        if (! Gate::forUser($user)->allows('view', $container)) {
            return null;
        }

        return $this->heroFigures->containerMonthCosts($user, $container);
    }

    /**
     * Ritar containerns inställningsmeny raden *Agents*? (issue 1483)
     *
     * **En delad prop och inte en flagga i varje kontroller**, av samma skäl
     * som `containerCounts` ovan: raden ritas av `ContainerSettingsLayout` på
     * varje containerinställningssida, och klienten får inte räkna fram
     * tillgången en andra gång — Pro-kravet sitter i
     * App\Http\Controllers\ContainerAgentController::available(), och den
     * läses här och inte i Vue.
     *
     * **`false` utom när alla tre gäller**: `$request->user()` finns,
     * `{container}`-parametern är en Container, och grinden `view` släpper in
     * henne. Grinden är nödvändig av samma skäl som `containerCounts` anger:
     * felsidan delar samma props, och en 403 på en främmande container får
     * inte bära dess menyrader.
     */
    private function containerAgentsAvailable(Request $request): bool
    {
        $user = $request->user();
        $container = $request->route('container');

        if ($user === null || ! $container instanceof Container) {
            return false;
        }

        if (! Gate::forUser($user)->allows('view', $container)) {
            return false;
        }

        return ContainerAgentController::available($user, $container);
    }

    /**
     * Den inloggade användaren och hennes konton, eller tomt för en gäst.
     *
     * ETT villkor högst upp, inte en `?->`-kedja per fält: ett fält som
     * glöms blir en null-krasch i en komponent, och ett som glöms i den
     * andra riktningen blir ett läckage. En gäst får `user: null` och
     * `accounts: []` — samma form som en inloggad får, så en komponent
     * aldrig behöver två avpackningsvägar.
     *
     * `accounts.subscription.plan` laddas i förväg. Utan det kostar varje
     * konto egna frågor och en sida med tre konton blir dyrare än en med
     * ett; med det är frågekostnaden konstant i antalet konton. Planen
     * själv kommer ur PlanResource::forAccount(), som äger sitt eget
     * memoiserade free-uppslag.
     */
    private function auth(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [
                'user' => null,
                'accounts' => [],
            ];
        }

        $user->loadMissing([
            'accounts.subscription.plan',
            'accounts.familyMembership.payer.subscription.plan',
            'accounts.familyMembership.payer.familyMembers',
            'accounts.familyMembers',
        ]);

        return [
            'user' => AuthUserResource::make($user)->resolve($request),
            'accounts' => $user->accounts
                ->map(fn (Account $account): array => AccountResource::make($account)->resolve($request))
                ->all(),
        ];
    }

    /**
     * Användarens favoriter som raddata åt skalet, eller tomt för en gäst —
     * se klassens docblock.
     *
     * Ett tidigt `return []` och inte en tom lista ur actionen: en gäst har
     * ingen att fråga för, och `ListFavorites` tar en `User`. Formen på
     * svaret är densamma som för en inloggad utan favoriter, så skalet aldrig
     * behöver två avpackningsvägar — samma regel som `auth()` ovan.
     *
     * `route(..., false)` ger en relativ adress, samma form skalet skriver
     * för hand i sina egna `<Link href="/dashboard">`.
     *
     * @return list<array{name: string, url: string}>
     */
    private function favorites(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        return $this->listFavorites->handle($user)
            ->map(fn (Item $item): array => [
                'name' => $item->name,
                'url' => route('containers.items.show', [$item->container, $item], false),
            ])
            ->values()
            ->all();
    }

    /**
     * Användarens senast besökta items som raddata åt skalet, eller tomt för
     * en gäst — se klassens docblock.
     *
     * **OPTIONAL, och det är skillnaden mot `favorites` ovan.** Favoriterna
     * delas med varje sida; den här listan hämtas bara när ytan som bär den
     * ritas — sidomenyn på mobilen eller sidopanelen över `md:` — genom en
     * partiell omladdning av just den här nyckeln ([[ADR-0049 Nyligen
     * besökta]] § Beslut). En sida där menyn aldrig öppnats frågar därför
     * aldrig efter den, och en vanlig sidladdning betalar ingenting.
     *
     * Ett tidigt `return []` och inte en tom lista ur actionen: en gäst har
     * ingen att fråga för, och ListRecentVisits tar en `User`. Formen på
     * svaret är densamma som för en inloggad utan besök, så skalet aldrig
     * behöver två avpackningsvägar — samma regel som `auth()` och
     * `favorites()`.
     *
     * **`visited_at` följer med som ISO 8601**, och det är skalet som räknar
     * om den till *Idag 10:24* eller *3 dagar sedan*: tidsstämpeln är ett
     * ögonblick, och regeln för hur den skrivs bor i
     * resources/js/composables/useRelativeDate.js och ingen annanstans
     * (issue 104 · [[ADR-0042 Designsystemet]]). Servern skickar därför
     * datumet och aldrig en färdig mening — samma linje som
     * `notifications()` ovan.
     *
     * `route(..., false)` ger en relativ adress, samma form som `favorites()`
     * och skalets egna `<Link href="/dashboard">`.
     *
     * @return list<array{name: string, container: string, url: string, visited_at: string}>
     */
    private function recentVisits(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        return $this->listRecentVisits->handle($user)
            ->map(fn (RecentVisit $visit): array => [
                'name' => $visit->item->name,
                'container' => $visit->item->container->name,
                'url' => route('containers.items.show', [$visit->item->container, $visit->item], false),
                'visited_at' => $visit->visited_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * Skalets containerlista som raddata, eller tomt för en gäst — se
     * klassens docblock.
     *
     * **OPTIONAL, som `recentVisits` ovan och av samma skäl.** Listan ritas i
     * desktopens sidopanel och i mobilens sidomeny (issue 169 ·
     * [[ADR-0050 Desktopdesignen]] § 1) och ingen annanstans: den hämtas av
     * en partiell omladdning av just den här nyckeln när någon av ytorna
     * ritas, och en sida där ingen av dem ritas frågar aldrig efter den.
     *
     * **Raden bär namn och ULID och ingenting mer.** Adressen byggs i
     * klienten ur ULID:n — samma form som `ContainerCard` — för målet är
     * containerns översikt, `/containers/{ulid}`, och den ruttens enda
     * variabel är just ULID:n. Formen är densamma som för en inloggad utan
     * containrar, så skalet aldrig behöver två avpackningsvägar — samma regel
     * som `auth()`, `favorites()` och `recentVisits()`.
     *
     * `kind` är `null` för högen och artens eget ord för de andra
     * ([[ADR-0036 Containerns art]]): fältet är fritt och har ingen
     * översättningsnyckel, så skalet skriver arten ordagrant och formulerar
     * själv vad högen heter (`dashboard.containers.others`).
     *
     * @return list<array{kind: string|null, containers: list<array{ulid: string, name: string}>}>
     */
    private function shellContainers(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        return $this->listShellContainers->handle($user);
    }

    /**
     * Items användaren får skapa i, grupperade per container — mållistan
     * bakom målväljaren, eller tomt för en gäst — se klassens docblock.
     *
     * **OPTIONAL, som `shellContainers` ovan och av samma skäl.** Listan ritas
     * bara i dialogen som väljer ett mål (issue 242), och den hämtas av en
     * partiell omladdning av just den här nyckeln när dialogen öppnas: en sida
     * där ingen dialog öppnats frågar aldrig efter den, och en vanlig
     * sidladdning betalar ingenting. Att listan är dyr är hela poängen — den
     * prövar `ItemPolicy::create` per item i varje container användaren når.
     *
     * Ett tidigt `return []` och inte en tom lista ur actionen: en gäst har
     * ingen att fråga för, och ListCreatableItems tar en `User`. Formen är
     * densamma som för en inloggad utan mål, så skalet aldrig behöver två
     * avpackningsvägar — samma regel som `auth()`, `favorites()` och
     * `recentVisits()`.
     *
     * @return list<array{container: array{ulid: string, name: string}, items: list<array{ulid: string, name: string}>}>
     */
    private function itemTargets(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        return $this->listCreatableItems->handle($user);
    }

    /**
     * Hjältens siffror — `{stats, costs}` — eller en tom form för en gäst, se
     * [[ADR-0090 Dashboardens hjälte]] § Tillägg 2026-11-22.
     *
     * **OPTIONAL, som listorna ovan och av samma skäl.** Beräkningen —
     * App\Actions\Dashboard\HeroFigures — frågar samma urval som `/tasks` och
     * summerar månadens kostnader, och den behövs bara på en sida som ritar
     * hjälten: `AppHero.vue` hämtar den genom en partiell omladdning av just
     * den här nyckeln när proppen saknas. En vanlig sidladdning bär den
     * aldrig, och en sida utan hjälte frågar aldrig efter den.
     *
     * **Dashboarden frågar aldrig**, trots att den ritar hjälten: sidan får
     * `stats` och `costs` som egna proppar och skickar dem till hjälten, så
     * talen räknas en gång och inte två.
     *
     * Ett tidigt tomt svar för en gäst och inte ett anrop ur actionen: en gäst
     * har ingen att räkna för, och formen är densamma som för en inloggad utan
     * containrar — samma regel som `favorites()`, `recentVisits()` och
     * `itemTargets()` ovan.
     *
     * @return array{stats: array{containers: int, tasks: int, overdue: int, inbox: int, next: int}, costs: array{totals: list<array<string, mixed>>}}
     */
    private function heroFigures(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [
                'stats' => ['containers' => 0, 'tasks' => 0, 'overdue' => 0, 'inbox' => 0, 'next' => 0],
                'costs' => ['totals' => []],
            ];
        }

        return $this->heroFigures->handle($user, $request);
    }

    /**
     * ADR-0138 § 4: en tyst notis (skapad utan leverans) för en vilande
     * container ska inte synas i klockan. Notiser från före vilan har en
     * leveransrad och visas som vanligt.
     *
     * @param  Builder<Notification>  $query
     */
    private function withoutSilentDormant(Builder $query, User $user): void
    {
        $dormant = app(DormantContainers::class)->idsForUser($user);

        if ($dormant === []) {
            return;
        }

        $query->where(function (Builder $q) use ($dormant): void {
            $q->whereNotIn('container_id', $dormant)
                ->orWhereNull('container_id')
                ->orWhereHas('deliveries');
        });
    }

    /**
     * Klockans siffra: antalet rader skapade EFTER `notifications_read_at`,
     * eller alla användaren har när kolumnen är NULL — se klassens docblock.
     *
     * **Strikt efter, och det är inte en detalj.** Tidsstämpeln är sekundär,
     * och den som öppnar klockan sätter den till `now()`. Med `>=` hade varje
     * rad skapad i samma sekund som öppningen räknats som oläst, och siffran
     * hade stått kvar på samma tal efter att användaren rensat den.
     *
     * **EN fråga, och ingen fråga alls för en gäst.** Tidsstämpeln ligger på
     * användarraden som `auth()` redan har läst, så uppslaget `(user_id,
     * created_at)` är hela kostnaden. En gäst har ingen att fråga för och får
     * noll — samma form som en inloggad utan olästa, så klockan aldrig
     * behöver två avpackningsvägar (samma regel som `auth()` och `favorites()`).
     */
    private function unreadNotificationCount(Request $request): int
    {
        $user = $request->user();

        if ($user === null) {
            return 0;
        }

        return Notification::query()
            ->where('user_id', $user->getKey())
            ->tap(fn (Builder $query) => $this->withoutSilentDormant($query, $user))
            ->when(
                $user->notifications_read_at !== null,
                fn (Builder $query): Builder => $query->where('created_at', '>', $user->notifications_read_at),
            )
            ->count();
    }

    /**
     * Notislistans märke: antalet olästa `in_app`-rader för en inloggad
     * person, annars 0 — se App\Actions\Notification\
     * CountUnreadInAppNotifications och [[ADR-0077 Notislistan i appen]] § 7.
     *
     * **En fråga, och ingen alls för en gäst.** Siffran behövs i toppraden på
     * varje sida, precis som `unreadNotificationCount`, och frågan går på
     * `notification (user_id, created_at)` med leveranssidan filtrerad genom
     * kanal- och läsindexet. Gästen har ingen att fråga för och får samma
     * nolla som en inloggad utan olästa — klockan behöver aldrig två
     * avpackningsvägar.
     *
     * @return array{unread: int}
     */
    private function notificationsSummary(Request $request): array
    {
        $user = $request->user();

        return [
            'unread' => $user instanceof User
                ? $this->countUnreadInAppNotifications->handle($user)
                : 0,
        ];
    }

    /**
     * Antalet i användarens inbox — uppgifterna plus bilagorna — eller 0 utan
     * en inbox. M27 · issue 245, se [[ADR-0054 Inboxen]] § 7.
     *
     * **En delad prop och inte en rad i varje kontroller**, av samma skäl som
     * `unreadNotificationCount` ovan: raden i sidopanelen ritas av skalet på
     * varje sida, och en siffra som bara stämmer på `/inbox` vore en siffra
     * som ljuger på de andra.
     *
     * **Två `count()` och ingen `ResolveInbox`.** Att läsa en siffra får
     * aldrig SKAPA en inbox — samma regel som `ListTodo::inboxItemId()` och
     * `InboxController::index()` (ADR-0054 § 1). Itemet slås upp på
     * `inbox_user_id`, och saknas det är talet 0: den som ännu inte fångat
     * något har en tom inbox, inte en som ska skapas.
     *
     * Uppgifterna räknas med SAMMA urval som `/inbox` och fliken *Inbox* på
     * `/tasks` (`ScheduleOccurrence::scopeTodoFor()` plus inbox-itemet, issue
     * 244), så siffran i panelen och listan på sidan är samma mängd. Bilagorna
     * är itemets bilagor — mjukraderade faller bort genom SoftDeletes' globala
     * scope, precis som i listan.
     */
    private function inboxCount(Request $request): int
    {
        $user = $request->user();

        if ($user === null) {
            return 0;
        }

        $itemId = Item::query()
            ->whereHas('container', fn (Builder $query): Builder => $query->where('inbox_user_id', $user->getKey()))
            ->orderBy('item.id')
            ->value('item.id');

        if ($itemId === null) {
            return 0;
        }

        $tasks = ScheduleOccurrence::query()
            ->todoFor($user, $user->accounts->pluck('id')->values()->all())
            ->whereHas('schedule', fn (Builder $query): Builder => $query->where('item_id', $itemId))
            ->count();

        $attachments = Attachment::query()->where('item_id', $itemId)->count();

        return $tasks + $attachments;
    }

    /**
     * Klockans lista: användarens tjugo senaste notiser, nyast först — den
     * optional-propp som bara en partiell omladdning hämtar.
     *
     * **Ingen annan användares rad kan komma med**, och det är hela urvalet:
     * klockan är personlig, och `user_id` är nyckeln. Raderna under den —
     * containern, subjectet — är uppslag för LÄNKEN och aldrig ett filter;
     * den som förlorat åtkomsten till ett item får sin rad ändå, för notisen
     * handlar om något som hände HENNE ([[Notiser]] § notification). Sidan
     * raden pekar på svarar 404 eller nekad åtkomst, och det är rätt svar:
     * raden är sann, målet finns inte längre för henne.
     *
     * **Rensningen är listans gräns och inte en radering** (issue 647).
     * `notifications_cleared_at` filtrerar bort allt skapat före Clear —
     * raderna ligger kvar i outboxen, för `notification` är ett register över
     * vad som HÄNT ([[ADR-0010 Notisarkitektur]] § Beslut) — och `NULL`
     * betyder att ingenting rensats. Gränsen är strikt, samma regel som
     * `unreadNotificationCount()`: en rad skapad i samma sekund som
     * rensningen hör till det rensade.
     *
     * **Subjectet hämtas per typ, i förväg.** Payloaden bär namn och inga
     * ULID:n (Beslut 5: data, aldrig text), så adressen till ett item måste
     * byggas ur raden själv — och `morphWith` ger hela listan i ett konstant
     * antal frågor i stället för en per rad.
     *
     * @return list<array{ulid: string, type: string, payload: array<string, mixed>, url: string|null, created_at: string}>
     */
    private function notifications(Request $request): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        return Notification::query()
            ->where('user_id', $user->getKey())
            ->tap(fn (Builder $query) => $this->withoutSilentDormant($query, $user))
            // Rensningen (issue 647): Clear sätter `notifications_cleared_at`
            // och gränsen flyttar listan. NULL betyder "har aldrig rensat"
            // och visar allt — samma form som `unreadNotificationCount()`
            // ovan, och av samma skäl: en befintlig användare ska inte mötas
            // av en tom panel hon aldrig bett om.
            ->when(
                $user->notifications_cleared_at !== null,
                fn (Builder $query): Builder => $query->where('created_at', '>', $user->notifications_cleared_at),
            )
            ->with([
                'container',
                'subject' => function (MorphTo $relation): void {
                    $relation->morphWith([
                        ScheduleOccurrence::class => ['schedule.item'],
                        Loan::class => ['item'],
                    ]);
                },
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::INBOX_LIMIT)
            ->get()
            ->map(fn (Notification $notification): array => [
                'ulid' => $notification->ulid,
                'type' => $notification->type,
                'payload' => $notification->payload,
                'url' => $this->notificationTarget->for($notification),
                'created_at' => $notification->created_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * Klockans inbjudningsrader: en per väntande inbjudan till användarens
     * VERIFIERADE adress, se issue 131 og [[M20 Kontot]] § 131.
     *
     * **Ur `invitation` och inte ur `notification`.** Ingen notisrad skrivs
     * för en inbjudan — typen togs bort i issue 146, eftersom mejlet går
     * direkt — och frågan går därför mot inbjudningstabellen, genom SAMMA
     * uppslag som listan på `/invitations`
     * (App\Support\Invitation\PendingInvitation::forUser()). Två
     * formuleringar av "vilka inbjudningar väntar för den här användaren"
     * hade glidit isär, och klockan hade kunnat visa en rad som sidan inte
     * visar.
     *
     * **Adressen byggs här och inte i JavaScript** (issue 51 § Beslut 7):
     * `/invitations` är statisk, men samma regel gäller varje adress som
     * lämnar servern, och den som en dag får en ULID i sig ska inte behöva
     * flyttas.
     *
     * En overifierad användare får en tom lista — samma svar som en inloggad
     * utan väntande, så klockan aldrig behöver två avpackningsvägar (samma
     * regel som `auth()`, `favorites()` och `notifications()`).
     *
     * `inviter` är en TEXT och inte ett namn: `invitation.invited_by_user_id`
     * är nullbar sedan issue 142 ([[ADR-0045 Radering av konto och person]]
     * § Beslut 2), och en nollställd inbjudare har ingen rad att hämta ett
     * namn ur. Meningen som bär namnet ligger i lang-filen
     * (`inbox.invitation.received` interpolerar `:inviter`), så
     * platshållaren måste ha ett värde — *Removed user* står där namnet
     * annars hade stått, och raden förblir begriplig.
     *
     * Jämförelsen mot `null` är rak och inte `?->`: Larastan ser
     * relationsproppar som aldrig nullbara, så `$invitation->invitedBy?->name
     * ?? ...` fälls av phpstan som onödigt — samma form som
     * App\Http\Resources\ScheduleOccurrenceResource använder för
     * `completedByAccount`.
     *
     * @return list<array{ulid: string, container: string, inviter: string, url: string}>
     */
    private function pendingInvitations(Request $request): array
    {
        $user = $this->verifiedUser($request);

        if ($user === null) {
            return [];
        }

        return $this->pendingInvitation->forUser($user)
            ->with(['container', 'invitedBy'])
            ->orderByDesc('created_at')
            // `id` skiljer rader med samma `created_at`: kolumnen har
            // sekundupplösning, och utan en andra nyckel är ordningen
            // mellan två inbjudningar från samma sekund godtycklig.
            ->orderByDesc('id')
            ->get()
            ->map(fn (Invitation $invitation): array => [
                'ulid' => $invitation->ulid,
                'container' => $invitation->container->name,
                'inviter' => $invitation->invitedBy === null
                    ? trans('ui.invitation.removed_inviter')
                    : $invitation->invitedBy->name,
                'url' => route('invitations.show', [], false),
            ])
            ->values()
            ->all();
    }

    /**
     * Siffrans inbjudningsdel: antalet väntande inbjudningar, eller noll för
     * en gäst och för en overifierad adress.
     *
     * `count()` och inte listans längd: siffran ritas på varje sida och
     * behöver inga rader, och en `COUNT(*)` mot indexet `(email, status)` är
     * vad den frågan är till för.
     */
    private function pendingInvitationCount(Request $request): int
    {
        $user = $this->verifiedUser($request);

        if ($user === null) {
            return 0;
        }

        return $this->pendingInvitation->forUser($user)->count();
    }

    /**
     * Användaren om hon är inloggad OCH har verifierat sin adress, annars
     * `null`.
     *
     * Verifieringen är hela identitetsbeviset när ingen token finns
     * ([[ADR-0003 Åtkomstmodell]]): klockan visar en inbjudan till en adress
     * bara när adressen är bevisat hennes. Grinden bor i
     * PendingInvitation::forUser(), som ger noll rader för en overifierad
     * adress; den här kontrollen är en genväg som sparar frågan, och samma
     * uppdelning som App\Http\Controllers\InvitationResponseController::
     * waiting() gör för tillståndet `unverified`.
     */
    private function verifiedUser(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User && $user->hasVerifiedEmail() ? $user : null;
    }
}
