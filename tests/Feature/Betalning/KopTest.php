<?php

use App\Models\Account;
use App\Models\FamilyMember;
use App\Models\PaddleCheckout;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Http\ContentSecurityPolicy;
use App\Support\Plan\FounderPrice;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2812 · Köpet genom Paddle ([[ADR-0139 Betalningen genom Paddle]]
 * § Köpet). Inget prov når Paddle på riktigt: allt går genom Http::fake().
 * Hjälparna har prefixet kop — Pest delar namnrum över hela sviten.
 */

beforeEach(function () {
    withoutVite();
    Carbon::setTestNow('2026-12-24 12:00:00');
    config([
        'paddle.enabled' => true,
        'paddle.environment' => 'sandbox',
        'paddle.api_key' => 'pdl_hemlig_nyckel',
        'paddle.client_token' => 'ctok_x',
        'paddle.webhook_secret' => 'whsec_x',
        'paddle.founder_until' => null,
        'paddle.prices' => [
            'pro' => 'pri_pro',
            'pro_founder' => 'pri_prof',
            'pro_plus' => 'pri_plus',
            'pro_plus_founder' => 'pri_plusf',
        ],
    ]);
    $GLOBALS['kop_anrop'] = [];
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Fejkar Paddle. `$kund` är svaret på kundsökningen (null = ingen kund),
 * `$nere` får varje anrop att misslyckas, `$rabatt` är svaret på rabattsökningen.
 * `$nekade` är statuskod och felkod för de första transaktionerna, i tur och
 * ordning (status 0 = ingen kontakt); därefter lyckas de.
 *
 * @param  array<string, mixed>|null  $kund
 * @param  array<string, mixed>|null  $rabatt
 * @param  list<array{0: int, 1: string}>  $nekade
 */
function kopFejka(?array $kund = null, bool $nere = false, ?array $rabatt = null, array $nekade = []): void
{
    Http::fake(function (Request $request) use ($kund, $nere, $rabatt, $nekade) {
        $GLOBALS['kop_anrop'][] = $request;

        if ($nere) {
            throw new ConnectionException('nere');
        }

        $url = $request->url();
        $metod = $request->method();

        if (str_contains($url, '/customers') && $metod === 'GET') {
            return Http::response(['data' => $kund === null ? [] : [$kund]]);
        }
        if (str_contains($url, '/customers') && $metod === 'POST') {
            return Http::response(['data' => ['id' => 'ctm_ny']]);
        }
        if (str_contains($url, '/customers') && $metod === 'PATCH') {
            return Http::response(['data' => ['id' => 'ctm_01']]);
        }
        if (str_contains($url, '/discounts')) {
            return Http::response(['data' => $rabatt === null ? [] : [$rabatt]]);
        }
        if (str_contains($url, '/transactions') && $metod === 'POST') {
            $n = count(kopAnrop('POST', '/transactions'));
            [$status, $kod] = $nekade[$n - 1] ?? [null, null];

            if ($status === 0) {
                throw new ConnectionException('nere');
            }
            if ($status !== null) {
                return Http::response(['error' => ['code' => $kod]], $status);
            }

            return Http::response(['data' => ['id' => $n > 1 ? 'txn_01abc'.$n : 'txn_01abc']]);
        }

        return Http::response(['data' => []], 404);
    });
}

/** @return list<Request> */
function kopAnrop(?string $metod = null, ?string $del = null): array
{
    return array_values(array_filter(
        $GLOBALS['kop_anrop'],
        fn (Request $r) => ($metod === null || $r->method() === $metod) && ($del === null || str_contains($r->url(), $del)),
    ));
}

/**
 * @return array{0: Account, 1: User}
 */
function kopKonto(string $roll = 'owner', array $konto = []): array
{
    $k = Account::factory()->create($konto);
    $u = User::factory()->create();
    $k->users()->attach($u, ['role' => $roll]);

    return [$k, $u];
}

/** @return array<string, mixed> */
function kopProps(User $u, string $query = ''): array
{
    /** @var array{props: array<string, mixed>} $sida */
    $sida = actingAs($u)->get('/settings/plan'.$query)->assertOk()->viewData('page');

    return $sida['props'];
}

function kopKop(Account $k, array $extra = [])
{
    return postJson('/settings/plan/checkout', $extra + ['account' => $k->ulid, 'plan' => 'pro']);
}

it('har varken avsnitt, rutt eller Paddle.js när betalningen är av', function () {
    config(['paddle.enabled' => false]);
    kopFejka();
    [$k, $u] = kopKonto();

    expect(kopProps($u)['upgrade'])->toBeNull();

    actingAs($u);
    kopKop($k)->assertNotFound();
    expect(kopAnrop())->toBe([])
        ->and(ContentSecurityPolicy::value())->not->toContain('paddle.com');

    // Skriptet står i en enda fil och laddas bara av avsnittet; sidan själv har ingen adress.
    expect(file_get_contents(base_path('resources/js/pages/Settings/Plan.vue')))->not->toContain('paddle.js')
        ->and(file_get_contents(base_path('resources/js/composables/usePaddleCheckout.js')))
        ->toContain("'https://cdn.paddle.com/paddle/v2/paddle.js'")
        ->toContain('allowLogout: false')
        ->toContain("displayMode: 'overlay'");
});

it('ger CSP-adresser för Paddle bara när betalningen är på', function () {
    $csp = ContentSecurityPolicy::value();

    expect($csp)->toContain('https://cdn.paddle.com')
        ->and($csp)->toContain('https://sandbox-checkout.paddle.com');
});

it('ger CSP Paddles API i rätt miljö och sandlådans stilar bara i sandlådan', function () {
    $direktiv = function (string $namn): array {
        preg_match('/(?:^|; )'.$namn.' ([^;]*)/', ContentSecurityPolicy::value(), $traff);

        return explode(' ', $traff[1] ?? '');
    };

    expect($direktiv('connect-src'))->toContain('https://sandbox-api.paddle.com')
        ->not->toContain('https://api.paddle.com')
        ->and($direktiv('style-src'))->toContain('https://sandbox-cdn.paddle.com');

    config(['paddle.environment' => 'live']);

    expect($direktiv('connect-src'))->toContain('https://api.paddle.com')
        ->not->toContain('https://sandbox-api.paddle.com')
        ->and($direktiv('style-src'))->not->toContain('https://sandbox-cdn.paddle.com');

    config(['paddle.enabled' => false]);

    expect(ContentSecurityPolicy::value())->not->toContain('paddle.com');
});

it('skickar pris-id:t för valutafrågan efter grundarpriset', function (?string $slut, string $id) {
    config(['paddle.founder_until' => $slut]);
    kopFejka();
    [, $u] = kopKonto();

    expect(kopProps($u)['upgrade']['previewPriceId'])->toBe($id);
})->with([
    'grundarpriset gäller' => [null, 'pri_prof'],
    'grundarpriset slut' => ['2026-12-01', 'pri_pro'],
]);

it('visar köpet för owner och admin, och inte för en vanlig medlem eller en utomstående', function () {
    kopFejka();
    [$k, $owner] = kopKonto('owner');
    $admin = User::factory()->create();
    $k->users()->attach($admin, ['role' => 'admin']);
    $medlem = User::factory()->create();
    $k->users()->attach($medlem, ['role' => 'member']);
    $utomstaende = User::factory()->create();

    expect(kopProps($owner)['upgrade']['plans'])->toHaveCount(2)
        ->and(kopProps($admin)['upgrade'])->not->toBeNull()
        ->and(kopProps($medlem)['upgrade'])->toBeNull();

    actingAs($medlem);
    kopKop($k)->assertForbidden();
    actingAs($utomstaende);
    kopKop($k)->assertForbidden();

    expect(kopAnrop())->toBe([]);
});

it('låter ett read_only-konto köpa men inte ett closed', function () {
    kopFejka();
    [$ro, $u1] = kopKonto('owner', ['status' => 'read_only', 'read_only_reason' => 'over_quota']);
    [$cl, $u2] = kopKonto('owner', ['status' => 'closed']);

    expect(kopProps($u1)['upgrade'])->not->toBeNull();
    actingAs($u1);
    kopKop($ro)->assertOk();

    actingAs($u2);
    kopKop($cl)->assertForbidden();
});

it('nekar en familjemedlem och den som redan har ett betalt abonnemang', function () {
    kopFejka();
    [$betalare] = kopKonto();
    [$medlem, $u] = kopKonto();
    FamilyMember::factory()->for($betalare, 'payer')->for($medlem, 'account')->create();

    expect(kopProps($u)['upgrade'])->toBeNull();
    actingAs($u);
    kopKop($medlem)->assertForbidden();

    [$betalt, $u2] = kopKonto();
    Subscription::factory()->for($betalt, 'account')->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')->create([
        'status' => 'active',
        'source' => 'paid',
        'external_ref' => 'sub_01',
        'current_period_end' => now()->addMonth(),
    ]);

    expect(kopProps($u2)['upgrade'])->toBeNull();
    actingAs($u2);
    kopKop($betalt)->assertForbidden();
    expect(kopAnrop())->toBe([]);
});

