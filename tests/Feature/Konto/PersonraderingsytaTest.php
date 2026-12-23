<?php

use App\Models\Container;
use App\Models\LegalHold;
use App\Models\User;
use App\Models\UserDeletion;
use App\Notifications\UserDeletionConfirmationNotification;
use App\Support\Auth\RecoveryCodeBroker;
use App\Support\User\DeletionBlocker;
use App\Support\User\DeletionWarning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\from;
use function Pest\Laravel\withoutVite;

/*
 * Issue 145 · Personraderingens yta i inställningarna. Se
 * app/Http/Controllers/Settings/UserDeletionController.php,
 * app/Actions/User/RequestUserDeletion.php,
 * resources/js/components/UserDeletionForm.vue,
 * [[M22 Redo för testare]] § 145 och [[ADR-0045 Radering av konto och
 * person]] § Beslut 3.
 *
 * **Två anrop, och det första är det här filens:** POST
 * /settings/delete-user begär, och lämnar `user`-raden orörd. Länken i mejlet
 * — bekräftelsesidan och raderingen — prövas i
 * tests/Feature/Konto/PersonraderingslankTest.php sedan 2026-09-28, då den
 * vägen slutade kräva inloggning ([[ADR-0045 Radering av konto och person]]
 * § Uppföljning 2026-09-28). Hjälparna `raderingsyta*` nedan används av båda
 * filerna.
 *
 * Själva raderingen — kontona, författarkolumnerna, loggraden — prövas i
 * tests/Feature/Konto/PersonraderingTest.php (issue 144). Den här filen prövar
 * ytan ovanpå den: att rätt sak händer vid rätt tillfälle, och att ingenting
 * händer när det inte ska.
 *
 * Hjälparna heter raderingsyta* för att inte krocka med de globala i
 * tests/Support/Testhjalpare.php eller med personradering* i
 * PersonraderingTest — Pests funktioner är globala och hela sviten körs i en
 * process.
 */

// --- Sidan ---------------------------------------------------------------

it('visar vilka konton som raderas och vilka som lämnas', function () {
    withoutVite();

    $person = User::factory()->create();
    $eget = raderingsytaEgetKonto($person);
    $delat = raderingsytaDelatKonto($person);

    actingAs($person)
        ->get('/settings/profile')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Settings/Profile')
            ->where('deletion.accountsToDelete', [
                ['ulid' => $eget->ulid, 'name' => $eget->name],
            ])
            ->where('deletion.accountsToLeave', [
                ['ulid' => $delat->ulid, 'name' => $delat->name],
            ])
            ->where('deletion.blockers', [])
            ->where('deletion.warnings', []));
});

/*
 * Klart när: en delad container är en upplysning, inte en spärr. Ytan visar
 * kontot, containrarna OCH medlemmarna — det är deras namn meningen nämner,
 * inte bara containrarnas ([[ADR-0045 Radering av konto och person]]
 * § Uppföljning 2026-11-14).
 */
it('visar upplysningen med kontot, containrarna och medlemmarna', function () {
    withoutVite();

    $person = User::factory()->create();
    $konto = raderingsytaEgetKonto($person);
    $container = raderingsytaContainer($konto);
    $medlem = User::factory()->create(['name' => 'Maja Medlem']);

    beviljaAccess($container, $medlem, 'read', 'managed');

    actingAs($person)
        ->get('/settings/profile')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            // Ingen spärr: raderingen GÅR att göra, den ska bara bekräftas.
            ->where('deletion.blockers', [])
            ->where('deletion.warnings.0.code', DeletionWarning::CODE_SHARED_CONTAINER)
            // Namnen och inte ULID:erna: upplysningen kommer som
            // identifierare och blir läsbar först här.
            ->where('deletion.warnings.0.account', $konto->name)
            ->where('deletion.warnings.0.containers', [$container->name])
            ->where('deletion.warnings.0.members', ['Maja Medlem']));
});

