<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 2590 · ADR-0042 § Tillägg 2026-12-20. Lösenordsbytet, adressbytet och
 * raderingen byter formuläret mot svaret. Provet läser källan.
 */
dataset('svar-pa-plats-ytor', [
    'lösenord' => ['PasswordForm', 'password-change-requested', 'password'],
    'e-post' => ['EmailChangeForm', 'email-change-requested', 'new_email'],
    'radering' => ['UserDeletionForm', 'user-deletion-requested', 'code'],
]);

it('byter formuläret mot SentNotice med Start over och flyttar fokus', function (string $fil, string $kod, string $falt) {
    $kalla = File::get(resource_path("js/components/{$fil}.vue"));

    expect($kalla)->toContain("code=\"{$kod}\"")
        ->toContain("t('flash_action.start_over')")
        ->toContain("usePage().props.flash.status === '{$kod}'")
        ->toContain('formEl.value?.querySelector(')
        ->toContain('notice.value?.focus()')
        ->toContain('preserveState: true')
        ->and(strpos($kalla, 'heading'))->toBeLessThan(strpos($kalla, '<SentNotice'));
})->with('svar-pa-plats-ytor');

it('har koderna i FLASH_IN_PLACE och texten i lang/en/ui.php', function () {
    $flash = File::get(resource_path('js/components/FlashMessage.vue'));

    foreach (['password-change-requested', 'email-change-requested', 'user-deletion-requested'] as $kod) {
        expect($flash)->toContain("'{$kod}'");
    }

    expect((require base_path('lang/en/ui.php'))['flash_action']['start_over'])->toBe('Start over');
});

it('nollställer again först när begäran lyckats, inte i submit()', function () {
    foreach (['PasswordForm', 'EmailChangeForm', 'UserDeletionForm'] as $fil) {
        $src = File::get(resource_path("js/components/{$fil}.vue"));
        preg_match('/function submit\(\) \{(.*?)\n\}/s', $src, $m);

        expect(preg_replace('/onSuccess: \(\) => \{.*?\n        \},/s', '', $m[1]))->not->toContain('again.value = false');
        expect($src)->toMatch('/onSuccess: \(\) => \{\s*again\.value = false;/');
    }
});