it('visar replaces för Pro från en kod, men inte för Free', function () {
    kopFejka();
    [$k, $u] = kopKonto();
    expect(kopProps($u)['upgrade']['replaces'])->toBeNull();

    Subscription::factory()->for($k, 'account')->for(Plan::query()->where('code', 'pro')->firstOrFail(), 'plan')->create([
        'status' => 'active',
        'source' => 'voucher',
        'current_period_end' => now()->addMonths(2),
    ]);

    $upgrade = kopProps($u)['upgrade'];
    expect($upgrade['replaces']['plan'])->toBe('pro')
        ->and($upgrade['replaces']['until'])->toBe('2027-02-24');
});

it('visar grundarpriset störst med ordinarie pris under, och ordinarie när det passerat', function () {
    kopFejka();
    [$k, $u] = kopKonto();

    $pro = kopProps($u)['upgrade']['plans'][0];
    expect($pro['code'])->toBe('pro')
        ->and($pro['founderPrice'])->not->toBeNull()
        ->and($pro['price'])->not->toBe($pro['founderPrice']);

    config(['paddle.founder_until' => '2026-12-23']);
    expect(kopProps($u)['upgrade']['plans'][0]['founderPrice'])->toBeNull();

    // PRICING_SHOW_FOUNDER styr bara de öppna sidorna.
    config(['paddle.founder_until' => null, 'pricing.show_founder_price' => false]);
    expect(kopProps($u)['upgrade']['plans'][0]['founderPrice'])->not->toBeNull();
});