/*
 * En container vars enda aktiva medlem är en obesvarad inbjudan har inget
 * namn att räkna upp. `members` är då tom, och meningen med `:members` hade
 * slutat i "active members: .". Ytan väljer därför en egen mening,
 * `warning.shared_container_invited`, som nämner containrarna.
 */
it('visar en upplysning utan medlemsnamn när containern bara har en inbjudan', function () {
    withoutVite();

    $person = User::factory()->create();
    $konto = raderingsytaEgetKonto($person);
    $container = raderingsytaContainer($konto);

    bjudInRad($container, 'blivande@exempel.se', 'pending', now()->addDays(7));

    actingAs($person)
        ->get('/settings/profile')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('deletion.blockers', [])
            ->where('deletion.warnings.0.code', DeletionWarning::CODE_SHARED_CONTAINER)
            ->where('deletion.warnings.0.account', $konto->name)
            ->where('deletion.warnings.0.containers', [$container->name])
            // Mottagaren har inget konto och ingen rad att hämta ett namn ur.
            ->where('deletion.warnings.0.members', []));

    // Och vyn väljer den mening som klarar en tom lista.
    $sammanfattning = File::get(resource_path('js/components/UserDeletionSummary.vue'));

    expect($sammanfattning)->toContain('warning.members.length === 0')
        ->and($sammanfattning)->toContain('_invited');
});

/*
 * Den rättsliga spärren bär ingen data alls, och det är hela poängen
 * (DeletionBlocker::legalHold()): att ett konto är spärrat är i sig en uppgift
 * om en pågående utredning, och varken vyn eller sidpropen får röja vilket
 * konto det gäller.
 */
it('avslöjar ingenting om vilket konto en rättslig spärr gäller', function () {
    withoutVite();

    $person = User::factory()->create();
    $konto = raderingsytaEgetKonto($person);

    LegalHold::factory()->create(['account_id' => $konto->id]);

    actingAs($person)
        ->get('/settings/profile')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('deletion.blockers.0.code', DeletionBlocker::CODE_LEGAL_HOLD)
            ->where('deletion.blockers.0.account', null)
            ->where('deletion.blockers.0.containers', []));
});

it('stänger av knappen när något spärrar, och tills upplysningen bekräftats', function () {
    $vy = File::get(resource_path('js/components/UserDeletionForm.vue'));

    // En avstängd knapp hindrar ett klick men inte Enter i ett fält — därför
    // vaktar submit() också. Båda raderna prövas: utan den andra vore
    // "begäran går inte att göra" falskt för den som tabbar sig fram. Samma
    // vakts för upplysningen: knappen heter *Delete anyway* och är avstängd
    // tills rutan är ikryssad.
    expect($vy)->toContain('const blocked = computed(() => props.blockers.length > 0)')
        ->and($vy)->toContain('const needsConfirmation = computed(() => hasWarnings.value && !form.confirm_warnings)')
        ->and($vy)->toContain(':disabled="blocked || needsConfirmation || form.processing"')
        ->and($vy)->toContain('if (blocked.value || needsConfirmation.value) {')
        ->and($vy)->toContain('v-model="form.confirm_warnings"')
        ->and($vy)->toContain('settings.security.deletion.delete_anyway');
});

// --- Begäran -------------------------------------------------------------

it('raderar ingenting när begäran tas emot', function () {
    Notification::fake();

    $person = User::factory()->create();
    raderingsytaEgetKonto($person);

    actingAs($person);

    raderingsytaBegär($person);

    // Personen finns kvar: begäran skickar bara mejlet, och raderingen sker
    // först när länken öppnas. Det är hela tvåstegsflödet, och det finns
    // ingen ångerfrist som fångar en tidig radering.
    expect(User::query()->whereKey($person->id)->exists())->toBeTrue()
        ->and(UserDeletion::query()->where('user_id', $person->id)->count())->toBe(1);
});

