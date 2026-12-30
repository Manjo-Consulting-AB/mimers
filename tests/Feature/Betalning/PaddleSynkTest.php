<?php

use App\Actions\Billing\SyncPaddleSubscription;
use App\Actions\OwnershipTransfer\AcceptOwnershipTransfer;
use App\Actions\Plan\GrantInternalPro;
use App\Actions\Voucher\RedeemVoucher;
use App\Console\EnforcesDowngrades;
use App\Console\ProcessesPaddleEvents;
use App\Console\ReconcilesPaddleSubscriptions;
use App\Console\StartsDowngradeForLapsedPlans;
use App\Models\Account;
use App\Models\FamilyMember;
use App\Models\PaddleCheckout;
use App\Models\PaddleEvent;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Paddle\PaddleException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\call;

/*
 * Issue 2811 · Paddles händelser blir rätt plan på kontot (ADR-0139). Inget
 * prov når Paddle på riktigt: allt går genom Http::fake().
 */

beforeEach(function () {
    Carbon::setTestNow('2026-12-24 12:00:00');
    config([
        'paddle.enabled' => true,
        'paddle.environment' => 'sandbox',
        'paddle.api_key' => 'pdl_hemlig_nyckel',
        'paddle.client_token' => 'ctok_x',
        'paddle.webhook_secret' => 'pdl_ntfset_hemlig',
        'paddle.prices' => [
            'pro' => 'pri_pro',
            'pro_founder' => 'pri_prof',
            'pro_plus' => 'pri_plus',
            'pro_plus_founder' => 'pri_plusf',
        ],
    ]);

    paddleFejka(paddleSvar());
    Http::fake(['*/subscriptions/*' => fn ($request) => ($GLOBALS['paddle_http'])($request)]);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** @return array<string, mixed> */
function paddleSvar(array $over = []): array
{
    return array_replace_recursive([
        'id' => 'sub_01',
        'status' => 'active',
        'customer_id' => 'ctm_01',
        'updated_at' => '2026-12-24T10:00:00Z',
        'canceled_at' => null,
        'items' => [['price' => ['id' => 'pri_pro']]],
        'current_billing_period' => ['starts_at' => '2026-12-24T10:00:00Z', 'ends_at' => '2027-01-24T10:00:00Z'],
        'scheduled_change' => null,
    ], $over);
}

/**
 * Http::fake() behåller den första träffen, så ett nytt svar byts i en
 * variabel i stället för att läggas till som en ny stub.
 */
function paddleFejka(array|Closure $svar): void
{
    $GLOBALS['paddle_http'] = $svar instanceof Closure
        ? $svar
        : fn () => Http::response(['data' => $svar]);
}

function paddleNere(int $status = 500): void
{
    $GLOBALS['paddle_http'] = fn () => Http::response(['error' => ['code' => 'internal']], $status);
}

/** Ett konto som köpt genom Mimers: kunden finns och köpet ligger i paddle_checkout. */
function paddleKopare(array $konto = []): Account
{
    $a = Account::factory()->create($konto + ['paddle_customer_id' => 'ctm_01']);

    PaddleCheckout::query()->create([
        'account_id' => $a->id,
        'plan_id' => Plan::where('code', 'pro')->value('id'),
        'transaction_id' => 'txn_01',
    ]);

    return $a;
}

function paddleRad(Account $a, array $attr = []): Subscription
{
    return Subscription::factory()->create($attr + [
        'account_id' => $a->id,
        'plan_id' => Plan::where('code', 'pro')->value('id'),
        'status' => 'active',
        'source' => 'paid',
        'external_ref' => 'sub_01',
        'current_period_end' => now()->addMonth(),
    ]);
}

function paddleSynka(string $sub = 'sub_01', ?string $txn = 'txn_01'): void
{
    app(SyncPaddleSubscription::class)->handle($sub, $txn);
}

function paddleSkicka(array $kropp, ?string $header = null, ?string $raw = null)
{
    $raw ??= json_encode($kropp);
    $ts = now()->getTimestamp();
    $header ??= 'ts='.$ts.';h1='.hash_hmac('sha256', $ts.':'.$raw, 'pdl_ntfset_hemlig');

    return call('POST', '/api/webhooks/paddle', [], [], [], [
        'HTTP_PADDLE_SIGNATURE' => $header,
        'CONTENT_TYPE' => 'application/json',
    ], $raw);
}

function paddleHandelse(string $id = 'evt_01', string $typ = 'subscription.created'): array
{
    return [
        'event_id' => $id,
        'event_type' => $typ,
        'occurred_at' => '2026-12-24T10:00:00Z',
        'data' => ['id' => 'sub_01', 'transaction_id' => 'txn_01', 'customer_id' => 'ctm_01'],
    ];
}

it('avvisar fel signatur, gammal tidsstämpel och ändrad kropp med 401, men tar två h1 där en stämmer', function () {
    paddleKopare();
    paddleFejka(paddleSvar());
    $kropp = paddleHandelse();
    $raw = json_encode($kropp);
    $ts = now()->getTimestamp();
    $ratt = hash_hmac('sha256', $ts.':'.$raw, 'pdl_ntfset_hemlig');

    paddleSkicka($kropp, "ts={$ts};h1=".str_repeat('0', 64))->assertStatus(401);

    $gammal = $ts - 61;
    paddleSkicka($kropp, "ts={$gammal};h1=".hash_hmac('sha256', $gammal.':'.$raw, 'pdl_ntfset_hemlig'))->assertStatus(401);

    paddleSkicka($kropp, "ts={$ts};h1={$ratt}", $raw.' ')->assertStatus(401);
    paddleSkicka($kropp, '')->assertStatus(401);

    expect(PaddleEvent::count())->toBe(0);

    paddleSkicka($kropp, "ts={$ts};h1=".str_repeat('a', 64).";h1={$ratt}")->assertStatus(200);

    expect(PaddleEvent::count())->toBe(1);
});

it('svarar 404 när betalningen är avstängd', function () {
    config(['paddle.enabled' => false]);

    paddleSkicka(paddleHandelse())->assertStatus(404);

    expect(PaddleEvent::count())->toBe(0);
});

it('skriver en samma händelse en gång, även när den kommer två gånger', function () {
    $konto = paddleKopare();
    paddleFejka(paddleSvar());

    paddleSkicka(paddleHandelse())->assertStatus(200);
    paddleSkicka(paddleHandelse())->assertStatus(200);

    expect(PaddleEvent::count())->toBe(1)
        ->and(PaddleEvent::first()->processed_at)->not->toBeNull();
    Http::assertSentCount(1);

    $rad = $konto->fresh()->subscription;
    expect($rad->external_ref)->toBe('sub_01')
        ->and($rad->source)->toBe('paid')
        ->and($rad->status)->toBe('active')
        ->and($rad->plan->code)->toBe('pro')
        ->and($rad->current_period_end->toIso8601String())->toBe('2027-01-24T10:00:00+00:00');
});

it('ger Paddles senaste tillstånd när två händelser kommer i omvänd ordning', function () {
    $konto = paddleKopare();

    paddleFejka(paddleSvar(['status' => 'canceled', 'canceled_at' => '2026-12-24T11:00:00Z',
        'updated_at' => '2026-12-24T11:00:00Z', 'current_billing_period' => null]));
    paddleSynka();

    // Det äldre svaret anländer efter det nyare.
    paddleFejka(paddleSvar(['updated_at' => '2026-12-24T10:00:00Z']));
    paddleSynka();

    $rad = $konto->fresh()->subscription;
    expect($rad->status)->toBe('cancelled')
        ->and($rad->paddle_updated_at->toIso8601String())->toBe('2026-12-24T11:00:00+00:00');
});

it('ger ingen plan för ett köp Mimers inte startat, en annan kund eller ett okänt pris', function () {
    $logg = Log::spy();
    $konto = paddleKopare();

    // Ett köp som Mimers inte startat: custom_data räcker inte.
    paddleFejka(paddleSvar(['custom_data' => ['account' => $konto->ulid]]));
    paddleSynka('sub_99', 'txn_99');
    expect($konto->fresh()->subscription)->toBeNull();
    Http::assertNothingSent();

    // En annan kund.
    paddleFejka(paddleSvar(['customer_id' => 'ctm_99']));
    paddleSynka();
    expect($konto->fresh()->subscription)->toBeNull();

    // Ett okänt pris.
    paddleFejka(paddleSvar(['items' => [['price' => ['id' => 'pri_okand']]]]));
    paddleSynka();
    expect($konto->fresh()->subscription)->toBeNull();

    $logg->shouldHaveReceived('warning')->withArgs(fn ($m, $c = []) => $m === 'paddle.alarm' && $c['reason'] === 'customer_mismatch')->once();
    $logg->shouldHaveReceived('warning')->withArgs(fn ($m, $c = []) => $m === 'paddle.alarm' && $c['reason'] === 'unknown_price')->once();
});

it('översätter varje status enligt tabellen', function (string $paddle, string $forvantat) {
    $konto = paddleKopare();
    paddleFejka(paddleSvar(['status' => $paddle, 'canceled_at' => '2026-12-24T11:00:00Z']));

    paddleSynka();

    $rad = $konto->fresh()->subscription;
    expect($rad->status)->toBe($forvantat)
        ->and($rad->isCurrent())->toBe($forvantat !== 'cancelled');
})->with([
    'active' => ['active', 'active'],
    'trialing' => ['trialing', 'active'],
    'past_due' => ['past_due', 'past_due'],
    'canceled' => ['canceled', 'cancelled'],
    'paused' => ['paused', 'cancelled'],
]);

it('skriver slutet ur canceled_at för ett avslutat abonnemang och cancels_at ur ett schemalagt avslut', function () {
    $konto = paddleKopare();
    paddleFejka(paddleSvar(['scheduled_change' => ['action' => 'cancel', 'effective_at' => '2027-01-24T10:00:00Z']]));
    paddleSynka();

    expect($konto->fresh()->subscription->cancels_at->toIso8601String())->toBe('2027-01-24T10:00:00+00:00');

    paddleFejka(paddleSvar(['status' => 'canceled', 'canceled_at' => '2026-12-24T11:30:00Z',
        'updated_at' => '2026-12-24T11:30:00Z', 'current_billing_period' => null, 'scheduled_change' => null]));
    paddleSynka();

    $rad = $konto->fresh()->subscription;
    expect($rad->current_period_end->toIso8601String())->toBe('2026-12-24T11:30:00+00:00')
        ->and($rad->cancels_at)->toBeNull();
});

it('svarar 200 när Paddle är nere, och minutjobbet slutför händelsen senare', function () {
    $konto = paddleKopare();
    paddleNere();

    paddleSkicka(paddleHandelse())->assertStatus(200);

    $rad = PaddleEvent::first();
    expect($rad->processed_at)->toBeNull()->and($rad->attempts)->toBe(1)
        ->and($konto->fresh()->subscription)->toBeNull();

    // Väntan växer: inom två minuter tas raden inte igen.
    paddleFejka(paddleSvar());
    expect(app(ProcessesPaddleEvents::class)->handle())->toBe(0);

    Carbon::setTestNow(now()->addMinutes(3));
    expect(app(ProcessesPaddleEvents::class)->handle())->toBe(1)
        ->and($rad->fresh()->processed_at)->not->toBeNull()
        ->and($konto->fresh()->subscription->status)->toBe('active');
});

it('larmar och ger upp efter tjugo försök', function () {
    paddleRad(paddleKopare());
    $logg = Log::spy();
    paddleNere();
    $rad = PaddleEvent::query()->create([
        'event_id' => 'evt_09', 'event_type' => 'subscription.updated', 'subscription_id' => 'sub_01',
        'occurred_at' => now(), 'attempts' => 19,
    ]);

    Carbon::setTestNow(now()->addHours(7));
    app(ProcessesPaddleEvents::class)->handle();

    expect($rad->fresh()->attempts)->toBe(20);
    $logg->shouldHaveReceived('warning')->withArgs(fn ($m, $c = []) => $m === 'paddle.alarm' && $c['reason'] === 'event_gave_up')->once();

    Carbon::setTestNow(now()->addDay());
    paddleFejka(paddleSvar());
    expect(app(ProcessesPaddleEvents::class)->handle())->toBe(0);
});

it('raderar behandlade rader efter 90 dagar men inte obehandlade', function () {
    $gammal = PaddleEvent::query()->create(['event_id' => 'evt_a', 'event_type' => 'x', 'occurred_at' => now(), 'processed_at' => now()->subDays(91)]);
    $ny = PaddleEvent::query()->create(['event_id' => 'evt_b', 'event_type' => 'x', 'occurred_at' => now(), 'processed_at' => now()->subDays(89)]);
    $obehandlad = PaddleEvent::query()->create(['event_id' => 'evt_c', 'event_type' => 'x', 'occurred_at' => now()->subDays(200)]);

    expect(app(ProcessesPaddleEvents::class)->prune())->toBe(1)
        ->and(PaddleEvent::pluck('event_id')->all())->toBe(['evt_b', 'evt_c']);
});

it('öppnar ett skrivskyddat konto som betalar och ryms i planen', function (string $skal) {
    $konto = paddleKopare(['status' => 'read_only', 'read_only_reason' => $skal]);
    paddleRad($konto, ['status' => 'past_due', 'grace_until' => now()->addMonth()]);
    paddleFejka(paddleSvar());

    paddleSynka();

    expect($konto->fresh()->status)->toBe('active')
        ->and($konto->fresh()->read_only_reason)->toBeNull()
        ->and($konto->fresh()->subscription->grace_until)->toBeNull();
})->with(['payment_failed', 'over_quota']);

it('lämnar ett skrivskyddat konto skrivskyddat när det inte ryms i planen', function () {
    $konto = paddleKopare(['status' => 'read_only', 'read_only_reason' => 'over_quota']);
    paddleRad($konto, ['status' => 'past_due', 'grace_until' => now()->addMonth()]);
    UsageCounter::query()->updateOrCreate(['account_id' => $konto->id], ['storage_bytes' => 10 ** 13, 'metadata_bytes' => 0]);
    paddleFejka(paddleSvar());

    paddleSynka();

    expect($konto->fresh()->status)->toBe('read_only')
        ->and($konto->fresh()->subscription->grace_until)->not->toBeNull();
});

it('låter en sen händelse om ett avslutat abonnemang lämna en kod eller bonus orörd', function () {
    $konto = paddleKopare();
    $kod = paddleRad($konto, ['source' => 'voucher', 'external_ref' => 'voucher']);
    paddleFejka(paddleSvar(['status' => 'canceled', 'canceled_at' => '2026-12-20T00:00:00Z', 'current_billing_period' => null]));

    paddleSynka();

    expect($kod->fresh()->external_ref)->toBe('voucher')
        ->and($kod->fresh()->status)->toBe('active')
        ->and($kod->fresh()->source)->toBe('voucher');

    // Ett köp däremot skriver över en kod.
    paddleFejka(paddleSvar());
    paddleSynka();
    expect($kod->fresh()->source)->toBe('paid')->and($kod->fresh()->external_ref)->toBe('sub_01');
});

it('sätter grundarpriset i tre månader när ett abonnemang med grundarpris avslutas', function () {
    $konto = paddleKopare();
    paddleFejka(paddleSvar(['status' => 'canceled', 'canceled_at' => '2026-12-24T11:00:00Z',
        'items' => [['price' => ['id' => 'pri_prof']]], 'current_billing_period' => null]));

    paddleSynka();

    expect($konto->fresh()->founder_price_until->toIso8601String())->toBe('2027-03-24T11:00:00+00:00');
});

it('sätter inget grundarpris när ett vanligt abonnemang avslutas', function () {
    $konto = paddleKopare();
    paddleFejka(paddleSvar(['status' => 'canceled', 'canceled_at' => '2026-12-24T11:00:00Z', 'current_billing_period' => null]));

    paddleSynka();

    expect($konto->fresh()->founder_price_until)->toBeNull();
});

it('stämmer av varje betalt abonnemang som inte är avslutat varje natt', function () {
    $a = paddleKopare();
    paddleRad($a);
    $b = Account::factory()->create(['paddle_customer_id' => 'ctm_02']);
    paddleRad($b, ['external_ref' => 'sub_02', 'status' => 'cancelled']);
    $c = Account::factory()->create();
    paddleRad($c, ['external_ref' => 'voucher', 'source' => 'voucher']);
    paddleFejka(paddleSvar(['status' => 'past_due']));

    expect(app(ReconcilesPaddleSubscriptions::class)->handle())->toBe(1);

    Http::assertSentCount(1);
    expect($a->fresh()->subscription->status)->toBe('past_due');
});

it('startar nedgraderingen en gång för en kod som löpt ut på ett konto över 500 MB', function () {
    $over = Account::factory()->create();
    $under = Account::factory()->create();
    $familj = Account::factory()->create();

    foreach ([$over, $under, $familj] as $k) {
        paddleRad($k, ['source' => 'voucher', 'external_ref' => 'voucher', 'current_period_end' => now()->subDay()]);
    }

    UsageCounter::query()->updateOrCreate(['account_id' => $over->id], ['storage_bytes' => 600 * 1024 * 1024, 'metadata_bytes' => 0]);
    UsageCounter::query()->updateOrCreate(['account_id' => $under->id], ['storage_bytes' => 100 * 1024 * 1024, 'metadata_bytes' => 0]);
    UsageCounter::query()->updateOrCreate(['account_id' => $familj->id], ['storage_bytes' => 600 * 1024 * 1024, 'metadata_bytes' => 0]);
    FamilyMember::factory()->create(['account_id' => $familj->id]);

    expect(app(StartsDowngradeForLapsedPlans::class)->handle())->toBe(1)
        ->and(app(StartsDowngradeForLapsedPlans::class)->handle())->toBe(0);

    expect($over->fresh()->status)->toBe('read_only')
        ->and($over->fresh()->read_only_reason)->toBe('over_quota')
        ->and($under->fresh()->status)->toBe('active')
        ->and($familj->fresh()->status)->toBe('active');
});

it('fryser inte igen ett konto vars prenumeration redan gått igenom hela nedgraderingen', function () {
    $konto = Account::factory()->create(['status' => 'read_only', 'read_only_reason' => 'over_quota']);
    $rad = paddleRad($konto, [
        'source' => 'paid', 'current_period_end' => now()->subMonths(4), 'grace_until' => now()->subDay(),
    ]);
    UsageCounter::query()->updateOrCreate(['account_id' => $konto->id], ['storage_bytes' => 0, 'metadata_bytes' => 0]);

    app(EnforcesDowngrades::class)->handle();

    expect($konto->fresh()->status)->toBe('active')
        ->and($rad->fresh()->status)->toBe('cancelled')
        ->and($rad->fresh()->downgraded_at)->not->toBeNull();

    // Innehållet som blev kvar (delat med andra) räknas fortfarande över gränsen.
    UsageCounter::query()->where('account_id', $konto->id)->update(['storage_bytes' => 600 * 1024 * 1024]);

    expect(app(StartsDowngradeForLapsedPlans::class)->handle())->toBe(0)
        ->and($konto->fresh()->status)->toBe('active');
});

it('nollar Paddle-spåren när bonusen skriver över en avslutad betald rad', function () {
    $konto = Account::factory()->create();
    $rad = paddleRad($konto, [
        'status' => 'cancelled', 'cancels_at' => now()->subDay(), 'paddle_updated_at' => now()->subDay(),
        'current_period_end' => now()->subDay(), 'price_currency' => 'SEK',
    ]);

    $beviljaPro = new ReflectionMethod(AcceptOwnershipTransfer::class, 'beviljaPro');
    $beviljaPro->invoke(app(AcceptOwnershipTransfer::class), $konto);

    $rad = $rad->fresh();
    expect($rad->source)->toBe('transfer_bonus')
        ->and($rad->external_ref)->toBeNull()
        ->and($rad->cancels_at)->toBeNull()
        ->and($rad->paddle_updated_at)->toBeNull()
        ->and($rad->price_currency)->toBeNull();
});

it('nekar GrantInternalPro och RedeemVoucher ett konto med ett gällande betalt abonnemang', function () {
    config(['konton.internal_pro_emails' => ['intern@manjo.me']]);
    $anvandare = User::factory()->create(['email' => 'intern@manjo.me']);
    $konto = Account::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);
    $rad = paddleRad($konto);

    app(GrantInternalPro::class)->handle($anvandare);

    expect($rad->fresh()->source)->toBe('paid')->and($rad->fresh()->external_ref)->toBe('sub_01');

    $voucher = new Voucher(['label' => null, 'duration_days' => 365, 'max_uses' => 1, 'grants_registration' => true, 'expires_at' => null]);
    $voucher->code_hash = hash('sha256', Voucher::normalize('KOD-1'));
    $voucher->plan_id = Plan::where('code', 'pro')->value('id');
    $voucher->used_count = 0;
    $voucher->save();

    expect(fn () => app(RedeemVoucher::class)->handle($voucher, $konto, $anvandare))
        ->toThrow(ValidationException::class);
    expect($voucher->fresh()->used_count)->toBe(0)
        ->and($rad->fresh()->source)->toBe('paid');
});

it('sparar och loggar ingen e-postadress eller innehåll ur en händelse', function () {
    paddleKopare();
    $logg = Log::spy();
    paddleNere();
    $kropp = paddleHandelse();
    $kropp['data']['customer_email'] = 'anna@example.com';
    $kropp['data']['items'] = [['price' => ['id' => 'pri_pro', 'name' => 'Hemligt innehåll']]];

    paddleSkicka($kropp)->assertStatus(200);

    $rad = json_encode(PaddleEvent::first()->getAttributes());
    expect($rad)->not->toContain('anna@example.com')->not->toContain('Hemligt innehåll');
    $logg->shouldHaveReceived('warning')->withArgs(function ($m, $c = []) {
        $text = $m.json_encode($c);

        return ! str_contains($text, 'anna@example.com') && ! str_contains($text, 'Hemligt innehåll');
    });

    // SyncPaddleSubscription loggar på info när köpet är okänt: bara id:n.
    paddleSynka('sub_99', 'txn_99');
    $logg->shouldHaveReceived('info')->withArgs(function ($m, $c = []) {
        $text = $m.json_encode($c);

        return $m === 'paddle.sync.unknown_purchase'
            && ! str_contains($text, 'anna@example.com') && ! str_contains($text, 'Hemligt innehåll');
    })->once();
});

it('märker redan avslutade rader i migrationens backfill så jobbet inte fryser om dem', function () {
    $konto = Account::factory()->create(['status' => 'active']);
    $rad = paddleRad($konto, ['status' => 'cancelled', 'current_period_end' => now()->subMonths(4), 'downgraded_at' => null]);
    $skrivskyddad = Account::factory()->create(['status' => 'read_only', 'read_only_reason' => 'over_quota']);
    $annan = paddleRad($skrivskyddad, ['status' => 'cancelled', 'current_period_end' => now()->subDay(), 'downgraded_at' => null]);
    UsageCounter::query()->updateOrCreate(['account_id' => $konto->id], ['storage_bytes' => 600 * 1024 * 1024, 'metadata_bytes' => 0]);

    (require database_path('migrations/2026_12_24_000004_add_downgraded_at_to_subscription.php'))->backfill();

    expect($rad->fresh()->downgraded_at)->not->toBeNull()
        ->and($annan->fresh()->downgraded_at)->toBeNull();

    expect(app(StartsDowngradeForLapsedPlans::class)->handle())->toBe(0)
        ->and($konto->fresh()->status)->toBe('active');
});

it('kastar PaddleException vidare till anroparen när Paddle är nere', function () {
    paddleKopare();
    paddleNere(503);

    expect(fn () => paddleSynka())->toThrow(PaddleException::class);
});

it('sparar valutan ur Paddles svar och rör den inte när svaret saknar den', function () {
    $a = paddleKopare();

    paddleFejka(paddleSvar(['currency_code' => 'sek']));
    paddleSynka();
    expect($a->subscription()->value('price_currency'))->toBe('SEK');

    paddleFejka(paddleSvar(['updated_at' => '2026-12-24T11:00:00Z']));
    paddleSynka();
    expect($a->subscription()->value('price_currency'))->toBe('SEK');
});

it('nollar valutan när en kod eller ett internt Pro tar över ett avslutat betalt abonnemang', function (string $vag) {
    config(['konton.internal_pro_emails' => ['intern@manjo.me']]);
    $anvandare = User::factory()->create(['email' => 'intern@manjo.me']);
    $konto = Account::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);
    $rad = paddleRad($konto, ['status' => 'cancelled', 'price_currency' => 'SEK']);

    if ($vag === 'kod') {
        $voucher = new Voucher(['label' => null, 'duration_days' => 365, 'max_uses' => 1, 'grants_registration' => true, 'expires_at' => null]);
        $voucher->code_hash = hash('sha256', Voucher::normalize('KOD-1'));
        $voucher->plan_id = Plan::where('code', 'pro')->value('id');
        $voucher->used_count = 0;
        $voucher->save();
        app(RedeemVoucher::class)->handle($voucher, $konto, $anvandare);
    } else {
        app(GrantInternalPro::class)->handle($anvandare);
    }

    expect($rad->fresh()->source)->not->toBe('paid')
        ->and($rad->fresh()->price_currency)->toBeNull();
})->with(['kod', 'intern']);

// Issue #2988 · Rabattkoden gäller tills kontot har betalat en gång.
it('nollar den sparade rabattkoden vid active men inte vid cancelled', function (string $status, ?string $kvar) {
    paddleFejka(paddleSvar(['status' => $status]));
    $a = paddleKopare();
    $a->forceFill(['discount_code' => 'VINTER'])->save();

    paddleSynka();

    expect(Subscription::query()->where('account_id', $a->id)->value('status'))->not->toBeNull()
        ->and($a->refresh()->discount_code)->toBe($kvar);
})->with([
    'active' => ['active', null],
    'canceled' => ['canceled', 'VINTER'],
]);