it('ger grundarpriset på sista dagen och inte dagen efter', function () {
    $k = Account::factory()->create();
    config(['paddle.founder_until' => '2026-12-24']);

    Carbon::setTestNow('2026-12-24 23:59:00');
    expect(FounderPrice::appliesTo($k))->toBeTrue();

    Carbon::setTestNow('2026-12-25 00:00:01');
    expect(FounderPrice::appliesTo($k))->toBeFalse();

    config(['paddle.founder_until' => null]);
    expect(FounderPrice::appliesTo($k))->toBeTrue();
});

it('ger grundarpriset inom tre månader efter ett avslutat grundarabonnemang', function () {
    config(['paddle.founder_until' => '2026-01-01']);
    $k = Account::factory()->create(['founder_price_until' => now()->addDays(10)]);
    $slut = Account::factory()->create(['founder_price_until' => now()->subSecond()]);
    $inget = Account::factory()->create();

    expect(FounderPrice::appliesTo($k))->toBeTrue()
        ->and(FounderPrice::appliesTo($slut))->toBeFalse()
        ->and(FounderPrice::appliesTo($inget))->toBeFalse();
});

it('skapar kund och transaktion på serverns villkor och sparar köpet', function () {
    kopFejka();
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k, ['plan' => 'pro_plus'])
        ->assertOk()
        ->assertExactJson(['transactionId' => 'txn_01abc', 'discountUnknown' => false]);

    $kund = kopAnrop('POST', '/customers')[0]->data();
    expect($kund['email'])->toBe($u->email)
        ->and($kund['custom_data'])->toBe(['mimers_account_ulid' => $k->ulid]);

    $txn = kopAnrop('POST', '/transactions')[0]->data();
    expect($txn['items'][0]['price_id'])->toBe('pri_plusf')
        ->and($txn['customer_id'])->toBe('ctm_ny')
        ->and($txn['custom_data'])->toBe(['mimers_account_ulid' => $k->ulid])
        ->and($txn)->not->toHaveKey('discount_id');

    expect($k->fresh()->paddle_customer_id)->toBe('ctm_ny');
    $rad = PaddleCheckout::query()->where('transaction_id', 'txn_01abc')->firstOrFail();
    expect($rad->account_id)->toBe($k->id)
        ->and($rad->user_id)->toBe($u->id)
        ->and(Plan::query()->find($rad->plan_id)->code)->toBe('pro_plus_founder');
});

