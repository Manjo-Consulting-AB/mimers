<?php

use App\Models\Account;
use App\Models\FamilyInvitation;
use App\Models\FamilyMember;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification as NotificationFacade;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * M177 · Pro+ Familj · issue 796 (familjesidan i inställningarna). Se
 * [[ADR-0128 Pro+ Familj]] § Beslut, resources/js/components/Settings/FamilySection.vue
 * (issue 862: familjen bor på plansidan) och App\Http\Controllers\Settings\FamilyController.
 *
 * Filen prövar sidan ovanpå backendflödena: vilket läge servern väljer,
 * vilka tal och rader varje läge får, och att vyn läsar dem ur propsen i
 * stället för att bära egna tal. Själva handlingarna prövas i
 * FamiljInbjudanTest och FamiljUttradeTest; här körs de en gång till genom
 * sidans rutter så att flödet "från sidan" hänger ihop.
 *
 * Hjälparna har prefixet familjvy — Pest delar namnrum över hela sviten.
 */

beforeEach(function () {
    withoutVite();
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto med en ägare och en prenumeration på $plan (tom sträng = ingen).
 *
 * @return array{0: Account, 1: User}
 */
function familjvyKonto(string $namn, string $plan = ''): array
{
    $konto = Account::factory()->create(['name' => $namn]);
    $anvandare = User::factory()->create(['name' => $namn.' ägare']);
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    if ($plan !== '') {
        Subscription::factory()
            ->for($konto, 'account')
            ->for(Plan::query()->where('code', $plan)->firstOrFail(), 'plan')
            ->create();
    }

    return [$konto, $anvandare];
}

/**
 * En medlem i $betalarens familj med eget konto, egen ägare och eventuellt
 * tak.
 *
 * @return array{0: Account, 1: User, 2: FamilyMember}
 */
function familjvyMedlem(Account $betalare, string $namn, string $epost, ?int $tak = null): array
{
    $konto = Account::factory()->create(['name' => $namn]);
    $anvandare = User::factory()->create(['name' => $namn.' person', 'email' => $epost]);
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    $rad = FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($konto, 'account')
        ->create(['storage_cap_bytes' => $tak]);

    return [$konto, $anvandare, $rad];
}

/**
 * Sätter kontots räknarrad.
 */
function familjvyRaknare(Account $konto, int $storage, int $metadata = 0): void
{
    UsageCounter::factory()->create([
        'account_id' => $konto->id,
        'storage_bytes' => $storage,
        'metadata_bytes' => $metadata,
        'container_count' => 0,
    ]);
}

/**
 * Plansidans `family`-prop.
 *
 * @return array<string, mixed>
 */
function familjvyProps(User $anvandare): array
{
    /** @var array{props: array<string, mixed>} $sida */
    $sida = actingAs($anvandare)->get('/settings/plan')->assertOk()->viewData('page');

    return $sida['props']['family'];
}

/**
 * Ett antal gigabyte i byte.
 */
function familjvyGb(int $antal): int
{
    return $antal * 1024 * 1024 * 1024;
}

it('skickar en utloggad besökare till inloggningen', function () {
    withoutVite();

    get('/settings/family')->assertRedirect('/login');
});

it('leder /settings/family vidare till familjeavsnittet på plansidan', function () {
    [$konto, $anvandare] = familjvyKonto('Mitt konto', 'pro_plus');

    actingAs($anvandare)
        ->get('/settings/family')
        ->assertRedirect(route('settings.plan', ['account' => $konto->ulid]).'#family');

    expect(route('settings.family', [], false))->toBe('/settings/family');
});

it('skickar family som null när ett annat konto än personkontot är valt', function () {
    [$betalare, $betalarUser] = familjvyKonto('Familjen', 'pro_plus');
    familjvyMedlem($betalare, 'Medlemmen', 'medlem@example.com');

    $annat = Account::factory()->create(['name' => 'Firman']);
    $annat->users()->attach($betalarUser, ['role' => 'owner']);

    $sida = actingAs($betalarUser)
        ->get('/settings/plan?account='.$annat->ulid)
        ->assertOk()
        ->viewData('page');

    expect($sida['props']['family'])->toBeNull();
});

it('visar en medlem aldrig andra medlemmars namn, e-post eller förbrukning', function () {
    [$betalare] = familjvyKonto('Familjen Svensson', 'pro_plus');
    [, $medlemUser] = familjvyMedlem($betalare, 'Medlem Ett', 'ett@example.com');
    [$annanKonto] = familjvyMedlem($betalare, 'Medlem Två', 'tva@example.com');
    familjvyRaknare($annanKonto, familjvyGb(3));

    $sida = actingAs($medlemUser)->get('/settings/plan')->assertOk()->viewData('page');

    $json = json_encode($sida['props'], JSON_THROW_ON_ERROR);

    expect($json)->not->toContain('Medlem Två')
        ->not->toContain('tva@example.com');
});

it('leder notisen och mejlet till familjeavsnittet', function () {
    expect(File::get(app_path('Support/Notification/NotificationTarget.php')))
        ->toContain("route('settings.plan', [], false).'#family'");
    expect(File::get(app_path('Mail/NotificationMail.php')))
        ->toContain("url('/settings/plan').'#family'");
});

it('lägger nedgraderingen i en details som är öppen bara när det finns skäl', function () {
    $vy = File::get(resource_path('js/pages/Settings/Plan.vue'));

    expect($vy)->toContain('<details')
        ->toContain(':open="Boolean(props.status.reason) || props.downgrade !== null"')
        ->toContain("<summary class=\"cursor-pointer text-lg font-semibold\">{{ t('plan.downgrade.heading') }}</summary>")
        ->toContain("t('family.member.payer_label')")
        ->toContain('<FamilySection');
});

/*
 * Klart när: `/settings/family` visar betalarens vy för en Pro+-betalare.
 */
it('visar betalarens vy med medlemmar, inbjudningar och potten', function () {
    Carbon::setTestNow('2026-12-19 12:00:00');

    [$betalare, $betalarUser] = familjvyKonto('Familjen Svensson', 'pro_plus');
    [$medlemsKonto, , $rad] = familjvyMedlem($betalare, 'Medlemmen', 'medlem@example.com', familjvyGb(5));

    familjvyRaknare($betalare, familjvyGb(2));
    familjvyRaknare($medlemsKonto, familjvyGb(5));

    $inbjudan = FamilyInvitation::factory()->create([
        'payer_account_id' => $betalare->id,
        'invited_by_user_id' => $betalarUser->id,
        'email' => 'ny@example.com',
        'storage_cap_bytes' => familjvyGb(1),
        'expires_at' => now()->addDays(14),
    ]);

    // En annan familjs förbrukning hör inte till den här potten.
    [$annan] = familjvyKonto('Annan familj', 'pro_plus');
    familjvyRaknare($annan, familjvyGb(10));

    $props = familjvyProps($betalarUser);

    expect($props['view'])->toBe('payer')
        ->and($props['limits']['family_members'])->toBe(4)
        ->and($props['limits']['storage_bytes'])->toBe(familjvyGb(50))
        ->and($props['members'])->toHaveCount(1)
        ->and($props['members'][0]['ulid'])->toBe($rad->ulid)
        ->and($props['members'][0]['name'])->toBe('Medlemmen')
        ->and($props['members'][0]['email'])->toBe('medlem@example.com')
        ->and($props['members'][0]['usedBytes'])->toBe(familjvyGb(5))
        ->and($props['members'][0]['usedLabel'])->toBe('5 GB')
        ->and($props['members'][0]['capBytes'])->toBe(familjvyGb(5))
        ->and($props['members'][0]['capLabel'])->toBe('5 GB')
        ->and($props['invitations'])->toHaveCount(1)
        ->and($props['invitations'][0]['ulid'])->toBe($inbjudan->ulid)
        ->and($props['invitations'][0]['email'])->toBe('ny@example.com')
        ->and($props['invitations'][0]['expiresAt'])->toStartWith('2027-01-02')
        ->and($props['invitations'][0]['capLabel'])->toBe('1 GB')
        ->and($props['pool']['usedBytes'])->toBe(familjvyGb(7))
        ->and($props['pool']['limitBytes'])->toBe(familjvyGb(50))
        ->and($props['pool']['usedLabel'])->toBe('7 GB')
        ->and($props['pool']['limitLabel'])->toBe('50 GB')
        ->and($props['pool']['percent'])->toBe(14)
        ->and($props['pool']['people'])->toHaveCount(2)
        ->and($props['pool']['people'][0]['name'])->toBe('Familjen Svensson')
        ->and($props['pool']['people'][0]['usedLabel'])->toBe('2 GB')
        ->and($props['pool']['people'][1]['name'])->toBe('Medlemmen')
        ->and($props['pool']['people'][1]['usedLabel'])->toBe('5 GB');

    expect(round(array_sum(array_column($props['pool']['people'], 'sharePercent')), 2))->toBe(100.0);

    // Takvalen formateras av servern och bär inget tal i vyn.
    expect(array_column($props['capOptions'], 'label'))
        ->toBe(['No limit', '1 GB', '5 GB', '10 GB', '25 GB'])
        ->and(array_column($props['capOptions'], 'value'))
        ->toBe([null, familjvyGb(1), familjvyGb(5), familjvyGb(10), familjvyGb(25)]);
});

/*
 * Klart när: `/settings/family` visar medlemmens vy för en medlem.
 */
it('visar medlemmens vy med betalare, pott och eget tak', function () {
    [$betalare] = familjvyKonto('Familjen Svensson', 'pro_plus');
    [$medlemsKonto, $medlemUser] = familjvyMedlem($betalare, 'Medlemmen', 'medlem@example.com', familjvyGb(10));

    familjvyRaknare($betalare, familjvyGb(2));
    familjvyRaknare($medlemsKonto, familjvyGb(3));

    $props = familjvyProps($medlemUser);

    expect($props['view'])->toBe('member')
        ->and($props['payer']['name'])->toBe('Familjen Svensson')
        ->and($props['pool']['usedBytes'])->toBe(familjvyGb(5))
        ->and($props['pool']['usedLabel'])->toBe('5 GB')
        ->and($props['pool']['limitLabel'])->toBe('50 GB')
        ->and($props['cap']['bytes'])->toBe(familjvyGb(10))
        ->and($props['cap']['label'])->toBe('10 GB')
        ->and($props['cap']['usedLabel'])->toBe('3 GB')
        ->and($props)->not->toHaveKey('members')
        ->and($props)->not->toHaveKey('invitations')
        ->and($props['pool'])->not->toHaveKey('people');
});

it('visar inget tak när medlemmen saknar ett', function () {
    [$betalare] = familjvyKonto('Familjen Svensson', 'pro_plus');
    [, $medlemUser] = familjvyMedlem($betalare, 'Medlemmen', 'medlem@example.com');

    expect(familjvyProps($medlemUser)['cap'])->toBeNull();
});

/*
 * Klart när: förklaringen med länk visas för Free och Pro.
 */
it('visar förklaringen och länken till planvyn för Free och Pro', function () {
    foreach (['', 'pro'] as $plan) {
        [, $anvandare] = familjvyKonto('Mitt konto', $plan);

        $props = familjvyProps($anvandare);

        expect($props['view'])->toBe('none')
            ->and($props['limits']['family_members'])->toBe(0)
            ->and($props)->not->toHaveKey('members')
            ->and($props)->not->toHaveKey('invitations')
            ->and($props)->not->toHaveKey('capOptions');
    }

    $vy = File::get(resource_path('js/components/Settings/FamilySection.vue'));

    expect($vy)->toContain("t('family.none.explanation')")
        ->not->toContain('href="/settings/plan"')
        ->not->toContain("t('family.none.link')");

    expect(Lang::get('ui.family.none.link', [], 'en'))->toBe('ui.family.none.link');
});

it('visar förklaringen för en medlem vars betalare inte längre har Pro+', function () {
    [$betalare] = familjvyKonto('Familjen Svensson', 'pro_plus');
    [, $medlemUser] = familjvyMedlem($betalare, 'Medlemmen', 'medlem@example.com');

    Subscription::query()->where('account_id', $betalare->id)->delete();

    expect(familjvyProps($medlemUser)['view'])->toBe('none');
});

/*
 * Klart när: betalaren kan bjuda in, ändra tak, ta bort och dra tillbaka från
 * sidan. Rutterna prövas här genom sidans flöde; den exakta valideringen och
 * behörigheten ägs av FamiljInbjudanTest.
 */
it('låter betalaren bjuda in, ändra tak, dra tillbaka och ta bort från sidan', function () {
    NotificationFacade::fake();

    [$betalare, $betalarUser] = familjvyKonto('Familjen', 'pro_plus');
    [, , $rad] = familjvyMedlem($betalare, 'Medlemmen', 'medlem@example.com');

    actingAs($betalarUser)
        ->post('/settings/family/invitations', [
            'email' => 'ny@example.com',
            'storage_cap_bytes' => familjvyGb(5),
        ])
        ->assertRedirectContains('/settings/plan?account=')
        ->assertSessionHas('status', 'family-invitation-sent');

    $props = familjvyProps($betalarUser);

    expect($props['invitations'])->toHaveCount(1)
        ->and($props['invitations'][0]['email'])->toBe('ny@example.com');

    actingAs($betalarUser)
        ->patch("/settings/family/members/{$rad->ulid}", ['storage_cap_bytes' => familjvyGb(1)])
        ->assertRedirectContains('/settings/plan?account=');

    expect(familjvyProps($betalarUser)['members'][0]['capBytes'])->toBe(familjvyGb(1));

    $inbjudan = FamilyInvitation::query()->sole();

    actingAs($betalarUser)
        ->delete("/settings/family/invitations/{$inbjudan->ulid}")
        ->assertRedirectContains('/settings/plan?account=');

    expect(familjvyProps($betalarUser)['invitations'])->toHaveCount(0);

    actingAs($betalarUser)
        ->delete("/settings/family/members/{$rad->ulid}")
        ->assertRedirectContains('/settings/plan?account=');

    expect(familjvyProps($betalarUser)['members'])->toHaveCount(0);

    $vy = File::get(resource_path('js/components/Settings/FamilySection.vue'));

    expect($vy)->toContain("inviteForm.post('/settings/family/invitations'")
        ->toContain('router.patch(`/settings/family/members/${member.ulid}`')
        ->toContain('router.delete(`/settings/family/members/${target.ulid}`')
        ->toContain('router.delete(`/settings/family/invitations/${invitation.ulid}`')
        ->toContain('<UiConfirmDialog')
        ->toContain("t('family.payer.remove_body')")
        ->toContain("t('family.payer.remove_heading'");
});

/*
 * Klart när: medlemmen kan lämna från sidan, efter en bekräftelse.
 */
it('låter medlemmen lämna från sidan efter en bekräftelse', function () {
    NotificationFacade::fake();

    [$betalare] = familjvyKonto('Familjen', 'pro_plus');
    [, $medlemUser] = familjvyMedlem($betalare, 'Medlemmen', 'medlem@example.com');

    $vy = File::get(resource_path('js/components/Settings/FamilySection.vue'));

    expect($vy)->toContain("router.delete('/settings/family/membership'")
        ->toContain("t('family.member.leave_heading')")
        ->toContain("t('family.member.leave_body')")
        ->toContain("t('family.member.leave_confirm')");

    actingAs($medlemUser)
        ->delete('/settings/family/membership')
        ->assertRedirectContains('/settings/plan?account=')
        ->assertSessionHas('status', 'family-membership-left');

    expect(familjvyProps($medlemUser)['view'])->toBe('none');
});

/*
 * Klart när: formuläret döljs vid fyra. Taket kommer ur planen och inte ur
 * vyn, så en ändrad plangräns ändrar svaret utan ny kod.
 */
it('döljer inbjudningsformuläret när taket är nått och läser taket ur planen', function () {
    [$betalare, $betalarUser] = familjvyKonto('Familjen', 'pro_plus');

    for ($i = 1; $i <= 4; $i++) {
        familjvyMedlem($betalare, "Medlem {$i}", "medlem{$i}@example.com");
    }

    $props = familjvyProps($betalarUser);

    expect($props['limits']['family_members'])->toBe(4)
        ->and(count($props['members']) + count($props['invitations']))
        ->toBe($props['limits']['family_members']);

    $vy = File::get(resource_path('js/components/Settings/FamilySection.vue'));

    expect($vy)->toContain('limits.value.family_members')
        ->toContain('const canInvite = computed(')
        ->toContain('v-if="canInvite"');

    expect($vy)->not->toMatch('/family_members\s*===?\s*4/');

    $plan = Plan::query()->where('code', 'pro_plus')->firstOrFail();
    $limits = $plan->limits;
    $limits['family_members'] = 2;
    $plan->update(['limits' => $limits]);

    expect(familjvyProps($betalarUser)['limits']['family_members'])->toBe(2);
});

/*
 * Klart när: länken finns bland inställningarna efter planvyn.
 */
it('har ingen rad för familjen i inställningslistan', function () {
    $lista = File::get(resource_path('js/layouts/settingsSections.js'));

    preg_match_all("/\{ key: '([a-z0-9_]+)', href: '([^']+)'/", $lista, $rader, PREG_SET_ORDER);

    expect(array_column($rader, 1))->not->toContain('family')
        ->and(array_column($rader, 2))->not->toContain('/settings/family');

    expect(Lang::get('ui.settings.nav.family', [], 'en'))->toBe('ui.settings.nav.family');
});

/*
 * Klart när: inga tal är hårdkodade i vyn, och sidan fungerar i 375 px bredd.
 * Formreglerna (inget skroll i sidled, 44 px-träffytor, etiketter och
 * brytpunkter) prövas också av GenomgangTest; här prövas just familjesidans
 * egna tal och dess textbrytning.
 */
it('skriver inga tal i vyn och är byggd för mobilbredden', function () {
    $vy = File::get(resource_path('js/components/Settings/FamilySection.vue'));

    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $vy);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);
    $kod = (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);

    // Gränserna och takvalen kommer ur servern.
    expect($kod)->toContain('limits.value.family_members')
        ->toContain('limits.storage_bytes')
        ->toContain('capOptions');

    expect($kod)->not->toContain('50 GB');
    expect($kod)->not->toContain('5368709120');
    expect($kod)->not->toMatch('/\b4\s*(\*|\+|-)?\s*1024/');

    // Pottens procent och varje persons andel räknas på servern.
    expect($kod)->toContain('pool.percent')
        ->toContain('person.sharePercent');

    // 375 px: inget skroll i sidled, och text som kan bli lång bryts.
    expect($kod)->not->toMatch('/overflow-x-(auto|scroll)/')
        ->toContain('break-all')
        ->toContain('break-words')
        ->toContain('min-w-0')
        ->toContain('sm:');
});
