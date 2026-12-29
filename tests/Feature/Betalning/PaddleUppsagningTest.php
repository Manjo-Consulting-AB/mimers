<?php

use App\Actions\Account\DeleteAccount;
use App\Actions\Billing\ProcessPaddleEvent;
use App\Actions\Billing\QueuePaddleCancellation;
use App\Actions\Billing\SyncPaddleSubscription;
use App\Actions\User\DeleteUser;
use App\Console\DeletesDeceasedAccounts;
use App\Console\DeletesDormantAccounts;
use App\Console\ProcessesPaddleCancellations;
use App\Models\Account;
use App\Models\EstateCase;
use App\Models\PaddleCancellation;
use App\Models\PaddleEvent;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2814 · Paddle drar aldrig pengar för ett raderat, avslutat eller
 * återbetalat konto (ADR-0139 § Byten och avslut). Inget prov når Paddle på
 * riktigt: allt går genom Http::fake().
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
});

afterEach(function () {
    Carbon::setTestNow();
});

function uppsagningKonto(array $rad = [], string $plan = 'pro'): Account
{
    $konto = Account::factory()->create(['paddle_customer_id' => 'ctm_01']);

    Subscription::factory()->create($rad + [
        'account_id' => $konto->id,
        'plan_id' => Plan::where('code', $plan)->value('id'),
        'status' => 'active',
        'source' => 'paid',
        'external_ref' => 'sub_01',
        'current_period_end' => now()->addMonth(),
    ]);

    return $konto;
}

/** @return array{0: Account, 1: User} */
function uppsagningAvliden(): array
{
    $konto = Account::factory()->create(['paddle_customer_id' => 'ctm_01']);
    $person = User::factory()->create(['email' => 'avliden@example.com']);
    $konto->users()->attach($person, ['role' => 'owner']);

    return [$konto, $person];
}

function uppsagningRadera(Account $konto): void
{
    app(DeleteAccount::class)->handle($konto, DeleteAccount::REASON_OWNER_DELETED);
}

/** Räknar Paddle-larmen som loggas. */
function uppsagningLarm(): stdClass
{
    $larm = new stdClass;
    $larm->antal = 0;
    Log::listen(function ($m) use ($larm): void {
        if ($m->message === 'paddle.alarm') {
            $larm->antal++;
        }
    });

    return $larm;
}

function uppsagningRader(): array
{
    return DB::table('paddle_cancellation')->pluck('reason', 'subscription_id')->all();
}

// --- Köa ------------------------------------------------------------------

it('köar en uppsägning när ett konto med ett betalt abonnemang raderas, en gång', function () {
    $konto = uppsagningKonto();

    uppsagningRadera($konto);

    expect(uppsagningRader())->toBe(['sub_01' => 'account_deleted'])
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeFalse()
        ->and(DB::table('subscription')->count())->toBe(0);

    expect(app(QueuePaddleCancellation::class)->handle('sub_01', 'death'))->toBeFalse()
        ->and(DB::table('paddle_cancellation')->count())->toBe(1);
});

it('köar inget för kod, bonus, intern plan, avslutad rad eller konto utan abonnemang', function () {
    foreach ([
        ['source' => 'voucher', 'external_ref' => 'KOD123'],
        ['source' => 'transfer_bonus', 'external_ref' => null],
        ['source' => 'internal', 'external_ref' => null],
        ['source' => 'internal', 'external_ref' => 'sub_99'],
        ['source' => 'paid', 'status' => 'cancelled', 'external_ref' => 'sub_98'],
        ['source' => 'paid', 'external_ref' => 'ctm_01'],
    ] as $rad) {
        uppsagningRadera(uppsagningKonto($rad));
    }

    uppsagningRadera(Account::factory()->create());

    expect(DB::table('paddle_cancellation')->count())->toBe(0);
});

it('lämnar ingen rad i kön när raderingen rullas tillbaka', function () {
    $konto = uppsagningKonto();

    // Felet kommer sent i DeleteAccount, efter att uppsägningen köats: loggraden
    // `account.deleted` skrivs efter köandet och före commit.
    Log::listen(function ($m): void {
        if ($m->message === 'account.deleted') {
            throw new RuntimeException('rulla tillbaka');
        }
    });

    expect(fn () => uppsagningRadera($konto))->toThrow(RuntimeException::class, 'rulla tillbaka');

    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
        ->and(DB::table('subscription')->where('account_id', $konto->id)->count())->toBe(1)
        ->and(DB::table('paddle_cancellation')->count())->toBe(0);
});

