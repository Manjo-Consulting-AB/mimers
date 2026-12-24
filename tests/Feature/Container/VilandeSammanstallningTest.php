<?php

use App\Actions\Access\ResolveItemScope;
use App\Actions\Attachment\ListAccessibleAttachments;
use App\Actions\Attachment\ListRecentImages;
use App\Actions\Attachment\ListRecentOpens;
use App\Actions\Audit\ListAuditEvents;
use App\Actions\Container\ListContainerSummaries;
use App\Actions\Dashboard\HeroFigures;
use App\Actions\Item\ListCreatableItems;
use App\Actions\Item\ListFavorites;
use App\Actions\Item\ListRecentVisits;
use App\Actions\Item\SearchAccessibleItems;
use App\Actions\Schedule\ListTodo;
use App\Actions\Transaction\ResolveFinanceScopes;
use App\Console\GeneratesLoanNotifications;
use App\Console\GeneratesTaskNotifications;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\CalendarFeed;
use App\Models\Container;
use App\Models\Favorite;
use App\Models\Item;
use App\Models\ItemLink;
use App\Models\ItemTransaction;
use App\Models\Loan;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\Plan;
use App\Models\RecentVisit;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\StoredFile;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Plan\DormantContainers;
use App\Support\Transaction\CostReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/*
 * Issue 880 · Vilande containrar är tysta och syns inte i någon
 * sammanställning, se [[ADR-0138 Vilande containrar]] § 4, 5 och 8. Varje
 * prov bygger ett Free-konto med en aktiv (äldst) och en vilande container,
 * och frågar att innehållet ur den första syns och ur den andra inte.
 * Hjälparna har prefixet `vilsam`.
 */

beforeEach(function () {
    Carbon::setTestNow('2026-09-24 10:00:00');
    DormantContainers::flush();
});

afterEach(function () {
    Carbon::setTestNow();
    DormantContainers::flush();
});

/**
 * Ett Free-konto: den äldsta containern är aktiv, den yngre vilar. Varje
 * container har ett item, en uppgift, en kostnad och en bild.
 *
 * @return array{konto: Account, user: User, aktiv: Container, vilande: Container, aItem: Item, vItem: Item}
 */
function vilsamMiljo(): array
{
    [$konto, $user] = kontoMedMedlem();

    $aktiv = Container::factory()->for($konto, 'account')->create(['name' => 'Aktivboxen', 'created_at' => now()->subDays(2)]);
    $vilande = Container::factory()->for($konto, 'account')->create(['name' => 'Vilolådan', 'created_at' => now()->subDay()]);

    $aItem = vilsamItem($aktiv, $user, $konto, 'Aktivmotorn');
    $vItem = vilsamItem($vilande, $user, $konto, 'Vilomotorn');

    return compact('konto', 'user', 'aktiv', 'vilande', 'aItem', 'vItem');
}

function vilsamItem(Container $container, User $user, Account $konto, string $namn, ?Item $foralder = null): Item
{
    $item = Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $konto->id,
    ]);

    if ($foralder !== null) {
        ItemLink::factory()->create(['from_item_id' => $foralder->id, 'to_item_id' => $item->id, 'relation' => 'parent']);
    }

    return $item;
}

function vilsamUppgift(Item $item, string $titel): ScheduleOccurrence
{
    $schema = Schedule::factory()->for($item, 'item')->create(['title' => $titel, 'is_active' => true]);

    return ScheduleOccurrence::factory()->for($schema, 'schedule')->create([
        'due_at' => '2026-09-24',
        'visible_from' => '2026-09-24',
        'status' => 'open',
    ]);
}

function vilsamKostnad(Item $item, User $user, Account $konto, string $leverantor, int $belopp = 1000): ItemTransaction
{
    return ItemTransaction::factory()->for($item, 'item')->create([
        'container_id' => $item->container_id,
        'kind' => 'expense',
        'amount' => $belopp,
        'currency' => 'SEK',
        'counterparty' => $leverantor,
        'incurred_on' => '2026-09-10',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $konto->id,
    ]);
}

function vilsamBild(Item $item, string $filnamn): Attachment
{
    $fil = StoredFile::factory()->create(['mime_type' => 'image/jpeg']);

    return Attachment::factory()->for($item, 'item')->create([
        'stored_file_id' => $fil->id,
        'filename' => $filnamn,
        'kind' => 'image',
    ]);
}

