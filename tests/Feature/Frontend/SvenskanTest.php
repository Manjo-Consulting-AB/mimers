<?php

use App\Models\Account;
use App\Models\User;
use App\Support\Notification\LocaleResolver;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 833 · Spärren, reserven och de första svenska texterna, se
 * [[ADR-0133 Svenska som andra språk]] § 2 till § 6.
 *
 * Filen har två delar. Den första prövar spärren (`SWEDISH_TESTERS`), reserven
 * och profilens språkval. Den andra prövar varje fil under lang/sv/ mot sin
 * engelska motsvarighet, och gäller varje översättning som läggs till senare.
 */

/**
 * En användare med svensk locale, och listan satt till de givna adresserna.
 *
 * @param  list<string>  $lista
 */
function svenskanAnvandare(array $lista = [], ?string $locale = 'sv_SE'): User
{
    config(['languages.swedish_testers' => $lista]);

    return User::factory()->create(['email' => 'Testare@Example.com', 'locale' => $locale]);
}

/**
 * Läser config/languages.php på nytt med `SWEDISH_TESTERS` satt till $varde.
 *
 * @return list<string>
 */
function svenskanLista(string $varde): array
{
    $fore = [$_ENV['SWEDISH_TESTERS'] ?? null, $_SERVER['SWEDISH_TESTERS'] ?? null];

    $_ENV['SWEDISH_TESTERS'] = $_SERVER['SWEDISH_TESTERS'] = $varde;

    try {
        return (require config_path('languages.php'))['swedish_testers'];
    } finally {
        [$env, $server] = $fore;

        if ($env === null) {
            unset($_ENV['SWEDISH_TESTERS']);
        } else {
            $_ENV['SWEDISH_TESTERS'] = $env;
        }

        if ($server === null) {
            unset($_SERVER['SWEDISH_TESTERS']);
        } else {
            $_SERVER['SWEDISH_TESTERS'] = $server;
        }
    }
}

/**
 * @return list<string>
 */
function svenskanPlatshallare(string $text): array
{
    preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $text, $traffar);

    $platshallare = array_values(array_unique($traffar[0]));
    sort($platshallare);

    return $platshallare;
}

/**
 * Felen i en svensk gren mot den engelska, ett per nyckel.
 *
 * @param  array<mixed>  $en
 * @param  array<mixed>  $sv
 * @return list<string>
 */
function svenskanFel(array $en, array $sv, string $prefix): array
{
    $fel = [];

    foreach ($sv as $nyckel => $varde) {
        $namn = "{$prefix}.{$nyckel}";

        if (! array_key_exists($nyckel, $en)) {
            $fel[] = "{$namn}: finns inte på engelska";
        } elseif (is_array($varde) !== is_array($en[$nyckel])) {
            $fel[] = "{$namn}: text på det ena språket och gren på det andra";
        } elseif (is_array($varde)) {
            $fel = [...$fel, ...svenskanFel($en[$nyckel], $varde, $namn)];
        } elseif (trim((string) $varde) === '') {
            $fel[] = "{$namn}: tomt värde";
        } elseif (svenskanPlatshallare((string) $varde) !== svenskanPlatshallare((string) $en[$nyckel])) {
            $fel[] = "{$namn}: andra platshållare än på engelska";
        }
    }

    foreach (array_keys(array_diff_key($en, $sv)) as $nyckel) {
        $fel[] = "{$prefix}.{$nyckel}: saknar svensk text";
    }

    return $fel;
}

/**
 * Sant när texten har ett av orden ADR-0133 § 2 väljer bort.
 */
function svenskanHarBortvaltOrd(string $text): bool
{
    // *PDF-pärm* är det enda tillåtna bruket av *pärm*.
    $text = (string) preg_replace('/PDF-pärm/iu', '', $text);

    return preg_match('/föräld(er|r)|barnobjekt|överordna|underordna|syskon|pärm/iu', $text) === 1;
}

/**
 * Varje sträng i en gren, med sin punktnyckel.
 *
 * @param  array<mixed>  $gren
 * @return array<string, string>
 */
function svenskanStrangar(array $gren, string $prefix): array
{
    $strangar = [];

    foreach ($gren as $nyckel => $varde) {
        $namn = "{$prefix}.{$nyckel}";

        $strangar = is_array($varde)
            ? [...$strangar, ...svenskanStrangar($varde, $namn)]
            : [...$strangar, $namn => (string) $varde];
    }

    return $strangar;
}

it('gör listan till trimmade adresser i gemener utan tomma poster', function () {
    expect(svenskanLista(' Testare@Example.com , ,annan@example.com,'))
        ->toBe(['testare@example.com', 'annan@example.com']);
    expect(svenskanLista(''))->toBe([]);
});