it('köar när personen raderas via DeleteUser', function () {
    $person = User::factory()->create();
    $konto = uppsagningKonto();
    $konto->users()->attach($person, ['role' => 'owner']);

    app(DeleteUser::class)->handle($person);

    expect(uppsagningRader())->toBe(['sub_01' => 'account_deleted']);
});

it('köar när det vilande kontot gallras', function () {
    Carbon::setTestNow('2024-06-01 12:00:00');
    $konto = Account::factory()->create(['status' => 'closed', 'read_only_reason' => 'inactivity']);
    $konto->users()->attach(User::factory()->create(), ['role' => 'owner']);
    Subscription::factory()->create([
        'account_id' => $konto->id,
        'plan_id' => Plan::where('code', 'pro')->value('id'),
        'status' => 'active',
        'source' => 'paid',
        'external_ref' => 'sub_01',
        'current_period_end' => '2024-07-01',
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    app(DeletesDormantAccounts::class)->handle();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse()
        ->and(uppsagningRader())->toBe(['sub_01' => 'account_deleted']);
});

it('köar när dödsboets konto raderas', function () {
    [$konto, $person] = uppsagningAvliden();
    $konto->deceased_status = Account::DECEASED_STATUS_CONFIRMED;
    $konto->deceased_reported_at = now()->subMonths(7);
    $konto->deceased_confirmed_at = now()->subMonths(6);
    $konto->save();
    EstateCase::factory()->create([
        'account_id' => $konto->id, 'user_id' => $person->id, 'status' => EstateCase::STATUS_DEATH_VERIFIED,
        'requester_name' => 'Kim Nilsson', 'requester_email' => 'dodsbo@example.com',
        'death_document' => 'Dödsfallsintyg, Skatteverket, 2026-12-01', 'death_verified_at' => now()->subMonths(2),
    ]);
    Subscription::factory()->create([
        'account_id' => $konto->id,
        'plan_id' => Plan::where('code', 'pro')->value('id'),
        'status' => 'cancelled',
        'source' => 'paid',
        'external_ref' => 'sub_01',
        'current_period_end' => now()->subMonth(),
    ]);
    // Dödsfallet avslutade raden, men uppsägningen köades då (se nedan); här
    // gäller bara att raderingen inte köar en andra rad.
    app(QueuePaddleCancellation::class)->handle('sub_01', 'death');

    app(DeletesDeceasedAccounts::class)->handle();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse()
        ->and(uppsagningRader())->toBe(['sub_01' => 'death']);
});

it('köar vid dödsfallsbekräftelsen och synken väcker inte raden efteråt', function () {
    Notification::fake();
    [$konto, $person] = uppsagningAvliden();
    $konto->deceased_status = Account::DECEASED_STATUS_REPORTED;
    $konto->deceased_reported_at = now();
    $konto->save();
    $arende = EstateCase::factory()->create(['account_id' => $konto->id, 'user_id' => $person->id]);
    Subscription::factory()->create([
        'account_id' => $konto->id,
        'plan_id' => Plan::where('code', 'pro')->value('id'),
        'status' => 'active',
        'source' => 'paid',
        'external_ref' => 'sub_01',
        'current_period_end' => now()->addMonth(),
    ]);

    $utgang = Artisan::call('estate:confirm-death', [
        'reference' => $arende->reference,
        '--document' => 'Dödsfallsintyg, Skatteverket, 2026-12-01',
        '--by' => 'Anna Handläggare',
    ]);

    expect($utgang)->toBe(0)
        ->and(uppsagningRader())->toBe(['sub_01' => 'death'])
        ->and(Subscription::where('account_id', $konto->id)->value('status'))->toBe('cancelled');

    // En sen händelse: Paddle svarar fortfarande "active".
    Http::fake(['*/subscriptions/*' => Http::response(['data' => uppsagningSvar()])]);
    app(SyncPaddleSubscription::class)->handle('sub_01');

    expect(Subscription::where('account_id', $konto->id)->value('status'))->toBe('cancelled');
});

// --- Jobbet ---------------------------------------------------------------

it('säger upp raden hos Paddle med effective_from immediately, också när kontot är borta', function () {
    Http::fake(['*/subscriptions/sub_01/cancel' => Http::response(['data' => ['status' => 'canceled']])]);
    uppsagningRadera(uppsagningKonto());

    expect(app(ProcessesPaddleCancellations::class)->handle())->toBe(1)
        ->and(PaddleCancellation::sole()->done_at)->not->toBeNull();

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscriptions/sub_01/cancel')
        && $r['effective_from'] === 'immediately');
});

it('försöker igen med växande väntan när Paddle är nere, och klarar raden senare', function () {
    $lage = new stdClass;
    $lage->nere = true;
    Http::fake(['*' => function () use ($lage) {
        return $lage->nere
            ? Http::response(['error' => ['code' => 'internal']], 500)
            : Http::response(['data' => []]);
    }]);
    uppsagningRadera(uppsagningKonto());
    $jobb = app(ProcessesPaddleCancellations::class);

    expect($jobb->handle())->toBe(0)
        ->and(PaddleCancellation::sole()->attempts)->toBe(1);

    // Väntan är två minuter efter första misslyckandet: inget nytt försök direkt.
    Carbon::setTestNow(now()->addMinute());
    $jobb->handle();
    expect(PaddleCancellation::sole()->attempts)->toBe(1);

    Carbon::setTestNow(now()->addMinutes(2));
    $jobb->handle();
    expect(PaddleCancellation::sole()->attempts)->toBe(2);

    $lage->nere = false;
    Carbon::setTestNow(now()->addHours(7));

    expect($jobb->handle())->toBe(1)
        ->and(PaddleCancellation::sole()->done_at)->not->toBeNull();
});

it('larmar efter tio misslyckade försök, därefter varje dygn, och ger aldrig upp', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 'internal']], 500)]);
    $larm = uppsagningLarm();
    uppsagningRadera(uppsagningKonto());
    $jobb = app(ProcessesPaddleCancellations::class);

    for ($i = 0; $i < 9; $i++) {
        $jobb->handle();
        Carbon::setTestNow(now()->addHours(7));
    }

    expect(PaddleCancellation::sole()->attempts)->toBe(9);
    expect($larm->antal)->toBe(0);

    $jobb->handle();
    expect(PaddleCancellation::sole()->attempts)->toBe(10);
    expect($larm->antal)->toBe(1);

    // Sju timmar senare väntar den fortfarande; efter ett dygn larmar den igen.
    Carbon::setTestNow(now()->addHours(7));
    $jobb->handle();
    expect(PaddleCancellation::sole()->attempts)->toBe(10);

    Carbon::setTestNow(now()->addHours(18));
    $jobb->handle();
    expect(PaddleCancellation::sole()->attempts)->toBe(11)
        ->and(PaddleCancellation::sole()->done_at)->toBeNull();
    expect($larm->antal)->toBe(2);
});

