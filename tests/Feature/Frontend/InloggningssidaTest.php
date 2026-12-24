<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 203 · Inloggningssidan i den nya formen, M24 § 203, se
 * resources/js/pages/Auth/Login.vue, lang/en/ui.php och
 * docs/Design/frontpage.png samt [[ADR-0050 Desktopdesignen]].
 *
 * **Det här är ett källkodsprov, inte ett sidprov.** Sidan ritar bara former:
 * att `/login` renderar Auth/Login prövas redan i
 * tests/Feature/Frontend/InloggningsvyerTest.php och SkalTest.php, och att
 * formuläret postar till rätt rutt och får tillbaka serverns svar prövas där.
 * Här prövas det som bara syns i källkoden — att layouten är två kolumner utan
 * AppLayout, att FlashMessage följer med, att fälten och deras beteende står
 * kvar, att länkarna pekar rätt, och att strängarna finns i `lang/en/ui.php`.
 *
 * **Kommentarerna rensas bort före varje kontroll**, precis som i
 * GenomgangTest, SprakTest och DesignsystemTest: filen är full av svensk prosa
 * som förklarar varför, och ett prov som letar efter `AppLayout` ska inte
 * fällas av en mening i ett docblock (eller nöjas av en).
 *
 * Hjälparna har prefixet `inloggning` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Källkoden med kommentarer borta. Samma tre slag som resten av sviten rensar:
 * blockkommentarer, HTML-kommentarer och radkommentarer.
 */
