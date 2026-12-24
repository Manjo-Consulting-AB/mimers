<?php

// rott-pa-basen: issue 77b — ordbyte i prosa (kommentar och testnamn), ingen kodändring; bas och head delar applikationskod.

use App\Actions\Plan\ReadPlanUsage;
use App\Actions\Plan\StartDowngrade;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Item;
use App\Models\Plan;
use App\Models\StoredFile;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 66a · Plansidan — planen, förbrukningen mot gränserna och
 * nedgraderingens pris, se App\Http\Controllers\Settings\PlanController,
 * App\Actions\Plan\ReadPlanUsage, resources/js/pages/Settings/Plan.vue,
 * [[Planer och kvoter]] och [[ADR-0009 Kvoter och livscykel]].
 *
 * Filen prövar SIDAN ovanpå rättighetslagret. Gränserna, kontrollpunkterna och
 * räknaren prövas av tests/Feature/Plan/PlanTest.php (25),
 * tests/Feature/Kvot/* (26a/26b, 27a/27b, 28) och tests/Feature/Frontend/
 * TakgransTest.php (53a) — alla gröna utan en enda ändrad förväntan.
 *
 * "Klart när" i issuen motsvaras var sitt test nedan, med undantag för "ingen
 * svensk sträng står kvar i en .vue-fil; varje nyckel finns i katalogen", som
 * vaktas av tests/Feature/Frontend/SprakTest.php — den läser varje fil under
 * resources/js/.
 *
 * Hjälparna har prefixet `planvy` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs, och tests/Feature/Plan har redan
 * `planKonto`, `planMedlem` och liknande.
 */

/**
 * Ett konto och en medlem i angiven roll. Free-planen kräver ingen fixture —
 * planraderna kommer ur migrationen (issue 25 § Beslut 2) — och är
 * utgångsläget för gränstesterna.
 *
 * @return array{0: Account, 1: User}
 */
function planvyKonto(string $roll = 'owner'): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => $roll]);

    return [$konto, $anvandare];
}

/**
 * Samma konto, men på Pro — 25 GB utrymme, obegränsat antal containers och
 * funktionerna på (issue 25 § Beslut 2).
 */
function planvyPro(Account $konto): Account
{
    Subscription::factory()
        ->for($konto)
        ->for(Plan::where('code', 'pro')->firstOrFail())
        ->create();

    return $konto;
}

/**
 * Räknarraden för ett konto, satt direkt: sidan läser `usage_counter` och
 * ingenting annat (Beslut 8), så testerna måste kunna styra talet utan att
 * gå genom en uppladdning.
 */
function planvyRaknare(Account $konto, int $storageBytes, int $containers = 0): void
{
    UsageCounter::factory()->create([
        'account_id' => $konto->id,
        'storage_bytes' => $storageBytes,
        'container_count' => $containers,
    ]);
}

/**
 * En bilaga på ett item i kontots container, med en stored_file av exakt storlek
 * och en given skapartid — förhandsvisningen sorterar på `created_at`
 * fallande, så testerna måste kunna styra ordningen.
 */
function planvyBilaga(Account $konto, User $anvandare, int $byteSize, Carbon $skapad): Attachment
{
    $container = Container::factory()->for($konto, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $anvandare->id,
        'created_by_account_id' => $konto->id,
    ]);

    $storedFile = StoredFile::factory()->create(['byte_size' => $byteSize]);

    return Attachment::factory()->for($item, 'item')->create([
        'stored_file_id' => $storedFile->id,
        'uploaded_by_user_id' => $anvandare->id,
        'billed_account_id' => $konto->id,
        'created_at' => $skapad,
        'updated_at' => $skapad,
    ]);
}

/**
 * Sidans props, så att ett test kan läsa dem som en array i stället för genom
 * AssertableInertia — samma teknik som webhookvyProps() i WebhookvyTest.
 *
 * @return array<string, mixed>
 */
function planvyProps(User $anvandare, ?Account $konto = null): array
{
    $url = '/settings/plan'.($konto === null ? '' : "?account={$konto->ulid}");

    /** @var array{props: array<string, mixed>} $sida */
    $sida = actingAs($anvandare)->get($url)->assertOk()->viewData('page');

    return $sida['props'];
}

/**
 * Ett antal gigabyte i byte — gränserna i planerna är binära (1 GB = 1 GiB).
 */
function planvyGb(float $antal): int
{
    return (int) round($antal * 1024 * 1024 * 1024);
}

/**
 * Ett antal megabyte i byte — Free-planens gräns är 500 * 1024 * 1024.
 */
function planvyMb(float $antal): int
{
    return (int) round($antal * 1024 * 1024);
}

/**
 * En nyckel finns och är inte tom. Samma kontroll som
 * WebhookvyTest gör för händelsetyperna, och skälet är detsamma: en nyckel som
 * saknas i katalogen syns som en nyckel i vyn.
 */