it('mejlar bekräftelselänken till kontots adress', function () {
    Notification::fake();

    $person = User::factory()->create(['email' => 'person@exempel.se']);
    raderingsytaEgetKonto($person);

    actingAs($person);

    $länk = raderingsytaBegär($person);

    Notification::assertSentTo(
        $person,
        UserDeletionConfirmationNotification::class,
        // Adressen är användarens: notisen bär ingen mottagare själv, och
        // kanalen är `mail` — alltså den adress kontot har.
        fn (UserDeletionConfirmationNotification $notis): bool => $notis->via($person) === ['mail']
    );

    // Transaktionellt utskick: ingen rad i `notification`.
    expect(DB::table('notification')->count())->toBe(0)
        ->and($länk)->toContain('/settings/delete-user/');
});

/*
 * Mejlet renderas på riktigt och inte bara fångas av faken: `toMail()` körs
 * aldrig när notisen är faked, så en nyckel som saknas i `notiser.php` hade
 * gått tyst förbi.
 */
it('renderar bekräftelsemejlet med länken och vad som raderas', function () {
    Notification::fake();

    $person = User::factory()->create();
    raderingsytaEgetKonto($person);

    actingAs($person);

    $länk = raderingsytaBegär($person);

    $innehåll = null;
    $ämne = null;

    Notification::assertSentTo(
        $person,
        UserDeletionConfirmationNotification::class,
        function (UserDeletionConfirmationNotification $notis, array $kanaler, object $mottagare) use (&$innehåll, &$ämne, $person): bool {
            $meddelande = $notis->toMail($person);

            $ämne = $meddelande->subject;
            $innehåll = (string) $meddelande->render();

            return $kanaler === ['mail'] && $mottagare->is($person);
        }
    );

    // Länken står i mejlet — det är den ENDA plats klartext-tokenet finns.
    expect($innehåll)->toContain($länk)
        ->and($innehåll)->toContain(trans('notiser.user_deletion.confirm.action', [], 'en'))
        // Löftet flödet vilar på: den som tror att formuläret redan raderat
        // stänger mejlet och undrar varför hon är kvar.
        ->and($innehåll)->toContain('Nothing is deleted until you open the link')
        // M69 fynd 2026-11-21: kontot och allt i det raderas, och det som
        // lagts i andras containrar stannar hos dem.
        ->and($innehåll)->toContain('your Mimers account and everything stored in it')
        ->and($innehåll)->toContain('What you added to containers others share with you stays with them')
        ->and($ämne)->toBe(trans('notiser.user_deletion.confirm.subject', [], 'en'))
        ->and($ämne)->not->toBe('notiser.user_deletion.confirm.subject');
});

it('vägrar begäran utan giltig kod när tvåfaktorn är på', function () {
    Notification::fake();

    [$person, $secret] = användareMedBekräftadTotp();
    raderingsytaEgetKonto($person);

    actingAs($person);

    from('/settings/profile')
        ->post('/settings/delete-user', [])
        ->assertRedirect('/settings/profile')
        ->assertSessionHasErrors('code');

    expect(UserDeletion::query()->where('user_id', $person->id)->count())->toBe(0)
        ->and(User::query()->whereKey($person->id)->exists())->toBeTrue();

    Notification::assertNothingSent();

    // Och med en giltig kod går samma begäran igenom.
    from('/settings/profile')
        ->post('/settings/delete-user', ['code' => totpKodFör($secret)])
        ->assertRedirect('/settings/profile')
        ->assertSessionHas('status', 'user-deletion-requested');

    expect(UserDeletion::query()->where('user_id', $person->id)->count())->toBe(1);
});

/*
 * Ett fältfel förbrukar ingenting — inte heller en återställningskod.
 * `ensureWarningsConfirmed()` prövas därför FÖRE `authenticate()`: annars
 * hade TwoFactorChallenge::verify() förbrukat koden innan fältfelet på
 * `confirm_warnings` ens hann uppstå, och personen hade stått utan den kod
 * hon just använde. Provet använder samma kod två gånger: första gången utan
 * rutan (fältfel, koden kvar), andra gången med rutan (begäran går igenom).
 */
