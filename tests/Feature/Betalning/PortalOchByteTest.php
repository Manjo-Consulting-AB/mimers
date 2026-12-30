<?php

use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2813 · Portalen, uppsägningen och bytet Pro till Pro+
 * ([[ADR-0139 Betalningen genom Paddle]] § Byten och avslut). Inget prov når
 * Paddle på riktigt: allt går genom Http::fake(). Hjälparna har prefixet pob.
 */

const POB_URL = 'https://customer-portal.paddle.com/cpl_01?token=hemlig_portaladress';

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
    $GLOBALS['pob_anrop'] = [];
    $GLOBALS['pob_nr'] = 0;
    $GLOBALS['pob_preview'] = [];
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * @param  int  $uppdatering  Paddles svar på PATCH (200 = lyckad)
 */
function pobFejka(int $uppdatering = 200, string $planPris = 'pri_plus'): void
{
    $GLOBALS['pob_pris'] = $planPris;
    Http::fake(function (Request $request) use ($uppdatering) {
        $GLOBALS['pob_anrop'][] = $request;
        $url = $request->url();
        $sub = basename((string) parse_url($url, PHP_URL_PATH));

        if (str_contains($url, '/portal-sessions')) {
            return Http::response(['data' => ['urls' => ['general' => ['overview' => POB_URL]]]]);
        }
        if (str_contains($url, '/preview')) {
            return Http::response(['data' => [
                'update_summary' => ['result' => ['action' => 'charge', 'amount' => '4500', 'currency_code' => 'EUR']],
                'current_billing_period' => ['ends_at' => '2027-06-01T00:00:00Z'],
            ] + $GLOBALS['pob_preview']]);
        }
        if ($request->method() === 'PATCH') {
            return $uppdatering === 200
                ? Http::response(['data' => []])
                : Http::response(['error' => ['code' => 'subscription_payment_declined']], $uppdatering);
        }
        if ($request->method() === 'GET' && str_contains($url, '/subscriptions/')) {
            return Http::response(['data' => [
                'id' => $sub,
                'customer_id' => 'ctm_'.substr($sub, 4),
                'status' => 'active',
                'updated_at' => '2026-12-24T12:00:00Z',
                'items' => [['price' => ['id' => $GLOBALS['pob_pris']]]],
                'current_billing_period' => ['ends_at' => '2027-06-01T00:00:00Z'],
                'scheduled_change' => null,
            ]]);
        }

        return Http::response(['data' => []], 404);
    });
}

/** @return list<Request> */
function pobAnrop(?string $metod = null, ?string $del = null): array
{
    return array_values(array_filter(
        $GLOBALS['pob_anrop'],
        fn (Request $r) => ($metod === null || $r->method() === $metod) && ($del === null || str_contains($r->url(), $del)),
    ));
}

/**
 * @param  array<string, mixed>  $rad
 * @return array{0: Account, 1: User}
 */
function pobKonto(string $plan = 'pro', array $rad = [], string $roll = 'owner', bool $kund = true): array
{
    $nr = sprintf('%02d', ++$GLOBALS['pob_nr']);
    $k = Account::factory()->create(['paddle_customer_id' => $kund ? "ctm_{$nr}" : null]);
    $u = User::factory()->create();
    $k->users()->attach($u, ['role' => $roll]);

    if ($plan !== 'free') {
        Subscription::factory()->for($k, 'account')->for(Plan::query()->where('code', $plan)->firstOrFail(), 'plan')->create($rad + [
            'status' => 'active',
            'source' => 'paid',
            'external_ref' => "sub_{$nr}",
            'current_period_end' => now()->addMonths(5),
            'cancels_at' => null,
            'paddle_updated_at' => now()->subDay(),
        ]);
    }

    return [$k, $u];
}

/** @return array<string, mixed> */
function pobProps(User $u, string $query = ''): array
{
    /** @var array{props: array<string, mixed>} $sida */
    $sida = actingAs($u)->get('/settings/plan'.$query)->assertOk()->viewData('page');

    return $sida['props'];
}

