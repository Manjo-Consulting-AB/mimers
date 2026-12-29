<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 875 · Den första containern, `/start` — [[ADR-0137 Vägen in]] § 4.
 * Valet, kartan och länken är vyns och prövas som källkod; servern prövas som
 * vanligt. Hjälparna har prefixet `start`.
 */

/** @return array{0: User, 1: Account} */
function startAnvandare(?string $locale = null): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create(['locale' => $locale]);
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    return [$anvandare, $konto];
}

function startVy(): string
{
    return File::get(resource_path('js/pages/Start.vue'));
}

it('kräver inloggning på /start', function () {
    get('/start')->assertRedirect('/login');
});

it('visar sidan med kontots ULID för den som inte når någon container', function () {
    withoutVite();

    [$anvandare, $konto] = startAnvandare();

    actingAs($anvandare)->get('/start')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Start')
            ->where('account', $konto->ulid)
        );
});

it('skickar den som redan når en container till dashboarden', function () {
    [$anvandare, $konto] = startAnvandare();
    Container::factory()->for($konto, 'account')->create();

    actingAs($anvandare)->get('/start')->assertRedirect(route('dashboard'));
});

it('leder bekräftelsen till /start, men en sparad adress går före', function () {
    $kod = File::get(app_path('Http/Controllers/Auth/RegistrationConfirmationController.php'));

    expect($kod)->toContain("redirect()->intended(route('start'))")
        ->and($kod)->not->toContain("intended(route('dashboard'))");
});

it('skapar en container med mallen sailboat och arten på användarens språk', function (string $locale, string $art) {
    [$anvandare, $konto] = startAnvandare($locale);

    actingAs($anvandare)->post('/containers', [
        'name' => 'Havet',
        'account' => $konto->ulid,
        'mimers_template' => 'sailboat',
        'kind' => $art,
    ])->assertRedirect();

    $container = Container::query()->where('name', 'Havet')->firstOrFail();

    expect($container->kind)->toBe($art)
        ->and($container->categories()->count())->toBeGreaterThan(0);
})->with([['en_GB', 'Boat'], ['sv_SE', 'Båt']]);

it('skapar en container utan mall och art när vyn utelämnar dem', function () {
    [$anvandare, $konto] = startAnvandare();

    actingAs($anvandare)->post('/containers', ['name' => 'Annat', 'account' => $konto->ulid])->assertRedirect();

    $container = Container::query()->where('name', 'Annat')->firstOrFail();

    expect($container->kind)->toBeNull()
        ->and($container->categories()->count())->toBe(0);
});

it('visar fel på name när namnet saknas', function () {
    [$anvandare, $konto] = startAnvandare();

    actingAs($anvandare)->from('/start')->post('/containers', ['name' => '', 'account' => $konto->ulid])
        ->assertRedirect('/start')
        ->assertSessionHasErrors('name');
});

it('ritar valen som knappar med aria-pressed, där inget är valt från början', function () {
    $vy = startVy();

    expect($vy)->toContain(':aria-pressed="chosen === candidate.key"')
        ->and($vy)->toContain('const chosen = ref(null)')
        ->and($vy)->toContain('grid-cols-2')
        ->and($vy)->toContain('sm:grid-cols-3');

    foreach ([
        "'home', template: 'house', image: 'use-home-thumb.webp'",
        "'car', template: 'car', image: 'use-vehicles-thumb.webp'",
        "'boat', template: 'sailboat', image: 'use-boat-thumb.webp'",
        "'pet', template: null, image: 'moon-thumb.webp'",
        "'project', template: null, image: 'use-projects-thumb.webp'",
        "'other', template: null, image: null",
    ] as $val) {
        expect($vy)->toContain($val);
    }
});

it('ritar det valda alternativet gult med mörkgrön text och ram', function () {
    $vy = startVy();

    expect($vy)->toContain("chosen === candidate.key ? 'border-accent bg-cta text-ink-on-cta'")
        ->and($vy)->not->toContain('bg-accent');
});

it('låter de alternativ som inte är valda vara oförändrade', function () {
    expect(startVy())->toContain(": 'border-border bg-surface text-ink'\"");
});

it('skickar name, account, mimers_template och kind, och utelämnar de två senare utan val', function () {
    $vy = startVy();

    expect($vy)->toContain(".post('/containers'")
        ->and($vy)->toContain('payload.mimers_template = thing.value.template')
        ->and($vy)->toContain("thing.value.key !== 'other'")
        ->and($vy)->toContain('payload.kind = t(`start.things.${thing.value.key}`)')
        ->and($vy)->toContain('form.errors.quota')
        ->and($vy)->toContain('form.errors.name');
});

it('fyller kartans första cirkel med hero-ring-center, dold för skärmläsare', function () {
    $vy = startVy();
    $karta = File::get(resource_path('js/components/landing/EmptyMap.vue'));
    $skal = File::get(resource_path('js/components/AuthSplitLayout.vue'));

    expect($vy)->toContain('<template v-if="thing" #first>')
        ->and($vy)->toContain('hero-ring-center')
        ->and($vy)->toContain('fallback="container"')
        ->and($karta)->toContain('aria-hidden="true"')
        ->and($karta)->toContain('<slot v-if="index === 0" name="first" />')
        ->and($skal)->toContain('<slot name="first" />');
});

it('leder Skip and look around till /dashboard och döljer vägen tillbaka', function () {
    $vy = startVy();
    $skal = File::get(resource_path('js/components/AuthSplitLayout.vue'));

    expect($vy)->toContain('href="/dashboard"')
        ->and($vy)->toContain("t('start.skip')")
        ->and($vy)->toContain(':show-back="false"')
        ->and($vy)->toContain(':show-links="false"')
        ->and($vy)->toContain('current="first"')
        ->and($skal)->toContain('showBack: { type: Boolean, default: true }');
});

it('har texterna på båda språken, ordagrant', function () {
    $en = [
        'title' => 'Your first container',
        'shell_heading' => 'A place of its own.',
        'shell_subheading' => 'Now give it something to remember.',
        'heading' => 'What do you want to keep track of first?',
        'body' => 'Pick one and give it a name.',
        'name' => 'Name',
        'submit' => 'Add it to Mimers',
        'skip' => 'Skip and look around',
    ];
    $sv = [
        'title' => 'Din första container',
        'shell_heading' => 'En egen plats.',
        'shell_subheading' => 'Ge den något att komma ihåg.',
        'heading' => 'Vad vill du hålla ordning på först?',
        'body' => 'Välj en och ge den ett namn.',
        'name' => 'Namn',
        'submit' => 'Lägg till i Mimers',
        'skip' => 'Hoppa över och se dig omkring',
    ];

    $engelska = require lang_path('en/ui.php');
    $svenska = require lang_path('sv/ui/start.php');

    foreach ($en as $nyckel => $text) {
        expect($engelska['start'][$nyckel])->toBe($text);
    }

    foreach ($sv as $nyckel => $text) {
        expect($svenska[$nyckel])->toBe($text);
    }

    expect($engelska['start']['things'])->toBe([
        'home' => 'Home', 'car' => 'Car', 'boat' => 'Boat', 'pet' => 'Pet', 'project' => 'Project', 'other' => 'Something else',
    ])->and($svenska['things'])->toBe([
        'home' => 'Hem', 'car' => 'Bil', 'boat' => 'Båt', 'pet' => 'Husdjur', 'project' => 'Projekt', 'other' => 'Något annat',
    ]);
});
