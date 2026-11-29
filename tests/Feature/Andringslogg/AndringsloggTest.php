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
 * M105 · ändringsloggen, [[ADR-0106 Ändringsloggen]] § 1, 2, 3, 5 och 8.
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

function andringsloggPost(string $version, string $body = "## New\n- Something\n", string $date = '2026-12-03'): string
{
    return "---\nversion: {$version}\ndate: {$date}\n---\n\n{$body}";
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
        'v1.0.0.md' => andringsloggPost('v1.0.0', "## New\n- Hello <script>alert(1)</script> **bold**\n"),
    ]);

    $html = (new ChangelogLibrary($rot))->entries()[0]->html;

    expect($html)->toContain('<strong>bold</strong>')
        ->and(str_contains((string) $html, '<script>'))->toBeFalse();
});

it('fails a file with mismatching name, bad date and unknown heading, and skips it', function () {
    $rot = andringsloggKatalog([
        'v1.0.0.md' => andringsloggPost('v1.0.1'),
        'v1.1.0.md' => andringsloggPost('v1.1.0', date: '2026-13-40'),
        'v1.2.0.md' => andringsloggPost('v1.2.0', "## Misc\n- x\n"),
        'v1.3.0.md' => andringsloggPost('v1.3.0', "## Fixed\n- x\n\n## New\n- y\n"),
        'v1.4.0.md' => andringsloggPost('v1.4.0', "## New\n- x\n\n## New\n- y\n"),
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