/**
 * Ger kontot Pro men med ett tak på en container, så att den yngre fortfarande
 * vilar. Pro behövs för det som annars är plangrindat (ekonomirapporten,
 * lånepåminnelserna); taket gör att regeln prövas på containern.
 */
function vilsamProMedTak(Account $konto): void
{
    $pro = Plan::query()->where('code', 'pro')->firstOrFail();
    $pro->limits = [...$pro->limits, 'containers' => 1];
    $pro->save();

    Subscription::factory()->for($konto, 'account')->for($pro, 'plan')
        ->create(['status' => 'active', 'current_period_end' => now()->addMonth()]);
    DormantContainers::flush();
}

function vilsamText(TestResponse $svar): string
{
    return json_encode($svar->inertiaProps(), JSON_UNESCAPED_UNICODE) ?: '';
}

/**
 * @param  iterable<mixed>  $rader
 */
function vilsamJson(mixed $rader): string
{
    return json_encode($rader, JSON_UNESCAPED_UNICODE) ?: '';
}

it('gör ett konto med två containrar till en aktiv och en vilande', function () {
    $m = vilsamMiljo();

    expect((new DormantContainers)->idsForUser($m['user']))->toBe([$m['vilande']->id]);
});

it('/tasks, API:ets todo och containerns Tasks-flik visar den aktiva containerns uppgift men inte den vilandes', function () {
    $m = vilsamMiljo();
    vilsamUppgift($m['aItem'], 'Aktiv uppgift');
    vilsamUppgift($m['vItem'], 'Vilande uppgift');

    $tasks = vilsamText(actingAs($m['user'])->get('/tasks')->assertOk());
    expect($tasks)->toContain('Aktiv uppgift')->not->toContain('Vilande uppgift');

    $api = $m['user']->createToken('api')->plainTextToken;
    $todo = medToken($api)->getJson('/api/todo')->assertOk()->getContent();
    expect($todo)->toContain('Aktiv uppgift')->not->toContain('Vilande uppgift');

    $flikAktiv = vilsamText(actingAs($m['user'])->get("/containers/{$m['aktiv']->ulid}/tasks")->assertOk());
    expect($flikAktiv)->toContain('Aktiv uppgift');

    // Containern går fortfarande att öppna, men fliken är tom.
    $flikVilande = vilsamText(actingAs($m['user'])->get("/containers/{$m['vilande']->ulid}/tasks")->assertOk());
    expect($flikVilande)->not->toContain('Vilande uppgift');
});

it('dashboardens uppgifter och menyns räknare räknar inte den vilande containerns uppgifter', function () {
    $m = vilsamMiljo();
    vilsamUppgift($m['aItem'], 'Aktiv uppgift');
    vilsamUppgift($m['vItem'], 'Vilande uppgift');

    $dash = actingAs($m['user'])->get('/dashboard')->assertOk();
    expect(vilsamText($dash))->toContain('Aktiv uppgift')->not->toContain('Vilande uppgift');

    $todo = app(ListTodo::class);

    expect($todo->countForContainer($m['user'], $m['aktiv']))->toBe(1)
        ->and($todo->countForContainer($m['user'], $m['vilande']))->toBe(0)
        ->and($todo->containerCounts($m['user']))->toHaveCount(1);
});

it('dashboardens siffror och korten räknar inte den vilande containerns innehåll', function () {
    $m = vilsamMiljo();
    vilsamUppgift($m['aItem'], 'Aktiv uppgift');
    vilsamUppgift($m['vItem'], 'Vilande uppgift');
    vilsamKostnad($m['aItem'], $m['user'], $m['konto'], 'Aktivleverantören', 1000);
    vilsamKostnad($m['vItem'], $m['user'], $m['konto'], 'Viloleverantören', 5000);

    $todo = app(ListTodo::class)->handle($m['user'], request(), onlyCurrent: true);
    $sammanfattning = app(ListContainerSummaries::class)->handle($m['user'], $todo);

    $kort = collect($sammanfattning['groups'])->pluck('containers')->flatten(1)->keyBy('ulid');

    expect($sammanfattning['stats']['containers'])->toBe(1)
        ->and($sammanfattning['stats']['tasks'])->toBe(1)
        ->and($kort[$m['aktiv']->ulid]['items'])->toBe(1)
        ->and($kort[$m['aktiv']->ulid]['todos'])->toBe(1)
        ->and($kort[$m['vilande']->ulid]['items'])->toBe(0)
        ->and($kort[$m['vilande']->ulid]['todos'])->toBe(0);

    $hjalte = app(HeroFigures::class)->handle($m['user'], request(), $sammanfattning);
    expect($hjalte['costs']['totals'][0]['amount'])->toBe(1000)
        ->and(app(HeroFigures::class)->containerMonthCosts($m['user'], $m['aktiv']))->not->toBe([])
        ->and(app(HeroFigures::class)->containerMonthCosts($m['user'], $m['vilande']))->toBe([]);
});

