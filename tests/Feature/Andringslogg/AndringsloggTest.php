<?php

use App\Models\User;
use App\Support\Changelog\ChangelogLibrary;
use App\Support\Changelog\ChangelogValidator;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * M105 · ändringsloggen, [[ADR-0106 Ändringsloggen]] § 1, 2, 3, 5 och 8 samt
 * Tillägg 2026-12-26 (hur en post skrivs).
 * Hjälparna har prefixet `andringslogg` (Pest delar namnrymd).
 */

function andringsloggKatalog(array $filer = []): string
{
    $rot = storage_path('framework/testing/andringslogg-'.uniqid('', true));
    File::makeDirectory($rot, 0755, true);

    foreach ($filer as $namn => $innehall) {
        file_put_contents($rot.'/'.$namn, $innehall);
    }

    return $rot;
}

function andringsloggPost(string $version, string $body = "Lead.\n\n- Something\n", string $date = '2026-12-03'): string
{
    return "---\nversion: {$version}\ndate: {$date}\ntitle: \"A title\"\n---\n\n{$body}";
}

function andringsloggSkriven(
    string $version,
    string $title = 'Where did it all go?',
    string $body = "See one currency at a time.\n\n- **Settings, sorted.** The menu is grouped.\n",
    string $extra = '',
): string {
    return "---\nversion: {$version}\ndate: 2027-01-04\ntitle: \"{$title}\"\n{$extra}---\n\n{$body}";
}

function andringsloggFel(string $innehall): array
{
    $rot = andringsloggKatalog(['v1.0.0.md' => $innehall]);

    return (new ChangelogValidator)->validateFile($rot.'/v1.0.0.md');
}

function andringsloggPunkter(int $antal): string
{
    return str_repeat("- A point\n", $antal);
}

it('answers 200 for a guest and a signed-in user and renders Changelog', function () {
    withoutVite();

    get('/changelog')->assertOk()->assertInertia(
        fn (AssertableInertia $p) => $p->component('Changelog')->has('entries'),
    );

    actingAs(User::factory()->create())->get('/changelog')->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Changelog'));

    expect(route('info.changelog', absolute: false))->toBe('/changelog');
});

it('writes title, description and canonical into meta', function () {
    withoutVite();

    get('/changelog')->assertOk()
        ->assertSee('<title inertia>What&#039;s new · '.config('app.name').'</title>', false)
        ->assertSee('<meta name="description" content="What has changed in each release of Mimers.">', false)
        ->assertSee('<link rel="canonical" href="'.route('info.changelog').'"', false);
});

it('sorts newest first by version, not by file name', function () {
    $rot = andringsloggKatalog([
        'v0.9.0.md' => andringsloggPost('v0.9.0'),
        'v0.10.0.md' => andringsloggPost('v0.10.0'),
        'v0.2.1.md' => andringsloggPost('v0.2.1'),
        '.gitkeep' => '',
        'notes.txt' => 'x',
    ]);

    $versions = array_map(fn ($e) => $e->version, (new ChangelogLibrary($rot))->entries());

    expect($versions)->toBe(['v0.10.0', 'v0.9.0', 'v0.2.1']);
});

it('renders markdown with html_input strip', function () {
    $rot = andringsloggKatalog([
        'v1.0.0.md' => andringsloggPost('v1.0.0', "Lead.\n\n- Hello <script>alert(1)</script> **bold**\n"),
    ]);

    $html = (new ChangelogLibrary($rot))->entries()[0]->html;

    expect($html)->toContain('<strong>bold</strong>')
        ->and(str_contains((string) $html, '<script>'))->toBeFalse();
});

it('fails a file with mismatching name, bad date and unknown heading, and skips it', function () {
    $rot = andringsloggKatalog([
        'v1.0.0.md' => andringsloggPost('v1.0.1'),
        'v1.1.0.md' => andringsloggPost('v1.1.0', date: '2026-13-40'),
        'v1.2.0.md' => andringsloggPost('v1.2.0', "Lead.\n\n## Misc\n\n- x\n"),
        'v1.3.0.md' => andringsloggPost('v1.3.0', "- x\n\nLead.\n"),
        'v1.4.0.md' => andringsloggPost('v1.4.0', "Lead.\n\n## For AI agents\n\n- x\n\n## For AI agents\n\n- y\n"),
        'v1.5.0.md' => andringsloggPost('v1.5.0'),
    ]);

    $validator = new ChangelogValidator;

    foreach (['v1.0.0', 'v1.1.0', 'v1.2.0', 'v1.3.0', 'v1.4.0'] as $v) {
        expect($validator->validateFile($rot.'/'.$v.'.md'))->not->toBeEmpty();
    }

    expect($validator->validateFile($rot.'/v1.5.0.md'))->toBe([])
        ->and($validator->validate($rot))->not->toBeEmpty()
        ->and(array_map(fn ($e) => $e->version, (new ChangelogLibrary($rot))->entries()))->toBe(['v1.5.0']);
});