function planvyNyckel(string $nyckel): void
{
    $mening = trans($nyckel, [], 'en');

    expect($mening)->not->toBe($nyckel, "{$nyckel} saknas");
    expect(trim((string) $mening))->not->toBe('', "{$nyckel} är tom");
}

/*
 * Beslut 1: en rutt, bakom `auth`.
 */
it('skickar en utloggad besökare till inloggningen från plansidan', function () {
    withoutVite();

    get('/settings/plan')->assertRedirect('/login');
});

/*
 * Klart när: `/settings/plan` visar det valda kontots plan med namn, pris och
 * period.
 *
 * Namnet slås upp på `code` i lang/ (Beslut 9), priset formateras av servern
 * och gratiskontot säger "kostnadsfritt" i stället för "€0.00" — talet är rätt
 * och meningen fel.
 */
it('visar det valda kontots plan med namn, pris och period', function () {
    withoutVite();

    [$konto, $anvandare] = planvyKonto();

    $props = planvyProps($anvandare, $konto);

    expect($props['plan']['code'])->toBe('free')
        ->and($props['plan']['period'])->toBe('year')
        ->and($props['plan']['price'])->toBe(trans('ui.plan.price_free', [], 'en'));

    planvyNyckel('ui.plan.names.free');
    planvyNyckel('ui.plan.price_free');
    planvyNyckel('ui.plan.period.year');

    planvyPro($konto);

    $pro = planvyProps($anvandare, $konto);

    expect($pro['plan']['code'])->toBe('pro')
        ->and($pro['plan']['period'])->toBe('year')
        ->and($pro['plan']['price'])->toBe('€39.00');
});

/*
 * Namnet slås upp i vyn på `plan.names.{code}`, så provet kontrollerar att
 * planens kod når vyn och att katalogen har ett riktigt namn för den — en
 * saknad nyckel visas annars som den råa nyckeln.
 */
it('har ett namn i katalogen för varje betald plankod', function (string $kod, string $namn) {
    withoutVite();

    [$konto, $anvandare] = planvyKonto();

    Subscription::factory()
        ->for($konto)
        ->for(Plan::where('code', $kod)->firstOrFail())
        ->create();

    $props = planvyProps($anvandare, $konto);

    expect($props['plan']['code'])->toBe($kod);

    $nyckel = "ui.plan.names.{$kod}";
    $visat = trans($nyckel, [], 'en');

    expect($visat)->not->toBe($nyckel, "{$nyckel} saknas")
        ->and($visat)->not->toStartWith('plan.names.')
        ->and($visat)->toBe($namn);
})->with([
    'pro' => ['pro', 'Pro'],
    'pro_plus' => ['pro_plus', 'Pro+'],
    'pro_founder' => ['pro_founder', 'Pro'],
    'pro_plus_founder' => ['pro_plus_founder', 'Pro+'],
]);

/*
 * Klart när: alla numeriska gränser och alla sex funktioner visas, de
 * numeriska som förbrukning eller gräns och funktionerna som ingår/ingår inte
 * (Beslut 4, och M171 · issue #2520).
 *
 * Fyra numeriska nycklar läses som förbrukning, versionstaket och
 * agentgränserna som gränser, och de sex funktionerna frågas genom
 * `Entitlements::assertFeature()` — samma metod grinden nekar med. Varje
 * nyckel har en etikett, och en ny rad i planens JSON som glöms i språkfilen
 * faller här i stället för att synas som en nyckel.
 */
