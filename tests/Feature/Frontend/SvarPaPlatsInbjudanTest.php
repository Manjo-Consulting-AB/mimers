<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 2591 · ADR-0042 § Tillägg 2026-12-20. Inbjudningarna svarar under
 * knappen med adressen, formuläret står kvar. Provet läser källan.
 */
dataset('inbjudningsytor', [
    'delning' => ['components/InvitationForm.vue', 'invitation-sent', 'form.email'],
    'familj' => ['components/Settings/FamilySection.vue', 'family-invitation-sent', 'inviteForm.email'],
]);

it('ritar SentNotice med adressen och släpper den vid ny inmatning', function (string $fil, string $kod, string $falt) {
    $kalla = File::get(resource_path("js/{$fil}"));

    expect($kalla)->toContain("code=\"{$kod}\"")
        ->toContain('sentTo.value = address')
        ->toContain("watch(() => {$falt}")
        ->toContain('sentTo.value = null')
        ->toContain('{{ sentTo }}')
        ->and(strpos($kalla, '</UiButton>'))->toBeLessThan(strpos($kalla, '<SentNotice'));
})->with('inbjudningsytor');

it('har koderna i FLASH_IN_PLACE', function () {
    $flash = File::get(resource_path('js/components/FlashMessage.vue'));

    expect($flash)->toContain("'invitation-sent'")->toContain("'family-invitation-sent'");
});