// vakt: tom lista ger engelska redan innan spärren fanns, och ska fortsätta göra det.
it('ger engelska överallt åt en svensk användare när listan är tom', function () {
    withoutVite();

    $anvandare = svenskanAnvandare([]);

    expect(app(LocaleResolver::class)->forUser($anvandare))->toBe('en');

    actingAs($anvandare)->get('/dashboard')
        ->assertSee('lang="en"', false)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('locale', 'en')
            ->where('translations.nav.dashboard', 'Dashboard')
        );
});

it('matchar aldrig en tom adress', function () {
    config(['languages.swedish_testers' => ['']]);

    $resolver = new LocaleResolver;

    expect($resolver->allowsSwedish(new User(['email' => ''])))->toBeFalse();
    expect($resolver->allowsSwedish(null))->toBeFalse();
});

it('ger svenska åt den som står på listan, oavsett versaler och blanksteg', function () {
    withoutVite();

    $anvandare = svenskanAnvandare(svenskanLista('  TESTARE@example.COM  '));

    expect((new LocaleResolver)->forUser($anvandare))->toBe('sv');

    actingAs($anvandare)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('locale', 'sv')
        ->where('translations.nav.dashboard', 'Start')
        ->where('translations.nav.trash', 'Papperskorg')
        ->where('translations.date.today', 'I dag')
    );
});

it('visar en text på engelska när den bara finns på engelska', function () {
    withoutVite();

    $anvandare = svenskanAnvandare(['testare@example.com']);

    // All text i ui.php har svenska, så provet lägger till en rad bara på
    // engelska. Katalogen läses in först, annars ersätter raden hela den.
    __('ui.nav.dashboard', [], 'en');
    app('translator')->addLines(['ui.prov.bara_engelska' => 'Only in English'], 'en');

    actingAs($anvandare)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('locale', 'sv')
        ->where('translations.nav.dashboard', 'Start')
        ->where('translations.prov.bara_engelska', 'Only in English')
    );
});

// vakt: ett eget val av engelska gav engelska redan innan spärren fanns.
it('ger engelska åt en användare på listan som har valt en_GB', function () {
    withoutVite();

    $anvandare = svenskanAnvandare(['testare@example.com'], 'en_GB');

    actingAs($anvandare)->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('locale', 'en')
        ->where('translations.nav.dashboard', 'Dashboard')
    );
});

it('erbjuder svenska i profilen bara åt den som står på listan', function (array $lista, ?string $locale, array $val, string $valt) {
    withoutVite();

    actingAs(svenskanAnvandare($lista, $locale))->get('/settings/profile')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('userLocales', $val)
            ->where('userLocale', $valt)
        );
})->with([
    'på listan' => [['testare@example.com'], 'sv_SE', ['sv_SE', 'en_GB'], 'sv_SE'],
    'på listan, har valt engelska' => [['testare@example.com'], 'en_GB', ['sv_SE', 'en_GB'], 'en_GB'],
    'inte på listan' => [[], 'sv_SE', ['en_GB'], 'en_GB'],
    'utan språk' => [[], null, ['en_GB'], 'en_GB'],
]);

it('ritar profilens språkväljare ur serverns val', function () {
    $profil = File::get(resource_path('js/pages/Settings/Profile.vue'));

    expect($profil)->toContain('v-for="locale in userLocales"');
    expect($profil)->not->toContain("['sv_SE', 'en_GB']");
});

it('har svenska filer som svarar mot de engelska', function () {
    expect(lang_path('sv/ui.php'))->toBeFile();

    $enUi = require lang_path('en/ui.php');
    $fel = [];

    foreach (File::allFiles(lang_path('sv')) as $fil) {
        $sokvag = str_replace('\\', '/', $fil->getRelativePathname());

        if (str_starts_with($sokvag, 'ui/')) {
            $namn = $fil->getFilenameWithoutExtension();

            if (! is_array($enUi[$namn] ?? null)) {
                $fel[] = "{$sokvag}: ingen förstanivånyckel i lang/en/ui.php heter så";

                continue;
            }

            $sv = require $fil->getPathname();
            $fel = [...$fel, ...svenskanFel($enUi[$namn], $sv, "ui.{$namn}")];
        } elseif ($sokvag === 'ui.php') {
            // Samlingsfilen är delvis tills allt är översatt: bara det som
            // står i den prövas, och helheten per fil i ui/ ovan.
            foreach (array_keys(require $fil->getPathname()) as $namn) {
                if (! File::exists(lang_path("sv/ui/{$namn}.php"))) {
                    $fel[] = "ui.{$namn}: ligger inte i en egen fil under lang/sv/ui/";
                }
            }
        } elseif (! File::exists(lang_path("en/{$sokvag}"))) {
            // Ramverkets grupper (validation, auth) har sin engelska i vendor.
            if (app('translation.loader')->load('en', $fil->getFilenameWithoutExtension()) === []) {
                $fel[] = "{$sokvag}: har ingen engelsk motsvarighet";
            }
        } elseif ($fil->getExtension() === 'php') {
            // Laddaren lägger appens engelska ovanpå ramverkets.
            $grupp = $fil->getFilenameWithoutExtension();
            $sv = require $fil->getPathname();
            $en = app('translation.loader')->load('en', $grupp);

            // Fältnamnen har engelskan inga rader för: den bygger dem ur
            // nyckeln. De prövas därför för sig nedan.
            if ($grupp === 'validation') {
                unset($en['attributes'], $sv['attributes']);
            }

            $fel = [...$fel, ...svenskanFel($en, $sv, $grupp)];
        }
    }

    expect($fel)->toBe([], implode("\n", $fel));
});