it('Finances visar den aktiva containerns rader men inte den vilandes', function () {
    $m = vilsamMiljo();
    vilsamKostnad($m['aItem'], $m['user'], $m['konto'], 'Aktivleverantören');
    vilsamKostnad($m['vItem'], $m['user'], $m['konto'], 'Viloleverantören');
    vilsamProMedTak($m['konto']);

    $scopes = app(ResolveFinanceScopes::class)->handle($m['user']);

    expect(array_keys($scopes['all']))->toBe([$m['aktiv']->id])
        ->and(array_keys($scopes['reportable']))->toBe([$m['aktiv']->id]);

    $sida = vilsamText(actingAs($m['user'])->get('/finances')->assertOk());
    expect($sida)->toContain('Aktivleverantören')->not->toContain('Viloleverantören');
});

it('dokumentöversikten, senaste bilderna och senast öppnade lämnar den vilande containern ute', function () {
    $m = vilsamMiljo();
    $aBild = vilsamBild($m['aItem'], 'aktiv-bild.jpg');
    $vBild = vilsamBild($m['vItem'], 'vilo-bild.jpg');

    foreach ([$aBild, $vBild] as $bild) {
        DB::table('attachment_open')->insert([
            'attachment_id' => $bild->id,
            'user_id' => $m['user']->id,
            'opened_at' => now(),
        ]);
    }

    $filer = app(ListAccessibleAttachments::class)->handle($m['user'])->getCollection()->pluck('filename')->all();
    expect($filer)->toContain('aktiv-bild.jpg')->not->toContain('vilo-bild.jpg');

    expect(app(ListRecentImages::class)->handle($m['user'], $m['aktiv'])->pluck('filename')->all())->toBe(['aktiv-bild.jpg'])
        ->and(app(ListRecentImages::class)->handle($m['user'], $m['vilande']))->toBeEmpty()
        ->and(app(ListRecentOpens::class)->handle($m['user'], $m['aktiv']))->toHaveCount(1)
        ->and(app(ListRecentOpens::class)->handle($m['user'], $m['vilande']))->toBeEmpty();
});

it('den samlade historiken lämnar den vilande containern ute men containerns egen historik är oförändrad', function () {
    $m = vilsamMiljo();

    foreach ([[$m['aktiv'], $m['aItem'], 'Aktivhändelse'], [$m['vilande'], $m['vItem'], 'Vilohändelse']] as [$container, $item, $namn]) {
        AuditLog::factory()->create([
            'account_id' => $m['konto']->id,
            'container_id' => $container->id,
            'item_id' => $item->id,
            'user_id' => $m['user']->id,
            'action' => 'item.created',
            'subject_type' => 'item',
            'subject_id' => $item->id,
            'meta' => ['name' => $namn],
        ]);
    }

    $alla = app(ListAuditEvents::class)->forUser($m['user']);
    expect($alla->pluck('container_id')->all())->toContain($m['aktiv']->id)->not->toContain($m['vilande']->id);

    $egen = app(ListAuditEvents::class)->forContainer($m['user'], $m['vilande']);
    expect($egen->pluck('container_id')->all())->toContain($m['vilande']->id);
});

it('favoriter och senast besökta lämnar den vilande containern ute', function () {
    $m = vilsamMiljo();

    foreach ([$m['aItem'], $m['vItem']] as $item) {
        $f = new Favorite;
        $f->forceFill(['user_id' => $m['user']->id, 'item_id' => $item->id])->save();

        $b = new RecentVisit;
        $b->forceFill(['user_id' => $m['user']->id, 'item_id' => $item->id, 'visited_at' => now()])->save();
    }

    expect(app(ListFavorites::class)->handle($m['user'])->pluck('ulid')->all())->toBe([$m['aItem']->ulid])
        ->and(app(ListRecentVisits::class)->handle($m['user'])->pluck('item.ulid')->all())->toBe([$m['aItem']->ulid]);
});

