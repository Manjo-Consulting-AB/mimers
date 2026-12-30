<?php

use App\Actions\Billing\SyncPaddleSubscription;
use App\Console\NotifiesDormantContainers;
use App\Console\NotifiesSubscriptionRenewals;
use App\Mail\NotificationMail;
use App\Models\Account;
use App\Models\Container;
use App\Models\Notification;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Notification\NotificationPreferences;
use App\Support\Plan\DormantContainers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/*
 * Issue 2815 · M192. Beskeden före förnyelsen, vid en misslyckad betalning och
 * innan ett uppsagt abonnemang tar slut (ADR-0139). Inget prov når Paddle på
 * riktigt: allt går genom Http::fake().
 *
 * Hjälparna har prefixet besked — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

beforeEach(function () {
    Carbon::setTestNow('2026-12-24 12:00:00');
    DormantContainers::flush();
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
    $GLOBALS['besked_http'] = fn () => Http::response(['error' => ['code' => 'internal']], 500);
    Http::fake(['*' => fn () => ($GLOBALS['besked_http'])()]);
});

afterEach(function () {
    Carbon::setTestNow();
    DormantContainers::flush();
});

/** @return array{konto: Account, agare: User, admin: User, medlem: User, rad: Subscription} */
function beskedKonto(array $rad = []): array
{
    $konto = Account::factory()->create(['paddle_customer_id' => 'ctm_01']);
    $agare = User::factory()->create();
    $admin = User::factory()->create();
    $medlem = User::factory()->create();
    $konto->users()->attach($agare, ['role' => 'owner']);
    $konto->users()->attach($admin, ['role' => 'admin']);
    $konto->users()->attach($medlem, ['role' => 'member']);

    $rad = Subscription::factory()->create($rad + [
        'account_id' => $konto->id,
        'plan_id' => Plan::where('code', 'pro')->value('id'),
        'status' => 'active',
        'source' => 'paid',
        'external_ref' => 'sub_01',
        'cancels_at' => null,
        'current_period_end' => Carbon::parse('2027-03-31 10:00:00'),
    ]);

    return compact('konto', 'agare', 'admin', 'medlem', 'rad');
}

function beskedPaddle(array $over = []): void
{
    $GLOBALS['besked_http'] = fn () => Http::response(['data' => array_replace_recursive([
        'id' => 'sub_01',
        'status' => 'active',
        'customer_id' => 'ctm_01',
        'currency_code' => 'SEK',
        'updated_at' => '2026-12-24T11:00:00Z',
        'items' => [['price' => ['id' => 'pri_pro']]],
        'current_billing_period' => ['starts_at' => '2026-03-31T10:00:00Z', 'ends_at' => '2027-03-31T10:00:00Z'],
        'scheduled_change' => null,
        'next_transaction' => ['details' => ['totals' => ['grand_total' => '9900', 'currency_code' => 'SEK']]],
    ], $over)]);
}

function beskedKor(): int
{
    return app(NotifiesSubscriptionRenewals::class)->handle();
}

function beskedRader(string $typ)
{
    return Notification::query()->where('type', $typ)->get();
}

