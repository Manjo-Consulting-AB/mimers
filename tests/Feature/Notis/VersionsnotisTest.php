<?php

use App\Console\Commands\ChangelogAnnounce;
use App\Models\Account;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\Changelog\ChangelogLibrary;
use App\Support\Notification\NotificationPreferences;
use App\Support\Notification\NotificationTarget;

use function Pest\Laravel\artisan;

/*
 * `release.published` och `changelog:announce`, se [[ADR-0106
 * Ändringsloggen]] § Tillägg 2026-11-30. Bara i appen, ett steg efter
 * `artisan up` i deploy.sh.
 */

function versionsnotisBibliotek(string $version): void
{
    $rot = sys_get_temp_dir().'/mimers-versionsnotis-'.bin2hex(random_bytes(6));
    mkdir($rot, 0777, true);
    file_put_contents($rot.'/v1.2.3.md', "---\nversion: v1.2.3\ndate: 2026-11-30\ntitle: \"Something new\"\n---\n\nSomething new.\n");

    app()->instance(ChangelogLibrary::class, new ChangelogLibrary($rot));
    config(['app.version' => $version]);
}

function versionsnotisAnvandare(string $status = 'active', bool $verifierad = true): User
{
    $account = Account::factory()->create(['status' => $status]);
    $user = User::factory()->create(['email_verified_at' => $verifierad ? now() : null]);
    $account->users()->attach($user, ['role' => 'owner']);

    return $user;
}

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/mimers-versionsnotis-*') ?: [] as $katalog) {
        exec('rm -rf '.escapeshellarg($katalog));
    }
});

it('skapar en notis i appen per aktiv användare när versionen har en post', function () {
    versionsnotisBibliotek('v1.2.3');
    $a = versionsnotisAnvandare();
    $b = versionsnotisAnvandare();

    artisan('changelog:announce')->expectsOutputToContain('2 new notifications')->assertExitCode(0);

    expect(Notification::query()->where('type', 'release.published')->count())->toBe(2);

    $notis = Notification::query()->where('user_id', $a->id)->firstOrFail();
    expect($notis->payload)->toBe(['version' => 'v1.2.3'])
        ->and($notis->container_id)->toBeNull()
        ->and($notis->subject_type)->toBeNull()
        ->and($notis->account_id)->toBe($a->accounts()->first()->id)
        ->and($notis->dedupe_key)->toBe('release.published:v1.2.3:'.$a->ulid)
        ->and($notis->deliveries()->pluck('channel')->all())->toBe(['in_app']);
});

it('skapar ingenting när versionen saknar en post', function () {
    versionsnotisBibliotek('dev');
    versionsnotisAnvandare();

    artisan('changelog:announce')->assertExitCode(0);

    expect(Notification::query()->count())->toBe(0);

    config(['app.version' => 'v9.9.9']);
    artisan('changelog:announce')->assertExitCode(0);

    expect(Notification::query()->count())->toBe(0);
});

it('skapar ingenting för en tyst version', function () {
    $rot = sys_get_temp_dir().'/mimers-versionsnotis-'.bin2hex(random_bytes(6));
    mkdir($rot, 0777, true);
    file_put_contents($rot.'/v1.2.3.md', "---\nversion: v1.2.3\ndate: 2026-11-30\nquiet: true\n---\n");
    app()->instance(ChangelogLibrary::class, new ChangelogLibrary($rot));
    config(['app.version' => 'v1.2.3']);
    versionsnotisAnvandare();

    // Biblioteket lämnar den tysta posten ifrån sig; kommandot prövar `title`.
    expect(app(ChangelogLibrary::class)->entries())->toHaveCount(1);

    artisan('changelog:announce')->assertExitCode(0);

    expect(Notification::query()->count())->toBe(0);
});

it('hoppar över overifierade och användare utan aktivt konto', function () {
    versionsnotisBibliotek('v1.2.3');
    versionsnotisAnvandare(verifierad: false);
    versionsnotisAnvandare('read_only');
    versionsnotisAnvandare('closed');
    $aktiv = versionsnotisAnvandare();

    artisan('changelog:announce')->assertExitCode(0);

    expect(Notification::query()->pluck('user_id')->all())->toBe([$aktiv->id]);
});