it('har en svensk text för varje regel i Laravels validation.php', function () {
    foreach (['notiser', 'export', 'auth', 'validation'] as $grupp) {
        expect(lang_path("sv/{$grupp}.php"))->toBeFile();
    }

    $ramverket = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
    $sv = require lang_path('sv/validation.php');
    $attribut = $sv['attributes'];
    unset($ramverket['attributes'], $sv['attributes']);

    $saknas = array_keys(array_diff_key(
        svenskanStrangar($ramverket, 'validation'),
        svenskanStrangar($sv, 'validation'),
    ));

    expect($saknas)->toBe([], implode("\n", $saknas))
        ->and(array_filter($attribut, fn (string $namn): bool => trim($namn) === ''))->toBe([]);
});

it('ger ett svenskt fel för ett tomt obligatoriskt fält', function () {
    $anvandare = svenskanAnvandare(['testare@example.com']);
    Account::factory()->create()->users()->attach($anvandare, ['role' => 'owner']);

    actingAs($anvandare)->post('/containers', ['name' => ''])
        ->assertSessionHasErrors(['name' => 'Fältet namn måste fyllas i.']);
});

it('använder inte orden som ADR-0133 valt bort', function () {
    expect(lang_path('sv/ui.php'))->toBeFile();

    $fel = [];
    $granskade = 0;

    foreach (File::allFiles(lang_path('sv')) as $fil) {
        $sokvag = str_replace('\\', '/', $fil->getRelativePathname());

        $strangar = match (true) {
            $sokvag === 'ui.php' => [],
            $fil->getExtension() === 'php' => svenskanStrangar(require $fil->getPathname(), $sokvag),
            default => [$sokvag => $fil->getContents()],
        };

        foreach ($strangar as $nyckel => $text) {
            $granskade++;

            if (svenskanHarBortvaltOrd($text)) {
                $fel[] = "{$nyckel}: {$text}";
            }
        }
    }

    expect($granskade)->toBeGreaterThan(20, 'provningen läste nästan inga strängar');
    expect($fel)->toBe([], implode("\n", $fel));
});

// vakt: prövar provets egen jämförelse mot påhittad data, som inte beror på koden.
it('fäller en extra nyckel, en saknad nyckel, en ändrad platshållare, fel typ och ett tomt värde', function (array $sv, string $fel) {
    $en = ['title' => 'Hello :name', 'menu' => ['open' => 'Open']];

    expect(svenskanFel($en, $sv, 'x'))->toBe([$fel]);
})->with([
    'extra nyckel' => [['title' => 'Hej :name', 'menu' => ['open' => 'Öppna', 'shut' => 'Stäng']], 'x.menu.shut: finns inte på engelska'],
    'saknad nyckel' => [['title' => 'Hej :name', 'menu' => []], 'x.menu.open: saknar svensk text'],
    'ändrad platshållare' => [['title' => 'Hej :namn', 'menu' => ['open' => 'Öppna']], 'x.title: andra platshållare än på engelska'],
    'fel typ' => [['title' => 'Hej :name', 'menu' => 'Meny'], 'x.menu: text på det ena språket och gren på det andra'],
    'tomt värde' => [['title' => 'Hej :name', 'menu' => ['open' => ' ']], 'x.menu.open: tomt värde'],
]);

// vakt: prövar provets egen ordlista mot påhittad data, som inte beror på koden.
it('känner igen de bortvalda orden men släpper igenom PDF-pärm', function () {
    foreach (['Förälder', 'Föräldraobjekt', 'Barnobjekt', 'Överordnat', 'underordnade', 'Syskon', 'Din pärm'] as $text) {
        expect(svenskanHarBortvaltOrd($text))->toBeTrue($text);
    }

    foreach (['Skapa PDF-pärmen', 'Ligger under Volvo V60', 'Spärren'] as $text) {
        expect(svenskanHarBortvaltOrd($text))->toBeFalse($text);
    }
});

