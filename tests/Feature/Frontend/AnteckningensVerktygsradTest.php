<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * M167 · issue 2483 · Verktygsraden ovanför anteckningsfältet, se
 * resources/js/components/MarkdownToolbar.vue,
 * resources/js/composables/useMarkdownToolbar.js och
 * [[ADR-0127 Anteckningens verktyg]] § 2.
 *
 * Som AnteckningsrutaTest läser proven källkoden med kommentarerna borta:
 * sviten har ingen webbläsare, så fokus, markören och ångra-historiken går
 * inte att köra här.
 *
 * Hjälparna har prefixet `verktygsrad` — Pest lägger alla testfiler i samma
 * namnrymd.
 */

function verktygsradKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

it('är en role="toolbar" med ett namn och en knapp åt gången i tabbordningen', function () {
    $kod = verktygsradKod('components/MarkdownToolbar.vue');

    expect($kod)->toContain('role="toolbar"')
        ->and($kod)->toMatch('/:aria-label="t\(\'item\.notes\.toolbar\.label\'\)"/')
        ->and($kod)->toContain(':tabindex="index === active ? 0 : -1"')
        ->and($kod)->toContain("'ArrowRight'")
        ->and($kod)->toContain("'ArrowLeft'")
        ->and($kod)->toContain('overflow-x-auto')
        ->and($kod)->toContain('min-h-11')
        ->and($kod)->toContain('min-w-11');
});

it('ger varje knapp @mousedown.prevent så att fältet behåller fokus', function () {
    $kod = verktygsradKod('components/MarkdownToolbar.vue');

    preg_match_all('/<button\b/', $kod, $knappar);
    preg_match_all('/@mousedown\.prevent\b/', $kod, $skydd);

    // Knappen ritas en gång i en `v-for`.
    expect($knappar[0])->toHaveCount(1)
        ->and($skydd[0])->toHaveCount(1)
        ->and($kod)->toContain('v-for="(button, index) in buttons"')
        ->and($kod)->toContain(':aria-label="name(button)"')
        ->and($kod)->toContain(':title="title(button)"');
});

it('har knapparna i ADR-0127:s ordning', function () {
    $kod = verktygsradKod('components/MarkdownToolbar.vue');

    preg_match_all("/action: '([A-Za-z]+)'/", $kod, $traffar);

    expect($traffar[1])->toBe([
        'bold', 'italic', 'strikethrough', 'heading', 'bulletList',
        'numberedList', 'checklist', 'link', 'itemLink',
    ]);
});

it('lägger in texten så att ångra är ett steg, med setRangeText som reserv', function () {
    $kod = verktygsradKod('composables/useMarkdownToolbar.js');

    expect($kod)->toContain("execCommand('insertText'")
        ->and($kod)->toContain('setRangeText(')
        ->and($kod)->toContain("new Event('input'")
        ->and($kod)->not->toMatch('/\.value\s*=[^=]/');
});

it('har kortkommandona B, I och K', function () {
    $kod = verktygsradKod('composables/useMarkdownToolbar.js');

    expect($kod)->toContain('event.ctrlKey || event.metaKey')
        ->and($kod)->toContain('b: bold')
        ->and($kod)->toContain('i: italic')
        ->and($kod)->toContain('k: link');
});

it('låter länk till item öppna [[-listan', function () {
    $kod = verktygsradKod('composables/useMarkdownToolbar.js');

    preg_match('/function itemLink\(\).*?\n    }\n/s', $kod, $funktion);

    expect($funktion[0] ?? '')->toContain("'[['")
        ->and($funktion[0] ?? '')->toContain('refreshSuggestions()');
});

it('står ovanför fältet bara i redigeringsläget och låter [[-listan hantera tangenterna först', function () {
    $kod = verktygsradKod('components/ItemNotes.vue');

    $falt = strpos($kod, '<textarea');
    $rad = strpos($kod, '<MarkdownToolbar');
    $redigerar = strpos($kod, '<div v-if="editing"');

    expect($rad)->not->toBeFalse()
        ->and($redigerar)->toBeLessThan($rad)
        ->and($rad)->toBeLessThan($falt)
        ->and(strpos($kod, 'onLinkKeydown(event)'))->toBeLessThan(strpos($kod, 'toolbar.onKeydown(event)'))
        ->and($kod)->toMatch('/onChange: \(next\) => \{\s*draft\.value = next;.*?fit\(\);\s*scheduleSave\(\);/s');
});

it('lämnar inte redigeringsläget när fokus går till en knapp i verktygsraden', function () {
    $kod = verktygsradKod('components/ItemNotes.vue');

    expect($kod)->toMatch('/function onBlur\(event\)/')
        ->and($kod)->toContain('relatedTarget')
        ->and($kod)->toContain('closest?.(\'[role="toolbar"]\')');
});

it('har knapparnas namn i språkfilen', function () {
    foreach (['label', 'bold', 'italic', 'strikethrough', 'heading', 'bullet_list', 'numbered_list', 'checklist', 'link', 'item_link'] as $nyckel) {
        expect(Lang::get("ui.item.notes.toolbar.{$nyckel}", [], 'en'))->not->toBe("ui.item.notes.toolbar.{$nyckel}");
    }
});

it('har inte fått något nytt npm-paket', function () {
    $paket = json_decode(File::get(base_path('package.json')), true);

    $beroenden = array_merge(array_keys($paket['dependencies'] ?? []), array_keys($paket['devDependencies'] ?? []));

    expect($beroenden)->not->toContain('@github/markdown-toolbar-element');

    foreach ($beroenden as $namn) {
        expect($namn)->not->toMatch('/markdown|toolbar|tiptap|prosemirror|codemirror/i');
    }
});