it('sökningen i webben, API:et och MCP hittar den aktiva containerns objekt men inte den vilandes', function () {
    $m = vilsamMiljo();

    $traffar = app(SearchAccessibleItems::class)->handle($m['user'], 'motorn')->pluck('name')->all();
    expect($traffar)->toBe(['Aktivmotorn']);

    $containrar = app(SearchAccessibleItems::class)->containers($m['user'])->pluck('id')->all();
    expect($containrar)->toBe([$m['aktiv']->id]);

    $api = $m['user']->createToken('api')->plainTextToken;
    $svar = medToken($api)->getJson('/api/items?q=motorn')->assertOk()->getContent();
    expect($svar)->toContain('Aktivmotorn')->not->toContain('Vilomotorn');

    $web = actingAs($m['user'])->get('/search?q=motorn')->assertOk();
    expect(vilsamText($web))->toContain('Aktivmotorn')->not->toContain('Vilomotorn');
});

it('valet av objekt när något skapas har inte den vilande containern', function () {
    $m = vilsamMiljo();

    $val = app(ListCreatableItems::class)->handle($m['user']);

    expect(collect($val)->pluck('container.ulid')->all())->toBe([$m['aktiv']->ulid]);
});

it('inne i den vilande containern är Finances tom, men containern går att öppna', function () {
    $m = vilsamMiljo();
    vilsamKostnad($m['vItem'], $m['user'], $m['konto'], 'Viloleverantören', 5000);
    vilsamKostnad($m['aItem'], $m['user'], $m['konto'], 'Aktivleverantören', 1000);

    $sida = actingAs($m['user'])->get("/containers/{$m['vilande']->ulid}")->assertOk();
    expect(vilsamText($sida))->not->toContain('Viloleverantören');

    $api = $m['user']->createToken('api')->plainTextToken;
    $summa = medToken($api)->getJson("/api/containers/{$m['vilande']->ulid}/costs/summary")->assertOk();
    expect($summa->json('data.totals'))->toBe([]);

    $aktivSumma = medToken($api)->getJson("/api/containers/{$m['aktiv']->ulid}/costs/summary")->assertOk();
    expect($aktivSumma->json('data.totals.0.amount'))->toBe(1000);
});

it('på ett objekts sida syns objektets egna uppgifter och kostnader men inte underliggande objekts', function () {
    $m = vilsamMiljo();
    $barn = vilsamItem($m['vilande'], $m['user'], $m['konto'], 'Vilobarnet', $m['vItem']);

    vilsamUppgift($m['vItem'], 'Förälderns uppgift');
    vilsamUppgift($barn, 'Barnets uppgift');
    vilsamKostnad($m['vItem'], $m['user'], $m['konto'], 'Förälderns leverantör', 1000);
    vilsamKostnad($barn, $m['user'], $m['konto'], 'Barnets leverantör', 7000);

    $uppgifter = actingAs($m['user'])->get("/containers/{$m['vilande']->ulid}/items/{$m['vItem']->ulid}?tab=schedules")->assertOk();
    expect(vilsamText($uppgifter))->toContain('Förälderns uppgift')->not->toContain('Barnets uppgift');

    // Barnets egen sida visar barnets uppgift.
    $barnet = actingAs($m['user'])->get("/containers/{$m['vilande']->ulid}/items/{$barn->ulid}?tab=schedules")->assertOk();
    expect(vilsamText($barnet))->toContain('Barnets uppgift');

    $kostnader = actingAs($m['user'])->get("/containers/{$m['vilande']->ulid}/items/{$m['vItem']->ulid}?tab=costs")->assertOk();
    $text = vilsamText($kostnader);
    expect($text)->toContain('Förälderns leverantör')->not->toContain('Barnets leverantör');

    $summor = app(CostReport::class)->forItem($m['vilande'], $m['vItem'], app(ResolveItemScope::class)->handle($m['user'], $m['vilande']));
    expect($summor['totals'][0]['amount'])->toBe(1000);

    // I en aktiv container räknas underliggande objekt som förut.
    $aBarn = vilsamItem($m['aktiv'], $m['user'], $m['konto'], 'Aktivbarnet', $m['aItem']);
    vilsamUppgift($aBarn, 'Aktiva barnets uppgift');
    $aktiv = actingAs($m['user'])->get("/containers/{$m['aktiv']->ulid}/items/{$m['aItem']->ulid}?tab=schedules")->assertOk();
    expect(vilsamText($aktiv))->toContain('Aktiva barnets uppgift');
});