it('visar de numeriska gränserna och de sex funktionerna', function () {
    withoutVite();

    [$konto, $anvandare] = planvyKonto();
    planvyRaknare($konto, 0, 1);

    $props = planvyProps($anvandare, $konto);

    expect($props['usage']['containers'])->toBe(['used' => 1, 'limit' => 1])
        ->and($props['usage']['storage']['limitBytes'])->toBe(planvyMb(500))
        ->and($props['usage']['maxFile']['limitBytes'])->toBe(10 * 1024 * 1024)
        ->and($props['usage']['sharedUsersPerContainer']['limit'])->toBe(1)
        ->and($props['usage']['versioningMaxVersions'])->toBe(['limit' => 3])
        ->and($props['usage']['mcpRateFactor'])->toBe(['limit' => 0])
        ->and($props['usage']['familyMembers'])->toBe(['limit' => 0]);

    expect(array_column($props['features'], 'key'))->toBe(ReadPlanUsage::FEATURES);
    expect(array_column($props['features'], 'included'))->toBe([false, false, false, false, false, false]);

    foreach (ReadPlanUsage::FEATURES as $funktion) {
        planvyNyckel("ui.plan.features.{$funktion}");
    }

    foreach (['containers', 'storage_bytes', 'max_file_bytes', 'shared_users_per_container', 'versioning_max_versions', 'mcp_rate_factor', 'family_members'] as $nyckel) {
        planvyNyckel("ui.plan.limits.{$nyckel}");
    }

    planvyNyckel('ui.plan.limits.per_item');
    planvyNyckel('ui.plan.limits.family_people');
    planvyNyckel('ui.plan.limits.standard');
    planvyNyckel('ui.plan.limits.times_standard');

    // Och att sidan faktiskt LÄSER dem: en nyckel som finns men inte används är
    // en varning ingen ser.
    $vy = File::get(resource_path('js/pages/Settings/Plan.vue'));

    foreach (['containers', 'storage_bytes', 'max_file_bytes', 'shared_users_per_container', 'versioning_max_versions', 'mcp_rate_factor', 'family_members'] as $nyckel) {
        expect($vy)->toContain("plan.limits.{$nyckel}");
    }

    expect($vy)->toContain('plan.features.');

    // Pro: funktionerna på utom prioriterad support, och de obegränsade
    // gränserna som `null`.
    planvyPro($konto);

    $pro = planvyProps($anvandare, $konto);

    expect(array_column($pro['features'], 'included'))->toBe([true, true, true, true, true, false])
        ->and($pro['usage']['containers']['limit'])->toBeNull()
        ->and($pro['usage']['sharedUsersPerContainer']['limit'])->toBeNull()
        ->and($pro['usage']['versioningMaxVersions'])->toBe(['limit' => 10])
        ->and($pro['usage']['mcpRateFactor'])->toBe(['limit' => 1]);
});

/*
 * Klart när: planvyn visar versionstaket, agentgränserna och supporten för
 * kontots plan — Free, Pro och Pro+ (M171 · issue #2520, [[ADR-0119 Startsidan
 * och prissidan]] § Tillägg 2026-12-17 (3)).
 */
it('visar versionstaket, agentgränserna och supporten för Free, Pro och Pro+', function () {
    withoutVite();

    [$freeKonto, $freeAnvandare] = planvyKonto();
    $free = planvyProps($freeAnvandare, $freeKonto);

    expect($free['usage']['versioningMaxVersions']['limit'])->toBe(3)
        ->and($free['usage']['mcpRateFactor']['limit'])->toBe(0)
        ->and(array_column($free['features'], 'included', 'key')['priority_support'])->toBeFalse();

    [$proKonto, $proAnvandare] = planvyKonto();
    planvyPro($proKonto);
    $pro = planvyProps($proAnvandare, $proKonto);

    expect($pro['usage']['versioningMaxVersions']['limit'])->toBe(10)
        ->and($pro['usage']['mcpRateFactor']['limit'])->toBe(1)
        ->and(array_column($pro['features'], 'included', 'key')['priority_support'])->toBeFalse();

    [$plusKonto, $plusAnvandare] = planvyKonto();
    Subscription::factory()
        ->for($plusKonto)
        ->for(Plan::where('code', 'pro_plus')->firstOrFail())
        ->create();
    $plus = planvyProps($plusAnvandare, $plusKonto);

    expect($plus['usage']['versioningMaxVersions']['limit'])->toBe(20)
        ->and($plus['usage']['mcpRateFactor']['limit'])->toBe(2)
        ->and(array_column($plus['features'], 'included', 'key')['priority_support'])->toBeTrue();

    expect(trans('ui.plan.limits.versioning_max_versions', [], 'en'))->toBe('Version history')
        ->and(trans('ui.plan.limits.mcp_rate_factor', [], 'en'))->toBe('Agent request limits')
        ->and(trans('ui.plan.features.priority_support', [], 'en'))->toBe('Priority support')
        ->and(trans('ui.plan.limits.per_item', [], 'en'))->toBe(':count per item')
        ->and(trans('ui.plan.limits.standard', [], 'en'))->toBe('Standard')
        ->and(trans('ui.plan.limits.times_standard', [], 'en'))->toBe(':factor× standard');
});

/*
 * Klart när: ändras en planrads `limits` ändras planvyn utan ny kod (M171 ·
 * issue #2520).
 */
it('följer en ändrad planrad utan ny kod', function () {
    withoutVite();

    [$konto, $anvandare] = planvyKonto();

    $free = Plan::where('code', 'free')->firstOrFail();
    $free->update([
        'limits' => [
            ...$free->limits,
            'versioning_max_versions' => 7,
            'mcp_rate_factor' => 3,
            'priority_support' => true,
        ],
    ]);

    $props = planvyProps($anvandare, $konto);

    expect($props['usage']['versioningMaxVersions']['limit'])->toBe(7)
        ->and($props['usage']['mcpRateFactor']['limit'])->toBe(3)
        ->and(array_column($props['features'], 'included', 'key')['priority_support'])->toBeTrue();
});