it('förbrukar inte en återställningskod när confirm_warnings saknas', function () {
    Notification::fake();

    [$person] = användareMedBekräftadTotp();
    $konto = raderingsytaEgetKonto($person);
    $container = raderingsytaContainer($konto);

    beviljaAccess($container, User::factory()->create(), 'read', 'managed');

    $återställningskod = RecoveryCodeBroker::generate($person)[0];

    actingAs($person);

    from('/settings/profile')
        ->post('/settings/delete-user', ['code' => $återställningskod])
        ->assertRedirect('/settings/profile')
        ->assertSessionHasErrors('confirm_warnings')
        ->assertSessionDoesntHaveErrors(['code']);

    // Ingen begäran och inget mejl: fältfelet kom före både koden och utskicket.
    expect(UserDeletion::query()->where('user_id', $person->id)->count())->toBe(0);

    Notification::assertNothingSent();

    // SAMMA kod, nu med rutan: den var aldrig förbrukad.
    from('/settings/profile')
        ->post('/settings/delete-user', [
            'code' => $återställningskod,
            'confirm_warnings' => true,
        ])
        ->assertRedirect('/settings/profile')
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'user-deletion-requested');

    expect(UserDeletion::query()->where('user_id', $person->id)->count())->toBe(1);
});

/*
 * Klart när: begäran kräver `confirm_warnings` när det finns upplysningar —
 * och klarar sig utan när det inte finns några. Upplysningen är ingen spärr,
 * så ett fältfel är hela hindret: ingen rad skrivs och inget mejl skickas.
 */
it('kräver confirm_warnings när det finns upplysningar, och skickar inget mejl', function () {
    Notification::fake();

    $person = User::factory()->create();
    $konto = raderingsytaEgetKonto($person);
    $container = raderingsytaContainer($konto);

    beviljaAccess($container, User::factory()->create(), 'read', 'managed');

    actingAs($person);

    from('/settings/profile')
        ->post('/settings/delete-user', [])
        ->assertRedirect('/settings/profile')
        ->assertSessionHasErrors('confirm_warnings');

    // Ingen begäran skriven och inget mejl skickat: rutan är ett samtycke,
    // och utan den går begäran inte igenom.
    expect(UserDeletion::query()->where('user_id', $person->id)->count())->toBe(0)
        ->and(User::query()->whereKey($person->id)->exists())->toBeTrue();

    Notification::assertNothingSent();
});

it('tar emot begäran när upplysningen har bekräftats', function () {
    Notification::fake();

    $person = User::factory()->create();
    $konto = raderingsytaEgetKonto($person);
    $container = raderingsytaContainer($konto);

    beviljaAccess($container, User::factory()->create(), 'read', 'managed');

    actingAs($person);

    raderingsytaBegär($person, ['confirm_warnings' => true]);

    expect(UserDeletion::query()->where('user_id', $person->id)->count())->toBe(1);
});

it('kräver ingen bekräftelse när det inte finns upplysningar', function () {
    Notification::fake();

    $person = User::factory()->create();
    raderingsytaDelatKonto($person);

    actingAs($person);

    // Ingen `confirm_warnings` i kroppen, och begäran går igenom ändå.
    raderingsytaBegär($person);

    expect(UserDeletion::query()->where('user_id', $person->id)->count())->toBe(1);
});

// --- Komponenten ----------------------------------------------------------

/*
 * Klart när: säkerhetssidan visar listan och spärrarna som förut, nu genom
 * UserDeletionSummary.vue. Provet läser filerna och inte en rendering: det
 * som ska vara sant är att listorna ritas på ETT ställe och används av båda
 * ytorna, och det syns bara i källkoden.
 */