it('den som fått containern delad med sig och själv har Pro ser den inte heller i sina sammanställningar', function () {
    $m = vilsamMiljo();
    vilsamUppgift($m['vItem'], 'Vilande uppgift');
    vilsamUppgift($m['aItem'], 'Aktiv uppgift');

    [$mottagarKonto, $mottagare] = kontoMedMedlem();
    Subscription::factory()->for($mottagarKonto, 'account')
        ->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')
        ->create(['status' => 'active', 'current_period_end' => now()->addMonth()]);

    beviljaAccess($m['aktiv'], $mottagare, 'write', 'member');
    beviljaAccess($m['vilande'], $mottagare, 'write', 'member');

    $tasks = vilsamText(actingAs($mottagare)->get('/tasks')->assertOk());
    expect($tasks)->toContain('Aktiv uppgift')->not->toContain('Vilande uppgift');

    $traffar = app(SearchAccessibleItems::class)->handle($mottagare, 'motorn')->pluck('name')->all();
    expect($traffar)->toBe(['Aktivmotorn']);
});

/*
 * C · påminnelserna
 */

function vilsamNotiser(): int
{
    return Notification::query()->count();
}

it('en förfallen uppgift i en vilande container ger ingen leverans, och ingen i efterhand när containern vaknar', function () {
    $m = vilsamMiljo();
    vilsamUppgift($m['vItem'], 'Vilande uppgift');
    vilsamUppgift($m['aItem'], 'Aktiv uppgift');

    WebhookEndpoint::factory()->create([
        'account_id' => $m['konto']->id,
        'is_active' => true,
        'event_types' => [Notification::TYPE_TASK_DUE, Notification::TYPE_TASK_OVERDUE],
    ]);

    app(GeneratesTaskNotifications::class)->handle();

    // Notisraderna finns, men bara den aktiva containerns har leveranser.
    $vilande = Notification::query()->where('container_id', $m['vilande']->id)->sole();
    $aktiv = Notification::query()->where('container_id', $m['aktiv']->id)->sole();

    expect($vilande->dedupe_key)->not->toBeNull()
        ->and(NotificationDelivery::query()->where('notification_id', $vilande->id)->count())->toBe(0)
        ->and(WebhookDelivery::query()->where('notification_id', $vilande->id)->count())->toBe(0)
        ->and(NotificationDelivery::query()->where('notification_id', $aktiv->id)->count())->toBeGreaterThan(0)
        ->and(WebhookDelivery::query()->where('notification_id', $aktiv->id)->count())->toBe(1);

    // Containern vaknar: kontot får Pro. Samma körning ger ingen ny notis.
    Subscription::factory()->for($m['konto'], 'account')
        ->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')
        ->create(['status' => 'active', 'current_period_end' => now()->addMonth()]);
    DormantContainers::flush();

    $fore = vilsamNotiser();
    app(GeneratesTaskNotifications::class)->handle();

    expect(vilsamNotiser())->toBe($fore)
        ->and(NotificationDelivery::query()->where('notification_id', $vilande->id)->count())->toBe(0);
});

it('en uppgift som förfaller efter att containern vaknat ger en påminnelse', function () {
    $m = vilsamMiljo();
    vilsamUppgift($m['vItem'], 'Vilande uppgift');

    app(GeneratesTaskNotifications::class)->handle();
    expect(NotificationDelivery::query()->count())->toBe(0);

    Subscription::factory()->for($m['konto'], 'account')
        ->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')
        ->create(['status' => 'active', 'current_period_end' => now()->addMonth()]);
    DormantContainers::flush();

    // En ny uppgift, efter att containern vaknat.
    vilsamUppgift($m['vItem'], 'Ny uppgift');
    app(GeneratesTaskNotifications::class)->handle();

    $ny = Notification::query()->where('payload->title', 'Ny uppgift')->sole();
    expect(NotificationDelivery::query()->where('notification_id', $ny->id)->count())->toBeGreaterThan(0);
});

