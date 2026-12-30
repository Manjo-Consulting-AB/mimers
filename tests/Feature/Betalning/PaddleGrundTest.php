<?php

use App\Actions\Account\DeleteAccount;
use App\Actions\Attachment\PurgeAttachment;
use App\Actions\Trash\PurgeContainer;
use App\Actions\Trash\PurgeContent;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Paddle\PaddleClient;
use App\Support\Paddle\PaddleConfig;
use App\Support\Paddle\PaddleException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

use function Pest\Laravel\artisan;

/*
 * Issue 2810 · Mimers kan tala med Paddle ([[ADR-0139 Betalningen genom
 * Paddle]]). Inget prov når Paddle på riktigt: allt går genom Http::fake().
 */

afterEach(function () {
    Carbon::setTestNow();
});

function betalningSattNycklar(string $miljo = 'sandbox', bool $pa = true): void
{
    config([
        'paddle.enabled' => $pa,
        'paddle.environment' => $miljo,
        'paddle.api_key' => 'pdl_hemlig_nyckel',
        'paddle.client_token' => 'ctok_x',
        'paddle.webhook_secret' => 'whsec_x',
        'paddle.prices' => [
            'pro' => 'pri_pro',
            'pro_founder' => 'pri_prof',
            'pro_plus' => 'pri_plus',
            'pro_plus_founder' => 'pri_plusf',
        ],
    ]);
}

it('är av utan nycklar, av i production med sandlådan och på i staging', function () {
    expect(PaddleConfig::enabled())->toBeFalse();

    config(['paddle.enabled' => true]);
    expect(PaddleConfig::enabled())->toBeFalse();

    betalningSattNycklar('sandbox');
    app()->detectEnvironment(fn () => 'production');
    expect(PaddleConfig::enabled())->toBeFalse();

    app()->detectEnvironment(fn () => 'staging');
    expect(PaddleConfig::enabled())->toBeTrue()
        ->and(PaddleConfig::planCodeFor('pri_plus'))->toBe('pro_plus')
        ->and(PaddleConfig::priceIdFor('pro_founder'))->toBe('pri_prof')
        ->and(PaddleConfig::planCodeFor('pri_okand'))->toBeNull();

    betalningSattNycklar('live');
    app()->detectEnvironment(fn () => 'production');
    expect(PaddleConfig::enabled())->toBeTrue();

    config(['paddle.prices.pro' => null]);
    expect(PaddleConfig::enabled())->toBeFalse();
});

/**
 * Landsbeloppen ur [[ADR-0141 Priser i kronor och dollar]], som Paddle ger dem.
 *
 * @return list<array{country_codes: list<string>, unit_price: array{amount: string, currency_code: string}}>
 */
function betalningUndantag(string $kod): array
{
    [$sek, $usd] = [
        'pro_founder' => ['29900', '2900'],
        'pro' => ['39900', '3900'],
        'pro_plus_founder' => ['49900', '4900'],
        'pro_plus' => ['69900', '6900'],
    ][$kod];

    return [
        ['country_codes' => ['SE'], 'unit_price' => ['amount' => $sek, 'currency_code' => 'SEK']],
        ['country_codes' => ['US'], 'unit_price' => ['amount' => $usd, 'currency_code' => 'USD']],
    ];
}

/** Fyra rätta priser; `$andra` får ändra undantagen på pro_plus. */
function betalningFejkaPriser(?Closure $andra = null): void
{
    $koder = ['pri_pro' => 'pro', 'pri_prof' => 'pro_founder', 'pri_plus' => 'pro_plus', 'pri_plusf' => 'pro_plus_founder'];

    Http::fake(['*/prices/*' => function ($r) use ($koder, $andra) {
        $id = basename($r->url());
        $kod = $koder[$id];
        $undantag = betalningUndantag($kod);

        return Http::response(['data' => [
            'unit_price' => ['amount' => str_contains($id, 'pri_plus') ? '4900' : '2900', 'currency_code' => 'EUR'],
            'unit_price_overrides' => $kod === 'pro_plus' && $andra !== null ? $andra($undantag) : $undantag,
            'billing_cycle' => ['interval' => 'year', 'frequency' => 1],
        ]]);
    }]);
}

function betalningPrenumeration(array $attr): Subscription
{
    return Subscription::factory()->create(array_merge([
        'status' => 'active',
        'source' => 'paid',
        'external_ref' => 'sub_01',
        'cancels_at' => null,
    ], $attr));
}

it('låter ett betalt, ej uppsagt abonnemang dröja två dygn men inte fyra', function () {
    Carbon::setTestNow('2026-12-24 12:00:00');

    $tvaDygn = betalningPrenumeration(['current_period_end' => now()->subDays(2)]);
    $fyraDygn = betalningPrenumeration(['current_period_end' => now()->subDays(4)]);
    $uppsagt = betalningPrenumeration(['current_period_end' => now()->subDays(2), 'cancels_at' => now()->subDays(2)]);
    $kod = betalningPrenumeration(['current_period_end' => now()->subDays(2), 'source' => 'voucher', 'external_ref' => 'voucher']);
    $bonus = betalningPrenumeration(['current_period_end' => now()->subDays(2), 'source' => 'transfer_bonus', 'external_ref' => null]);

    $rader = ['tva' => $tvaDygn, 'fyra' => $fyraDygn, 'uppsagt' => $uppsagt, 'kod' => $kod, 'bonus' => $bonus];
    $forvantat = ['tva' => true, 'fyra' => false, 'uppsagt' => false, 'kod' => false, 'bonus' => false];
    $ids = Subscription::query()->current()->pluck('id')->all();

    foreach ($rader as $namn => $rad) {
        expect($rad->fresh()->isCurrent())->toBe($forvantat[$namn], $namn)
            ->and(in_array($rad->id, $ids, true))->toBe($forvantat[$namn], $namn);
    }
});