/**
 * Paddle nekar uppsägningen; hämtningen av abonnemanget svarar som angivet.
 */
function uppsagningNekad(mixed $hamtning, int $status = 400, string $kod = 'subscription_not_active'): void
{
    Http::fake([
        '*/subscriptions/sub_01/cancel' => Http::response(['error' => ['code' => $kod]], $status),
        '*/subscriptions/sub_01?*' => $hamtning,
    ]);
    uppsagningRadera(uppsagningKonto());
}

/** Antalet hämtningar av abonnemanget som gått till Paddle. */
function uppsagningHamtningar(): int
{
    return Http::recorded(fn ($r) => $r->method() === 'GET')->count();
}

it('räknar raden som klar när Paddle nekar och abonnemanget är canceled, oavsett felkod', function (int $status, string $kod) {
    uppsagningNekad(Http::response(['data' => uppsagningSvar(['status' => 'canceled'])]), $status, $kod);

    expect(app(ProcessesPaddleCancellations::class)->handle())->toBe(1)
        ->and(PaddleCancellation::sole()->done_at)->not->toBeNull()
        ->and(PaddleCancellation::sole()->attempts)->toBe(0)
        ->and(uppsagningHamtningar())->toBe(1);
})->with([
    'okänd kod' => [400, 'en_kod_ingen_sett'],
    'canceled_action_invalid' => [400, 'subscription_is_canceled_action_invalid'],
    'annan 4xx' => [409, 'conflict'],
]);

it('räknar ett försök när Paddle nekar och abonnemanget inte är canceled', function (string $status) {
    uppsagningNekad(Http::response(['data' => uppsagningSvar(['status' => $status])]));

    expect(app(ProcessesPaddleCancellations::class)->handle())->toBe(0)
        ->and(PaddleCancellation::sole()->done_at)->toBeNull()
        ->and(PaddleCancellation::sole()->attempts)->toBe(1)
        ->and(uppsagningHamtningar())->toBe(1);
})->with(['paused', 'active', 'past_due', 'trialing']);

