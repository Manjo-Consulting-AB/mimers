<?php

use Illuminate\Support\Facades\File;

/*
 * M189 · issue #2770, ADR-0136 § 1, 2 och 4: de öppna sidornas skal.
 * Källkodsprov; vyerna ritas i webbläsaren.
 */
function oppnaKod(string $sokvag): string
{
    return File::get(resource_path($sokvag));
}

it('låter bara publicLayout.js välja mellan skalen', function () {
    $kod = oppnaKod('js/layouts/publicLayout.js');

    expect($kod)
        ->toContain('export const publicLayout = (props) => (props.auth?.user ? AppLayout : [PublicLayout, { contained: true }]);')
        ->toContain('export const publicPageLayout = (props) => (props.auth?.user ? AppLayout : PublicLayout);');

    $sidor = [
        'Info', 'Pricing', 'Contact', 'Changelog', 'Help', 'Help/Category', 'Help/Article',
        'Auth/MagicLink', 'Auth/MagicLinkCode', 'Auth/MagicLinkConfirm', 'Invitations/Show',
        'Estate/Objection', 'Estate/CancelReport', 'Estate/ReportCancelled', 'Estate/ObjectionRecorded',
    ];

    // Info, Changelog, Help, Pricing och Contact ritar sidhuvudet med PublicPage (issue #2771).
    $egetSidhuvud = ['Info', 'Changelog', 'Help', 'Pricing', 'Contact'];

    foreach ($sidor as $sida) {
        expect(oppnaKod("js/pages/{$sida}.vue"))
            ->toContain(in_array($sida, $egetSidhuvud, true)
                ? 'defineOptions({ layout: publicPageLayout });'
                : 'defineOptions({ layout: publicLayout });')
            ->not->toContain('import AppLayout');
    }

    expect(oppnaKod('js/pages/Auth/VerifyEmail.vue'))->toContain('layout: AppLayout');

    // Issue 2884: felsidan väljer själv, på status och inloggning.
    expect(oppnaKod('js/pages/Error.vue'))->toContain('PublicLayout : AppLayout');
});

it('ger gästen meny och sidfot i PublicLayout', function () {
    $kod = oppnaKod('js/layouts/PublicLayout.vue');

    expect($kod)
        ->toContain('<div class="landing-page public-page flex min-h-screen flex-col bg-surface-muted text-ink">')
        ->toContain('<PublicHeader />')
        ->toContain('<FlashMessage />')
        ->toContain('<main class="flex-1">')
        ->toContain('<PublicFooter />')
        ->toContain('contained: { type: Boolean, default: false }')
        ->toContain('mx-auto w-full max-w-5xl px-4 py-12');

    expect(oppnaKod('js/components/landing/PublicHeader.vue'))->toContain('print:hidden')
        ->toContain('overlay: { type: Boolean, default: false }');
    expect(oppnaKod('js/components/landing/PublicFooter.vue'))->toContain('print:hidden');
});

it('döljer startsidans länkar när flaggan är av', function () {
    $meny = oppnaKod('js/components/landing/PublicHeader.vue');
    $sidfot = oppnaKod('js/components/landing/PublicFooter.vue');

    expect($meny)->toContain('v-if="landingEnabled"')
        ->toContain('<Link v-else :href="`${home}#use-cases`"')
        ->toContain('<Link v-else :href="`${home}#product`"')
        ->toContain('<Link v-if="landingEnabled" :href="pricing"');
    expect($sidfot)->toContain('<Link v-if="landingEnabled" :href="pricing"');

    expect(trans('ui.landing.footer.help', [], 'en'))->toBe('Help')
        ->and(trans('ui.landing.footer.changelog', [], 'en'))->toBe("What's new");
});

it('binder om färgerna i .public-page men inte i appen', function () {
    $css = oppnaKod('css/app.css');

    expect($css)->toContain('--color-cta: var(--color-accent);')
        ->toContain('--color-ink-on-cta: var(--color-ink-on-accent);');

    preg_match('/\.public-page \{([^}]*)\}/', $css, $regel);
    expect($regel[1] ?? '')
        ->toContain('--color-accent: var(--color-landing-pine);')
        ->toContain('--color-focus: var(--color-landing-pine);')
        ->toContain('--color-accent-soft: #e3ebe5;')
        ->toContain('--color-cta: var(--color-landing-sun);')
        ->toContain('--color-ink-on-cta: var(--color-landing-deep);');

    expect($css)->toContain('.public-page main h1,')
        ->toContain('font-family: var(--font-serif);');

    // Menyn och sidfoten behåller gul fokusring.
    preg_match('/\.landing-dark \{([^}]*)\}/', $css, $mörk);
    expect($mörk[1] ?? '')->toContain('--color-focus: var(--color-landing-sun);');
});

it('ritar kortet till kom igång-centret bara för en inloggad', function () {
    $kod = oppnaKod('js/pages/Help.vue');

    expect($kod)->toContain('v-if="isSignedIn"')
        ->toContain('props.auth?.user');
});
