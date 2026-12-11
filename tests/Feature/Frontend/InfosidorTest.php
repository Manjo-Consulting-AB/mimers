<?php

// rott-pa-basen: omdöpta testfall (tre sidor blir fyra); /help-delen prövas i HjalpsidanTest, som är rött på basen.

use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * Issue 202 · Informationssidorna — /about, /privacy, /terms och
 * /subprocessors. /help ritas sedan M78 · issue 458 av Help.vue och prövas i
 * HjalpsidanTest.
 *
 * Fem adresser ritas av EN sida (resources/js/pages/Info.vue): rutten skickar
 * vilken sida det är i `page`-proppen och komponenten slår upp rubriken ur
 * `info.<sida>.title`. Filen prövar serverns halva av det kontraktet —
 * adressen, komponenten, proppen, ruttnamnen och att texterna finns.
 *
 * **Sedan M85 · issue 478 bär rutten också `body`.** Den kommer ur
 * `App\Support\InfoPage` och `lang/{locale}/pages/{sida}.md`. Alla fem har en
 * fil sedan M86: /about (issue 478), /privacy (issue 479), /subprocessors
 * (issue 480), /terms (issue 489) och /refund-policy. Innehållet i /abouts
 * body prövas i OmsidanTest, i /privacys i IntegritetspolicyTest, i
 * /subprocessors i UnderbitradenTest, i /terms i VillkorssidanTest och i
 * /refund-policy i AterbetalningspolicynTest.
 *
 * Att sidan ritas i AppLayout och inte bär en enda sträng själv prövas av
 * GenomgangTest och SprakTest, som läser varje fil under resources/js; att
 * rubriken faktiskt hamnar i <Head> och <h1> är komponentens halva och syns
 * inte här. Beskrivningen i <Head> prövas i UnderbitradenTest, som äger
 * `info.<sida>.description`.
 *
 * **Publika rutter.** Både en gäst och en inloggad ska nå dem, så de ligger
 * utanför både `auth` och `guest` (routes/web.php): en plats i någon av
 * grupperna hade skickat den ena parten vidare.
 *
 * **Bredden och storleken** (M86 · GitHub #1645) prövas i källkoden: `body`
 * ritas i `max-w-5xl` i stället för `max-w-prose`, och modifieraren
 * `help-content--wide` ger informationssidorna 16 px brödtext och en tabell
 * som bryter rader på skrivbordsbredd. Hjälpartiklarna, som delar
 * `help-content`, ska rita i `var(--text-body)` som förut.
 */

it('renderar Info för var och en av de åtta sidorna för en gäst', function (string $sida) {
    withoutVite();

    $svar = get('/'.$sida)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Info')
            ->where('page', $sida)
        );

    expect((string) $svar->inertiaProps()['body'])->not->toBe('');
})->with(['about', 'privacy', 'terms', 'subprocessors', 'dpa', 'security', 'refund-policy', 'use-cases']);

it('renderar Info också för en inloggad användare', function () {
    withoutVite();

    actingAs(User::factory()->create())
        ->get('/about')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Info')
            ->where('page', 'about')
        );
});

it('renderar /use-cases med ingressen och de sex ankarna i ordning', function () {
    withoutVite();

    $svar = get('/use-cases')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Info')
            ->where('page', 'use-cases')
        );

    $body = (string) $svar->inertiaProps()['body'];

    $position = -1;

    foreach (['recipes', 'pets', 'network', 'finances', 'travel', 'studies'] as $ankare) {
        $nu = strpos($body, 'id="'.$ankare.'"');

        expect($nu)->toBeInt("body saknar id=\"{$ankare}\"");

        $nu = (int) $nu;

        expect($nu)->toBeGreaterThan($position, "ankaret #{$ankare} står före det förra");

        $position = $nu;
    }

    $beskrivning = (string) trans('ui.info.use-cases.description', [], 'en');

    expect($beskrivning)->not->toBe('')
        ->and($beskrivning)->not->toBe('ui.info.use-cases.description');
});

it('har en titel för varje sida och en platshållartext', function () {
    $titlar = [
        'about' => 'About Mimers',
        'privacy' => 'Privacy policy',
        'terms' => 'Terms of use',
        'subprocessors' => 'Subprocessors',
        'dpa' => 'Data Processing Agreement',
        'security' => 'Security',
        'refund-policy' => 'Refund policy',
        'use-cases' => 'Use cases',
        'help' => 'Help',
    ];

    foreach ($titlar as $sida => $titel) {
        expect(trans("ui.info.{$sida}.title", [], 'en'))->toBe($titel);
    }

    expect(trans('ui.info.placeholder', [], 'en'))->toBe('This page is coming soon.');
});