it('väljer det första aktiva kontot med lägst id', function () {
    versionsnotisBibliotek('v1.2.3');
    $user = User::factory()->create(['email_verified_at' => now()]);
    $stangt = Account::factory()->create(['status' => 'closed']);
    $forsta = Account::factory()->create(['status' => 'active']);
    $andra = Account::factory()->create(['status' => 'active']);
    $andra->users()->attach($user, ['role' => 'owner']);
    $stangt->users()->attach($user, ['role' => 'owner']);
    $forsta->users()->attach($user, ['role' => 'owner']);

    artisan('changelog:announce')->assertExitCode(0);

    expect(Notification::query()->firstOrFail()->account_id)->toBe($forsta->id);
});

it('ger ingen leveransrad åt den som stängt av typen', function () {
    versionsnotisBibliotek('v1.2.3');
    $user = versionsnotisAnvandare();
    NotificationPreference::factory()->create([
        'user_id' => $user->id,
        'type' => 'release.published',
        'channel' => NotificationDelivery::CHANNEL_IN_APP,
        'enabled' => false,
        'digest' => false,
    ]);

    artisan('changelog:announce')->assertExitCode(0);

    expect(NotificationDelivery::query()->count())->toBe(0);
});

it('ger inga dubbletter när kommandot körs två gånger', function () {
    versionsnotisBibliotek('v1.2.3');
    versionsnotisAnvandare();

    artisan('changelog:announce')->assertExitCode(0);
    artisan('changelog:announce')->expectsOutputToContain('0 new notifications')->assertExitCode(0);

    expect(Notification::query()->count())->toBe(1)
        ->and(NotificationDelivery::query()->count())->toBe(1);
});

it('skapar aldrig en mejlleverans, inte ens med en sparad mejlrad', function () {
    versionsnotisBibliotek('v1.2.3');
    $user = versionsnotisAnvandare();
    NotificationPreference::factory()->create([
        'user_id' => $user->id,
        'type' => 'release.published',
        'channel' => NotificationDelivery::CHANNEL_EMAIL,
        'enabled' => true,
        'digest' => false,
    ]);

    artisan('changelog:announce')->assertExitCode(0);

    expect(NotificationDelivery::query()->where('channel', 'email')->count())->toBe(0);
});

it('är påslagen i appen som förval och har en växel', function () {
    $preferenser = app(NotificationPreferences::class);
    $user = User::factory()->create();

    expect($preferenser->isEnabled($user, 'release.published', 'in_app'))->toBeTrue()
        ->and($preferenser->isMandatoryInApp('release.published'))->toBeFalse()
        ->and($preferenser->inAppTypes())->toContain('release.published')
        ->and($preferenser->isEnabled($user, 'release.published', 'email'))->toBeFalse();
});

it('länkar till /changelog med versionen som fragment', function () {
    $user = versionsnotisAnvandare();
    $notis = Notification::factory()->create([
        'user_id' => $user->id,
        'type' => 'release.published',
        'payload' => ['version' => 'v1.2.3'],
    ]);

    expect(app(NotificationTarget::class)->for($notis))->toBe('/changelog#v1.2.3');
});

it('har klockans mening i frontendkoden och språkfilen', function () {
    $js = file_get_contents(resource_path('js/components/notificationPresentation.js'));

    expect($js)->toContain("case 'release.published'")
        ->and($js)->toContain("t('inbox.release.published', { version: payload.version })")
        ->and(trans('ui.inbox.release.published', ['version' => 'v1.2.3']))->toBe("Mimers v1.2.3 is out. See what's new.");
});

it('har radens mening i språkfilen och skickar versionen till uppslaget', function () {
    expect(trans('ui.notifications.list.type.release.published', ['version' => 'v1.2.3']))
        ->toBe("Mimers v1.2.3 is out. See what's new.");

    $rad = file_get_contents(resource_path('js/components/NotificationRow.vue'));

    expect($rad)->toContain('version: payload.version');
});

it('är kommandot registrerat', function () {
    expect(class_exists(ChangelogAnnounce::class))->toBeTrue();
});
