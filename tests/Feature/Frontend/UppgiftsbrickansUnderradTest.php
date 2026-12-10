<?php

use App\Actions\Inbox\ResolveInbox;
use App\Actions\Schedule\ListTodo;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * M146 · issue 2286 · Underraden på uppgiftsbrickan, se
 * [[ADR-0052 Uppgifternas listor och uppgifter utan datum]]
 * § Uppföljning 2026-12-10.
 *
 * Brickan *Tasks due* räknar försenat och i dag och är oförändrad. Men en
 * container kan ha många öppna uppgifter utan datum och ändå visa 0, och nollan
 * läses som att det inte finns något att göra. Därför får brickan högst EN
 * dämpad underrad, och det första som gäller ritas: *Overdue*, sedan inboxen,
 * sedan *Next* — på dashboarden — och *Next* i containerns hjälte.
 *
 * Filen prövar båda sidorna:
 *
 * 1. **Servern**: `stats.inbox` och `stats.next` är samma tal som
 *    `ListTodo::gtdCounts()`, och `containerCounts.next` är samma tal som
 *    `gtdCounts($user, $container)['next']`. Containern får ingen inbox-nyckel.
 * 2. **Talen**: en uppgift i *Next* med datum räknas i `next`; en i *Someday*
 *    eller *Waiting* utan datum räknas inte — varken i `next` eller `tasks`.
 *    Talen följer inte växlarna.
 * 3. **Vyn**: radernas ordning och villkor, länken när det stora talet är 0,
 *    och att den nya raden varken bär ikon eller varningsfärg.
 *
 * Hjälparna har prefixet `underrad` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 *
 * Klockan pinnas till mitt på dagen UTC, som i DashboardbrickorTest: servern
 * går i UTC och användaren i Europe/Stockholm, och mellan 22 och 24 UTC är
 * hennes datum redan i morgondagen.
 */