it('räknar ett enda försök när hämtningen av abonnemanget misslyckas', function (int $status) {
    uppsagningNekad($status === 0
        ? Http::failedConnection()
        : Http::response(['error' => ['code' => 'fel']], $status));

    expect(app(ProcessesPaddleCancellations::class)->handle())->toBe(0)
        ->and(PaddleCancellation::sole()->done_at)->toBeNull()
        ->and(PaddleCancellation::sole()->attempts)->toBe(1);
})->with(['uteblivet svar' => 0, 'saknas' => 404, 'för många anrop' => 429, 'serverfel' => 503]);

it('hämtar inte abonnemanget vid 429, 5xx eller uteblivet svar på uppsägningen', function (int $status) {
    Http::fake([
        '*/subscriptions/sub_01/cancel' => $status === 0
            ? Http::failedConnection()
            : Http::response(['error' => ['code' => 'fel']], $status),
        '*/subscriptions/sub_01?*' => Http::response(['data' => uppsagningSvar(['status' => 'canceled'])]),
    ]);
    uppsagningRadera(uppsagningKonto());

    expect(app(ProcessesPaddleCancellations::class)->handle())->toBe(0)
        ->and(PaddleCancellation::sole()->done_at)->toBeNull()
        ->and(PaddleCancellation::sole()->attempts)->toBe(1)
        ->and(uppsagningHamtningar())->toBe(0);
})->with(['uteblivet svar' => 0, '429' => 429, '500' => 500, '503' => 503]);

it('raderar klara rader efter 90 dagar och inga andra', function () {
    $nu = now();
    foreach ([['sub_a', $nu->copy()->subDays(91)], ['sub_b', $nu->copy()->subDays(89)], ['sub_c', null]] as [$id, $klar]) {
        PaddleCancellation::query()->create(['subscription_id' => $id, 'reason' => 'refund', 'done_at' => $klar]);
    }

    expect(app(ProcessesPaddleCancellations::class)->prune())->toBe(1)
        ->and(PaddleCancellation::query()->pluck('subscription_id')->sort()->values()->all())->toBe(['sub_b', 'sub_c']);
});

// --- Återbetalning --------------------------------------------------------

function uppsagningSvar(array $over = []): array
{
    return array_replace_recursive([
        'id' => 'sub_01',
        'status' => 'active',
        'customer_id' => 'ctm_01',
        'updated_at' => '2026-12-24T10:00:00Z',
        'canceled_at' => null,
        'items' => [['price' => ['id' => 'pri_prof']]],
        'current_billing_period' => ['starts_at' => '2026-12-24T10:00:00Z', 'ends_at' => '2027-01-24T10:00:00Z'],
        'scheduled_change' => null,
    ], $over);
}

/**
 * @param  array<string, mixed>  $just
 */
function uppsagningJustering(array $just = [], string $periodStart = '2026-12-24T10:00:00Z'): void
{
    Http::fake([
        '*/adjustments*' => Http::response(['data' => [array_replace([
            'id' => 'adj_01', 'action' => 'refund', 'status' => 'approved', 'type' => 'full',
            'transaction_id' => 'txn_01', 'subscription_id' => 'sub_01',
        ], $just)]]),
        '*/transactions/txn_01' => Http::response(['data' => [
            'id' => 'txn_01', 'subscription_id' => 'sub_01', 'billing_period' => ['starts_at' => $periodStart],
        ]]),
        '*/subscriptions/sub_01*' => Http::response(['data' => uppsagningSvar()]),
    ]);
}

function uppsagningHandelse(string $typ = 'adjustment.created'): PaddleEvent
{
    return PaddleEvent::query()->create([
        'event_id' => 'evt_'.uniqid(),
        'event_type' => $typ,
        'subscription_id' => 'sub_01',
        'transaction_id' => 'txn_01',
        'adjustment_id' => 'adj_01',
        'occurred_at' => now(),
    ]);
}

it('avslutar abonnemanget vid en full återbetalning av den pågående perioden', function (string $typ) {
    $konto = uppsagningKonto(plan: 'pro_founder');
    uppsagningJustering();

    expect(app(ProcessPaddleEvent::class)->handle(uppsagningHandelse($typ)))->toBeTrue();

    $rad = Subscription::where('account_id', $konto->id)->first();

    expect(uppsagningRader())->toBe(['sub_01' => 'refund'])
        ->and($rad->status)->toBe('cancelled')
        ->and($konto->refresh()->founder_price_until)->not->toBeNull()
        ->and($konto->currentPlan()->code)->toBe('free');
})->with(['adjustment.created', 'adjustment.updated']);