/*
 * Klart när (M177 · issue 2562, [[ADR-0128 Pro+ Familj]] § Beslut 1):
 * planvyn har samma rad som `/pricing` — läst ur kontots
 * `limits.family_members`, 0 är Not included, annars talet plus ett, utan
 * hårdkodat tal.
 */
it('visar Family sharing ur planens limits.family_members för Free, Pro och Pro+', function () {
    withoutVite();

    [$freeKonto, $freeAnvandare] = planvyKonto();
    expect(planvyProps($freeAnvandare, $freeKonto)['usage']['familyMembers'])->toBe(['limit' => 0]);

    [$proKonto, $proAnvandare] = planvyKonto();
    planvyPro($proKonto);
    expect(planvyProps($proAnvandare, $proKonto)['usage']['familyMembers'])->toBe(['limit' => 0]);

    [$plusKonto, $plusAnvandare] = planvyKonto();
    Subscription::factory()
        ->for($plusKonto)
        ->for(Plan::where('code', 'pro_plus')->firstOrFail())
        ->create();
    expect(planvyProps($plusAnvandare, $plusKonto)['usage']['familyMembers'])->toBe(['limit' => 4]);

    $plus = Plan::where('code', 'pro_plus')->firstOrFail();
    $plus->update([
        'limits' => [...$plus->limits, 'family_members' => 6],
    ]);

    expect(planvyProps($plusAnvandare, $plusKonto)['usage']['familyMembers'])->toBe(['limit' => 6]);

    $vy = File::get(resource_path('js/pages/Settings/Plan.vue'));

    expect($vy)->toContain("plan.limits.family_people', { count: props.usage.familyMembers.limit + 1 }")
        ->and($vy)->not->toContain('Up to 5 people')
        ->and(trans('ui.plan.limits.family_members', [], 'en'))->toBe('Family sharing')
        ->and(trans('ui.plan.limits.family_people', [], 'en'))->toBe('Up to :count people, sharing the storage')
        ->and(trans('ui.plan.limits.family_people', ['count' => 5], 'en'))->toBe('Up to 5 people, sharing the storage');
});

it('skriver inga gränser i Plan.vue', function () {
    $vy = File::get(resource_path('js/pages/Settings/Plan.vue'));

    expect($vy)->not->toContain('500 MB')
        ->and($vy)->not->toContain('1024 * 1024');
});

/*
 * Klart när: `null` som gräns visas som obegränsat, aldrig som noll eller full
 * stapel (Beslut 4).
 *
 * `null` betyder obegränsat, och den enda buggen som spelar roll på den här
 * sidan är att göra det till ett tal. Pro:s tak för containers och delade
 * användare är `null`; ett tak som saknas ger ingen andel och därmed ingen
 * stapel — en full stapel mot en gräns som inte finns vore påhittad.
 *
 * Planens JSON ändras direkt och inte genom tests/Support/Testhjalpare.php:s
 * `sättPlangräns()`, som tar `int|bool` och inte kan uttrycka obegränsat.
 */
it('visar en obegränsad gräns som obegränsat och aldrig som en stapel', function () {
    withoutVite();

    [$konto, $anvandare] = planvyKonto();
    planvyPro($konto);
    planvyRaknare($konto, planvyGb(2), 4);

    $props = planvyProps($anvandare, $konto);

    // Pro:s utrymme är 5 GB och förbrukningen 2 GB: stapeln finns och är
    // 40 procent, inte full.
    expect($props['usage']['storage']['percent'])->toBe(40)
        ->and($props['usage']['storage']['limitLabel'])->toBe('5 GB')
        ->and($props['usage']['storage']['usedLabel'])->toBe('2 GB');

    // Ett plan utan tak på utrymmet: ingen andel, ingen etikett att rita en
    // stapel mot — och förbrukningen står kvar som byten.
    $pro = Plan::where('code', 'pro')->firstOrFail();
    $limits = $pro->limits;
    $limits['storage_bytes'] = null;
    $pro->update(['limits' => $limits]);

    $utanTak = planvyProps($anvandare, $konto);

    expect($utanTak['usage']['storage']['limitBytes'])->toBeNull()
        ->and($utanTak['usage']['storage']['limitLabel'])->toBeNull()
        ->and($utanTak['usage']['storage']['percent'])->toBeNull()
        ->and($utanTak['usage']['storage']['usedBytes'])->toBe(planvyGb(2))
        ->and($utanTak['usage']['maxFile']['limitLabel'])->toBe('64 MB');

    planvyNyckel('ui.plan.unlimited');
});

/*
 * Klart när: utrymmet visas i läsbara byten och som andel av taket.
 *
 * Bytena formateras av servern med Number::fileSize() (Beslut 4) — samma
 * formatering som kvotfelmeningarna i 60a och som
 * resources/js/components/attachmentPresentation.js speglar. Ett halvt tak
 * ska bli 50 procent och "250 MB av 500 MB".
 */