it('mejlar minst en månad före förnyelsen även när Paddle är nere i flera nätter', function () {
    ['agare' => $agare, 'admin' => $admin, 'medlem' => $medlem, 'rad' => $rad] = beskedKonto();
    $plan = $rad->plan;

    // 38 dagar före den 31 mars är den 21 februari. Paddle svarar inte.
    foreach (['2027-02-20', '2027-02-21', '2027-02-22', '2027-02-23', '2027-02-24', '2027-02-25', '2027-02-26'] as $natt) {
        Carbon::setTestNow("{$natt} 04:30:00");
        beskedKor();
    }

    // Fortfarande bara reservvägen: 33 dagar återstår först den 27 februari.
    expect(beskedRader(Notification::TYPE_SUBSCRIPTION_RENEWING))->toHaveCount(0);

    Carbon::setTestNow('2027-02-27 04:30:00');
    expect(beskedKor())->toBe(1);

    $rader = beskedRader(Notification::TYPE_SUBSCRIPTION_RENEWING);

    expect($rader)->toHaveCount(2)
        ->and($rader->pluck('user_id')->all())->toEqualCanonicalizing([$agare->id, $admin->id])
        ->and($rader->pluck('user_id')->all())->not->toContain($medlem->id)
        ->and($rader->first()->payload['total'])->toBe((int) $plan->price_amount)
        ->and($rader->first()->payload['renews_on'])->toBe('2027-03-31')
        ->and(Carbon::now()->addMonth()->lessThanOrEqualTo(Carbon::parse('2027-03-31 10:00:00')))->toBeTrue();

    // En gång per tillfälle.
    Carbon::setTestNow('2027-02-28 04:30:00');
    expect(beskedKor())->toBe(0)
        ->and(beskedRader(Notification::TYPE_SUBSCRIPTION_RENEWING))->toHaveCount(2);
});

it('säger beloppet i abonnemangets valuta när Paddle inte svarar', function (?string $valuta, int $total, string $vantad) {
    ['agare' => $agare] = beskedKonto(['price_currency' => $valuta]);

    Carbon::setTestNow('2027-02-27 04:30:00');
    beskedKor();

    $payload = beskedRader(Notification::TYPE_SUBSCRIPTION_RENEWING)->first()->payload;
    $agare->forceFill(['locale' => 'sv'])->save();
    app()->setLocale('sv');
    $mejl = (new NotificationMail($agare, Notification::TYPE_SUBSCRIPTION_RENEWING, $payload))->render();

    expect($payload['total'])->toBe($total)
        ->and($payload['currency'])->toBe($valuta ?? 'EUR')
        ->and(str_replace(["\u{00A0}", '&nbsp;'], ' ', $mejl))->toContain($vantad);
})->with([
    'kronor' => ['SEK', 39900, '399,00 kr'],
    'dollar' => ['USD', 3900, '39,00 US$'],
    'utan valuta' => [null, 3900, '39,00 €'],
]);

it('säger 299 kr för grundarpriset i kronor när Paddle inte svarar', function () {
    beskedKonto(['price_currency' => 'SEK', 'plan_id' => Plan::where('code', 'pro_founder')->value('id')]);

    Carbon::setTestNow('2027-02-27 04:30:00');
    beskedKor();

    expect(beskedRader(Notification::TYPE_SUBSCRIPTION_RENEWING)->first()->payload)
        ->toMatchArray(['total' => 29900, 'currency' => 'SEK']);
});

it('skickar ingenting före fönstret om 38 dagar', function () {
    beskedKonto();
    beskedPaddle();

    Carbon::setTestNow('2027-02-20 04:30:00');

    expect(beskedKor())->toBe(0);
});

it('skriver beloppet Paddle anger, med rabatt, och mejlet på båda språken', function () {
    ['agare' => $agare] = beskedKonto();
    beskedPaddle(['next_transaction' => ['details' => ['totals' => ['grand_total' => '7425', 'currency_code' => 'SEK']]]]);

    Carbon::setTestNow('2027-02-22 04:30:00');
    expect(beskedKor())->toBe(1);

    $rad = beskedRader(Notification::TYPE_SUBSCRIPTION_RENEWING)->first();

    expect($rad->payload['total'])->toBe(7425)
        ->and($rad->payload['currency'])->toBe('SEK');

    $en = (new NotificationMail($agare, $rad->type, $rad->payload))->render();

    expect((new NotificationMail($agare, $rad->type, $rad->payload))->envelope()->subject)->toBe('Your Pro subscription renews on March 31, 2027')
        ->and($en)->toContain('We will charge')
        ->and($en)->toContain('74.25')
        ->and($en)->toContain('View your plan')
        ->and($en)->toContain('/settings/plan');

    app()->setLocale('sv');
    $sv = (new NotificationMail($agare, $rad->type, $rad->payload))->render();

    expect($sv)->toContain('Vi drar')->and($sv)->toContain('74,25')->and($sv)->toContain('Visa din plan');
});