it('tar ordinarie pris när grundarpriset passerat', function () {
    kopFejka();
    config(['paddle.founder_until' => '2026-12-01']);
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k)->assertOk();

    expect(kopAnrop('POST', '/transactions')[0]->data()['items'][0]['price_id'])->toBe('pri_pro');
});

it('låter ett inskickat pris, belopp eller kund-id inte påverka något', function () {
    kopFejka();
    [$k, $u] = kopKonto();
    [$annan] = kopKonto();
    $annan->update(['paddle_customer_id' => 'ctm_annan']);
    actingAs($u);

    kopKop($k, [
        'price_id' => 'pri_gratis',
        'amount' => 1,
        'unit_price' => ['amount' => '1'],
        'customer_id' => 'ctm_annan',
        'paddle_customer_id' => 'ctm_annan',
        'custom_data' => ['mimers_account_ulid' => $annan->ulid],
        'items' => [['price_id' => 'pri_gratis']],
    ])->assertOk();

    $txn = kopAnrop('POST', '/transactions')[0]->data();
    expect($txn['items'])->toBe([['price_id' => 'pri_prof', 'quantity' => 1]])
        ->and($txn['customer_id'])->toBe('ctm_ny')
        ->and($txn['custom_data'])->toBe(['mimers_account_ulid' => $k->ulid])
        ->and($txn)->not->toHaveKey('amount');
});

it('avvisar en okänd plan', function () {
    kopFejka();
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k, ['plan' => 'free'])->assertStatus(422);
    kopKop($k, ['plan' => 'pro_founder'])->assertStatus(422);
    expect(kopAnrop())->toBe([]);
});

it('använder kontots egen kund och lägger rabatten på transaktionen', function () {
    kopFejka(rabatt: ['id' => 'dsc_01', 'status' => 'active']);
    [$k, $u] = kopKonto('owner', ['paddle_customer_id' => 'ctm_egen']);
    actingAs($u);

    kopKop($k, ['discount' => 'VINTER'])->assertOk()->assertJson(['discountUnknown' => false]);

    expect(kopAnrop(null, '/customers'))->toBe([])
        ->and(kopAnrop('POST', '/transactions')[0]->data())
        ->toMatchArray(['customer_id' => 'ctm_egen', 'discount_id' => 'dsc_01']);
});

it('öppnar köpet utan en rabattkod som Paddle inte känner till', function () {
    kopFejka();
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k, ['discount' => 'FINNSINTE'])
        ->assertOk()
        ->assertJson(['transactionId' => 'txn_01abc', 'discountUnknown' => true]);

    expect(kopAnrop('POST', '/transactions')[0]->data())->not->toHaveKey('discount_id');
});