it('visar utrymmet i läsbara byten och som andel av taket', function () {
    withoutVite();

    [$konto, $anvandare] = planvyKonto();
    planvyRaknare($konto, planvyMb(250));

    $props = planvyProps($anvandare, $konto);

    expect($props['usage']['storage']['usedBytes'])->toBe(planvyMb(250))
        ->and($props['usage']['storage']['usedLabel'])->toBe('250 MB')
        ->and($props['usage']['storage']['limitLabel'])->toBe('500 MB')
        ->and($props['usage']['storage']['percent'])->toBe(50)
        ->and($props['usage']['maxFile']['limitLabel'])->toBe('10 MB');
});

/*
 * Klart när: förbrukningen kommer ur `usage_counter` och räknas inte om i
 * kontrollern (Beslut 8).
 *
 * Kontot har en räknare på 2 GB och INGA bilagor alls. En `SUM(byte_size)` i
 * kontrollern hade visat noll, eller varit en andra sanning vid sidan av
 * räknaren — och räknaren är den kontrollerna faktiskt nekar med.
 */
it('läser förbrukningen ur räknaren och räknar aldrig om den', function () {
    withoutVite();

    [$konto, $anvandare] = planvyKonto();
    planvyPro($konto);
    planvyRaknare($konto, planvyGb(2));

    expect(Attachment::query()->count())->toBe(0);

    $props = planvyProps($anvandare, $konto);

    expect($props['usage']['storage']['usedBytes'])->toBe(planvyGb(2))
        ->and($props['usage']['storage']['usedLabel'])->toBe('2 GB');
});

/*
 * Klart när: en användare som är medlem i flera konton kan byta konto, och
 * siffrorna följer med (Beslut 1 och 2).
 *
 * Väljaren listar ALLA hennes konton — att utelämna ett vore att dölja en
 * knapp — och `?account=` avgör vilket svar sidan visar. Utan parameter visas
 * det första, och `account` säger alltid vilket konto siffrorna gäller.
 */
it('byter konto och låter siffrorna följa med', function () {
    withoutVite();

    [$ena, $anvandare] = planvyKonto();
    $andra = Account::factory()->create(['name' => 'Andra varvet']);
    $andra->users()->attach($anvandare, ['role' => 'member']);

    planvyRaknare($ena, planvyGb(0.25), 1);
    planvyRaknare($andra, planvyGb(0.75), 3);

    $props = planvyProps($anvandare, $ena);

    expect($props['accounts'])->toHaveCount(2)
        ->and($props['account']['ulid'])->toBe($ena->ulid)
        ->and($props['usage']['storage']['usedLabel'])->toBe('256 MB')
        ->and($props['usage']['containers']['used'])->toBe(1);

    $props = planvyProps($anvandare, $andra);

    expect($props['account']['ulid'])->toBe($andra->ulid)
        ->and($props['usage']['storage']['usedLabel'])->toBe('768 MB')
        ->and($props['usage']['containers']['used'])->toBe(3);

    actingAs($anvandare)->get('/settings/plan')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Settings/Plan')
            ->has('accounts', 2)
            ->has('plan')
            ->has('status')
            ->has('usage')
            ->has('features', 6)
    );
});

/*
 * Klart när: ett konto användaren inte är medlem i ger 403 (Beslut 2).
 *
 * Grinden är App\Policies\AccountPolicy::viewStorage(), som betyder exakt "får
 * se kontots förbrukning". Den prövas mot DET valda kontot — aldrig mot
 * användarens första — så en handskriven ULID till någon annans konto varken
 * blir en tom sida eller visar den användarens egna siffror. Ett ULID som inte
 * finns alls är 404, som varje annan rutt med en `{account}`-parameter.
 */
it('ger 403 för ett konto användaren inte är medlem i', function () {
    withoutVite();

    [$mitt, $anvandare] = planvyKonto();
    [$annans] = planvyKonto();

    actingAs($anvandare)
        ->get("/settings/plan?account={$annans->ulid}")
        ->assertForbidden();

    actingAs($anvandare)
        ->get('/settings/plan?account=01JZZZZZZZZZZZZZZZZZZZZZZZ')
        ->assertNotFound();

    // Och hennes eget konto svarar som vanligt.
    actingAs($anvandare)
        ->get("/settings/plan?account={$mitt->ulid}")
        ->assertOk();
});

/*
 * Klart när: ett `read_only`-konto visar orsaken och antalet dagar kvar av
 * fristen, räknat på serverns datum (Beslut 5).
 *
 * Fristen är tre månader och räknas ut av App\Actions\Plan\StartDowngrade —
 * sidan läser `grace_until` och räknar aldrig om den. Tiden står still i
 * testet, så talet är exakt 90 dygn: 15 januari till 15 april 2026.
 */
