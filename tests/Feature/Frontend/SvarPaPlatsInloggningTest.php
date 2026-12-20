<?php

// rott-pa-basen: följdändring - FLASH_IN_PLACE-provet släpptes från exakt två koder till att kräva inloggningens koder; beviset för de nya koderna står i SvarPaPlatsInstallningarTest.

use Illuminate\Support\Facades\File;

/*
 * Issue 2589 · ADR-0042 § Tillägg 2026-12-20. Svaret på inloggningslänken och
 * verifieringsmejlet ritas där man klickade. Provet läser källan.
 */
function svarPaPlats(string $sokvag): string
{
    return File::get(resource_path($sokvag));
}

it('ritar SentNotice bara för sin kod, med role="status" och bara tokenklasser', function () {
    $kalla = svarPaPlats('js/components/SentNotice.vue');

    expect($kalla)->toContain('usePage().props.flash.status === props.code')
        ->toContain('role="status"')
        ->toContain('tabindex="-1"')
        ->toContain('bg-accent-soft')
        ->toContain('border-border')
        ->toContain('text-ink')
        ->toContain('defineExpose({ focus })')
        ->toContain('<slot />')
        ->and(preg_match('/\b(?:bg|text|border)-(?:slate|blue|amber|emerald|red|gray|white)\b/', $kalla))->toBe(0);
});

it('har FLASH_IN_PLACE med inloggningens koder', function () {
    expect(svarPaPlats('js/components/FlashMessage.vue'))
        ->toContain("'magic-link-sent'")
        ->toContain("'verification-link-sent'")
        ->toContain('const FLASH_IN_PLACE = new Set([')
        ->toContain('FLASH_IN_PLACE.has(code.value)');
});

it('byter formuläret mot svaret på magic-link-sidan', function () {
    $kalla = svarPaPlats('js/pages/Auth/MagicLink.vue');

    expect($kalla)->toContain('<SentNotice')
        ->toContain('code="magic-link-sent"')
        ->toContain('v-else')
        ->toContain('preserveState: true')
        ->toContain("t('flash_action.use_another_address')")
        ->toContain("getElementById('email')");
});

it('visar svaret under knappen i verifieringsrutan och döper om knappen', function () {
    $kalla = svarPaPlats('js/components/VerifyEmailNotice.vue');

    expect($kalla)->toContain('code="verification-link-sent"')
        ->toContain("t('auth.verify.send_again')")
        ->and(strpos($kalla, '</button>'))->toBeLessThan(strpos($kalla, '<SentNotice'));
});

it('har texterna i lang/en/ui.php och meningen oförändrad', function () {
    $en = require base_path('lang/en/ui.php');

    expect($en['flash_action']['use_another_address'])->toBe('Use another address')
        ->and($en['auth']['verify']['send_again'])->toBe('Send again')
        ->and($en['flash']['magic-link-sent'])->toBe('If the address exists with us, we have sent a link to it.');
});
