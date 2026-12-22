<?php

use App\Actions\Plan\ReadPlanUsage;
use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Facades\App;

/*
 * M184 · ADR-0133 § 6: planens pris skrivs på appens språk. Number::currency()
 * får språket från ReadPlanUsage::priceLabel() i stället för sitt eget förval,
 * som alltid gav *€39.00*.
 */
function prisFor(string $sprak): string
{
    $konto = Account::factory()->create();
    Subscription::factory()
        ->for($konto)
        ->for(Plan::where('code', 'pro')->firstOrFail())
        ->create();

    $tidigare = App::getLocale();
    App::setLocale($sprak);

    try {
        return app(ReadPlanUsage::class)->handle($konto->fresh())['plan']['price'];
    } finally {
        App::setLocale($tidigare);
    }
}

it('skriver priset 39,00 € på svenska', function () {
    expect(str_replace("\u{00A0}", ' ', prisFor('sv')))->toBe('39,00 €');
});

it('skriver priset €39.00 på engelska', function () {
    expect(prisFor('en'))->toBe('€39.00');
});