it('avslutar också vid en full bestridning', function () {
    uppsagningKonto();
    uppsagningJustering(['action' => 'chargeback']);

    app(ProcessPaddleEvent::class)->handle(uppsagningHandelse());

    expect(uppsagningRader())->toBe(['sub_01' => 'refund']);
});

it('avslutar inte vid väntande, delvis, kredit, avslagen eller äldre period', function (array $just, string $period) {
    $konto = uppsagningKonto();
    uppsagningJustering($just, $period);

    app(ProcessPaddleEvent::class)->handle(uppsagningHandelse());

    expect(DB::table('paddle_cancellation')->count())->toBe(0)
        ->and(Subscription::where('account_id', $konto->id)->value('status'))->toBe('active');
})->with([
    'väntande' => [['status' => 'pending_approval'], '2026-12-24T10:00:00Z'],
    'delvis' => [['type' => 'partial'], '2026-12-24T10:00:00Z'],
    'kredit' => [['action' => 'credit'], '2026-12-24T10:00:00Z'],
    'avslagen' => [['status' => 'rejected'], '2026-12-24T10:00:00Z'],
    'äldre period' => [[], '2026-11-24T10:00:00Z'],
]);

/**
 * En justering märkt `partial`, så som Paddles panel registrerar den, och
 * listan över transaktionens justeringar. Utan `$lista` står justeringen ensam.
 *
 * @param  array<string, mixed>  $just
 * @param  list<array<string, mixed>>|null  $lista
 */
function uppsagningBeloppJustering(array $just = [], ?array $lista = null, mixed $hela = '2900'): void
{
    $justering = array_replace(uppsagningRadJustering('2900'), $just);

    Http::fake([
        '*/adjustments?id=*' => Http::response(['data' => [$justering]]),
        '*/adjustments?transaction_id=*' => Http::response(['data' => $lista ?? [$justering]]),
        '*/transactions/txn_01' => Http::response(['data' => [
            'id' => 'txn_01', 'subscription_id' => 'sub_01',
            'billing_period' => ['starts_at' => '2026-12-24T10:00:00Z'],
            'details' => ['totals' => ['total' => $hela]],
        ]]),
        '*/subscriptions/sub_01*' => Http::response(['data' => uppsagningSvar()]),
    ]);
}

/**
 * @param  array<string, mixed>  $over
 * @return array<string, mixed>
 */
function uppsagningRadJustering(mixed $belopp, array $over = []): array
{
    return array_replace([
        'id' => 'adj_01', 'action' => 'refund', 'status' => 'approved', 'type' => 'partial',
        'transaction_id' => 'txn_01', 'subscription_id' => 'sub_01',
        'items' => [['type' => 'full']],
        'totals' => ['total' => $belopp],
    ], $over);
}

/** Antalet hämtningar av transaktionens justeringar. */
function uppsagningListHamtningar(): int
{
    return Http::recorded(fn ($r) => str_contains($r->url(), '/adjustments?transaction_id='))->count();
}

function uppsagningOrort(Account $konto): void
{
    expect(DB::table('paddle_cancellation')->count())->toBe(0)
        ->and(Subscription::where('account_id', $konto->id)->value('status'))->toBe('active');
}

it('avslutar när en delvis märkt återbetalning är hela beloppet', function (string $typ) {
    $konto = uppsagningKonto();
    uppsagningBeloppJustering();

    expect(app(ProcessPaddleEvent::class)->handle(uppsagningHandelse($typ)))->toBeTrue();

    expect(uppsagningRader())->toBe(['sub_01' => 'refund'])
        ->and(Subscription::where('account_id', $konto->id)->value('status'))->toBe('cancelled')
        ->and($konto->refresh()->currentPlan()->code)->toBe('free');

    Http::assertSent(fn ($r) => str_contains($r->url(), '/adjustments?transaction_id=txn_01&per_page=50'));
})->with(['adjustment.created', 'adjustment.updated']);

it('ändrar inget när återbetalningen av hela beloppet väntar på godkännande', function () {
    $konto = uppsagningKonto();
    uppsagningBeloppJustering(['status' => 'pending_approval']);

    app(ProcessPaddleEvent::class)->handle(uppsagningHandelse());

    uppsagningOrort($konto);
    expect(uppsagningListHamtningar())->toBe(0);
});