it('öppnar köpet utan en rabatt som transaktionen nekar', function (string $felkod) {
    kopFejka(rabatt: ['id' => 'dsc_01', 'status' => 'active'], nekade: [[400, $felkod]]);
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k, ['discount' => 'VINTER'])
        ->assertOk()
        ->assertExactJson(['transactionId' => 'txn_01abc2', 'discountUnknown' => true]);

    $txn = kopAnrop('POST', '/transactions');
    expect($txn)->toHaveCount(2)
        ->and($txn[0]->data()['discount_id'])->toBe('dsc_01')
        ->and($txn[1]->data())->toBe(array_diff_key($txn[0]->data(), ['discount_id' => null]))
        ->and(PaddleCheckout::query()->pluck('transaction_id')->all())->toBe(['txn_01abc2'])
        ->and($k->fresh()->paddle_customer_id)->toBe('ctm_ny');
})->with([
    'utgången kod' => 'discount_expired',
    'felkod som koden aldrig sett' => 'nagot_helt_nytt',
]);

it('ger upp efter ett nytt försök utan rabatten', function () {
    kopFejka(rabatt: ['id' => 'dsc_01', 'status' => 'active'], nekade: [[400, 'discount_expired'], [400, 'bad_request']]);
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k, ['discount' => 'VINTER'])->assertStatus(503)->assertJsonPath('error.code', 'billing.unavailable');

    expect(kopAnrop('POST', '/transactions'))->toHaveCount(2)
        ->and(PaddleCheckout::query()->count())->toBe(0)
        ->and($k->fresh()->paddle_customer_id)->toBeNull();
});

it('försöker inte igen när felet inte kan bero på rabatten', function (int $status) {
    kopFejka(rabatt: ['id' => 'dsc_01', 'status' => 'active'], nekade: [[$status, 'fel']]);
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k, ['discount' => 'VINTER'])->assertStatus(503)->assertJsonPath('error.code', 'billing.unavailable');

    expect(kopAnrop('POST', '/transactions'))->toHaveCount(1)
        ->and(PaddleCheckout::query()->count())->toBe(0);
})->with([
    '401' => 401,
    '403' => 403,
    '429' => 429,
    '503' => 503,
    'ingen kontakt' => 0,
]);

it('försöker inte igen när en transaktion utan rabatt nekas', function (?string $kod) {
    kopFejka(nekade: [[400, 'bad_request']]);
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k, ['discount' => $kod])->assertStatus(503)->assertJsonPath('error.code', 'billing.unavailable');

    expect(kopAnrop('POST', '/transactions'))->toHaveCount(1)
        ->and(PaddleCheckout::query()->count())->toBe(0);
})->with([
    'ingen kod' => null,
    'okänd kod' => 'FINNSINTE',
]);

it('för med kampanjlänkens kod till köpet från den sidvisningen', function () {
    kopFejka();
    [$k, $u] = kopKonto();

    expect(kopProps($u, '?discount=VINTER')['upgrade']['discount'])->toBe('VINTER')
        ->and(kopProps($u)['upgrade']['discount'])->toBeNull();
});

it('återanvänder en kund utan Mimers-id och behåller annan custom_data', function () {
    kopFejka(kund: ['id' => 'ctm_01', 'custom_data' => ['kund_nr' => 7]]);
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k)->assertOk();

    expect(kopAnrop('PATCH', '/customers/ctm_01')[0]->data()['custom_data'])
        ->toBe(['kund_nr' => 7, 'mimers_account_ulid' => $k->ulid])
        ->and($k->fresh()->paddle_customer_id)->toBe('ctm_01');
});

it('nekar med billing.customer_conflict när kunden hör till ett annat konto', function () {
    [$annan] = kopKonto();
    kopFejka(kund: ['id' => 'ctm_01', 'custom_data' => ['mimers_account_ulid' => $annan->ulid]]);
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k)
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'billing.customer_conflict');

    expect(kopAnrop('POST', '/transactions'))->toBe([])
        ->and(PaddleCheckout::query()->count())->toBe(0)
        ->and($k->fresh()->paddle_customer_id)->toBeNull();
});

