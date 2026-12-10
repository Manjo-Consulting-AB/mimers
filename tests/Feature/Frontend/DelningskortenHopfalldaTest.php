<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 2268 · Korten på delningssidan fälls ihop till namnet (beställd av
 * Tony 2026-12-10). Källkodsprov av samma skäl som grannproven i
 * DelningsvyTest och InbjudningsvyTest: hopfällningen är klientsidans, och
 * det som går att avgöra på serversidan är formen på mallen.
 *
 * Servern är oförändrad. Det som prövas här är att varje kort under *People
 * with access* och *Invitations* visar namnet bakom en knapp, att kroppen
 * hålls i livet med `v-show`, och att sidan äger läget i en mängd
 * (`expandedRows`) i stället för i adressen. Ägarkortet, listan ur
 * `participants` och historikens `<details>` rörs inte.
 */

function delningskortKod(string $fil): string
{
    return File::get(resource_path($fil));
}

it('ger båda korten en expanded-propp och en update:expanded-emit', function () {
    foreach (['js/components/ContainerAccessRow.vue', 'js/components/InvitationRow.vue'] as $fil) {
        $kod = delningskortKod($fil);

        expect($kod)->toContain('expanded: { type: Boolean, default: false }')
            ->toContain("defineEmits(['update:expanded'])")
            ->toContain("emit('update:expanded', ! expanded)");
    }
});

/*
 * Knappen är kortets titel: en riktig `<button>` med `aria-expanded` och
 * `aria-controls` mot kroppens id, en träffyta på minst 44 px och samma
 * chevron som trädets knapp (issue 295).
 */
it('fäller båda korten med en knapp som pekar ut kroppen', function () {
    foreach ([
        'js/components/ContainerAccessRow.vue' => 'granteeLabel(t, granteeNames, access)',
        'js/components/InvitationRow.vue' => '{{ invitation.email }}',
    ] as $fil => $namn) {
        $kod = delningskortKod($fil);

        expect($kod)->toContain('<button')
            ->toContain('type="button"')
            ->toContain(':aria-expanded="expanded"')
            ->toContain(":aria-controls=\"field('body')\"")
            ->toContain('min-h-11')
            ->toContain('name="chevron-down"')
            ->toContain($namn);

        // Knappen står före kroppen den styr.
        expect(strpos($kod, '<button'))->toBeLessThan(strpos($kod, 'v-show="expanded"'));
    }
});

/*
 * Tvåfaktorvarningen hör till namnet och står kvar i knappen; omfånget hör
 * till kroppen och får inte ligga i titeln (issue 2268).
 */
it('visar tvåfaktorvarningen i namnet och omfånget i kroppen', function () {
    $rad = delningskortKod('js/components/ContainerAccessRow.vue');

    $knapp = strpos($rad, '<button');
    $kropp = strpos($rad, 'v-show="expanded"');
    $varning = strpos($rad, "t('sharing.two_factor.lacking')");
    $omfang = strpos($rad, 'accessScopeLabel(t, itemNames, access)');

    expect($knapp)->not->toBeFalse()
        ->and($kropp)->not->toBeFalse()
        ->and($varning)->not->toBeFalse()
        ->and($omfang)->not->toBeFalse();

    expect($varning)->toBeGreaterThan($knapp)->toBeLessThan($kropp);
    expect($omfang)->toBeGreaterThan($kropp);
});

/*
 * `v-show` och inte `v-if`: radens egna värden, statusraden och fältfelen ska
 * överleva en hopfällning. Kortet är inte ett `<details>` — läget ägs av
 * sidan — men agentfältets egen `<details>` står kvar inuti kroppen.
 */
it('håller kroppen i livet med v-show, inte med v-if eller details', function () {
    foreach (['js/components/ContainerAccessRow.vue', 'js/components/InvitationRow.vue'] as $fil) {
        $kod = delningskortKod($fil);

        expect($kod)->toContain('v-show="expanded"');
        expect($kod)->not->toContain('v-if="expanded"');

        // Kortets rot är en `<li>`, inte en hopfällbar `<details>`.
        expect($kod)->toMatch('/<template>\s*<li\b/');

        $detaljer = strpos($kod, "<details\n");
        $kropp = strpos($kod, 'v-show="expanded"');

        if ($detaljer !== false) {
            expect($detaljer)->toBeGreaterThan($kropp);
        }
    }
});

/*
 * Läget bor i sidan: en `Set` med nycklarna `access:<ulid>` och
 * `invitation:<ulid>`. Den börjar tom — varje kort är hopfällt när sidan
 * öppnas — och ersätts med en ny `Set` vid varje ändring, så att Vue ser
 * den. Adressen rörs aldrig.
 */
it('håller fäll-läget i sidan som en mängd nycklar', function () {
    $vy = delningskortKod('js/pages/Containers/Sharing.vue');

    expect($vy)->toContain('const expandedRows = ref(new Set())')
        ->toContain('expandedRows.value = next')
        ->toContain('const foldableKeys = computed')
        ->toContain('const allExpanded = computed')
        ->toContain('function toggleAll()')
        ->toContain('expandedRows.value = allExpanded.value ? new Set() : new Set(foldableKeys.value)')
        ->toContain(':expanded="expandedRows.has(`access:${access.ulid}`)"')
        ->toContain('@update:expanded="(open) => setExpanded(`access:${access.ulid}`, open)"')
        ->toContain(':expanded="expandedRows.has(`invitation:${invitation.ulid}`)"')
        ->toContain('@update:expanded="(open) => setExpanded(`invitation:${invitation.ulid}`, open)"');

    // Läget lever bara i komponenten, aldrig i adressen.
    expect($vy)->not->toContain('window.location');
    expect($vy)->not->toContain('URLSearchParams');
});

/*
 * Knappen i rubrikraden ritas bara när det finns kort att fälla, står före
 * hjälplänken, och texten säger vad ett tryck gör (issue 295).
 */
it('ritar knappen bara när det finns kort och låter texten säga vad den gör', function () {
    $vy = delningskortKod('js/pages/Containers/Sharing.vue');
    $en = require lang_path('en/ui.php');

    expect($vy)->toContain('v-if="foldableKeys.length > 0"')
        ->toContain('<UiButton')
        ->toContain('variant="quiet"')
        ->toContain('size="compact"')
        ->toContain('@click="toggleAll"')
        ->toContain("allExpanded ? t('sharing.collapse_all') : t('sharing.expand_all')");

    expect(strpos($vy, '<UiButton'))->toBeLessThan(strpos($vy, '<HelpLink'));

    expect($en['sharing']['expand_all'])->toBe('Expand all')
        ->and($en['sharing']['collapse_all'])->toBe('Collapse all');
});

/*
 * Utanför förändringen: ägarkortet överst, listan ur `participants` för den
 * som inte ser `accesses`, och historikens `<details>`.
 */
it('lämnar ägarkortet, deltagarlistan och historiken orörda', function () {
    $vy = delningskortKod('js/pages/Containers/Sharing.vue');

    expect($vy)->toContain('const owner = computed(() => props.participants[0]')
        ->toContain("t('sharing.role.owner')")
        ->toContain('v-for="participant in participants"')
        ->toContain('<details')
        ->toContain("t('sharing.history.heading')");

    // Bara de två radtyperna bär en fällbar nyckel.
    expect($vy)->toContain('`access:${access.ulid}`')
        ->toContain('`invitation:${invitation.ulid}`');
    expect($vy)->not->toContain('`owner:');
    expect($vy)->not->toContain('`participant:');
});