/*
 * Issue 844 · Samma ord överallt. En kort engelsk text — ett ord i `common`
 * eller `nav`, en knapp, en rubrik eller en bricka — har samma svenska på
 * varje nyckel. Undantagen står här med de svenska former som får finnas.
 */
it('har samma svenska ord för samma korta engelska text', function () {
    $undantag = [
        // Kongruens: ordet rättar sig efter det som det beskriver.
        'Accepted' => ['Accepterad', 'Accepterat'], // inbjudan, ägarbyte
        'Active' => ['Aktiv', 'Aktiva'], // en container, flera uppgifter
        'Done' => ['Klar', 'Klara', 'Klart'], // knapp, flera uppgifter, tillfälle
        'Expired' => ['Utgången', 'Utgånget'], // inbjudan, ägarbyte
        'Leave it' => ['Låt den vara', 'Låt det vara'], // anmälan, ägarbyte
        'None' => ['Inga', 'Ingen'], // taggar, ikon
        'Open' => ['Öppet', 'Öppen'], // tillfälle, status
        'Overdue' => ['Försenad', 'Försenade'], // en uppgift, grupprubrik
        'Withdrawn' => ['Tillbakadragen', 'Tillbakadraget'], // inbjudan, ägarbyte
        // Engelskan har ett ord för två saker.
        'Add' => ['Lägg till', 'Lägga till'], // knapp, åtkomstnivå (ADR-0133)
        'Change' => ['Byt', 'Ändra'], // byta plats, ändra en kostnad
        'Container details' => ['Containerns detaljer', 'Om containern'], // rättighetsgrupp, panel
        'Decline' => ['Tacka nej', 'Avslå'], // inbjudan, begäran
        'Email' => ['E-post', 'Mejl'], // fält, registreringens steg (M190, ordagrant ur issuen)
        'Filter' => ['Filtrera', 'Filter'], // knapp, rubrik
        'Free' => ['Free', 'Gratis'], // plannamnet, priset
        'In progress' => ['Pågående', 'Pågår'], // flik och rubrik, raden
        'Income' => ['Intäkter', 'Intäkt'], // summa, en post
        'Link' => ['Länk', 'Koppla'], // i anteckningen, relationen
        'Note' => ['Anteckning', 'Obs'], // fält, rutan i hjälpen
        'Other' => ['Övrigt', 'Annat'], // grupp, slag av dokument
        'Paused' => ['Pausad', 'Vilande'], // ett schema eller en agent, en container (M191, ordagrant ur issuen)
        'Updated :date' => ['Uppdaterad :date', 'Ändrat :date'], // hjälpartikel, objekt
    ];

    $en = svenskanStrangar(require lang_path('en/ui.php'), 'ui');
    $sv = svenskanStrangar(require lang_path('sv/ui.php'), 'ui');
    $ord = [];

    foreach ($sv as $nyckel => $text) {
        $engelska = trim($en[$nyckel] ?? '');

        if ($engelska !== '' && count(explode(' ', $engelska)) <= 4) {
            $ord[$engelska][$text][] = $nyckel;
        }
    }

    $fel = [];

    foreach ($ord as $engelska => $former) {
        if (count($former) > 1 && array_diff(array_keys($former), $undantag[$engelska] ?? []) !== []) {
            $fel[] = "{$engelska}: ".json_encode($former, JSON_UNESCAPED_UNICODE);
        }
    }

    expect($ord)->toHaveKeys(['Save', 'Cancel', 'Delete'])
        ->and($fel)->toBe([], implode("\n", $fel));
});

it('har samma mening i mejlet och i notislistan', function () {
    $en = [
        ...svenskanStrangar(require lang_path('en/ui.php'), 'ui'),
        ...svenskanStrangar(require lang_path('en/notiser.php'), 'notiser'),
    ];
    $sv = [
        ...svenskanStrangar(require lang_path('sv/ui.php'), 'ui'),
        ...svenskanStrangar(require lang_path('sv/notiser.php'), 'notiser'),
    ];
    $mejl = [];

    foreach ($sv as $nyckel => $text) {
        if (str_starts_with($nyckel, 'notiser.')) {
            $mejl[$en[$nyckel]] = $text;
        }
    }

    $fel = [];
    $jamforda = 0;

    foreach ($sv as $nyckel => $text) {
        if (str_starts_with($nyckel, 'ui.notifications.') && isset($mejl[$en[$nyckel]]) && str_word_count($en[$nyckel]) > 4) {
            $jamforda++;

            if ($mejl[$en[$nyckel]] !== $text) {
                $fel[] = "{$nyckel}: {$text}";
            }
        }
    }

    expect($jamforda)->toBeGreaterThan(0)
        ->and($fel)->toBe([], implode("\n", $fel));
});