it('ger inget förnyelsemejl för ett uppsagt abonnemang, en kod eller en intern plan', function (array $rad) {
    beskedKonto($rad);
    beskedPaddle();

    Carbon::setTestNow('2027-03-05 04:30:00');

    expect(beskedKor())->toBe(0)
        ->and(beskedRader(Notification::TYPE_SUBSCRIPTION_RENEWING))->toHaveCount(0);
})->with([
    'uppsagt' => [['cancels_at' => Carbon::parse('2027-03-31 10:00:00')]],
    'kod' => [['source' => 'voucher', 'external_ref' => null]],
    'intern plan' => [['source' => 'internal', 'external_ref' => 'internal']],
]);

it('ger inget förnyelsemejl när Paddle säger att abonnemanget är uppsagt', function () {
    beskedKonto();
    beskedPaddle(['scheduled_change' => ['action' => 'cancel', 'effective_at' => '2027-03-31T10:00:00Z']]);

    Carbon::setTestNow('2027-03-05 04:30:00');

    expect(beskedKor())->toBe(0);
});

it('mejlar när betalningen inte gick igenom, en gång per period', function () {
    ['konto' => $konto, 'agare' => $agare, 'admin' => $admin, 'medlem' => $medlem] = beskedKonto(['current_period_end' => Carbon::parse('2027-01-24 10:00:00')]);

    $svar = fn (string $uppdaterad) => [
        'id' => 'sub_01',
        'status' => 'past_due',
        'customer_id' => 'ctm_01',
        'updated_at' => $uppdaterad,
        'items' => [['price' => ['id' => 'pri_pro']]],
        'current_billing_period' => ['starts_at' => '2026-12-24T10:00:00Z', 'ends_at' => '2027-01-24T10:00:00Z'],
        'scheduled_change' => null,
    ];

    $GLOBALS['besked_http'] = fn () => Http::response(['data' => $svar('2026-12-24T10:00:00Z')]);
    app(SyncPaddleSubscription::class)->handle('sub_01');

    $rader = beskedRader(Notification::TYPE_SUBSCRIPTION_PAYMENT_FAILED);

    expect($rader)->toHaveCount(2)
        ->and($rader->pluck('user_id')->all())->toEqualCanonicalizing([$agare->id, $admin->id])
        ->and($rader->pluck('user_id')->all())->not->toContain($medlem->id)
        ->and($konto->subscription->fresh()->status)->toBe('past_due');

    // Fler händelser i samma period ger inget nytt.
    $GLOBALS['besked_http'] = fn () => Http::response(['data' => $svar('2026-12-25T10:00:00Z')]);
    app(SyncPaddleSubscription::class)->handle('sub_01');

    expect(beskedRader(Notification::TYPE_SUBSCRIPTION_PAYMENT_FAILED))->toHaveCount(2);

    $mejl = (new NotificationMail($agare, Notification::TYPE_SUBSCRIPTION_PAYMENT_FAILED, $rader->first()->payload))->render();

    expect($mejl)->toContain('We could not charge your card for Pro.')->and($mejl)->toContain('Update your card');
});

it('mejlar inte om betalningen när abonnemanget redan var past_due eller är aktivt', function () {
    beskedKonto();
    beskedPaddle();

    app(SyncPaddleSubscription::class)->handle('sub_01');

    expect(beskedRader(Notification::TYPE_SUBSCRIPTION_PAYMENT_FAILED))->toHaveCount(0);
});

it('varnar sju dagar innan ett uppsagt betalt abonnemang ger vilande containrar', function () {
    ['konto' => $konto, 'agare' => $agare, 'admin' => $admin] = beskedKonto([
        'current_period_end' => Carbon::parse('2026-12-30 10:00:00'),
        'cancels_at' => Carbon::parse('2026-12-30 10:00:00'),
    ]);

    Container::factory()->count(3)->create(['account_id' => $konto->id]);

    app(NotifiesDormantContainers::class)->handle();
    app(NotifiesDormantContainers::class)->handle();

    $rader = beskedRader(Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING);

    expect($rader)->toHaveCount(2)
        ->and($rader->pluck('user_id')->all())->toEqualCanonicalizing([$agare->id, $admin->id])
        ->and($rader->first()->payload['ends_on'])->toBe('2026-12-30');
});