it('öppnar portalen bara för den som får hantera betalningen och bara för det egna kontots kund', function () {
    pobFejka();
    [$k, $owner] = pobKonto();
    $medlem = User::factory()->create();
    $k->users()->attach($medlem, ['role' => 'member']);
    [$annat, $annan] = pobKonto();

    actingAs($medlem);
    postJson('/settings/plan/portal', ['account' => $k->ulid])->assertForbidden();
    actingAs($annan);
    postJson('/settings/plan/portal', ['account' => $k->ulid])->assertForbidden();
    [$utanKund, $u3] = pobKonto('free', [], 'owner', false);
    actingAs($u3);
    postJson('/settings/plan/portal', ['account' => $utanKund->ulid])->assertForbidden();
    expect(pobAnrop())->toBe([]);

    actingAs($owner);
    postJson('/settings/plan/portal', ['account' => $k->ulid])->assertRedirect(POB_URL);

    $anrop = pobAnrop('POST', '/portal-sessions');
    expect($anrop)->toHaveCount(1)
        ->and($anrop[0]->url())->toContain('/customers/ctm_01/portal-sessions');
});

it('svarar 404 på portalen när betalningen är av', function () {
    config(['paddle.enabled' => false]);
    pobFejka();
    [$k, $u] = pobKonto();

    actingAs($u);
    postJson('/settings/plan/portal', ['account' => $k->ulid])->assertNotFound();
    expect(pobAnrop())->toBe([]);
});

it('sparar och loggar aldrig portalens adress', function () {
    pobFejka();
    $logg = [];
    Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logg) {
        $logg[] = $e->message.json_encode($e->context);
    });
    [$k, $u] = pobKonto();

    actingAs($u);
    postJson('/settings/plan/portal', ['account' => $k->ulid])->assertRedirect(POB_URL);

    expect(implode("\n", $logg))->not->toContain('hemlig_portaladress')->not->toContain('customer-portal');

    $db = '';
    foreach (Schema::getTableListing(schemaQualified: false) as $tabell) {
        $db .= json_encode(DB::table($tabell)->get());
    }
    expect($db)->not->toContain('hemlig_portaladress');
});

it('ger ett grundarabonnemang grundarpriset på Pro+ och ett ordinarie det ordinarie', function () {
    pobFejka(200, 'pri_plusf');
    [$kf, $uf] = pobKonto('pro_founder');
    actingAs($uf);
    postJson('/settings/plan/change', ['account' => $kf->ulid])->assertOk();

    $patch = pobAnrop('PATCH', '/subscriptions/sub_01');
    expect($patch)->toHaveCount(1)
        ->and($patch[0]['items'][0]['price_id'])->toBe('pri_plusf')
        ->and($patch[0]['proration_billing_mode'])->toBe('prorated_immediately')
        ->and($patch[0]['on_payment_failure'])->toBe('prevent_change')
        ->and($kf->fresh()->subscription->plan->code)->toBe('pro_plus_founder');

    $GLOBALS['pob_anrop'] = [];
    pobFejka(200, 'pri_plus');
    [$ko, $uo] = pobKonto('pro');
    actingAs($uo);
    postJson('/settings/plan/change', ['account' => $ko->ulid])->assertOk();

    expect(pobAnrop('PATCH')[0]['items'][0]['price_id'])->toBe('pri_plus')
        ->and($ko->fresh()->subscription->plan->code)->toBe('pro_plus');
});

it('hämtar beloppet från Paddle i förhandsvisningen utan att ändra något', function () {
    pobFejka();
    [$k, $u] = pobKonto('pro');

    actingAs($u);
    $svar = postJson('/settings/plan/change/preview', ['account' => $k->ulid])->assertOk();

    expect($svar->json('amount'))->toContain('45')
        ->and($svar->json())->toHaveKeys(['amount', 'date', 'price'])
        ->and(pobAnrop('PATCH', '/subscriptions/sub_01'))->toHaveCount(1)
        ->and(pobAnrop('PATCH', '/subscriptions/sub_01')[0]->url())->toContain('/preview')
        ->and($k->fresh()->subscription->plan->code)->toBe('pro');
});