it('passes every file in resources/changelog', function () {
    expect((new ChangelogValidator)->validate())->toBe([]);
});

it('shows the empty view without error when there are no entries', function () {
    withoutVite();

    expect((new ChangelogLibrary(andringsloggKatalog()))->entries())->toBe([]);

    $page = file_get_contents(resource_path('js/pages/Changelog.vue'));

    expect($page)->toContain("t('changelog.empty')")->toContain(':id="entry.version"')->toContain('v-html');
    expect(__('ui.changelog.empty'))->not->toBe('ui.changelog.empty');
});

it('accepts a written post and shows its title, version and date', function () {
    withoutVite();

    $body = "See one currency at a time.\n\n".andringsloggPunkter(5)
        ."\nPlus smaller fixes and polish.\n\n## For AI agents\n\n".andringsloggPunkter(3);
    $rot = andringsloggKatalog(['v1.0.0.md' => andringsloggSkriven('v1.0.0', body: $body)]);

    expect((new ChangelogValidator)->validate($rot))->toBe([]);

    app()->instance(ChangelogLibrary::class, new ChangelogLibrary($rot));

    get('/changelog')->assertOk()->assertInertia(
        fn (AssertableInertia $p) => $p->has('entries', 1)
            ->where('entries.0.version', 'v1.0.0')
            ->where('entries.0.date', '2027-01-04')
            ->where('entries.0.title', 'Where did it all go?')
            ->where('entries.0.html', fn (string $html) => str_contains($html, '<h3')
                && ! str_contains($html, '<h2')),
    );

    $page = file_get_contents(resource_path('js/pages/Changelog.vue'));

    expect($page)->toContain('<template v-if="entry.title">')
        ->toContain('{{ entry.title }}</h2>')
        ->toContain("{{ entry.version }} · {{ formatDateOnly(entry.date, formatLocale) ?? '' }}");
});

it('accepts the limits exactly', function () {
    $body = str_repeat('a', 300)."\n\n- **".str_repeat('b', 10).'** '.str_repeat('c', 159)."\n";

    expect(andringsloggFel(andringsloggSkriven('v1.0.0', str_repeat('t', 60), $body)))->toBe([]);
});

it('fails a written post that breaks a countable rule', function (string $innehall, string $fel) {
    expect(implode(' ', andringsloggFel($innehall)))->toContain($fel);
})->with([
    'both title and quiet' => fn () => [andringsloggSkriven('v1.0.0', extra: "quiet: true\n"), 'aldrig båda'],
    'quiet false' => fn () => ["---\nversion: v1.0.0\ndate: 2027-01-04\nquiet: false\n---\n", 'bara vara true'],
    'empty title' => fn () => [andringsloggSkriven('v1.0.0', ''), 'title är tom'],
    'long title' => fn () => [andringsloggSkriven('v1.0.0', str_repeat('t', 61)), '60 tecken'],
    'title with period' => fn () => [andringsloggSkriven('v1.0.0', 'All done.'), 'punkt'],
    'no lead' => fn () => [andringsloggSkriven('v1.0.0', body: "- A point\n"), 'ingressen saknas'],
    'empty body' => fn () => [andringsloggSkriven('v1.0.0', body: ''), 'ingressen saknas'],
    'long lead' => fn () => [andringsloggSkriven('v1.0.0', body: str_repeat('a', 301)."\n"), '300 tecken'],
    'six points' => fn () => [andringsloggSkriven('v1.0.0', body: "Lead.\n\n".andringsloggPunkter(6)), 'fler än 5'],
    'long point' => fn () => [andringsloggSkriven('v1.0.0', body: "Lead.\n\n- ".str_repeat('p', 171)."\n"), '170 tecken'],
    'four agent points' => fn () => [andringsloggSkriven('v1.0.0', body: "Lead.\n\n## For AI agents\n\n".andringsloggPunkter(4)), 'fler än 3'],
    'another heading' => fn () => [andringsloggSkriven('v1.0.0', body: "Lead.\n\n## New\n\n- x\n"), 'inte tillåten'],
    'deeper heading' => fn () => [andringsloggSkriven('v1.0.0', body: "Lead.\n\n### For AI agents\n\n- x\n"), 'inte tillåten'],
]);

