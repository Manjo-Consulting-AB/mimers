<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Issue 861 · [[ADR-0135 Inställningarnas indelning]] § 1: inställningsmenyn
 * ritas i tre grupper med rubriker, byggda ur den platta listan.
 */
it('har raderna i grupperna och ordningen issuen anger', function () {
    $lista = File::get(resource_path('js/layouts/settingsSections.js'));

    preg_match_all("/\{ key: '([a-z0-9_]+)', href: '[^']+', group: '([a-z]+)'/", $lista, $rader, PREG_SET_ORDER);

    $per = [];
    foreach ($rader as [, $nyckel, $grupp]) {
        $per[$grupp][] = $nyckel;
    }

    expect(array_keys($per))->toBe(['you', 'account', 'connections'])
        ->and($per['you'])->toBe(['profile', 'security', 'notifications'])
        ->and($per['account'])->toBe(['plan', 'family', 'storage', 'templates', 'transfers'])
        ->and($per['connections'])->toBe(['agents', 'webhooks'])
        ->and($lista)->toContain("requires: 'mcpAvailable'")
        ->and($lista)->toContain("label: 'nav.transfers'");
});

it('ritar en rubrik och en lista per grupp ur listan', function () {
    $layout = File::get(resource_path('js/layouts/SettingsLayout.vue'));

    expect($layout)->toContain('v-for="group in groups"')
        ->toContain('v-for="section in group.sections"')
        ->toContain(':aria-labelledby="`installningar-grupp-${group.slug}`"')
        ->toContain(':id="`installningar-grupp-${group.slug}`"')
        ->toContain('<p')
        ->toContain(':aria-current=')
        ->not->toContain('href="/settings');
});

it('har grupprubrikerna på båda språken', function () {
    $v = ['en' => ['You', 'Account', 'Connections'], 'sv' => ['Du', 'Konto', 'Kopplingar']];

    foreach ($v as $sprak => [$du, $konto, $kopplingar]) {
        expect(Lang::get('ui.settings.nav_groups.you', [], $sprak))->toBe($du)
            ->and(Lang::get('ui.settings.nav_groups.account', [], $sprak))->toBe($konto)
            ->and(Lang::get('ui.settings.nav_groups.connections', [], $sprak))->toBe($kopplingar);
    }
});

it('filtrerar bort dolda rader före grupperingen så att tomma grupper inte ritas', function () {
    $layout = File::get(resource_path('js/layouts/SettingsLayout.vue'));

    expect($layout)->toContain('page.props[section.requires] === true');

    $groups = strpos($layout, 'const groups = computed(');
    $filter = strpos($layout, 'if (!isVisible(section))', $groups);
    $gruppera = strpos($layout, 'bySlug[section.group] === undefined', $groups);

    expect($groups)->not->toBeFalse()
        ->and($filter)->not->toBeFalse()
        ->and($gruppera)->not->toBeFalse()
        ->and($filter)->toBeLessThan($gruppera);
});
