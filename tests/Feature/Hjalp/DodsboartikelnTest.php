<?php

use App\Support\Help\HelpLibrary;
use App\Support\Help\HelpValidator;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * M119 · issue 590 — hjälpen för anhöriga, [[ADR-0112 Konto efter dödsfall]]
 * § 7 och § 12, och [[ADR-0094 Hjälpcentret]].
 *
 * Artikeln för anhöriga ska gå att läsa utan att logga in. Rutten
 * /help/articles/{id} ligger utanför `auth` och `guest` (routes/web.php), och
 * provet här prövar just det: ingen `actingAs`, bara en gäst. Artikeln om
 * betrodda kontakter läggs bredvid och prövas på samma sätt.
 *
 * Att hela innehållet validerar körs också i HjalpinnehallTest.php. Provet
 * här upprepar det med de två artiklarna namngivna, så att `Klart när`-
 * punkten har ett eget prov även när fler artiklar tillkommer.
 */

it('läser artikeln för anhöriga utan att logga in', function () {
    withoutVite();

    get('/help/articles/what-happens-to-an-account-when-its-owner-dies')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Help/Article')
            ->where('article.id', 'what-happens-to-an-account-when-its-owner-dies')
            ->where('article.type', 'guide')
            ->where('category.id', 'account-and-security'));
});

it('läser artikeln om betrodda kontakter utan att logga in', function () {
    withoutVite();

    get('/help/articles/how-do-i-name-a-trusted-contact')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Help/Article')
            ->where('article.id', 'how-do-i-name-a-trusted-contact')
            ->where('article.type', 'guide')
            ->where('category.id', 'account-and-security'));
});

it('har de två artiklarna i katalogen och ett giltigt hjälpinnehåll', function () {
    $katalog = (new HelpLibrary)->catalog('en');

    expect($katalog->article('what-happens-to-an-account-when-its-owner-dies'))->not->toBeNull()
        ->and($katalog->article('how-do-i-name-a-trusted-contact'))->not->toBeNull();

    expect((new HelpValidator)->validate(lang_path()))->toBe([]);
});

it('förklarar vad en betrodd kontakt gör, hur ett dödsfall anmäls och vilka handlingar som godtas', function () {
    $artikel = (new HelpLibrary)->catalog('en')->article('what-happens-to-an-account-when-its-owner-dies');
    $text = (string) $artikel?->markdown;

    expect($text)->toContain('trusted contact')
        ->toContain('Death of an account holder')
        ->toContain('European Certificate of Succession')
        ->toContain('Grant of Probate')
        ->toContain('Letters Testamentary')
        ->toContain('court order');
});

it('beskriver omfång, behörighet, väntetid, påminnelser och att aktivitet stoppar verkställigheten', function () {
    $artikel = (new HelpLibrary)->catalog('en')->article('how-do-i-name-a-trusted-contact');
    $text = (string) $artikel?->markdown;

    expect($text)->toContain('inbox is never included')
        ->toContain('*Transfer*')
        ->toContain('*Read*')
        ->toContain('waiting period')
        ->toContain('every seventh day')
        ->toContain('used your account since the request');
});