it('lists a quiet post in version order without title or html and checks only its version and date', function () {
    $tyst = "---\nversion: v1.1.0\ndate: 2027-01-04\nquiet: true\n---\n";
    $rot = andringsloggKatalog([
        'v1.0.0.md' => andringsloggSkriven('v1.0.0'),
        'v1.1.0.md' => $tyst,
        'v1.2.0.md' => str_replace('v1.1.0', 'v1.2.0', $tyst)."\n## Anything\n",
        'v1.3.0.md' => andringsloggSkriven('v1.3.0'),
    ]);

    expect((new ChangelogValidator)->validate($rot))->toBe([])
        ->and(andringsloggFel($tyst))->not->toBeEmpty();

    $entries = (new ChangelogLibrary($rot))->entries();

    expect(array_map(fn ($e) => $e->version, $entries))->toBe(['v1.3.0', 'v1.2.0', 'v1.1.0', 'v1.0.0'])
        ->and($entries[1]->title)->toBeNull()
        ->and($entries[1]->html)->toBe('')
        ->and($entries[2]->toArray())->toBe(['version' => 'v1.1.0', 'date' => '2027-01-04', 'title' => null, 'html' => '']);
});

it('draws a quiet post as one row and a titled post as before', function () {
    $page = file_get_contents(resource_path('js/pages/Changelog.vue'));

    expect(preg_match('#<template v-if="entry\.title">(.*?)</template>\s*<p v-else([^>]*)>(.*?)</p>\s*</section>#s', $page, $m))->toBe(1);

    [, $titled, $attributes, $row] = $m;

    expect($titled)->toContain('<h2 class="text-xl font-semibold">{{ entry.title }}</h2>')
        ->toContain('<div class="help-content mt-3 text-left" v-html="entry.html" />')
        ->and($attributes)->toContain('class="text-sm text-ink-muted"')
        ->and($row)->toContain('{{ entry.version }}')
        ->toContain('formatDateOnly(entry.date, formatLocale)')
        ->toContain("{{ t('changelog.quiet') }}")
        ->and(substr_count($page, '<h2'))->toBe(1)
        ->and($page)->toContain(':id="entry.version"')
        ->and(trans('ui.changelog.quiet', [], 'en'))->toBe('Maintenance and behind-the-scenes improvements.')
        ->and(trans('ui.changelog.quiet', [], 'sv'))->toBe('Underhåll och förbättringar bakom kulisserna.');
});

it('fails a file with neither title nor quiet, and skips it', function () {
    $utan = "---\nversion: v1.0.0\ndate: 2027-01-04\n---\n\n## New\n- Something\n";
    $rot = andringsloggKatalog(['v1.0.0.md' => $utan]);

    expect(implode(' ', andringsloggFel($utan)))->toContain('ingetdera finns')
        ->and((new ChangelogLibrary($rot))->entries())->toBe([]);
});

it('lists every file, with 29 titled and 16 quiet among the rewritten releases', function () {
    $entries = (new ChangelogLibrary)->entries();
    $versions = array_map(fn ($e) => $e->version, $entries);
    $filer = array_map(fn (string $f) => basename($f, '.md'), File::glob(resource_path('changelog/*.md')));

    expect($versions)->toEqualCanonicalizing($filer);

    $skrivna = array_filter($entries, fn ($e) => version_compare(ltrim($e->version, 'v'), '0.76.2', '<='));
    $tysta = array_values(array_map(fn ($e) => $e->version, array_filter($skrivna, fn ($e) => $e->title === null)));

    expect($skrivna)->toHaveCount(45)
        ->and($tysta)->toEqualCanonicalizing([
            'v0.49.0', 'v0.50.1', 'v0.56.1', 'v0.58.1', 'v0.63.1', 'v0.64.1', 'v0.64.2', 'v0.64.4',
            'v0.68.0', 'v0.69.1', 'v0.69.2', 'v0.70.2', 'v0.72.1', 'v0.73.0', 'v0.73.1', 'v0.76.2',
        ]);
});