it('avslutar när två delvisa återbetalningar tillsammans är hela beloppet', function (string $andra) {
    uppsagningKonto();
    uppsagningBeloppJustering(['totals' => ['total' => '1000']], [
        uppsagningRadJustering('1000'),
        uppsagningRadJustering('1900', ['id' => 'adj_02', 'action' => $andra]),
    ]);

    app(ProcessPaddleEvent::class)->handle(uppsagningHandelse());

    expect(uppsagningRader())->toBe(['sub_01' => 'refund']);
})->with(['refund', 'chargeback']);

it('ändrar inget vid en återbetalning av en del av beloppet', function () {
    $konto = uppsagningKonto();
    uppsagningBeloppJustering(['totals' => ['total' => '1000']]);

    app(ProcessPaddleEvent::class)->handle(uppsagningHandelse());

    uppsagningOrort($konto);
    expect(uppsagningListHamtningar())->toBe(1);
});

it('räknar inte in väntande, avslagna eller återförda justeringar eller krediter', function (array $andra) {
    $konto = uppsagningKonto();
    uppsagningBeloppJustering(['totals' => ['total' => '1000']], [
        uppsagningRadJustering('1000'),
        uppsagningRadJustering('1900', ['id' => 'adj_02'] + $andra),
    ]);

    app(ProcessPaddleEvent::class)->handle(uppsagningHandelse());

    uppsagningOrort($konto);
})->with([
    'väntande' => [['status' => 'pending_approval']],
    'avslagen' => [['status' => 'rejected']],
    'återförd' => [['status' => 'reversed']],
    'kredit' => [['action' => 'credit']],
]);

it('avslutar inget när ett belopp saknas, inte är ett heltal eller transaktionen är på 0', function (mixed $justering, mixed $hela) {
    $konto = uppsagningKonto();
    uppsagningBeloppJustering(['totals' => ['total' => $justering]], hela: $hela);

    app(ProcessPaddleEvent::class)->handle(uppsagningHandelse());

    uppsagningOrort($konto);
})->with([
    'justeringens belopp saknas' => [null, '2900'],
    'justeringens belopp har decimaler' => ['2900.5', '2900'],
    'justeringens belopp är ett flyttal' => [2900.5, '2900'],
    'transaktionens belopp saknas' => ['2900', null],
    'transaktionens belopp är text' => ['2900', 'allt'],
    'transaktionen är på 0' => ['0', '0'],
]);

it('hämtar inte listan med justeringar när type är full', function () {
    uppsagningKonto();
    uppsagningBeloppJustering(['type' => 'full']);

    app(ProcessPaddleEvent::class)->handle(uppsagningHandelse());

    expect(uppsagningRader())->toBe(['sub_01' => 'refund'])
        ->and(uppsagningListHamtningar())->toBe(0);
});

it('larmar vid chargeback_warning men ändrar inget', function () {
    $konto = uppsagningKonto();
    uppsagningJustering(['action' => 'chargeback_warning']);
    $larm = uppsagningLarm();

    app(ProcessPaddleEvent::class)->handle(uppsagningHandelse());

    expect($larm->antal)->toBe(1)
        ->and(DB::table('paddle_cancellation')->count())->toBe(0)
        ->and(Subscription::where('account_id', $konto->id)->value('status'))->toBe('active');
});

// --- Raderingssidan -------------------------------------------------------

it('visar delete_notice på raderingssidan bara när kontot har ett betalt abonnemang', function () {
    Notification::fake();
    withoutVite();

    $person = User::factory()->create();
    $eget = raderingsytaEgetKonto($person);
    actingAs($person);
    $lank = raderingsytaBegär($person);
    auth()->forgetGuards();

    get($lank)->assertInertia(fn (AssertableInertia $p) => $p->where('paidSubscription', false));

    Subscription::factory()->create([
        'account_id' => $eget->id,
        'plan_id' => Plan::where('code', 'pro')->value('id'),
        'status' => 'active',
        'source' => 'paid',
        'external_ref' => 'sub_01',
        'current_period_end' => now()->addMonth(),
    ]);

    get($lank)->assertInertia(fn (AssertableInertia $p) => $p->where('paidSubscription', true));

    expect(__('ui.plan.billing.delete_notice'))->toStartWith('Your subscription ends when the account is deleted');
});
