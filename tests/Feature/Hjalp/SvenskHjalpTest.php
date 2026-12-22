<?php

use App\Models\User;
use App\Support\Help\HelpArticle;
use App\Support\Help\HelpLibrary;
use App\Support\Help\HelpValidator;

use function Pest\Laravel\actingAs;

/*
 * M184 · issue 842 — hjälpen på svenska, [[ADR-0133 Svenska som andra språk]]
 * § 1 till § 4 och [[ADR-0094 Hjälpcentret]] § 1.
 *
 * Kategorierna i SVENSKHJALP_KATEGORIER ska ha varje engelsk artikel på
 * svenska. En issue som översätter fler kategorier lägger till dem i listan.
 */
const SVENSKHJALP_KATEGORIER = [
    'getting-started',
    'containers-and-items',
    'tasks',
    'files-and-storage',
    'agents',
];

/**
 * De engelska artiklarna i de översatta kategorierna.
 *
 * @return list<HelpArticle>
 */
function svenskHjalpEngelska(): array
{
    return array_values(array_filter(
        (new HelpLibrary)->catalog('en')->articles(),
        static fn (HelpArticle $artikel): bool => in_array($artikel->category, SVENSKHJALP_KATEGORIER, true),
    ));
}

/**
 * Träffarnas id:n när en testare med svenska söker i hjälpen.
 *
 * @return list<string>
 */
function svenskHjalpSok(string $fraga): array
{
    config(['languages.swedish_testers' => ['testare@example.com']]);

    $testare = User::query()->where('email', 'testare@example.com')->first()
        ?? User::factory()->create(['email' => 'testare@example.com', 'locale' => 'sv_SE']);

    $svar = actingAs($testare)->getJson('/help/search?limit=20&q='.urlencode($fraga))->assertOk();

    return array_column($svar->json('results'), 'id');
}

it('har en svensk artikel för varje engelsk i de översatta kategorierna', function () {
    $engelska = svenskHjalpEngelska();

    expect($engelska)->not->toBeEmpty();

    $saknas = [];

    foreach ($engelska as $artikel) {
        if (! is_file(lang_path("sv/help/articles/{$artikel->id}.md"))) {
            $saknas[] = $artikel->id;
        }
    }

    expect($saknas)->toBe([], 'saknar svensk artikel: '.implode(', ', $saknas));
});

it('behåller kategori, typ, ordning, relaterat, sammanhang och länkar i den svenska artikeln', function () {
    $svenska = (new HelpLibrary)->catalog('sv');

    foreach (svenskHjalpEngelska() as $en) {
        $sv = $svenska->article($en->id);

        expect($sv?->locale)->toBe('sv', $en->id)
            ->and($sv->title)->not->toBe($en->title, $en->id)
            ->and($sv->markdown)->not->toBe($en->markdown, $en->id);

        expect([$sv->category, $sv->type, $sv->order, $sv->related, $sv->contexts, $sv->status, $sv->featured])
            ->toBe([$en->category, $en->type, $en->order, $en->related, $en->contexts, $en->status, $en->featured], $en->id);

        // Länkarna och bilderna står på samma ställen och pekar likadant.
        preg_match_all('/\]\(([^)]*)\)/', $en->markdown, $enMal);
        preg_match_all('/\]\(([^)]*)\)/', $sv->markdown, $svMal);

        expect($svMal[1])->toBe($enMal[1], $en->id);
    }
});

it('har svenska kategorier och ett innehåll som HelpValidator godkänner', function () {
    expect(lang_path('sv/help/categories.yaml'))->toBeFile()
        ->and((new HelpValidator)->validate(lang_path()))->toBe([]);

    $engelska = (new HelpLibrary)->catalog('en');
    $svenska = (new HelpLibrary)->catalog('sv');

    foreach ($engelska->categories() as $kategori) {
        expect($svenska->category($kategori->id)?->description)->not->toBe($kategori->description, $kategori->id);
    }

    expect($svenska->category('getting-started')?->title)->toBe('Kom igång');
});

it('hittar en svensk artikel på ett svenskt sökord', function (string $fraga, string $id) {
    expect(svenskHjalpSok($fraga))->toContain($id);
})->with([
    'kvitto' => ['kvitto', 'can-i-record-what-things-cost'],
    'besiktning' => ['besiktning', 'how-do-i-set-up-recurring-maintenance'],
    'utrymme' => ['utrymme', 'how-much-storage-space-do-i-have'],
    'papperskorgen' => ['papperskorgen', 'i-deleted-something-by-mistake-can-i-get-it-back'],
]);

it('hittar en artikel genom en svensk synonym som inte står i artikeln', function () {
    expect(svenskHjalpSok('instruktionsbok'))->toContain('what-can-i-upload');
});

it('räknar bort svenska stoppord ur frågan', function () {
    $utan = svenskHjalpSok('flytta');

    expect($utan)->not->toBeEmpty()
        ->and(svenskHjalpSok('hur ska jag flytta'))->toBe($utan);
});