it('visar orsaken och antalet dagar kvar av fristen', function () {
    withoutVite();

    Carbon::setTestNow('2026-01-15 10:00:00');

    [$konto, $anvandare] = planvyKonto();
    planvyPro($konto);
    planvyRaknare($konto, planvyGb(30));

    (new StartDowngrade)->handle($konto, 'over_quota');

    $props = planvyProps($anvandare, $konto);

    expect($props['status']['code'])->toBe('read_only')
        ->and($props['status']['reason'])->toBe('over_quota')
        ->and($props['status']['graceDaysLeft'])->toBe(90);

    // Kontot behåller sin plan medan fristen löper: nedgraderingen är steg 1,
    // och gränsen krymper först när bilagorna faktiskt raderas (issue 28).
    expect($props['plan']['code'])->toBe('pro');

    // En dag kvar är singular, och vyn väljer nyckel på talet — 62a:s två
    // pluralnycklar, som issuen pekar ut (Beslut 5).
    $konto->subscription->update(['grace_until' => now()->addDay()]);

    expect(planvyProps($anvandare, $konto)['status']['graceDaysLeft'])->toBe(1);

    planvyNyckel('ui.plan.status.over_quota');
    planvyNyckel('ui.plan.status.payment_failed');
    planvyNyckel('ui.plan.status.inactivity');

    $vy = File::get(resource_path('js/pages/Settings/Plan.vue'));

    expect($vy)->toContain('plan.status.')
        ->and($vy)->toContain('trash.expires.day')
        ->and($vy)->toContain('trash.expires.days');

    Carbon::setTestNow();
});

/*
 * Klart när: ett konto utan prenumeration kraschar inte och visar gratisnivåns
 * gränser.
 *
 * `Account::currentPlan()` faller tillbaka på free (issue 25 § Beslut 6), och
 * sidan läser gratisplanens fyra gränser och de fem funktionerna utan att någon
 * prenumerationsrad finns. Ett `read_only`-konto utan prenumeration har ingen
 * frist att räkna på — `graceDaysLeft` är `null`, och vyn utelämnar raden.
 */
it('kraschar inte för ett konto utan prenumeration', function () {
    withoutVite();

    [$konto, $anvandare] = planvyKonto();

    $konto->update(['status' => 'read_only', 'read_only_reason' => 'payment_failed']);

    $props = planvyProps($anvandare, $konto);

    expect($props['plan']['code'])->toBe('free')
        ->and($props['status']['reason'])->toBe('payment_failed')
        ->and($props['status']['graceDaysLeft'])->toBeNull()
        ->and($props['usage']['containers']['limit'])->toBe(1)
        ->and($props['usage']['storage']['limitBytes'])->toBe(planvyMb(500));
});

/*
 * Klart när: avsnittet om nedgradering visar texten ordagrant, med `lead`
 * framhävt överst och stegens titlar i fetstil.
 *
 * Texten är statisk och bor i lang/ under `plan.downgrade.*`. Varje nyckel
 * jämförs mening för mening, så ett ordbyte i katalogen faller här. Ingen
 * nyckel bär markup — fetstilen är titelns plats i mallen.
 */
