<?php

use App\Support\Help\HelpLibrary;

/*
 * M190 · hjälpartikeln om att skaffa ett konto, [[ADR-0137 Vägen in]].
 *
 * Registreringen är öppen för alla. Artikeln säger det, och säger inte längre
 * att det krävs en kod eller en inbjudan.
 */

it('säger att vem som helst kan skapa ett konto, ordagrant på båda språken', function (string $sprak, string $text) {
    $artikel = (new HelpLibrary)->catalog($sprak)->article('how-do-i-get-an-account');

    expect($artikel?->locale)->toBe($sprak)
        ->and(trim((string) $artikel?->markdown))->toBe($text);
})->with([
    'engelska' => ['en', <<<'MD'
        Anyone can create an account. [Sign up](/register) with your email address and confirm it with the code we send you.

        Every account starts on Free. You can upgrade later under Settings → Plan.

        If you have an invite code, choose *I have an invite code* when you sign up.
        MD],
    'svenska' => ['sv', <<<'MD'
        Vem som helst kan skapa ett konto. [Registrera dig](/register) med din mejladress och bekräfta den med koden vi skickar.

        Alla konton börjar med Free. Du kan uppgradera senare under Inställningar → Plan.

        Har du en inbjudningskod väljer du *Jag har en inbjudningskod* när du registrerar dig.
        MD],
]);

it('säger inte att det krävs en kod eller en inbjudan för att skapa ett konto', function (string $sprak, array $fraser) {
    $text = (string) file_get_contents(lang_path("{$sprak}/help/articles/how-do-i-get-an-account.md"));

    foreach ($fraser as $fras) {
        expect($text)->not->toContain($fras);
    }
})->with([
    'engelska' => ['en', ['invited people only', 'you need an invite code', '](/contact)']],
    'svenska' => ['sv', ['öppet för inbjudna', 'behöver du en inbjudningskod', 'beta', 'anmäla intresse', '](/contact)']],
]);