it('namnger rutterna info.about, info.privacy, info.terms, info.subprocessors, info.dpa, info.security, info.refund-policy, info.use-cases och info.help', function () {
    foreach (['about', 'privacy', 'terms', 'subprocessors', 'dpa', 'security', 'refund-policy', 'use-cases', 'help'] as $sida) {
        expect(route('info.'.$sida, [], false))->toBe('/'.$sida);
    }
});

/**
 * Källkoden för en fil under resources/, utan kommentarer — så att en
 * förklaring i ett docblock inte kan få ett prov att tro att koden gör något.
 */
function infosidorKalla(string $sokvag): string
{
    $kod = File::get(resource_path($sokvag));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);

    return (string) preg_replace('#<!--.*?-->#s', '', $kod);
}

it('ritar body i en bred spalt med help-content--wide i Info.vue', function () {
    $kod = infosidorKalla('js/pages/Info.vue');

    // 65 tecken räckte till löptext men inte till underbiträdestabellens fyra
    // kolumner (M86 · GitHub #1645); behållaren är max-w-5xl i stället.
    expect($kod)->not->toContain('max-w-prose');

    preg_match('/<div\b[^>]*v-html="body"[^>]*>/s', $kod, $tagg);

    $ruta = $tagg[0] ?? '';

    expect($ruta)->not->toBe('', 'Info.vue ritar ingen behållare för body');

    foreach (['help-content', 'help-content--wide', 'max-w-5xl', 'mx-auto', 'text-left'] as $klass) {
        expect($ruta)->toMatch(
            '/class="[^"]*\b'.preg_quote($klass, '/').'\b[^"]*"/',
            "body-behållaren saknar {$klass}",
        );
    }
});

it('ger informationssidorna 16 px brödtext utan att ändra hjälpartiklarna', function () {
    $css = infosidorKalla('css/app.css');

    // Modifieraren lyfter brödtexten ett steg: 1rem = 16 px, samma som
    // Tailwinds text-base. Rubrikerna står i em och följer med.
    expect($css)->toMatch('/\.help-content--wide\s*\{[^}]*font-size:\s*(?:1rem|16px)\s*;/');

    // Den delade regeln står kvar: hjälpartiklarna ritar i var(--text-body).
    expect($css)->toMatch('/\.item-notes-content,\s*\.help-content\s*\{[^}]*font-size:\s*var\(--text-body\)/');

    // Bara Info.vue sätter modifieraren — Article.vue och Category.vue ritar
    // sitt .help-content som förut.
    foreach (['js/pages/Help/Article.vue', 'js/pages/Help/Category.vue'] as $fil) {
        expect(infosidorKalla($fil))->not->toContain('help-content--wide');
    }
});

it('låter tabellen skrolla på mobilen och bryta rader på skrivbordet', function () {
    $css = infosidorKalla('css/app.css');

    // Den delade regeln står kvar: på smal skärm skrollar tabellen i sidled.
    expect($css)->toMatch('/\.item-notes-content table,\s*\.help-content table\s*\{[^}]*display:\s*block;[^}]*overflow-x:\s*auto/');

    // Cellerna bryter mellan ord — annars delar `overflow-wrap: anywhere`
    // *Provider* mitt i ordet på skrivbordsbredd (M86 · GitHub #1645).
    expect($css)->toMatch('/\.help-content--wide th,\s*\.help-content--wide td\s*\{[^}]*overflow-wrap:\s*normal/');

    // Modifieraren tar vanlig tabellayout över brytpunkten, så att cellerna
    // bryter rader och ingen kolumn klipps (M86 · GitHub #1645).
    expect($css)->toMatch('/@media\s*\(min-width:\s*48rem\)\s*\{\s*\.help-content--wide table\s*\{[^}]*display:\s*table;/');
});

it('har de nio avsnitten på /security och länkar dit från båda sidfötterna', function () {
    $md = File::get(lang_path('en/pages/security.md'));

    foreach ([
        'Encryption', 'Hosting and backups', 'Who can access your content', 'Your account', 'AI',
        'Vulnerabilities and patching', 'Reporting a vulnerability', 'Incidents', 'Subprocessors and DPA',
    ] as $rubrik) {
        expect($md)->toContain("\n## {$rubrik}\n");
    }

    // Issue 1920 (M104): passkeys under Your account, den publika nyckeln under Encryption.
    $konto = explode("\n## ", explode("\n## Your account\n", $md)[1])[0];
    $kryptering = explode("\n## ", explode("\n## Encryption\n", $md)[1])[0];
    expect(strtolower($konto))->toContain('passkey')->toContain('totp')->toContain('/settings/security');
    expect(strtolower($kryptering))->toContain('passkey')->toContain('public key')->toContain('private key');

    foreach (['js/components/AuthSplitLayout.vue', 'js/layouts/AppLayout.vue'] as $fil) {
        expect(infosidorKalla($fil))->toContain('href="/security"')->toContain('auth.landing.links.security');
    }
});

