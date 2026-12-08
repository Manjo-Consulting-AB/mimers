<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Pests globala hjälpfunktioner används i stället för $this->get(...).
 * PHPStan kan inte härleda vad $this är bundet till inne i en Pest-closure,
 * medan funktionerna har riktiga returtyper. Så förblir tests/ analyserat
 * utan en enda undertryckning. Se ADR-0022.
 */

/*
 * M131 · issue #2135 · [[ADR-0119 Startsidan och prissidan]] § 9.
 *
 * Issue 1244 skickade en gäst vidare till /login medan landningssidan
 * saknades. Sedan issue #2135 renderar `/` startsidan för en gäst, och
 * `tests/Feature/Landing/LandingPageTest.php` prövar innehållet. Här står
 * bara skalets kontrakt: ruttnamnet, komponenten och att en inloggad
 * fortfarande skickas direkt till dashboarden.
 */
it('renderar startsidan för en gäst på rotrutten', function () {
    withoutVite();

    get('/')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Welcome')
            ->has('plans', 3)
        );
});

it('skickar en inloggad från rotrutten direkt till dashboarden', function () {
    actingAs(User::factory()->create());

    get('/')
        ->assertStatus(302)
        ->assertRedirect(route('dashboard'));
});

it('har hälsokontrollen påslagen', function () {
    get('/up')->assertOk();
});