it('ritar listan och spärrarna med UserDeletionSummary', function () {
    $formulär = File::get(resource_path('js/components/UserDeletionForm.vue'));
    $bekräftelse = File::get(resource_path('js/pages/Settings/ConfirmUserDeletion.vue'));
    $sammanfattning = File::get(resource_path('js/components/UserDeletionSummary.vue'));

    expect($formulär)->toContain("import UserDeletionSummary from './UserDeletionSummary.vue'")
        ->and($formulär)->toContain('<UserDeletionSummary')
        // Spärrens rubrik och mening är formulärets egna: det är BEGÄRAN som
        // inte kan göras, och bekräftelsesidan säger samma sak om raderingen.
        ->and($formulär)->toContain('settings.security.deletion.blocked')
        // Upplysningarna går in i samma komponent och ritas i en egen ruta.
        ->and($formulär)->toContain(':warnings="props.warnings"')
        // Och den gemensamma komponenten används av båda ytorna.
        ->and($bekräftelse)->toContain("import UserDeletionSummary from '../../components/UserDeletionSummary.vue'")
        ->and($bekräftelse)->toContain('<UserDeletionSummary')
        ->and($bekräftelse)->toContain(':warnings="props.deletion.warnings"')
        // Klart när: spärren stänger av knappen på bekräftelsesidan. En
        // avstängd knapp hindrar ett klick men inte Enter i ett fält, och
        // därför vaktar submit() också — samma rader som i formuläret.
        ->and($bekräftelse)->toContain('const blocked = computed(() => props.deletion.blockers.length > 0)')
        ->and($bekräftelse)->toContain('const needsConfirmation = computed(() => hasWarnings.value && !form.confirm_warnings)')
        ->and($bekräftelse)->toContain(':disabled="blocked || needsConfirmation || form.processing"')
        ->and($bekräftelse)->toContain('if (blocked.value || needsConfirmation.value) {')
        ->and($bekräftelse)->toContain('v-model="form.confirm_warnings"');

    // Kontolistorna stod i sammanfattningen och är borta sedan M69 fynd
    // 2026-11-21: en person har exakt ett konto, så uppräkningen sade
    // ingenting. Kvar är spärren och upplysningen — TVÅ rutor, med var sin
    // `v-if`: en spärr säger att raderingen inte går, en upplysning vad den
    // får för följder.
    expect($sammanfattning)->not->toContain('settings.security.deletion.accounts_deleted_heading')
        ->and($sammanfattning)->not->toContain('settings.security.deletion.accounts_left_heading')
        ->and($sammanfattning)->not->toContain('settings.security.deletion.accounts_none')
        ->and($sammanfattning)->not->toContain('v-for="account in props.accounts')
        ->and($sammanfattning)->toContain('settings.security.deletion.warnings_heading')
        ->and($sammanfattning)->toContain('v-if="props.warnings.length > 0"')
        ->and($sammanfattning)->toContain('v-if="props.blockers.length > 0"')
        ->and($formulär)->not->toContain('accounts_deleted_heading')
        ->and($bekräftelse)->not->toContain('accounts_deleted_heading');
});

/*
 * Klart när: *Delete yourself* visar den nya texten och inga rubriker eller
 * listor över konton. Sista steget och mejlet säger samma sak — kontot och
 * allt i det raderas, och det som lagts i andras containrar stannar där
 * (M69 fynd 2026-11-21).
 */
it('säger vad som raderas i stället för att räkna upp konton', function () {
    $en = require lang_path('en/ui.php');

    expect($en['settings']['security']['deletion']['intro'])
        ->toBe('This deletes your Mimers account and everything stored in it. What you added to containers others share with you stays with them. We\'ll send you a confirmation by email — nothing is deleted until you confirm.');

    // Rubriknycklarna och den gemensamma tomtexten är borta ur katalogen —
    // ingenting läser dem längre.
    expect($en['settings']['security']['deletion'])->not->toHaveKey('accounts_deleted_heading')
        ->and($en['settings']['security']['deletion'])->not->toHaveKey('accounts_left_heading')
        ->and($en['settings']['security']['deletion'])->not->toHaveKey('accounts_none');

    // Sista steget säger samma sak som formuläret.
    expect($en['settings']['security']['deletion_link']['intro'])
        ->toContain('deletes your Mimers account and everything stored in it')
        ->toContain('What you added to containers others share with you stays with them');

    // Och raden i mejlet, ur notiser.php.
    $notiser = require lang_path('en/notiser.php');

    expect($notiser['user_deletion']['confirm']['line'])
        ->toContain('delete your Mimers account and everything stored in it')
        ->toContain('What you added to containers others share with you stays with them');
});

