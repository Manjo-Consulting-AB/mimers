<?php

use App\Models\Account;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2033 · M122 · Formatet i servern — se [[ADR-0114 Format för tal och
 * datum]] § 1 till § 3, [[Konton och åtkomst]] § user och
 * App\Http\Middleware\HandleInertiaRequests.
 *
 * Filen prövar serverns halva: kolumnen med sin `down()`, listan i
 * config/formats.php, den delade proppen `formatLocale` och fältet i
 * AuthUserResource. Profilens fält, sparandet och valideringen prövas i
 * tests/Feature/Frontend/InstallningsvyerTest.php, som redan äger
 * /settings/profile.
 */

it('lägger till format_locale som en nullbar kolumn och tar bort den i down', function () {
    expect(Schema::hasColumn('user', 'format_locale'))->toBeTrue();

    // Utan förval: en ny rad utan värdet bär NULL, inte ett format.
    expect(User::factory()->create()->format_locale)->toBeNull();

    $filer = glob(database_path('migrations/*_add_format_locale_to_user_table.php'));

    expect($filer)->not->toBeEmpty();

    $migration = require $filer[0];
    $migration->down();

    expect(Schema::hasColumn('user', 'format_locale'))->toBeFalse();

    $migration->up();

    expect(Schema::hasColumn('user', 'format_locale'))->toBeTrue();
});

it('har formaten i config/formats.php i beslutad ordning', function () {
    // Ordningen är betydelsefull: webben tar det första formatet med samma
    // språk när webbläsaren bara ger språkdelen (ADR-0114 § 2).
    expect(config('formats.locales'))->toBe([
        'en-US',
        'en-GB',
        'sv-SE',
        'nb-NO',
        'da-DK',
        'fi-FI',
        'de-DE',
        'nl-NL',
        'fr-FR',
        'es-ES',
    ]);
});

it('delar personens format som formatLocale', function () {
    withoutVite();

    $anvandare = User::factory()->create(['format_locale' => 'sv-SE']);
    Account::factory()->create()->users()->attach($anvandare, ['role' => 'owner']);

    actingAs($anvandare)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('formatLocale', 'sv-SE')
        // Språkproppen rörs inte av formatet; den är fortfarande språket.
        ->where('locale', 'en')
    );
});

it('delar null som formatLocale för en användare utan värde', function () {
    withoutVite();

    $anvandare = User::factory()->create();
    Account::factory()->create()->users()->attach($anvandare, ['role' => 'owner']);

    actingAs($anvandare)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('formatLocale', null)
    );
});

it('delar null som formatLocale för en gäst', function () {
    withoutVite();

    get('/about')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('formatLocale', null)
        ->where('auth.user', null)
    );
});

it('bär format_locale i AuthUserResource', function () {
    withoutVite();

    $anvandare = User::factory()->create(['format_locale' => 'de-DE']);
    Account::factory()->create()->users()->attach($anvandare, ['role' => 'owner']);

    actingAs($anvandare)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('auth.user.format_locale', 'de-DE')
    );
});