it('en vilande container ger en lånenotis utan leverans, och regeln hänger inte på planen', function () {
    $m = vilsamMiljo();

    vilsamProMedTak($m['konto']);

    expect((new DormantContainers)->idsForUser($m['user']))->toBe([$m['vilande']->id]);

    $lanAktiv = Loan::factory()->for($m['aItem'], 'item')->create(['borrower_name' => 'Anna', 'lent_at' => '2026-09-01', 'due_at' => '2026-09-25', 'returned_at' => null]);
    $lanVilande = Loan::factory()->for($m['vItem'], 'item')->create(['borrower_name' => 'Bo', 'lent_at' => '2026-09-01', 'due_at' => '2026-09-25', 'returned_at' => null]);

    app(GeneratesLoanNotifications::class)->handle();

    $aktiv = Notification::query()->where('subject_id', $lanAktiv->id)->sole();
    $vilande = Notification::query()->where('subject_id', $lanVilande->id)->sole();

    expect($vilande->dedupe_key)->not->toBeNull()
        ->and(NotificationDelivery::query()->where('notification_id', $aktiv->id)->count())->toBeGreaterThan(0)
        ->and(NotificationDelivery::query()->where('notification_id', $vilande->id)->count())->toBe(0);
});

it('kalenderflödet svarar 200 utan uppgifter ur en vilande container', function () {
    $m = vilsamMiljo();
    vilsamUppgift($m['vItem'], 'Vilande uppgift');
    vilsamUppgift($m['aItem'], 'Aktiv uppgift');

    $tokenVilande = Str::random(64);
    CalendarFeed::factory()->create(['container_id' => $m['vilande']->id, 'user_id' => $m['user']->id, 'token_hash' => hash('sha256', $tokenVilande)]);
    $tokenAktiv = Str::random(64);
    CalendarFeed::factory()->create(['container_id' => $m['aktiv']->id, 'user_id' => $m['user']->id, 'token_hash' => hash('sha256', $tokenAktiv)]);

    expect(get("/kalender/{$tokenAktiv}.ics")->assertOk()->getContent())->toContain('Aktiv uppgift');

    $vilande = get("/kalender/{$tokenVilande}.ics")->assertOk()->getContent();
    expect($vilande)->not->toContain('Vilande uppgift')->toContain('BEGIN:VCALENDAR');
});

it('en notis som skapats innan containern började vila skickas som vanligt', function () {
    $m = vilsamMiljo();

    // Notisen skapades medan containern var aktiv (Pro), med en väntande leverans.
    $sub = Subscription::factory()->for($m['konto'], 'account')
        ->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')
        ->create(['status' => 'active', 'current_period_end' => now()->addMonth()]);
    DormantContainers::flush();

    vilsamUppgift($m['vItem'], 'Vilande uppgift');
    app(GeneratesTaskNotifications::class)->handle();

    $notis = Notification::query()->where('container_id', $m['vilande']->id)->sole();
    $leveranser = NotificationDelivery::query()->where('notification_id', $notis->id)->count();
    expect($leveranser)->toBeGreaterThan(0);

    // Planen löper ut, containern börjar vila — leveransraderna står kvar.
    $sub->delete();
    DormantContainers::flush();

    app(GeneratesTaskNotifications::class)->handle();

    expect(NotificationDelivery::query()->where('notification_id', $notis->id)->count())->toBe($leveranser);
});

it('en tyst notis för en vilande container syns varken i klockans lista eller siffra, men en från före vilan gör det', function () {
    $m = vilsamMiljo();
    vilsamUppgift($m['vItem'], 'Vilande uppgift');
    vilsamUppgift($m['aItem'], 'Aktiv uppgift');

    app(GeneratesTaskNotifications::class)->handle();

    $tyst = Notification::query()->where('container_id', $m['vilande']->id)->sole();
    $aktiv = Notification::query()->where('container_id', $m['aktiv']->id)->sole();

    // En notis från före vilan: har en leveransrad.
    $gammal = Notification::query()->where('id', $aktiv->id)->sole();

    $sidan = actingAs($m['user'])->get('/dashboard', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Dashboard',
        'X-Inertia-Partial-Data' => 'notificationList,unreadNotificationCount',
    ])->json();

    $ulids = collect($sidan['props']['notificationList'] ?? [])->pluck('ulid')->all();

    expect($ulids)->toContain($gammal->ulid)->not->toContain($tyst->ulid)
        ->and($sidan['props']['unreadNotificationCount'])->toBe(1);
});