it('nekar också när kund-id:t är taget av ett annat konto', function () {
    kopFejka(kund: ['id' => 'ctm_01', 'custom_data' => []]);
    kopKonto('owner', ['paddle_customer_id' => 'ctm_01']);
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k)->assertStatus(409)->assertJsonPath('error.code', 'billing.customer_conflict');
    expect(kopAnrop('POST', '/transactions'))->toBe([]);
});

it('visar unavailable och sparar ingenting när Paddle är nere', function () {
    kopFejka(nere: true);
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k)->assertStatus(503)->assertJsonPath('error.code', 'billing.unavailable');

    expect(PaddleCheckout::query()->count())->toBe(0)
        ->and($k->fresh()->paddle_customer_id)->toBeNull();
});

it('sparar inte kunden när bara transaktionen misslyckas', function () {
    Http::fake(fn (Request $r) => match (true) {
        $r->method() === 'GET' => Http::response(['data' => []]),
        str_contains($r->url(), '/customers') => Http::response(['data' => ['id' => 'ctm_ny']]),
        default => Http::response(['error' => ['code' => 'internal']], 500),
    });
    [$k, $u] = kopKonto();
    actingAs($u);

    kopKop($k)->assertStatus(503);

    expect(PaddleCheckout::query()->count())->toBe(0)
        ->and($k->fresh()->paddle_customer_id)->toBeNull();
});

it('tillåter högst 10 anrop i timmen per konto', function () {
    kopFejka();
    RateLimiter::clear('paddle-checkout');
    [$k, $u] = kopKonto('owner', ['paddle_customer_id' => 'ctm_egen']);
    actingAs($u);

    foreach (range(1, 10) as $i) {
        kopKop($k)->assertOk();
    }

    // Webben svarar takgränsen med en omdirigering (bootstrap/app.php), aldrig 200.
    expect(kopKop($k)->getStatusCode())->not->toBe(200)
        ->and(PaddleCheckout::query()->count())->toBe(10);
});

it('låter inte en utomstående förbruka ägarens tak', function () {
    kopFejka();
    RateLimiter::clear('paddle-checkout');
    [$k, $agare] = kopKonto('owner', ['paddle_customer_id' => 'ctm_egen']);
    $utomstaende = User::factory()->create();

    actingAs($utomstaende);
    foreach (range(1, 10) as $i) {
        kopKop($k)->assertForbidden();
    }

    // Den elfte stoppas av taket, men bara för den utomstående.
    expect(kopKop($k)->getStatusCode())->not->toBe(403);

    actingAs($agare);
    kopKop($k)->assertOk();
});

it('öppnar kassan för en betalningslänk som hör till kontot', function () {
    kopFejka();
    [$k, $u] = kopKonto();
    PaddleCheckout::query()->create([
        'account_id' => $k->id,
        'plan_id' => Plan::query()->where('code', 'pro')->firstOrFail()->id,
        'transaction_id' => 'txn_01abc',
    ]);

    expect(kopProps($u, '?_ptxn=txn_01abc')['checkoutTransaction'])->toBe('txn_01abc')
        ->and(kopProps($u)['checkoutTransaction'])->toBeNull();
});

it('öppnar ingen kassa för en transaktion som hör till ett annat konto', function () {
    kopFejka();
    [$k, $u] = kopKonto();
    [$annan] = kopKonto();
    PaddleCheckout::query()->create([
        'account_id' => $annan->id,
        'plan_id' => Plan::query()->where('code', 'pro')->firstOrFail()->id,
        'transaction_id' => 'txn_annan',
    ]);

    $props = kopProps($u, '?_ptxn=txn_annan');
    expect($props['checkoutTransaction'])->toBeNull()
        ->and($props['account']['ulid'])->toBe($k->ulid);

    // Okänd eller felformad transaktion: inget händer.
    expect(kopProps($u, '?_ptxn=txn_finnsinte')['checkoutTransaction'])->toBeNull()
        ->and(kopProps($u, '?_ptxn=nonsens')['checkoutTransaction'])->toBeNull();
});

