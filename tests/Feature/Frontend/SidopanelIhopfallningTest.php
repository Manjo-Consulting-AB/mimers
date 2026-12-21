<?php

/*
 * Sidopanelen fälls ihop, se ADR-0130 och issue 805. Källkodsprov: layouten och
 * ShellSections läses som text.
 */

$layout = fn () => file_get_contents(base_path('resources/js/layouts/AppLayout.vue'));
$sections = fn () => file_get_contents(base_path('resources/js/components/ShellSections.vue'));

it('har knappen med aria-expanded, aria-controls och namnen ur nav', function () use ($layout) {
    expect($layout())
        ->toContain('aria-controls="huvudmenyn"')
        ->toContain(':aria-expanded=')
        ->toContain("t('nav.collapse_menu')")
        ->toContain("t('nav.expand_menu')")
        ->toContain("'chevron-right' : 'chevron-left'");
});

it('är md:w-16 ihopfälld och md:w-64 utfälld', function () use ($layout) {
    expect($layout())->toContain("panelCollapsed ? 'md:w-16")->toContain("'md:w-64");
});

it('läser valet när layouten skapas, i try/catch', function () use ($layout) {
    $src = $layout();

    expect($src)
        ->toContain("'mimers.shell.panel'")
        ->toContain('const panelCollapsed = ref(readPanelCollapsed());')
        ->toContain('removeItem(PANEL_KEY)');
    expect(substr($src, strpos($src, 'function readPanelCollapsed'), 200))->toContain('try {');
});

it('skickar compact till varje ShellSections i panelen och döljer listan och favoriterna', function () use ($layout) {
    $src = $layout();
    $aside = substr($src, strpos($src, '<aside'), strpos($src, '</aside>') - strpos($src, '<aside'));

    expect(substr_count($aside, '<ShellSections'))->toBe(6)
        ->and(substr_count($aside, ':compact="panelCollapsed"'))->toBe(5)
        ->and($aside)->toContain('<template v-if="!panelCollapsed">');
});

it('ritar compact-raden som ikon, sr-only, title och bricka med 9+', function () use ($sections) {
    expect($sections())
        ->toContain('compact: { type: Boolean, default: false }')
        ->toContain('class="sr-only"')
        ->toContain('compactTip(')
        ->toContain("'9+'")
        ->toContain('min-w-11');
});

it('låter MobileMenu vara orörd', function () {
    expect(file_get_contents(base_path('resources/js/components/MobileMenu.vue')))->not->toContain('compact');
});