function inloggningUtanKommentarer(string $kod): string
{
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Login.vue och skalet den ritar i, som markup och utan kommentarer.
 *
 * Sedan issue 1671 bor vänsterkolumnen, bilden, FlashMessage och länkarna
 * under kortet i `components/AuthSplitLayout.vue`, delat med /register; Login.vue
 * bär kortets innehåll. Proven läser de två filerna som en källa — det är
 * sidan som användaren ser, oavsett var raden står.
 */
function inloggningskalla(): string
{
    return inloggningUtanKommentarer(
        File::get(resource_path('js/pages/Auth/Login.vue'))
        .File::get(resource_path('js/components/AuthSplitLayout.vue')),
    );
}

it('ritar inloggningen utan AppLayout och med FlashMessage', function () {
    // Beslut 1. Mockupen har varken sidopanel eller sidhuvud; sidan är en egen
    // helsida, och layouten hade ritat skalet runt den.
    $kod = inloggningskalla();

    expect(str_contains($kod, 'AppLayout'))->toBeFalse(
        'Login.vue ritar AppLayout — mockupen har varken sidopanel eller sidhuvud',
    );

    // Flashmeddelandet följer ändå med, samma komponent som AppLayout lägger i
    // innehållsytan: ett "status" ur sessionen ska inte tappas på vägen in.
    expect($kod)->toContain("import FlashMessage from './FlashMessage.vue'");
    expect($kod)->toContain("import AuthSplitLayout from '../../components/AuthSplitLayout.vue'");
    expect($kod)->toContain('<FlashMessage');
});

it('ritar vänsterhalvan bara från lg, utan foto och utan de fyra argumenten', function () {
    // M190 · ADR-0137 § 5. Vänsterhalvan är startsidans mörka yta med den tomma
    // kartan och två rader text; fotot och argumenten är borta.
    $kod = inloggningskalla();

    foreach ([
        'landing-page public-page',
        'hidden lg:flex lg:w-1/2',
        'landing-dark landing-hero',
        '<EmptyMap',
        'font-serif text-[56px]',
        'font-serif text-[26px]',
        'text-landing-sun',
        'bg-landing-pine',
        'bg-surface-muted',
        'max-w-[460px]',
    ] as $nål) {
        expect(str_contains($kod, $nål))->toBeTrue("{$nål} saknas i skalet");
    }

    foreach (['<img', 'bg-shell', 'auth.landing.features', 'auth.landing.heading', 'auth.landing.body', 'Math.random'] as $förbjuden) {
        expect(str_contains($kod, $förbjuden))->toBeFalse("{$förbjuden} står kvar i skalet");
    }
});

it('ritar länkarna till startsidan bara när landingEnabled är sann', function () {
    $kod = inloggningskalla();

    expect($kod)->toContain('page.props.landingEnabled')
        ->and(substr_count($kod, 'v-if="landingEnabled && showBack"'))->toBe(2)
        ->and($kod)->toContain("t('auth.shell.back')")
        ->and($kod)->toContain("t('auth.shell.back_short')");
});

it('har tagit bort inloggningsbilderna och nycklarna till dem', function () {
    expect(File::exists(public_path('images/login')))->toBeFalse();

    foreach (['heading', 'heading_accent', 'body', 'features'] as $nyckel) {
        foreach (['en', 'sv'] as $språk) {
            expect(trans("ui.auth.landing.{$nyckel}", [], $språk))->toBe("ui.auth.landing.{$nyckel}");
        }
    }
});

it('har ingen blå knapp eller länk i Login.vue och Register.vue', function () {
    foreach (['Login.vue', 'Register.vue'] as $fil) {
        $kod = inloggningUtanKommentarer(File::get(resource_path("js/pages/Auth/{$fil}")));

        expect(str_contains($kod, 'blue-700'))->toBeFalse("{$fil} har blue-700")
            ->and((str_contains($kod, 'bg-cta') && str_contains($kod, 'text-ink-on-cta')))->toBeTrue("{$fil} har ingen gul huvudknapp")
            ->and(str_contains($kod, 'rounded-full'))->toBeTrue()
            ->and(str_contains($kod, 'text-accent'))->toBeTrue();
    }
});

it('ritar den tomma kartan med en slot för första cirkeln', function () {
    $kod = File::get(resource_path('js/components/landing/EmptyMap.vue'));

    expect($kod)->toContain('aria-hidden="true"')
        ->and($kod)->toContain('name="first"')
        ->and($kod)->toContain('hero-ring-center')
        ->and($kod)->toContain('border-dashed')
        ->and($kod)->toContain('stroke-dasharray')
        ->and($kod)->toContain('length: 6');
});

it('lägger inbjudningskoden överst och obligatorisk eller sist och hopfälld', function () {
    $kod = inloggningUtanKommentarer(File::get(resource_path('js/pages/Auth/Register.vue')));

    expect($kod)->toContain('v-if="voucherFirst"')
        ->and($kod)->toContain('<details v-if="!voucherFirst"')
        ->and($kod)->toContain(':open="voucherOpen"')
        ->and($kod)->toContain("Boolean(form.errors.voucher_code) || form.voucher_code !== ''")
        ->and($kod)->toContain(':show-links="false"')
        ->and(strpos($kod, 'v-if="voucherFirst"'))->toBeLessThan((int) strpos($kod, 'name="name"'))
        ->and(strpos($kod, '<details'))->toBeGreaterThan((int) strpos($kod, 'name="password"'));
});

it('behåller formulärets fält och beteende', function () {
    // Beslut 3: fälten, deras autocomplete, kodfältet och fokusmekanismen står
    // oförändrade — bara klasserna byter skepnad.
    $kod = inloggningskalla();

    foreach ([
        'autocomplete="email webauthn"',
        'autocomplete="current-password"',
        'autocomplete="one-time-code"',
        'codeRequested',
        'focusFirstError',
    ] as $nål) {
        expect(str_contains($kod, $nål))->toBeTrue("{$nål} saknas i Login.vue");
    }
});

it('kodfältet får fokus när servern ber om koden', function () {
    // Issue 267 § Beslut 2. `focusFirstError` fokuserar felmeningen
    // (`#code-error`), men när servern ber om engångskoden är `errors.code`
    // en fråga och inte ett fel: markören ska hamna i inmatningen, annars
    // måste användaren klicka i fältet innan hon kan skriva. Felhanteraren
    // grenar därför på `errors.code` och fokuserar `#code`.
    $kod = inloggningskalla();

    // `errors.code` förekommer också i `codeRequested`-computed, så nålen
    // måste peka på själva grenen i felhanteraren och inte på strängen.
    expect(str_contains($kod, 'if (errors.code)'))->toBeTrue(
        'Login.vue grenar inte på errors.code i felhanteringen',
    );
    expect(str_contains($kod, "getElementById('code')"))->toBeTrue(
        'Login.vue fokuserar inte kodfältet när servern ber om koden',
    );
});

it('länkar glömt lösenord till magic link och registreringen', function () {
    // Beslut 3 och 4. *Glömt lösenordet?* är vägen in för den som tappat
    // lösenordet — det finns ingen återställning för en utloggad — och den
    // ersätter den separata magic link-länken under formuläret.
    $kod = inloggningskalla();

    expect($kod)->toContain('href="/login/magic-link"');
    expect($kod)->toContain('href="/register"');

    expect(str_contains($kod, 'auth.magic_link.link'))->toBeFalse(
        'Den separata magic link-länken står kvar — *Glömt lösenordet?* ersätter den (Beslut 4)',
    );
});

it('länkar till informationssidorna', function () {
    // Beslut 3: länkarna under kortet. Sidorna kommer med issue 202;
    // *Contact* kom med M89 — efter *Refund policy* och före *Help*.
    // *Refund policy* (M86) står direkt efter *Terms of use*.
    // *Subprocessors* togs bort ur raden i issue 1674 — /privacy länkar dit.
    $kod = inloggningskalla();

    foreach (['/about', '/privacy', '/terms', '/refund-policy', '/contact', '/help'] as $mål) {
        expect(str_contains($kod, "href=\"{$mål}\""))->toBeTrue("Login.vue länkar inte till {$mål}");
    }

    expect((int) strpos($kod, 'href="/terms"'))->toBeLessThan((int) strpos($kod, 'href="/refund-policy"'));
    expect((int) strpos($kod, 'href="/refund-policy"'))->toBeLessThan((int) strpos($kod, 'href="/contact"'));
    expect((int) strpos($kod, 'href="/contact"'))->toBeLessThan((int) strpos($kod, 'href="/help"'));

    expect(str_contains($kod, 'href="/subprocessors"'))->toBeFalse(
        'Subprocessors-länken står kvar under kortet — /privacy länkar dit (issue 1674)',
    );
});

it('har engelska strängar för den nya sidan', function () {
    // Beslut 5. `toBe` mot det exakta värdet bevisar både att nyckeln finns
    // (en saknad nyckel ger nyckeln själv tillbaka) och att ordet är rätt.
    expect(trans('ui.auth.login.heading', [], 'en'))->toBe('Welcome back');
    expect(trans('ui.auth.login.forgot', [], 'en'))->toBe('Forgot your password?');
    expect(trans('ui.auth.shell.login_heading', [], 'en'))->toBe('Welcome back.');
    expect(trans('ui.auth.shell.back', [], 'en'))->toBe('Back to the front page');
    expect(trans('ui.auth.shell.back_short', [], 'en'))->toBe('Back');
    expect(trans('ui.auth.shell.login_subheading', [], 'en'))->toBe('Everything is where you left it.');
    expect(trans('ui.auth.shell.register_heading', [], 'en'))->toBe('Start with one thing.');
    expect(trans('ui.auth.shell.register_subheading', [], 'en'))->toBe('The rest will follow.');
    expect(trans('ui.auth.register.heading', [], 'en'))->toBe('Create your free account');
    expect(trans('ui.auth.register.intro', [], 'en'))->toBe('Room for your first container, with reminders and export. No card needed.');
    expect(trans('ui.auth.register.voucher_toggle', [], 'en'))->toBe('I have an invite code');
    expect(trans('ui.auth.shell.back', [], 'sv'))->toBe('Till startsidan');
    expect(trans('ui.auth.shell.back_short', [], 'sv'))->toBe('Tillbaka');
    expect(trans('ui.auth.shell.login_heading', [], 'sv'))->toBe('Välkommen tillbaka.');
    expect(trans('ui.auth.shell.login_subheading', [], 'sv'))->toBe('Allt ligger där du lämnade det.');
    expect(trans('ui.auth.shell.register_heading', [], 'sv'))->toBe('Börja med en sak.');
    expect(trans('ui.auth.shell.register_subheading', [], 'sv'))->toBe('Resten kommer efter hand.');
    expect(trans('ui.auth.register.heading', [], 'sv'))->toBe('Skapa ditt gratiskonto');
    expect(trans('ui.auth.register.intro', [], 'sv'))->toBe('Plats för din första container, med påminnelser och export. Inget kort behövs.');
    expect(trans('ui.auth.register.voucher_toggle', [], 'sv'))->toBe('Jag har en inbjudningskod');
    expect(trans('ui.auth.landing.links.privacy', [], 'en'))->toBe('Privacy policy');
    expect(trans('ui.auth.landing.links.contact', [], 'en'))->toBe('Contact');
});

it('ritar registreringen i samma skal som inloggningen', function () {
    // Issue 1671. /register är en egen helsida i samma två kolumner som
    // /login: samma skal, utan AppLayout, och fälten kvar som de var.
    $register = inloggningUtanKommentarer(File::get(resource_path('js/pages/Auth/Register.vue')));
    $login = inloggningUtanKommentarer(File::get(resource_path('js/pages/Auth/Login.vue')));

    foreach (['Login.vue' => $login, 'Register.vue' => $register] as $fil => $kod) {
        expect(str_contains($kod, "import AuthSplitLayout from '../../components/AuthSplitLayout.vue'"))->toBeTrue(
            "{$fil} importerar inte det delade skalet",
        );
        expect(str_contains($kod, '<AuthSplitLayout'))->toBeTrue("{$fil} ritar inte det delade skalet");
        expect(str_contains($kod, 'AppLayout'))->toBeFalse("{$fil} ritar AppLayout");
    }

    foreach ([
        'name="voucher_code"',
        'name="name"',
        'name="email"',
        'name="password"',
        'autocomplete="new-password"',
    ] as $nål) {
        expect(str_contains($register, $nål))->toBeTrue("{$nål} saknas i Register.vue");
    }
});