beforeEach(function () {
    Carbon::setTestNow(Carbon::today()->setTime(12, 0));
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * En dag relativt serverns idag, som DATE-sträng.
 */
function underradDatum(int $dagar): string
{
    return Carbon::today()->addDays($dagar)->toDateString();
}

/**
 * Ett ägarkonto med en medlem i.
 *
 * @return array{0: Account, 1: User}
 */
function underradKonto(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    return [$konto, $anvandare];
}

/**
 * En container under kontot.
 */
function underradParm(Account $konto): Container
{
    return Container::factory()->for($konto, 'account')->create();
}

/**
 * Ett item i containern.
 */
function underradItem(Container $container, string $namn): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

/**
 * En öppen uppgift på itemet.
 *
 * `$lista` är `gtd_list`: `next`, `waiting`, `someday` eller `null` för en
 * förekomst i inboxen. Utan datum blir schemat `none` med tomt `anchor_date`
 * och förekomsten odaterad (ADR-0052 § 3).
 */
function underradUppgift(
    Item $item,
    ?string $due,
    string $titel,
    ?string $lista = ScheduleOccurrence::GTD_NEXT,
): ScheduleOccurrence {
    $schema = Schedule::factory()->for($item, 'item')->create([
        'title' => $titel,
        'recurrence_type' => $due === null ? 'none' : 'interval',
        'interval_unit' => 'month',
        'interval_count' => 12,
        'anchor_date' => $due,
        'lead_days' => 0,
        'is_active' => true,
    ]);

    return ScheduleOccurrence::factory()->create([
        'schedule_id' => $schema->id,
        'due_at' => $due,
        'visible_from' => $due === null ? null : underradDatum(-30),
        'status' => 'open',
        'gtd_list' => $lista,
    ]);
}

/**
 * En mottagare utanför ägarkontot, med en grant på ett item (`guest`).
 */
function underradGast(Container $container, Item $item): User
{
    $gast = User::factory()->create();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item->id,
        'grantee_type' => 'user',
        'grantee_id' => $gast->id,
        'level' => 'read',
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    return $gast;
}

/**
 * Källkoden med kommentarer borta — samma tre slag som grannfilerna rensar,
 * så att en mening i en kommentar inte kan nöja ett markup-prov.
 */
function underradKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Dashboardens `stats` ur ett svar.
 *
 * @return array{containers: int, tasks: int, overdue: int, inbox: int, next: int}
 */
function underradStats(TestResponse $svar): array
{
    /** @var array{containers: int, tasks: int, overdue: int, inbox: int, next: int} $stats */
    $stats = $svar->inertiaProps()['stats'];

    return $stats;
}

// --- servern, dashboarden --------------------------------------------------

/*
 * Klart när: dashboardens `stats` har `inbox` och `next`, och de är lika med
 * `gtdCounts($user)['inbox']` och `['next']`.
 *
 * Provet fyller alla fyra listorna — inbox, Next, Waiting och Someday — och
 * jämför brickan mot panelens eget tal i stället för mot ett uppräknat antal:
 * två formuleringar av samma fråga hade kunnat ge rätt tal i ett enkelt fall
 * och fel i nästa.
 */
it('räknar dashboardens inbox och next som panelens tal', function () {
    withoutVite();

    [, $anvandare] = underradKonto();

    // Inboxen är en plats, inte en lista (ADR-0054 § 5): uppgifterna ligger på
    // användarens inbox-item och bär `gtd_list = null`.
    $inboxItem = app(ResolveInbox::class)->handle($anvandare);

    underradUppgift($inboxItem, null, 'Obearbetad', null);
    underradUppgift($inboxItem, underradDatum(5), 'Inbox med datum', null);

    $container = underradParm($anvandare->accounts->first());
    $item = underradItem($container, 'Motorn');

    underradUppgift($item, underradDatum(3), 'Next med datum');
    underradUppgift($item, null, 'Next utan datum');
    underradUppgift($item, null, 'Someday', ScheduleOccurrence::GTD_SOMEDAY);
    underradUppgift($item, null, 'Waiting', ScheduleOccurrence::GTD_WAITING);

    $stats = underradStats(actingAs($anvandare)->get('/dashboard')->assertOk());
    $gtd = app(ListTodo::class)->gtdCounts($anvandare);

    expect($stats['inbox'])->toBe($gtd['inbox'])
        ->and($stats['inbox'])->toBe(2)
        ->and($stats['next'])->toBe($gtd['next'])
        ->and($stats['next'])->toBe(2);
});

/*
 * Klart när: samma likhet gäller en mottagare med en itemgrant, som bara
 * räknar sina egna items uppgifter.
 *
 * Det är läckagetestet: mottagaren har en grant på ett av två items, och båda
 * talen ska räkna hennes item och ingenting annat ([[ADR-0028 Åtkomst på
 * itemnivå]] § Konsekvenser).
 */
it('räknar bara mottagarens egna items i inbox och next', function () {
    withoutVite();

    [$konto] = underradKonto();

    $container = underradParm($konto);
    $mitt = underradItem($container, 'Motorn');
    $dolt = underradItem($container, 'Hemlig motor');

    underradUppgift($mitt, underradDatum(3), 'Min i Next');
    underradUppgift($dolt, underradDatum(4), 'Dold i Next');

    $mottagare = underradGast($container, $mitt);

    $svar = actingAs($mottagare)->get('/dashboard')->assertOk();
    $stats = underradStats($svar);
    $gtd = app(ListTodo::class)->gtdCounts($mottagare);

    expect($stats['next'])->toBe($gtd['next'])
        ->and($stats['next'])->toBe(1)
        ->and($stats['inbox'])->toBe($gtd['inbox'])
        ->and($stats['inbox'])->toBe(0);

    expect($svar->getContent())->not->toContain('Hemlig motor')
        ->and($svar->getContent())->not->toContain('Dold i Next');
});

// --- servern, containern ---------------------------------------------------

/*
 * Klart när: containerns `containerCounts` har `next`, och talet är lika med
 * `gtdCounts($user, $container)['next']`. Det finns ingen inbox-nyckel i
 * containern.
 *
 * Inboxen är användarens plats och hör aldrig till en container
 * (ADR-0054 § 5, ADR-0052 § Uppföljning 2026-12-10 § 3). Översiktens egna
 * `counts` är oförändrade — uppföljningen § 9 — så bara den delade proppen
 * bär det nya talet.
 */
it('räknar containerns next som containerns panel och utan inbox', function () {
    withoutVite();

    [$konto, $agare] = underradKonto();

    $container = underradParm($konto);
    $item = underradItem($container, 'Motorn');

    underradUppgift($item, underradDatum(3), 'Next med datum');
    underradUppgift($item, null, 'Someday', ScheduleOccurrence::GTD_SOMEDAY);
    underradUppgift($item, null, 'Waiting', ScheduleOccurrence::GTD_WAITING);

    $props = actingAs($agare)->get("/containers/{$container->ulid}")->assertOk()->inertiaProps();

    /** @var array{items: int, todos: int, next: int} $counts */
    $counts = $props['containerCounts'];

    expect($counts['next'])->toBe(app(ListTodo::class)->gtdCounts($agare, $container)['next'])
        ->and($counts['next'])->toBe(1)
        ->and($counts)->not->toHaveKey('inbox');

    // Översiktens egna tal är orörda: ingen `next` där.
    expect($props['counts'])->toBe(['items' => 1, 'todos' => 0]);
});

// --- talen -----------------------------------------------------------------

/*
 * Klart när: en uppgift i *Next* med datum räknas i `next`. En uppgift i
 * *Someday* eller *Waiting* utan datum räknas inte, varken i `next` eller i
 * `tasks`.
 *
 * `tasks` är försenat plus i dag, så en framtida daterad rad räknas aldrig
 * där; `next` räknar hela *Next*, med eller utan datum (ADR-0052
 * § Uppföljning 2026-12-10 § 4). *Someday* och *Waiting* är med flit inte
 * något att ta tag i.
 */
it('räknar Next men inte Someday eller Waiting', function () {
    withoutVite();

    [$konto, $anvandare] = underradKonto();

    $item = underradItem(underradParm($konto), 'Motorn');

    underradUppgift($item, underradDatum(10), 'Next framåt');
    underradUppgift($item, null, 'Someday utan datum', ScheduleOccurrence::GTD_SOMEDAY);
    underradUppgift($item, null, 'Waiting utan datum', ScheduleOccurrence::GTD_WAITING);

    $stats = underradStats(actingAs($anvandare)->get('/dashboard')->assertOk());

    expect($stats['next'])->toBe(1)
        ->and($stats['tasks'])->toBe(0)
        ->and($stats['overdue'])->toBe(0);
});

/*
 * Klart när: talen följer inte `show_upcoming_tasks` och inte
 * `show_read_only_tasks`.
 *
 * Samma skäl som uppföljningen 2026-12-08 § 1: talet är användarens hela
 * GTD-läge och inte det hon valt att visa just nu. Mottagaren har bara läsrätt,
 * så `show_read_only_tasks` skulle ha dolt raden i panelen — men talet står
 * kvar.
 */
it('låter inte inbox- och next-talen följa växlarna', function () {
    withoutVite();

    [$konto] = underradKonto();

    $container = underradParm($konto);
    $item = underradItem($container, 'Motorn');

    underradUppgift($item, underradDatum(10), 'Next framåt');

    $mottagare = underradGast($container, $item);

    $pa = actingAs($mottagare)->get('/dashboard')->assertOk()->inertiaProps();

    $mottagare->update([
        'show_upcoming_tasks' => false,
        'show_read_only_tasks' => false,
    ]);

    $av = actingAs($mottagare)->get('/dashboard')->assertOk()->inertiaProps();

    /** @var array{inbox: int, next: int} $paStats */
    $paStats = $pa['stats'];
    /** @var array{inbox: int, next: int} $avStats */
    $avStats = $av['stats'];

    expect($avStats['inbox'])->toBe($paStats['inbox'])
        ->and($avStats['next'])->toBe($paStats['next'])
        ->and($avStats['next'])->toBe(1);

    // Panelen däremot följer växeln: den läsbara raden är borta där.
    $containerProps = actingAs($mottagare)->get("/containers/{$container->ulid}")->assertOk()->inertiaProps();

    /** @var array{items: int, todos: int, next: int} $counts */
    $counts = $containerProps['containerCounts'];

    expect($counts['next'])->toBe(1);
});

// --- vyn, dashboarden ------------------------------------------------------

/*
 * Klart när: med försenade uppgifter står bara *Overdue*-raden; utan försenade
 * men med något i inboxen står `:count in inbox`; utan båda men med *Next*
 * står `:count next`; utan något av dem står ingen rad.
 *
 * Det första som gäller ritas, och bara en rad (ADR-0052 § Uppföljning
 * 2026-12-10 § 2). Provet läser kedjan i källkoden: `v-if` *Overdue*, sedan
 * `v-else-if` inboxen, sedan `v-else-if` *Next* — alla med `> 0`, så en nolla
 * varken ger en tom rad eller en rad med noll.
 */
it('ritar högst en underrad i dashboardens uppgiftsbricka', function () {
    $brickorna = underradKod('components/DashboardStats.vue');

    $overdue = strpos($brickorna, 'v-if="props.stats.overdue > 0"');
    $inbox = strpos($brickorna, 'v-else-if="props.stats.inbox > 0"');
    $next = strpos($brickorna, 'v-else-if="props.stats.next > 0"');

    expect($overdue)->not->toBeFalse()
        ->and($inbox)->not->toBeFalse()
        ->and($next)->not->toBeFalse()
        ->and($inbox)->toBeGreaterThan($overdue)
        ->and($next)->toBeGreaterThan($inbox);

    // Överdue-raden är oförändrad.
    expect($brickorna)->toContain("t('dashboard.stats.overdue', { count: props.stats.overdue })");

    // De två nya raderna: dämpad ton, ingen ikon, ingen varningsfärg, ingen
    // egen länk (den ligger inuti brickans länk).
    foreach ([
        'inbox' => 'dashboard.stats.inbox',
        'next' => 'dashboard.stats.next',
    ] as $nyckel => $textnyckel) {
        preg_match('#<p\s+v-else-if="props\.stats\.'.$nyckel.' > 0"(.*?)</p>#s', $brickorna, $träff);

        $rad = $träff[1] ?? '';

        expect($rad)->toContain('mt-1 text-meta')
            ->and($rad)->toContain(':class="sublineTone"')
            ->and($rad)->toContain("t('{$textnyckel}', { count: props.stats.{$nyckel} })")
            ->and($rad)->not->toContain('<UiIcon')
            ->and($rad)->not->toContain('text-danger')
            ->and($rad)->not->toContain('<Link')
            ->and($rad)->not->toContain('<a ');
    }
});

/*
 * Klart när: den nya raden har samma ton som *Files* / *Text* i `HeroStorage`
 * när tonen är på bild.
 *
 * På dashboarden följer raden `props.tone`, så att den går att läsa både på
 * glaset och på ytan. Det är samma två toner som lagringskortet väljer mellan.
 */
it('ger den nya raden lagringskortets dämpade ton', function () {
    $brickorna = underradKod('components/DashboardStats.vue');

    expect($brickorna)->toContain("props.tone === 'on-image' ? 'text-ink-on-accent' : 'text-ink-subtle'");
});

/*
 * Klart när: texten inte pluraliseras (issue 52, beslut 4).
 */
it('skriver underraderna utan pluralisering', function () {
    expect(trans('ui.dashboard.stats.inbox', ['count' => 1], 'en'))->toBe('1 in inbox')
        ->and(trans('ui.dashboard.stats.inbox', ['count' => 3], 'en'))->toBe('3 in inbox')
        ->and(trans('ui.dashboard.stats.next', ['count' => 1], 'en'))->toBe('1 next')
        ->and(trans('ui.dashboard.stats.next', ['count' => 2], 'en'))->toBe('2 next')
        ->and(trans('ui.container.overview.next', ['count' => 1], 'en'))->toBe('1 next');
});

// --- vyn, länken -----------------------------------------------------------

/*
 * Klart när: när det stora talet är 0 och en ny rad står leder brickan till
 * `/inbox`, `/tasks?list=next` eller `/containers/<ULID>/tasks?list=next`.
 * Annars är länken oförändrad.
 *
 * Adresserna binds mot ruttabellen i stället för att skrivas av i provet: en
 * flyttad rutt faller här och inte först i webbläsaren. Raden själv är aldrig
 * en länk — den ligger inuti brickans.
 */
it('låter dashboardens bricka följa underraden när talet är noll', function () {
    expect(route('inbox', [], false))->toBe('/inbox')
        ->and(route('tasks', [], false).'?list=next')->toBe('/tasks?list=next');

    $brickorna = underradKod('components/DashboardStats.vue');

    expect($brickorna)->toContain(':href="tasksHref"')
        ->toContain("return '/inbox';")
        ->toContain("return '/tasks?list=next';")
        ->toContain("return '/tasks';")
        // Länken följer bara raden när det stora talet är 0.
        ->and($brickorna)->toContain('if (props.stats.tasks > 0)');
});

it('låter containerns bricka följa underraden när talet är noll', function () {
    [, , $container] = underradKontextMedContainer();

    expect(route('containers.tasks', $container, false).'?list=next')
        ->toBe("/containers/{$container->ulid}/tasks?list=next");

    $hjalten = underradKod('components/ContainerHero.vue');

    expect($hjalten)->toContain(':href="tasksHref"')
        ->toContain('`/containers/${props.container.ulid}/tasks?list=next`')
        ->toContain('`/containers/${props.container.ulid}/tasks`')
        ->and($hjalten)->toContain('(counts.value?.todos ?? 0) > 0');
});

// --- vyn, containerns hjälte ----------------------------------------------

/*
 * Klart när: containerns hjälte visar `:count next` när containerns *Next* har
 * något, och annars ingen rad.
 *
 * Ingen inbox-rad finns i containern (ADR-0054 § 5). Raden har ingen ikon och
 * ingen varningsfärg — bara *Overdue* är röd.
 */
it('ritar en dämpad next-rad i containerns hjälte och annars ingen', function () {
    $hjalten = underradKod('components/ContainerHero.vue');

    preg_match('#<p\s+v-if="counts\.next > 0"(.*?)</p>#s', $hjalten, $träff);

    $rad = $träff[1] ?? '';

    expect($rad)->toContain('mt-1 text-meta text-ink-on-accent')
        ->and($rad)->toContain("t('container.overview.next', { count: counts.next })")
        ->and($rad)->not->toContain('<UiIcon')
        ->and($rad)->not->toContain('text-danger')
        ->and($rad)->not->toContain('<Link')
        ->and($rad)->not->toContain('<a ');

    // Containern bär ingen inbox-rad: varken proppen eller texten nämns.
    expect($hjalten)->not->toContain('containerCounts.inbox')
        ->and($hjalten)->not->toContain('dashboard.stats.inbox');
});

/**
 * Ett ägarkonto, en medlem och en container — för rutt-provets ULID.
 *
 * @return array{0: Account, 1: User, 2: Container}
 */
function underradKontextMedContainer(): array
{
    [$konto, $anvandare] = underradKonto();

    return [$konto, $anvandare, underradParm($konto)];
}