it('förklarar nedgraderingen med lead först och titel och brödtext per steg', function () {
    $katalog = 'ui.plan.downgrade';

    expect(trans("{$katalog}.heading", [], 'en'))
        ->toBe('What happens if you downgrade?')
        ->and(trans("{$katalog}.lead", [], 'en'))
        ->toBe('After three months, data is deleted for good, but only until your account fits within the Free plan. Containers are never deleted.')
        ->and(trans("{$katalog}.intro", [], 'en'))
        ->toBe('Only in your own containers, and only as much as it takes to fit within the Free plan: attachments first, and only if that is not enough, items. A downgrade never deletes a container. Containers beyond what your plan includes are paused.')
        ->and(trans("{$katalog}.kept", [], 'en'))
        ->toBe('Containers are never deleted by a downgrade. Only what goes beyond the Free plan\'s limits is removed, and only until the account fits.');

    // Stegen, ordagrant: titeln är det som står i fetstil, brödtexten det som
    // följer. Sista steget har bara en titel — ingen tom sträng i katalogen.
    $steg = [
        'freeze' => [
            'Your account becomes read-only.',
            'If a payment fails or your subscription ends, you can still view and export everything, but you can\'t add or change anything. Nothing is deleted.',
        ],
        'choose' => [
            'You choose what to remove.',
            'Your attachments are what take up the space. You\'ll see them listed, largest first, and decide which ones to keep. What you remove is deleted permanently and frees up space right away.',
        ],
        'grace' => [
            'You have three months.',
            'Renew your subscription or export your data. We\'ll remind you a month and a week before anything is removed.',
        ],
        'purge' => [
            'Otherwise, data is deleted automatically,',
            'only until your account fits within the Free plan: attachments first (those in the trash, then the newest), and only if that is not enough, items (those in the trash, then the newest). Only in your own containers. It is deleted permanently and does not go to the trash.',
        ],
        'restore' => [
            'Your account returns to Free.',
            null,
        ],
    ];

    foreach ($steg as $nyckel => [$titel, $brödtext]) {
        expect(trans("{$katalog}.steps.{$nyckel}.title", [], 'en'))->toBe($titel);

        if ($brödtext !== null) {
            expect(trans("{$katalog}.steps.{$nyckel}.body", [], 'en'))->toBe($brödtext);
        }
    }

    // Ingen sträng bär markup: fetstilen hör till mallen, inte till orden.
    foreach (Arr::dot(trans($katalog, [], 'en')) as $nyckel => $varde) {
        expect($varde)->not->toContain('<', "{$katalog}.{$nyckel} bär markup");
    }

    $vy = File::get(resource_path('js/pages/Settings/Plan.vue'));

    // `lead` står före stegen, och den är framhävd: större än stegens text och
    // i fetstil.
    expect(strpos($vy, "plan.downgrade.lead'"))
        ->toBeLessThan(strpos($vy, 'plan.downgrade.steps.freeze.title'));

    $leadRad = collect(explode("\n", $vy))
        ->first(fn (string $rad) => str_contains($rad, "plan.downgrade.lead'"));

    expect($leadRad)->toContain('font-semibold')->toContain('text-base');

    // Stegen ritar titeln i `<strong>` och brödtexten efter — alla fem titlar,
    // och de fyra brödtexterna.
    foreach ($steg as $nyckel => [$titel, $brödtext]) {
        expect($vy)->toContain("<strong>{{ t('plan.downgrade.steps.{$nyckel}.title') }}</strong>");

        if ($brödtext !== null) {
            expect($vy)->toContain("t('plan.downgrade.steps.{$nyckel}.body')");
        }
    }

    // De två gamla nycklarna är borta och inte tomma: ingenting läser dem.
    expect(trans('ui.plan.downgrade.kept.items', [], 'en'))->toBe('ui.plan.downgrade.kept.items')
        ->and(trans('ui.plan.downgrade.kept.costs', [], 'en'))->toBe('ui.plan.downgrade.kept.costs');
});

/*
 * Klart när: ett konto över gratisgränsen får en konkret förhandsvisning — hur
 * mycket över, och hur många bilagor som skulle gå nyast först (Beslut 7).
 *
 * Kontot ligger på Pro med 900 MB i räknaren, alltså 400 MB över gratisplanens
 * 500 MB. Bilagorna är 200 + 200 + 100 + 100 MB, äldst först — nyast först
 * behövs tre av dem för att komma under: 100 + 100 + 200 = 400 MB, och den
 * äldsta 200 MB-bilagan står kvar. Sorterade på storlek fallande hade svaret
 * blivit två, så talet bevisar både ordningen och att räkningen stannar när
 * kontot ryms.
 */
it('förhandsvisar vad en nedgradering skulle kosta, nyast först', function () {
    withoutVite();

    Carbon::setTestNow('2026-09-16 12:00:00');

    [$konto, $anvandare] = planvyKonto();
    planvyPro($konto);
    planvyRaknare($konto, planvyMb(900));

    planvyBilaga($konto, $anvandare, planvyMb(200), now()->subDays(4));
    planvyBilaga($konto, $anvandare, planvyMb(200), now()->subDays(3));
    planvyBilaga($konto, $anvandare, planvyMb(100), now()->subDays(2));
    planvyBilaga($konto, $anvandare, planvyMb(100), now()->subDay());

    $props = planvyProps($anvandare, $konto);

    expect($props['downgrade'])->toBe([
        'freeStorageLabel' => '500 MB',
        'overBytes' => planvyMb(400),
        'overLabel' => '400 MB',
        'attachmentsToRemove' => 3,
    ]);

    Carbon::setTestNow();
});

/*
 * Klart när: ett konto under gränsen får beskedet att allt ryms, utan siffror
 * om radering (Beslut 7).
 *
 * Både ett konto som ryms med marginal och ett som ligger precis på gränsen:
 * `used <= limit` ryms, för en fil som exakt fyller kvoten går igenom
 * (Entitlements::assertStorageWithinLimit()).
 */
it('säger att allt ryms när kontot ligger under gränsen', function () {
    withoutVite();

    [$konto, $anvandare] = planvyKonto();
    planvyRaknare($konto, planvyMb(250));

    expect(planvyProps($anvandare, $konto)['downgrade'])->toBeNull();

    UsageCounter::query()->where('account_id', $konto->id)->update(['storage_bytes' => planvyMb(500)]);

    expect(planvyProps($anvandare, $konto)['downgrade'])->toBeNull();

    planvyNyckel('ui.plan.downgrade.preview.fits');
    planvyNyckel('ui.plan.downgrade.preview.over');
    planvyNyckel('ui.plan.downgrade.preview.remove_one');
    planvyNyckel('ui.plan.downgrade.preview.remove_many');
});