/*
 * Issue 1912 (M107) · Biträdesavtalet preciseras — sidorna säger samma sak
 * som ADR-0104 § 6, § 7 och § 13. Fraser som ska finnas och fraser som inte
 * får finnas, ett prov per sida.
 */
it('har dpa.md i linje med ADR-0104', function () {
    $md = File::get(lang_path('en/pages/dpa.md'));

    foreach ([
        'In a shared container, we do not decide who is the controller of the personal data in it.',
        'we follow the instructions of the account that owns the container',
        'It lasts until the data is deleted as described in section 9.',
        'as described on our [Security page](/security) in the version given by its date. The Security page forms part of this DPA.',
        'earlier versions are available on request',
        "not use the customer's personal data for our own purposes",
        'We do not engage that provider as a subprocessor.',
        'is covered by this DPA. The provider\'s further processing',
        'at most once a year, with at least 30 days\' notice',
        'a confirmed incident or reasonable indication of material non-compliance',
        'Content in a container owned by another account stays in that container (see section 1).',
        'up to 30 days',
        'if a backup is restored, the deletions are applied again',
        'including liability under Article 82',
    ] as $fras) {
        expect($md)->toContain($fras);
    }

    foreach (['lasts as long as the account exists', 'is not covered by this DPA', 'not a transfer by us'] as $fras) {
        expect($md)->not->toContain($fras);
    }
});

it('har privacy.md i linje med ADR-0104', function () {
    $md = File::get(lang_path('en/pages/privacy.md'));

    foreach ([
        'our subprocessors may not use it for that purpose either',
        'including whether the provider uses the information to train its models.',
        'reopened when it is used again',
        '- Content in containers you own is deleted.',
        'stays in those containers, without being linked to your account.',
        'Deleting your account does not delete content in containers owned by other accounts.',
    ] as $fras) {
        expect($md)->toContain($fras);
    }

    foreach (['we do not let anyone else do so', 'Content in shared containers may be affected'] as $fras) {
        expect($md)->not->toContain($fras);
    }
});

it('har terms.md i linje med ADR-0104', function () {
    $md = File::get(lang_path('en/pages/terms.md'));

    expect($md)
        ->toContain('is reopened when it is used again before it is deleted.')
        ->toContain('This includes liability and rights under the GDPR.');
});

it('har security.md i linje med ADR-0104', function () {
    $md = File::get(lang_path('en/pages/security.md'));

    expect($md)->toContain('The agent stays connected as long as it is used at least every 30 days');
    expect($md)->not->toContain('renewed for up to 30 days');
});

it('har subprocessors.md i linje med ADR-0104 och lämnar Paddle och Inleed orörda', function () {
    $md = File::get(lang_path('en/pages/subprocessors.md'));

    expect($md)
        ->toContain('Recipient details and the content of service and transactional emails')
        ->toContain('Filtering reduces, but cannot rule out, personal data in a report.')
        ->toContain('Paddle is the Merchant of Record for all orders and handles payments under its own terms.')
        ->toContain('| Inleed | Hosting and infrastructure | Application database, stored files and operational logs | Sweden and France (EU) |');
});

it('daterar bara de sidor som ändrats den 30 november 2026', function () {
    foreach (['dpa', 'privacy', 'terms', 'subprocessors'] as $sida) {
        expect(File::get(lang_path("en/pages/{$sida}.md")))->toStartWith('**Last updated: 30 November 2026**');
    }

    expect(File::get(lang_path('en/pages/refund-policy.md')))->not->toStartWith('**Last updated: 30 November 2026**');
});

it('har rättat security.md den 30 november 2026', function () {
    $md = File::get(lang_path('en/pages/security.md'));

    expect($md)->toStartWith('**Last updated: 30 November 2026**');
    expect($md)->toContain('[data processing agreement](https://inleed.se/bitradesavtal.pdf)');
    expect($md)->toContain('report you to the authorities');
    expect($md)->not->toContain('report you to the police');
    expect($md)->toContain('backed up every night');
    expect($md)->not->toContain('The database is backed up daily and the files weekly');
});
