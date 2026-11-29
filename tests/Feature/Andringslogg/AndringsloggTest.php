<?php

use App\Models\User;
use App\Support\Changelog\ChangelogLibrary;
use App\Support\Changelog\ChangelogValidator;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

function changelogFixture(array $files): string
{
    $dir = sys_get_temp_dir().'/changelog-'.uniqid();
    mkdir($dir);

    foreach ($files as $name => $content) {
        file_put_contents($dir.'/'.$name, $content);
    }

    return $dir;
}

function changelogPost(string $version, string $date = '2026-12-03', string $body = "## New\n- A thing\n"): string
{
    return "---\nversion: $version\ndate: $date\n---\n\n$body";
}

it('answers 200 for a guest and a signed-in user', function () {
    get('/changelog')->assertOk()->assertInertia(fn ($page) => $page->component('Changelog'));

    actingAs(User::factory()->create())->get('/changelog')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Changelog'));

    expect(route('info.changelog', absolute: false))->toBe('/changelog');
});

it('writes title, description and canonical into meta', function () {
    get('/changelog')->assertViewHas('meta', fn (array $meta) => $meta['title'] !== ''
        && $meta['description'] !== ''
        && $meta['canonical'] === route('info.changelog'));
});

it('sorts newest version first, not by file name', function () {
    $dir = changelogFixture([
        'v0.9.0.md' => changelogPost('v0.9.0'),
        'v0.10.0.md' => changelogPost('v0.10.0'),
        'v0.2.0.md' => changelogPost('v0.2.0'),
        'notes.txt' => 'ignored',
    ]);

    $versions = array_column((new ChangelogLibrary($dir))->entries(), 'version');

    expect($versions)->toBe(['v0.10.0', 'v0.9.0', 'v0.2.0']);
});

it('strips raw html when rendering', function () {
    $dir = changelogFixture(['v1.0.0.md' => changelogPost('v1.0.0', body: "## New\n- Hi <script>alert(1)</script>\n")]);

    $entry = (new ChangelogLibrary($dir))->entries()[0];

    expect($entry['html'])->not->toContain('<script')->toContain('<h2')
        ->and($entry['date'])->toBe('2026-12-03');
});

it('rejects a mismatched version, a bad date and an unknown heading, and skips the file', function () {
    $dir = changelogFixture([
        'v1.0.0.md' => changelogPost('v1.0.1'),
        'v1.1.0.md' => changelogPost('v1.1.0', '2026-13-40'),
        'v1.2.0.md' => changelogPost('v1.2.0', body: "## Misc\n- x\n"),
        'v1.3.0.md' => changelogPost('v1.3.0', body: "## Fixed\n- x\n\n## New\n- y\n"),
        'v1.4.0.md' => changelogPost('v1.4.0', body: "## New\n- x\n\n## New\n- y\n"),
        'v1.5.0.md' => changelogPost('v1.5.0'),
    ]);

    $errors = (new ChangelogValidator)->errors($dir);

    expect($errors)->toHaveCount(5);

    foreach (['v1.0.0', 'v1.1.0', 'v1.2.0', 'v1.3.0', 'v1.4.0'] as $version) {
        expect(collect($errors)->contains(fn ($e) => str_starts_with($e, $version.'.md')))->toBeTrue();
    }

    expect(array_column((new ChangelogLibrary($dir))->entries(), 'version'))->toBe(['v1.5.0']);
});

it('shows the empty view without posts', function () {
    $dir = changelogFixture([]);

    expect((new ChangelogLibrary($dir))->entries())->toBe([]);
    get('/changelog')->assertOk();

    $source = File::get(resource_path('js/pages/Changelog.vue'));
    expect($source)->toContain('changelog.empty')->toContain(':id="entry.version"');
});

it('has only valid posts in resources/changelog', function () {
    expect((new ChangelogValidator)->errors(resource_path('changelog')))->toBe([]);
});
