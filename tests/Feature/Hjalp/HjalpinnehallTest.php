<?php

// rott-pa-basen: flytten — före ändringen finns inget innehåll i den nya formen, så HelpValidator har inget att pröva och ger noll fel även på basen. Efter flytten prövar samma anrop alla 66 artiklar, kategorierna och sammanhangen.

use App\Support\Help\HelpValidator;

/*
 * M80 · issue 461 — hjälpinnehållet i lang/. HelpValidator prövar front mattern,
 * kategorierna och sammanhangen, och ett enda fel fäller PR:en. Roten är
 * `lang/`, katalogen som innehåller `en/help/`.
 */

it('har giltigt hjälpinnehåll', function () {
    expect((new HelpValidator)->validate(lang_path()))->toBe([]);
});

it('har grundarpriset 29 och 49 och de tre månaderna i hjälpartiklarna', function () {
    foreach (['en' => 'three months', 'sv' => 'tre månader'] as $sprak => $manader) {
        $pris = file_get_contents(lang_path("{$sprak}/help/articles/whats-the-founder-price.md"));
        $kostnad = file_get_contents(lang_path("{$sprak}/help/articles/what-does-mimers-cost.md"));

        expect($pris)->toContain('updated: "2027-01-01"')->toContain($manader)->toMatch('/29/')->toMatch('/49/');
        expect($pris)->not->toMatch('/\b(19|39)\b/');
        expect($kostnad)->toContain('updated: "2026-12-30"')->toMatch('/Founder[^\n]*29[^\n]*49/');
    }
});

it('säger i hjälpartikeln att grundarpriset gäller under open beta', function (string $sprak, string $mening) {
    $pris = file_get_contents(lang_path("{$sprak}/help/articles/whats-the-founder-price.md"));

    expect($pris)->toContain("---\n{$mening}\n\n- **Pro:**")
        ->not->toMatch('/tolv|twelve|\b12\b/i');
})->with([
    'en' => ['en', 'Anyone who subscribes while Mimers is in open beta gets our special Founder price:'],
    'sv' => ['sv', 'Alla som tecknar ett abonnemang medan Mimers är i open beta får vårt särskilda Founder-pris:'],
]);