it('visar kommande pris ur Paddles svar, och reserven i abonnemangets valuta', function (array $extra, ?string $valuta, string $vantad) {
    pobFejka();
    $GLOBALS['pob_preview'] = $extra;
    [$k, $u] = pobKonto('pro', ['price_currency' => $valuta]);

    actingAs($u);
    $svar = postJson('/settings/plan/change/preview', ['account' => $k->ulid])->assertOk();

    expect(str_replace("\u{00A0}", ' ', $svar->json('price')))->toBe($vantad);

    // Anropet till Paddle är som förut: ingen valuta skickas.
    expect(array_keys(pobAnrop('PATCH', '/preview')[0]->data()))
        ->toEqualCanonicalizing(['items', 'proration_billing_mode', 'on_payment_failure']);

    postJson('/settings/plan/change', ['account' => $k->ulid])->assertOk();

    $byte = array_values(array_filter(pobAnrop('PATCH'), fn (Request $r) => ! str_contains($r->url(), '/preview')));
    expect(array_keys($byte[0]->data()))
        ->toEqualCanonicalizing(['items', 'proration_billing_mode', 'on_payment_failure']);
})->with([
    'ur Paddles svar' => [['currency_code' => 'SEK', 'recurring_transaction_details' => ['totals' => ['total' => '65000']]], 'SEK', 'SEK 650.00'],
    'reserv i kronor' => [[], 'SEK', 'SEK 699.00'],
    'reserv i dollar' => [[], 'USD', '$69.00'],
    'reserv i euro' => [[], null, '€69.00'],
]);

it('lämnar planen oförändrad och svarar change_failed när betalningen nekas', function () {
    pobFejka(422);
    [$k, $u] = pobKonto('pro');

    actingAs($u);
    postJson('/settings/plan/change', ['account' => $k->ulid])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'billing.change_failed');

    expect($k->fresh()->subscription->plan->code)->toBe('pro')
        ->and(pobAnrop('GET', '/subscriptions/'))->toBe([]);

    expect(file_get_contents(base_path('resources/js/components/Settings/BillingSection.vue')))
        ->toContain("t('plan.billing.change_failed')");
});

/**
 * PATCH får uteblivet svar (0) eller en felstatus; GET svarar med priset, eller
 * misslyckas när $hamtning inte är 200. Tidsgränsen för varje anrop sparas.
 */
function pobTappatSvar(int $uppdatering, string $pris, int $hamtning = 200): void
{
    $GLOBALS['pob_granser'] = [];
    Http::fake(function (Request $request, array $options) use ($uppdatering, $pris, $hamtning) {
        $GLOBALS['pob_anrop'][] = $request;
        $GLOBALS['pob_granser'][] = [$request->method(), $options['timeout']];

        if ($request->method() === 'PATCH') {
            if ($uppdatering === 0) {
                throw new ConnectionException('timeout');
            }

            return Http::response(['error' => ['code' => 'internal_error']], $uppdatering);
        }
        if ($hamtning === 0) {
            throw new ConnectionException('timeout');
        }

        return Http::response(['data' => [
            'id' => 'sub_01',
            'customer_id' => 'ctm_01',
            'status' => 'active',
            'updated_at' => '2026-12-24T12:00:00Z',
            'items' => [['price' => ['id' => $pris]]],
            'current_billing_period' => ['ends_at' => '2027-06-01T00:00:00Z'],
            'scheduled_change' => null,
        ]], $hamtning);
    });
}

it('väntar högst 30 sekunder på bytet och 4 på övriga anrop', function () {
    pobTappatSvar(0, 'pri_plus');
    [$k, $u] = pobKonto('pro');

    actingAs($u);
    postJson('/settings/plan/change', ['account' => $k->ulid])->assertOk();

    // PATCH, kontrollhämtningen och synkens hämtning.
    expect($GLOBALS['pob_granser'])->toBe([['PATCH', 30], ['GET', 4], ['GET', 4]]);
});

