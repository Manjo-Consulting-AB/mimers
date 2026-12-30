<?php

use App\Support\Plan\PriceCurrency;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue #2946 (M195), [[ADR-0141 Priser i kronor och dollar]]: startsidan och
 * prissidan visar priset i kronor, dollar eller euro.
 *
 * Repot har inget provverktyg för Vue-komponenter. Composablen körs därför i
 * node, med `TZ` som webbläsarens tidszon, och vyerna prövas i källkoden.
 */

beforeEach(function () {
    config(['pricing.landing_enabled' => true, 'pricing.landing_swedish' => true]);
});

/**
 * Valutan composablen väljer i node, med den tidszonen och det språket.
 */
function valdValuta(string $zon, string $forberedelse = '', string $sprak = 'en-US'): string
{
    $zoner = json_encode(PriceCurrency::zones(), JSON_UNESCAPED_SLASHES);

    $skript = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/composables/usePriceCurrency.js'), JSON_UNESCAPED_SLASHES).').href);',
        $forberedelse,
        "console.log(m.usePriceCurrency({$zoner}).currency.value);",
    ]);

    $rader = [];
    exec('TZ='.escapeshellarg($zon).' LANG='.escapeshellarg($sprak)
        .' node --input-type=module -e '.escapeshellarg($skript).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return trim(implode("\n", $rader));
}

it('skickar currency_zones och beloppen i tre valutor', function (string $adress) {
    withoutVite();

    get($adress)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('currency_zones.SEK', fn ($zoner) => collect($zoner)->contains('Europe/Stockholm'))
            ->where('currency_zones.USD', fn ($zoner) => collect($zoner)->contains('America/New_York'))
            ->where('plans.1.prices.EUR', 3900)
            ->where('plans.1.prices.SEK', 39900)
            ->where('plans.1.prices.USD', 3900)
            ->where('plans.1.founder_prices.SEK', 29900)
        );
})->with(['/', '/sv', '/pricing', '/sv/pricing']);

it('väljer valutan ur tidszonen', function (string $zon, string $valuta) {
    expect(valdValuta($zon))->toBe($valuta);
})->with([
    ['Europe/Stockholm', 'SEK'],
    ['America/New_York', 'USD'],
    ['America/Toronto', 'EUR'],
    ['Europe/Berlin', 'EUR'],
]);

it('väljer euro när tidszonen inte går att läsa', function () {
    expect(valdValuta('Europe/Stockholm', "Intl.DateTimeFormat = () => { throw new Error('nej'); };"))->toBe('EUR');
});

it('låter inte språket påverka valutan', function () {
    expect(valdValuta('Europe/Berlin', sprak: 'sv_SE.UTF-8'))->toBe('EUR')
        ->and(valdValuta('Europe/Stockholm', sprak: 'en_US.UTF-8'))->toBe('SEK');
});

it('delar valet mellan sidorna i minnet', function () {
    $valj = "m.usePriceCurrency({ SEK: [] }).setCurrency('USD');";

    expect(valdValuta('Europe/Stockholm', $valj))->toBe('USD');
});

it('sparar inget och skickar inget till servern', function (string $fil) {
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', File::get(resource_path($fil)));

    expect($kod)->not->toMatch('/localStorage|sessionStorage|document\.cookie|indexedDB|navigator\.language|fetch\(|axios|router\.|useForm/');
})->with(['js/composables/usePriceCurrency.js', 'js/components/landing/CurrencyPicker.vue']);

it('markerar den valda knappen med mer än färg och läser upp den', function () {
    $kod = File::get(resource_path('js/components/landing/CurrencyPicker.vue'));

    expect($kod)->toContain('<button')
        ->toContain('type="button"')
        ->toContain('role="group"')
        ->toContain(':aria-label="t(\'pricing.currency\')"')
        ->toContain(':aria-pressed="code === selected"')
        ->toContain('font-semibold underline')
        ->toContain('min-h-11');
});

it('ritar väljaren ovanför korten och raden om landet under momsraden', function (string $fil, string $kort) {
    $kod = File::get(resource_path($fil));

    $valjare = strpos($kod, '<CurrencyPicker');
    $forstaKort = strpos($kod, $kort);
    $moms = strpos($kod, "{{ t('pricing.vat') }}");
    $land = strpos($kod, "{{ t('pricing.currency_note') }}");

    expect($valjare)->not->toBeFalse()
        ->and($forstaKort)->toBeGreaterThan((int) $valjare)
        ->and($moms)->not->toBeFalse()
        ->and($land)->toBeGreaterThan((int) $moms)
        ->and($kod)->toContain('chosenPrice(plan.prices)')
        ->toContain('chosenPrice(plan.founder_prices)')
        ->not->toContain('priceLabel(plan.price)')
        ->not->toContain('priceLabel(plan.founder_price)');
})->with([
    ['js/pages/Pricing.vue', '<article'],
    ['js/components/landing/PricingSummary.vue', '<article'],
]);

it('har de nya texterna på båda språken', function () {
    expect(trans('ui.pricing.currency', [], 'en'))->toBe('Currency')
        ->and(trans('ui.pricing.currency', [], 'sv'))->toBe('Valuta')
        ->and(trans('ui.pricing.currency_note', [], 'en'))
        ->toBe('The currency follows the country you pay from: kronor in Sweden, dollars in the United States and euros everywhere else.')
        ->and(trans('ui.pricing.currency_note', [], 'sv'))
        ->toBe('Valutan följer landet du betalar från: kronor i Sverige, dollar i USA och euro i övriga länder.')
        ->and(trans('ui.pricing.vat', [], 'sv'))->toBe('Moms eller annan försäljningsskatt ingår i priserna.');
});