it('gör ett fel från Paddle till PaddleException utan nyckel eller e-post i loggen', function () {
    betalningSattNycklar();
    Http::fake(['*' => Http::response(['error' => ['code' => 'customer_already_exists', 'detail' => 'anna@example.com finns']], 409)]);
    $logg = Log::spy();

    $fel = null;

    try {
        (new PaddleClient)->createCustomer(['email' => 'anna@example.com']);
    } catch (PaddleException $e) {
        $fel = $e;
    }

    expect($fel)->toBeInstanceOf(PaddleException::class);

    if ($fel instanceof PaddleException) {
        $e = $fel;
        expect($e->status)->toBe(409)->and($e->paddleCode)->toBe('customer_already_exists');
        expect($e->getMessage())->not->toContain('anna@example.com')->not->toContain('pdl_hemlig_nyckel');
    }

    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://sandbox-api.paddle.com/')
        && $r->hasHeader('Authorization', 'Bearer pdl_hemlig_nyckel')
        && $r->hasHeader('Paddle-Version', '1'));

    $logg->shouldHaveReceived('warning')->once()->withArgs(function ($msg, $ctx = []) {
        $text = $msg.json_encode($ctx);

        return ! str_contains($text, 'anna@example.com') && ! str_contains($text, 'pdl_hemlig_nyckel');
    });
});

it('upptäcker ett pris med fel belopp i paddle:check', function () {
    betalningSattNycklar();
    foreach (['pro' => 2900, 'pro_founder' => 2900, 'pro_plus' => 4900, 'pro_plus_founder' => 4900] as $kod => $belopp) {
        Plan::where('code', $kod)->update(['price_amount' => $belopp, 'price_currency' => 'EUR', 'billing_period' => 'year']);
    }

    $pris = fn (string $belopp, string $kod) => Http::response(['data' => [
        'unit_price' => ['amount' => $belopp, 'currency_code' => 'EUR'],
        'unit_price_overrides' => betalningUndantag($kod),
        'billing_cycle' => ['interval' => 'year', 'frequency' => 1],
    ]]);

    Http::fake([
        '*/prices/pri_pro' => $pris('2900', 'pro'),
        '*/prices/pri_prof' => $pris('2900', 'pro_founder'),
        '*/prices/pri_plus' => $pris('4900', 'pro_plus'),
        '*/prices/pri_plusf' => $pris('1', 'pro_plus_founder'),
    ]);

    artisan('paddle:check')->expectsOutputToContain('pro_plus_founder: fel beloppet')->assertFailed();
});

it('godkänner fyra rätta priser i paddle:check', function () {
    betalningSattNycklar();
    foreach (['pro' => 2900, 'pro_founder' => 2900, 'pro_plus' => 4900, 'pro_plus_founder' => 4900] as $kod => $belopp) {
        Plan::where('code', $kod)->update(['price_amount' => $belopp, 'price_currency' => 'EUR', 'billing_period' => 'year']);
    }

    betalningFejkaPriser();

    artisan('paddle:check')->assertSuccessful();
});

it('är röd i paddle:check när ett land saknas, är fel eller okänt', function (Closure $andra, string $fel) {
    betalningSattNycklar();
    foreach (['pro' => 2900, 'pro_founder' => 2900, 'pro_plus' => 4900, 'pro_plus_founder' => 4900] as $kod => $belopp) {
        Plan::where('code', $kod)->update(['price_amount' => $belopp, 'price_currency' => 'EUR', 'billing_period' => 'year']);
    }

    betalningFejkaPriser($andra);

    artisan('paddle:check')->expectsOutputToContain($fel)->assertFailed();
})->with([
    'SE saknas' => [fn (array $u) => [$u[1]], 'pro_plus: landet SE saknas'],
    'US saknas' => [fn (array $u) => [$u[0]], 'pro_plus: landet US saknas'],
    'fel belopp' => [fn (array $u) => [array_replace_recursive($u[0], ['unit_price' => ['amount' => '1']]), $u[1]], 'pro_plus: fel beloppet för landet SE'],
    'fel valuta' => [fn (array $u) => [$u[0], array_replace_recursive($u[1], ['unit_price' => ['currency_code' => 'EUR']])], 'pro_plus: fel valutan för landet US'],
    'dubbelt land' => [fn (array $u) => [...$u, $u[0]], 'pro_plus: landet SE har flera undantag'],
    'okänt land' => [fn (array $u) => [...$u, ['country_codes' => ['NO'], 'unit_price' => ['amount' => '1', 'currency_code' => 'NOK']]], 'pro_plus: okänt land NO'],
]);

it('lämnar inga paddle_checkout-rader när kontot raderas, men behåller uppsägningen', function () {
    $konto = Account::factory()->create();
    $user = User::factory()->create();
    DB::table('paddle_checkout')->insert([
        'account_id' => $konto->id, 'plan_id' => Plan::where('code', 'pro')->value('id'),
        'user_id' => $user->id, 'transaction_id' => 'txn_1', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('paddle_cancellation')->insert([
        'subscription_id' => 'sub_1', 'reason' => 'account_deleted', 'created_at' => now(), 'updated_at' => now(),
    ]);

    (new DeleteAccount(new PurgeContainer(new PurgeContent(new PurgeAttachment))))->handle($konto, DeleteAccount::REASON_OWNER_DELETED);

    expect(DB::table('paddle_checkout')->count())->toBe(0)
        ->and(DB::table('paddle_cancellation')->count())->toBe(1);
});