// --- Raden ---------------------------------------------------------------

it('lagrar aldrig tokenet i klartext', function () {
    Notification::fake();

    $person = User::factory()->create();
    raderingsytaEgetKonto($person);

    actingAs($person);

    $länk = raderingsytaBegär($person);

    $raw = basename($länk);

    $rad = UserDeletion::query()->where('user_id', $person->id)->sole();

    expect($rad->token_hash)->toBe(hash('sha256', $raw))
        ->and($rad->token_hash)->not->toBe($raw);

    // Ingen kolumn i raden bär klartexten. Hashen är det enda som finns.
    $värden = (array) DB::table('user_deletion')->where('id', $rad->id)->first();

    expect($värden)->not->toBeEmpty();

    foreach ($värden as $kolumn => $värde) {
        expect((string) $värde)->not->toContain($raw, "klartext-tokenet står i {$kolumn}");
    }
});

// --- Dokumentationen -----------------------------------------------------

it('har en rad för user_deletion i registerförteckningen', function () {
    $text = File::get(base_path('docs/Registerförteckning.md'));

    expect($text)->toMatch('/^\| Begärd personradering \| `user_deletion` \|/m');
});

// Issue 864 (M188): raderingen bor på Profil, inte på Säkerhet.
it('skickar inte personraderingens underlag till säkerhetssidan', function () {
    withoutVite();

    $person = User::factory()->create();
    raderingsytaEgetKonto($person);

    actingAs($person)
        ->get('/settings/security')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Settings/Security')
            ->missing('deletion'));
});

it('ritar profilsidans avsnitt i ordningen avatar, formulär, e-post, dashboardbild, dina data', function () {
    $vy = File::get(resource_path('js/pages/Settings/Profile.vue'));
    $mall = substr($vy, (int) strpos($vy, '<template>'));

    $positioner = array_map(fn (string $nal) => strpos($mall, $nal), [
        "t('settings.profile.avatar.heading')",
        '@submit.prevent="submit"',
        "t('settings.profile.region_heading')",
        "t('settings.profile.email')",
        '<EmailChangeForm',
        '<ProfileHeroSection',
        "t('settings.profile.data_heading')",
        '<AccountExportSection',
        '<UserDeletionForm',
    ]);

    expect($positioner)->each->not->toBeFalse()
        ->and($positioner)->toBe(collect($positioner)->sort()->values()->all());
});

it('visar e-postadressen och verifieringen bara i e-postavsnittet, efter profilformuläret', function () {
    $vy = File::get(resource_path('js/pages/Settings/Profile.vue'));
    $mall = substr($vy, (int) strpos($vy, '<template>'));

    $start = strpos($mall, '@submit.prevent="submit"');
    $slut = strpos($mall, '</form>', (int) $start);
    expect($start)->not->toBeFalse()->and($slut)->not->toBeFalse();

    foreach (['{{ props.email }}', "'settings.profile.email_verified'", "'settings.profile.email_unverified'"] as $nal) {
        expect(substr_count($mall, $nal))->toBe(1, "{$nal} ska stå exakt en gång")
            ->and(strpos($mall, $nal))->toBeGreaterThan($slut, "{$nal} ska stå efter profilformuläret");
    }

    $byte = File::get(resource_path('js/components/EmailChangeForm.vue'));
    $byteMall = substr($byte, (int) strpos($byte, '<template>'));
    expect($byteMall)->not->toContain('props.email')
        ->and($byteMall)->not->toContain('email_verified')
        ->and($byteMall)->not->toContain('email_unverified');
});
