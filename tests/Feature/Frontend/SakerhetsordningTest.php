<?php

use Illuminate\Support\Facades\File;

/*
 * M188 · issue 863: säkerhetssidans ordning och ankaret på betrodda kontakter.
 */

it('ordnar säkerhetssidans avsnitt som ADR-0135 § 3 säger', function () {
    $vy = File::get(resource_path('js/pages/Settings/Security.vue'));
    $mall = substr($vy, (int) strpos($vy, '<template>'));

    $positioner = array_map(fn (string $nal) => strpos($mall, $nal), [
        '<PasswordForm',
        "t('settings.security.totp.heading')",
        '<PasskeyList',
        'id="account-require-two-factor"',
        "t('settings.security.logins.heading')",
        "t('settings.security.sessions.heading')",
        'id="trusted-contacts"',
    ]);

    // Raderingen bor på Profil sedan issue 864.
    expect($mall)->not->toContain('<UserDeletionForm')
        ->and($vy)->not->toContain('deletion:');

    expect($positioner)->each->not->toBeFalse()
        ->and($positioner)->toBe(collect($positioner)->sort()->values()->all());
});

it('omsluter båda kontaktavsnitten i ankaret och behåller villkoren', function () {
    $vy = File::get(resource_path('js/pages/Settings/Security.vue'));

    expect($vy)->toMatch('/<div id="trusted-contacts"[^>]*>\s*<TrustedContactSection\s+v-if="props.trustedContacts"[\s\S]*?<TrustedContactOfSection v-if="props.trustedContactOf.length > 0"[^>]*\/>\s*<\/div>/');
});

it('leder notisen och mejlets reservadress till ankaret men låter den signerade länken vara', function () {
    expect(File::get(app_path('Support/Notification/NotificationTarget.php')))
        ->toContain("route('settings.security', [], false).'#trusted-contacts'");

    $mejl = File::get(app_path('Mail/NotificationMail.php'));
    expect($mejl)->toContain("url('/settings/security').'#trusted-contacts'")
        ->toContain("'trusted-contact-requests.decide'");
});