// Paddle väljer det fasta beloppet efter köparens land. Med en valuta räknar
// Paddle om eurobeloppet efter kursen ([[ADR-0141 Priser i kronor och
// dollar]]), och då syns inget fel förrän beloppet dras.
it('skickar varken valuta eller adress i köpet', function () {
    kopFejka();
    [$k, $u] = kopKonto();

    actingAs($u);
    kopKop($k, ['currency' => 'SEK'])->assertOk();

    expect(kopAnrop('POST', '/transactions')[0]->data())
        ->not->toHaveKey('currency_code')
        ->not->toHaveKey('address')
        ->not->toHaveKey('address_id');
});

it('har texterna ordagrant på båda språken', function () {
    $en = [
        'heading' => 'Upgrade',
        'intro' => 'Yearly subscription. VAT or sales tax is included, and you can cancel at any time.',
        'buy' => 'Upgrade to :plan',
        'replaces' => 'You have :plan until :date. If you subscribe now, the new subscription starts today.',
        'processing' => 'Payment received. We are activating your plan.',
        'done' => ':plan is active.',
        'slow' => 'This is taking longer than usual. Your plan is activated as soon as we hear from Paddle, and you can leave this page.',
        'unavailable' => 'We could not reach Paddle. You have not been charged. Try again in a moment.',
        'discount_unknown' => 'The discount code is not valid.',
        'conflict' => "This email address is already used for another account's payments. Contact us and we will help you.",
    ];
    $sv = [
        'heading' => 'Uppgradera',
        'intro' => 'Abonnemang per år. Moms eller annan försäljningsskatt ingår, och du kan säga upp när som helst.',
        'buy' => 'Uppgradera till :plan',
        'replaces' => 'Du har :plan till :date. Om du tecknar ett abonnemang nu börjar det gälla i dag.',
        'processing' => 'Betalningen är mottagen. Vi aktiverar din plan.',
        'done' => ':plan är aktiv.',
        'slow' => 'Det tar längre tid än vanligt. Din plan aktiveras så snart vi får besked från Paddle, och du kan lämna sidan.',
        'unavailable' => 'Vi fick ingen kontakt med Paddle. Inget har dragits. Försök igen om en stund.',
        'discount_unknown' => 'Rabattkoden gäller inte.',
        'conflict' => 'E-postadressen används redan för ett annat kontos betalningar. Kontakta oss så hjälper vi dig.',
    ];

    foreach (['en' => $en, 'sv' => $sv] as $sprak => $texter) {
        App::setLocale($sprak);

        foreach ($texter as $nyckel => $text) {
            expect(trans("ui.plan.upgrade.{$nyckel}"))->toBe($text);
        }
    }
});

function kopAvsnittet(): string
{
    return (string) file_get_contents(base_path('resources/js/components/Settings/UpgradeSection.vue'));
}

it('hämtar hela sidan när köpet är klart', function () {
    expect(kopAvsnittet())->toMatch('/function finish\(\) \{[^}]*emit\(\'update:phase\', \'done\'\);[^}]*router\.reload\(\);/');
});

it('går genom samma funktion från båda bevakarna och hämtar högst en gång per köp', function () {
    $kod = kopAvsnittet();

    expect($kod)->toMatch('/if \(!refreshed\) \{\s*refreshed = true;\s*router\.reload\(\);/')
        ->toMatch('/function startPolling\(\) \{[^}]*refreshed = false;/')
        ->toMatch('/watch\(\(\) => props\.currentPlanCode,[^}]*isActive\(code\)\) \{\s*finish\(\);/')
        ->toMatch('/watch\(\(\) => props\.paid,[^}]*props\.phase !== \'idle\'\) \{\s*finish\(\);/')
        ->and(substr_count($kod, 'router.reload()'))->toBe(1)
        ->and(substr_count($kod, "emit('update:phase', 'done')"))->toBe(1);
});

// vakt: frågorna under väntan ska vara oförändrade.
it('frågar under väntan bara efter plan, upgrade och status', function () {
    expect(kopAvsnittet())->toContain("router.reload({ only: ['plan', 'upgrade', 'status'] });")
        ->toContain('const POLL_MS = 2000;')
        ->toContain('const MAX_POLLS = 30;');
});
