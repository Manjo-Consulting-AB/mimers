<?php

use App\Actions\Auth\CreatesUserWithPersonalAccount;
use App\Models\Account;
use App\Models\User;
use App\Notifications\EstateExportReadyNotification;
use App\Notifications\MagicLinkNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/*
 * Issue 2692 · Svenskan släpps till alla, se [[ADR-0133 Svenska som andra
 * språk]] § 8. Språkvalet i profilen prövas i SvenskanTest, registreringen
 * från `/sv` i VagenInSvenskaTest.
 */

/** En användare med eget personkonto, båda på `$locale`. */
function slappetAnvandare(string $epost, ?string $locale = 'sv_SE', string $typ = 'personal'): User
{
    $anvandare = User::factory()->create(['email' => $epost, 'locale' => $locale]);
    Account::factory()->create(['type' => $typ, 'locale' => 'sv_SE'])
        ->users()->attach($anvandare, ['role' => 'owner']);

    return $anvandare;
}

/** Kör migreringen på nytt med `SWEDISH_TESTERS` satt till $lista. */
function slappetMigrera(string $lista): void
{
    $fore = [$_ENV['SWEDISH_TESTERS'] ?? null, $_SERVER['SWEDISH_TESTERS'] ?? null];
    $_ENV['SWEDISH_TESTERS'] = $_SERVER['SWEDISH_TESTERS'] = $lista;

    try {
        (require database_path('migrations/2026_12_29_000000_move_unchosen_swedish_locale_to_english.php'))->up();
    } finally {
        [$env, $server] = $fore;
        unset($_ENV['SWEDISH_TESTERS'], $_SERVER['SWEDISH_TESTERS']);

        if ($env !== null) {
            $_ENV['SWEDISH_TESTERS'] = $env;
        }

        if ($server !== null) {
            $_SERVER['SWEDISH_TESTERS'] = $server;
        }
    }
}

/** @return array{0: ?string, 1: string} användarens och kontots locale */
function slappetSprak(User $anvandare): array
{
    $anvandare = $anvandare->fresh();

    return [$anvandare->locale, $anvandare->accounts()->firstOrFail()->locale];
}

it('flyttar sv_SE till en_GB och låter testarna och deras personkonton vara', function () {
    $testare = slappetAnvandare('Testare@Example.com');
    $annan = slappetAnvandare('annan@example.com');
    $utanVal = slappetAnvandare('utanval@example.com', null);
    $organisation = Account::factory()->organisation()->create(['locale' => 'sv_SE']);
    $organisation->users()->attach($testare, ['role' => 'owner']);

    slappetMigrera(' testare@EXAMPLE.com , ');

    expect(slappetSprak($testare))->toBe(['sv_SE', 'sv_SE'])
        ->and(slappetSprak($annan))->toBe(['en_GB', 'en_GB'])
        ->and(slappetSprak($utanVal))->toBe([null, 'en_GB'])
        ->and($organisation->fresh()->locale)->toBe('en_GB');
});

it('flyttar alla när listan är tom', function () {
    $anvandare = slappetAnvandare('testare@example.com');

    slappetMigrera('');

    expect(slappetSprak($anvandare))->toBe(['en_GB', 'en_GB'])
        ->and(DB::table('user')->where('locale', 'sv_SE')->count())->toBe(0);
});

it('ger ett nytt konto en_GB', function () {
    app(CreatesUserWithPersonalAccount::class)
        ->handle('Ny Person', 'ny2@example.com', 'ett-langt-losenord-2026', null);

    $anvandare = User::query()->where('email', 'ny2@example.com')->firstOrFail();

    expect($anvandare->accounts()->firstOrFail()->locale)->toBe('en_GB')
        ->and($anvandare->preferredLocale())->toBe('en');
});

it('har båda språken i mejlet om dödsboets export till en adress utan konto', function () {
    App::setLocale('en');
    $adress = (new AnonymousNotifiable)->route('mail', 'dodsbo@example.com');

    $html = (string) (new EstateExportReadyNotification('https://example.com/exports/abc'))->toMail($adress)->render();

    expect($html)->toContain('Hello!', 'Hej!')
        ->and(strpos($html, 'Hello!'))->toBeLessThan(strpos($html, 'Hej!'));
});

it('har båda språken i ett mejl med en engångslänk för vem som helst', function () {
    App::setLocale('en');
    $anvandare = slappetAnvandare('vem-som-helst@example.com', 'en_GB');

    $mejl = (new MagicLinkNotification('https://example.com/x/abc'))->toMail($anvandare);

    expect($mejl->markdown)->toBe('mail.bilingual')
        ->and((string) $mejl->render())->toContain('Hello!', 'Hej!');
});

it('läser SWEDISH_TESTERS bara i migreringen', function () {
    $filer = [];

    foreach (['app', 'bootstrap', 'config', 'database', 'resources', 'routes'] as $mapp) {
        foreach (File::allFiles(base_path($mapp)) as $fil) {
            if (preg_match('/SWEDISH_TESTERS|swedish_testers|allowsSwedish/', $fil->getContents()) === 1) {
                $filer[] = $fil->getFilename();
            }
        }
    }

    expect($filer)->toBe(['2026_12_29_000000_move_unchosen_swedish_locale_to_english.php']);
});

// deploy.sh kör config:cache före migrate, och då läses .env aldrig in.
it('läser listan ur .env-filen när variabeln inte är inläst', function () {
    $testare = slappetAnvandare('testare@example.com');
    $mapp = sys_get_temp_dir().'/slappet-'.bin2hex(random_bytes(6));
    mkdir($mapp);
    file_put_contents($mapp.'/.env', "SWEDISH_TESTERS=testare@example.com\n");

    $fore = [app()->environmentPath(), app()->environmentFile(), $_ENV['SWEDISH_TESTERS'] ?? null, $_SERVER['SWEDISH_TESTERS'] ?? null, getenv('SWEDISH_TESTERS')];
    unset($_ENV['SWEDISH_TESTERS'], $_SERVER['SWEDISH_TESTERS']);
    putenv('SWEDISH_TESTERS');
    app()->useEnvironmentPath($mapp)->loadEnvironmentFrom('.env');

    try {
        (require database_path('migrations/2026_12_29_000000_move_unchosen_swedish_locale_to_english.php'))->up();
    } finally {
        [$sokvag, $fil, $env, $server, $put] = $fore;
        app()->useEnvironmentPath($sokvag)->loadEnvironmentFrom($fil);

        if ($env !== null) {
            $_ENV['SWEDISH_TESTERS'] = $env;
        }

        if ($server !== null) {
            $_SERVER['SWEDISH_TESTERS'] = $server;
        }

        if ($put !== false) {
            putenv('SWEDISH_TESTERS='.$put);
        }

        unlink($mapp.'/.env');
        rmdir($mapp);
    }

    expect(slappetSprak($testare))->toBe(['sv_SE', 'sv_SE']);
});