it('varnar inte för ett uppsagt betalt abonnemang som slutar om mer än sju dagar eller som inte är uppsagt', function () {
    ['konto' => $konto, 'rad' => $rad] = beskedKonto([
        'current_period_end' => Carbon::parse('2027-01-10 10:00:00'),
        'cancels_at' => Carbon::parse('2027-01-10 10:00:00'),
    ]);
    Container::factory()->count(3)->create(['account_id' => $konto->id]);

    app(NotifiesDormantContainers::class)->handle();
    expect(beskedRader(Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING))->toHaveCount(0);

    $rad->forceFill(['current_period_end' => Carbon::parse('2026-12-28 10:00:00'), 'cancels_at' => null])->save();

    app(NotifiesDormantContainers::class)->handle();
    expect(beskedRader(Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING))->toHaveCount(0);
});

it('har texterna ordagrant på båda språken och kan inte stängas av', function () {
    expect(trans('notiser.subscription_renewing.subject', ['plan' => ':plan', 'date' => ':date'], 'en'))->toBe('Your :plan subscription renews on :date')
        ->and(trans('notiser.subscription_renewing.subject', ['plan' => ':plan', 'date' => ':date'], 'sv'))->toBe('Ditt abonnemang på :plan förnyas :date')
        ->and(trans('notiser.subscription_renewing.line', [], 'en'))->toBe('We will charge :amount, including tax, for another year. You do not need to do anything. If you do not want to renew, cancel before then under Settings → Plan.')
        ->and(trans('notiser.subscription_renewing.line', [], 'sv'))->toBe('Vi drar :amount, inklusive skatt, för ett år till. Du behöver inte göra något. Vill du inte förnya säger du upp före dess under Inställningar → Plan.')
        ->and(trans('notiser.subscription_renewing.action', [], 'en'))->toBe('View your plan')
        ->and(trans('notiser.subscription_renewing.action', [], 'sv'))->toBe('Visa din plan')
        ->and(trans('notiser.subscription_payment_failed.subject', [], 'en'))->toBe('Your payment did not go through')
        ->and(trans('notiser.subscription_payment_failed.subject', [], 'sv'))->toBe('Din betalning gick inte igenom')
        ->and(trans('notiser.subscription_payment_failed.line', [], 'en'))->toBe('We could not charge your card for :plan. Paddle will try again over the next 30 days, and you keep :plan during that time. Update your card to be sure.')
        ->and(trans('notiser.subscription_payment_failed.line', [], 'sv'))->toBe('Vi kunde inte dra betalningen för :plan. Paddle försöker igen under de kommande 30 dagarna, och du har kvar :plan under tiden. Uppdatera ditt kort för säkerhets skull.')
        ->and(trans('notiser.subscription_payment_failed.action', [], 'en'))->toBe('Update your card')
        ->and(trans('notiser.subscription_payment_failed.action', [], 'sv'))->toBe('Uppdatera ditt kort');

    $preferenser = app(NotificationPreferences::class);

    foreach ([Notification::TYPE_SUBSCRIPTION_RENEWING, Notification::TYPE_SUBSCRIPTION_PAYMENT_FAILED] as $typ) {
        expect($preferenser->isMandatoryEmail($typ))->toBeTrue()
            ->and($preferenser->isMandatoryInApp($typ))->toBeTrue();
    }
});

it('anropar aldrig Paddle på riktigt', function () {
    beskedKonto();
    beskedPaddle();

    Carbon::setTestNow('2027-03-05 04:30:00');
    beskedKor();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sandbox-api.paddle.com'));
    Http::assertNotSent(fn ($request) => ! str_contains($request->url(), 'paddle.com'));
});