it('räknar bytet som lyckat när svaret uteblir men abonnemanget har det nya priset', function (int $status) {
    pobTappatSvar($status, 'pri_plus');
    [$k, $u] = pobKonto('pro');

    actingAs($u);
    postJson('/settings/plan/change', ['account' => $k->ulid])->assertOk();

    expect($k->fresh()->subscription->plan->code)->toBe('pro_plus')
        ->and(pobAnrop('PATCH'))->toHaveCount(1);
})->with(['uteblivet svar' => 0, '500' => 500, '503' => 503]);

it('svarar unavailable när svaret uteblir och abonnemanget har det gamla priset', function (int $status) {
    pobTappatSvar($status, 'pri_pro');
    [$k, $u] = pobKonto('pro');

    actingAs($u);
    postJson('/settings/plan/change', ['account' => $k->ulid])
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'billing.unavailable');

    expect($k->fresh()->subscription->plan->code)->toBe('pro')
        ->and(pobAnrop('PATCH'))->toHaveCount(1)
        ->and(pobAnrop('GET'))->toHaveCount(1);
})->with(['uteblivet svar' => 0, '500' => 500]);

it('svarar unavailable när även hämtningen misslyckas', function (int $hamtning) {
    pobTappatSvar(0, 'pri_plus', $hamtning);
    [$k, $u] = pobKonto('pro');

    actingAs($u);
    postJson('/settings/plan/change', ['account' => $k->ulid])
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'billing.unavailable');

    expect($k->fresh()->subscription->plan->code)->toBe('pro')
        ->and(pobAnrop('PATCH'))->toHaveCount(1)
        ->and(pobAnrop('GET'))->toHaveCount(1);
})->with(['uteblivet svar' => 0, '500' => 500]);

it('svarar change_failed på ett nekat kort utan att hämta abonnemanget', function () {
    pobFejka(400);
    [$k, $u] = pobKonto('pro');

    actingAs($u);
    postJson('/settings/plan/change', ['account' => $k->ulid])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'billing.change_failed');

    expect(pobAnrop('PATCH'))->toHaveCount(1)
        ->and(pobAnrop('GET'))->toBe([]);
});

it('skiljer på felen på sidan', function () {
    $vue = (string) file_get_contents(base_path('resources/js/components/Settings/BillingSection.vue'));

    expect($vue)->toContain("body?.error?.code === 'billing.change_failed' ? 'failed' : 'unknown'")
        ->toContain("t('plan.billing.change_failed')")
        ->toContain("t('plan.billing.change_unknown')")
        ->toContain("error.value === 'preview' ? t('plan.upgrade.unavailable')")
        ->toContain("error.value = 'preview';")
        ->toContain('{{ errorText }}');
});

it('visar ends och ingen bytesknapp för ett uppsagt abonnemang, och nekar bytet', function () {
    pobFejka();
    [$k, $u] = pobKonto('pro', ['cancels_at' => now()->addMonths(2)]);

    $billing = pobProps($u)['billing'];
    expect($billing['state'])->toBe('ends')
        ->and($billing['canChange'])->toBeFalse()
        ->and($billing['portal'])->toBeTrue();

    actingAs($u);
    postJson('/settings/plan/change', ['account' => $k->ulid])->assertForbidden();
    postJson('/settings/plan/change/preview', ['account' => $k->ulid])->assertForbidden();
    expect(pobAnrop())->toBe([]);
});

it('säger renews, past_due och downgrade_hint efter vad som gäller', function () {
    pobFejka();
    [, $u1] = pobKonto('pro');
    [, $u2] = pobKonto('pro', ['status' => 'past_due']);
    [, $u3] = pobKonto('pro_plus');

    $b1 = pobProps($u1)['billing'];
    expect($b1['state'])->toBe('renews')->and($b1['canChange'])->toBeTrue()->and($b1['downgradeHint'])->toBeFalse();
    $b2 = pobProps($u2)['billing'];
    expect($b2['state'])->toBe('past_due')->and($b2['canChange'])->toBeFalse();
    $b3 = pobProps($u3)['billing'];
    expect($b3['canChange'])->toBeFalse()->and($b3['downgradeHint'])->toBeTrue();
});

