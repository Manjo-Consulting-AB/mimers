<?php

use App\Actions\Plan\ReadPlanUsage;
use App\Models\Account;
use App\Models\FamilyMember;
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

it('visar ett betalt abonnemangs pris i dess valuta, och annars euro', function (?string $valuta, string $source, string $vantad) {
    $konto = Account::factory()->create();
    Subscription::factory()
        ->for($konto)
        ->for(Plan::where('code', 'pro_founder')->firstOrFail())
        ->create(['source' => $source, 'price_currency' => $valuta]);

    App::setLocale('sv');

    $pris = app(ReadPlanUsage::class)->handle($konto->fresh())['plan']['price'];

    expect(str_replace("\u{00A0}", ' ', $pris))->toBe($vantad);
})->with([
    'kronor' => ['SEK', 'paid', '299,00 kr'],
    'dollar' => ['USD', 'paid', '29,00 US$'],
    'utan valuta' => [null, 'paid', '29,00 €'],
    'okänd valuta' => ['NOK', 'paid', '29,00 €'],
    'inte betalt' => ['SEK', 'voucher', '29,00 €'],
]);

it('visar en familjemedlem betalarens plan i euro, oavsett medlemmens egen valuta', function () {
    $betalare = Account::factory()->create();
    $medlem = Account::factory()->create();

    foreach ([[$betalare, 'pro_plus'], [$medlem, 'pro']] as [$konto, $kod]) {
        Subscription::factory()
            ->for($konto)
            ->for(Plan::where('code', $kod)->firstOrFail())
            ->create(['source' => 'paid', 'price_currency' => 'SEK']);
    }

    FamilyMember::factory()->for($betalare, 'payer')->for($medlem, 'account')->create();

    App::setLocale('en');

    expect(app(ReadPlanUsage::class)->handle($medlem->fresh())['plan']['price'])->toBe('€69.00');
});