/*
 * Klart när: förhandsvisningen skriver ingenting — inga rader ändras, ingen
 * räknare rörs (Beslut 7 och 8).
 *
 * Sidan är EN GET. Räknaren står still, bilagorna är kvar och ingen av dem är
 * mjukraderad efter anropet — förhandsvisningen beskriver ett urval, den gör
 * det inte. En sida som råkade gallra när den visades vore den dyraste buggen
 * i hela nedgraderingen.
 */
it('rör ingenting när förhandsvisningen ritas', function () {
    withoutVite();

    [$konto, $anvandare] = planvyKonto();
    planvyRaknare($konto, planvyGb(3));

    planvyBilaga($konto, $anvandare, planvyGb(1.5), now()->subDays(2));
    planvyBilaga($konto, $anvandare, planvyGb(1.5), now()->subDay());

    $raderFore = DB::table('attachment')->orderBy('id')->get(['id', 'deleted_at']);
    $raknareFore = DB::table('usage_counter')->where('account_id', $konto->id)->value('storage_bytes');

    $props = planvyProps($anvandare, $konto);

    expect($props['downgrade']['attachmentsToRemove'])->toBe(2);

    expect(DB::table('attachment')->orderBy('id')->get(['id', 'deleted_at'])->toArray())
        ->toEqual($raderFore->toArray());
    expect(DB::table('usage_counter')->where('account_id', $konto->id)->value('storage_bytes'))
        ->toEqual($raknareFore);
    expect(DB::table('usage_counter')->where('account_id', $konto->id)->value('updated_at'))
        ->not->toBeNull();
});

/*
 * Klart när: sidan syns i inställningsnavigeringen och länkar till
 * städningsytan (Beslut 1 och 7).
 *
 * Navigationen renderas ur resources/js/layouts/settingsSections.js — en rad
 * där och ingen ändring i layouten — och etiketten är formulerad på båda
 * språken. Länken till städningsytan ligger i förhandsvisningen: den som
 * ligger över gränsen ska kunna välja själv (66b) i stället för att läsa vad
 * som annars händer.
 */
it('syns i inställningsnavigationen och länkar till städningsytan', function () {
    $sektioner = File::get(resource_path('js/layouts/settingsSections.js'));

    expect($sektioner)->toContain("key: 'plan', href: '/settings/plan'");

    planvyNyckel('ui.settings.nav.plan');

    $vy = File::get(resource_path('js/pages/Settings/Plan.vue'));

    expect($vy)->toContain('layout: [AppLayout, SettingsLayout]')
        ->and($vy)->toContain('href="/settings/storage"');

    planvyNyckel('ui.plan.downgrade.preview.cleanup_link');
});

/*
 * Klart när (issue 1061): förhandsvisningen räknar med att steg 4 tömmer det
 * slängda först. Räcker de slängda bytena är svaret noll levande bilagor;
 * annars antalet levande som steg 4 slänger nyast först efter det slängda.
 */
it('förhandsvisar noll levande bilagor när det slängda räcker', function () {
    withoutVite();

    Carbon::setTestNow('2026-09-16 12:00:00');

    [$konto, $anvandare] = planvyKonto();
    planvyPro($konto);
    planvyRaknare($konto, planvyMb(900));

    planvyBilaga($konto, $anvandare, planvyMb(100), now()->subDays(4));
    planvyBilaga($konto, $anvandare, planvyMb(400), now()->subDays(3))->delete();

    $props = planvyProps($anvandare, $konto);

    // 900 MB mot 500 MB: 400 MB över, och 400 MB ligger i papperskorgen.
    expect($props['downgrade']['overBytes'])->toBe(planvyMb(400));
    expect($props['downgrade']['attachmentsToRemove'])->toBe(0);
});

it('förhandsvisar bara de levande bilagor som återstår efter det slängda', function () {
    withoutVite();

    Carbon::setTestNow('2026-09-16 12:00:00');

    [$konto, $anvandare] = planvyKonto();
    planvyPro($konto);
    planvyRaknare($konto, planvyMb(1100));

    planvyBilaga($konto, $anvandare, planvyMb(300), now()->subDays(4));
    planvyBilaga($konto, $anvandare, planvyMb(300), now()->subDays(3));
    planvyBilaga($konto, $anvandare, planvyMb(100), now()->subDays(2));
    planvyBilaga($konto, $anvandare, planvyMb(200), now()->subDay())->delete();

    $props = planvyProps($anvandare, $konto);

    // 1100 MB mot 500 MB: 600 MB över, 200 MB slängt — 400 MB ska slängas ur
    // de levande, nyast först: 100 + 300 = 400 MB, alltså två bilagor.
    expect($props['downgrade']['overBytes'])->toBe(planvyMb(600));
    expect($props['downgrade']['attachmentsToRemove'])->toBe(2);
});