it('behåller portalen efter att abonnemanget tagit slut, för kvittona', function () {
    pobFejka();
    [, $u] = pobKonto('pro', ['status' => 'cancelled', 'current_period_end' => now()->subMonth()]);

    $billing = pobProps($u)['billing'];
    expect($billing['portal'])->toBeTrue()
        ->and($billing['state'])->toBeNull()
        ->and($billing['canChange'])->toBeFalse();
});

it('visar länken på profilsidan när betalningen är på och kontot har en kund', function () {
    $profil = function (User $u): ?string {
        /** @var array{props: array<string, mixed>} $sida */
        $sida = actingAs($u)->get('/settings/profile')->assertOk()->viewData('page');

        return $sida['props']['billingAccount'];
    };

    $u = User::factory()->create();
    $personligt = Account::factory()->create(['type' => 'personal', 'paddle_customer_id' => 'ctm_77']);
    $personligt->users()->attach($u, ['role' => 'owner']);

    expect($profil($u))->toBe($personligt->ulid);

    $personligt->forceFill(['paddle_customer_id' => null])->save();
    expect($profil($u))->toBeNull();

    $personligt->forceFill(['paddle_customer_id' => 'ctm_77'])->save();
    config(['paddle.enabled' => false]);
    expect($profil($u))->toBeNull();

    expect(file_get_contents(base_path('resources/js/pages/Settings/Profile.vue')))
        ->toContain("t('plan.billing.manage')")
        ->toContain('/settings/plan/portal');
});

it('har texterna ordagrant på båda språken', function () {
    $en = [
        'manage' => 'Manage billing',
        'manage_hint' => 'Change your card, download receipts or cancel. Opens at Paddle.',
        'renews' => 'Renews on :date.',
        'ends' => 'Cancelled. You keep :plan until :date.',
        'past_due' => 'The last payment did not go through. Update your card to keep :plan.',
        'change' => 'Upgrade to Pro+',
        'change_body' => 'You pay :amount today for the rest of the current period. From :date, Pro+ costs :price per year.',
        'change_failed' => 'The payment did not go through, so your plan has not changed.',
        'change_unknown' => 'We did not get an answer from Paddle, so we do not know yet if the change went through. Reload this page in a minute before you try again.',
        'downgrade_hint' => 'To go from Pro+ to Pro, cancel your subscription and choose Pro when the period ends.',
    ];
    $sv = [
        'manage' => 'Hantera betalning',
        'manage_hint' => 'Byt kort, hämta kvitton eller säg upp. Öppnas hos Paddle.',
        'renews' => 'Förnyas :date.',
        'ends' => 'Uppsagt. Du har kvar :plan till :date.',
        'past_due' => 'Den senaste betalningen gick inte igenom. Uppdatera ditt kort för att behålla :plan.',
        'change' => 'Uppgradera till Pro+',
        'change_body' => 'Du betalar :amount i dag för resten av perioden. Från :date kostar Pro+ :price per år.',
        'change_failed' => 'Betalningen gick inte igenom, så din plan är oförändrad.',
        'change_unknown' => 'Vi fick inget svar från Paddle och vet därför inte än om bytet gick igenom. Ladda om sidan om en minut innan du försöker igen.',
        'downgrade_hint' => 'För att gå från Pro+ till Pro säger du upp abonnemanget och väljer Pro när perioden är slut.',
    ];

    foreach (['en' => $en, 'sv' => $sv] as $sprak => $texter) {
        App::setLocale($sprak);

        foreach ($texter as $nyckel => $text) {
            expect(trans("ui.plan.billing.{$nyckel}"))->toBe($text);
        }
    }
});

it('anropar aldrig Paddle på riktigt', function () {
    Http::preventStrayRequests();
    pobFejka();
    [$k, $u] = pobKonto('pro');

    actingAs($u);
    postJson('/settings/plan/change/preview', ['account' => $k->ulid])->assertOk();

    expect(collect(pobAnrop())->every(fn (Request $r) => str_contains($r->url(), 'sandbox-api.paddle.com')))->toBeTrue();
});
