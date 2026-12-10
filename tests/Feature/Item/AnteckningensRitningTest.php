<?php

// rott-pa-basen: anteckningen länkar redan bara adresser; provet låser beteendet, koden ändras inte (issue 1741).

use App\Actions\Item\RenderItemNotes;

/*
 * M42 · issue 324 — anteckningens ritning, se [[ADR-0066 Itemets
 * anteckning]] § 2.
 *
 * Ritningen är den ENDA platsen användarens text blir HTML: klienten ritar
 * aldrig Markdown själv (ADR-0066 § 3), så saneringen måste bevisas här och
 * inte i en vue-fil. Tre egenskaper är lätta att tappa bort, och var och en
 * har ett eget test:
 *
 * 1. Markdown-formerna — rubriker, listor, länkar, kod och tabeller — ritas.
 * 2. HTML i texten ritas som TEXT, och en `javascript:`-adress blir ingen
 *    `href`.
 * 3. En extern länk öppnas i en ny flik med `rel="noopener noreferrer
 *    nofollow"`.
 */

it('ritar rubriker, listor, länkar, kod och tabeller', function () {
    $html = (new RenderItemNotes)->handle(<<<'MARKDOWN'
        # Rubrik

        - ett
        - två

        `kod`

        ```php
        echo 'hej';
        ```

        | a | b |
        |---|---|
        | 1 | 2 |

        [Extern](https://example.com)
        MARKDOWN);

    expect($html)->toContain('<h1>Rubrik</h1>');
    expect($html)->toContain('<ul>');
    expect($html)->toContain('<li>ett</li>');
    expect($html)->toContain('<code>kod</code>');
    expect($html)->toContain('<table>');
    expect($html)->toContain('<th>a</th>');
    expect($html)->toContain('<a ');
});

/*
 * `html_input: escape` är hela skillnaden mellan en ritning och ett XSS-hål:
 * anteckningen ritas med `v-html` i vyn (ADR-0066 § 3), så allt som servern
 * släpper igenom kör webbläsaren.
 */
it('ritar HTML i texten som text', function () {
    $html = (new RenderItemNotes)->handle("<script>alert('x')</script>\n\n<b>fet</b>");

    expect($html)->toContain('&lt;script&gt;');
    expect($html)->not->toContain('<script>');
    expect($html)->toContain('&lt;b&gt;');
    expect($html)->not->toContain('<b>');
});

/*
 * `allow_unsafe_links: false` gör att en `javascript:`-adress renderas som
 * text — ankaret får ingen `href` och går därför inte att klicka.
 */
it('gör en javascript-länk till text utan href', function () {
    $html = (new RenderItemNotes)->handle('[klicka](javascript:alert(1))');

    expect($html)->toContain('<a>klicka</a>');
    expect($html)->not->toContain('href');
    expect($html)->not->toContain('javascript:');
});

/*
 * `ExternalLinkExtension` sätter `target="_blank"` och alla tre `rel`-tokens.
 * Ordningen är bibliotekets, så testet prövar tokens och inte strängen —
 * det som betyder något är att ingen av dem saknas.
 */
it('öppnar en extern länk i en ny flik med noopener, noreferrer och nofollow', function () {
    $html = (new RenderItemNotes)->handle('[Extern](https://example.com/sida)');

    expect($html)->toContain('href="https://example.com/sida"');
    expect($html)->toContain('target="_blank"');

    foreach (['noopener', 'noreferrer', 'nofollow'] as $token) {
        expect($html)->toContain($token);
    }
});

it('ger null för en tom eller blank anteckning', function () {
    $action = new RenderItemNotes;

    expect($action->handle(null))->toBeNull();
    expect($action->handle(''))->toBeNull();
    expect($action->handle(" \n\t "))->toBeNull();
});

it('gör bara https:// och www.-adresser till länkar som öppnas i en ny flik', function () {
    $html = (new RenderItemNotes)->handle('se https://example.com/a och www.example.org');

    expect($html)->toContain('href="https://example.com/a"');
    expect($html)->toContain('href="http://www.example.org"');
    expect($html)->toContain('target="_blank"');
    expect($html)->toMatch('/rel="[^"]*noopener/');
});

/*
 * ADR-0066 § 1 lovar att anteckningen ritas "med radbrytningarna kvar".
 * CommonMark ritar annars en mjuk brytning som ett `\n`, som webbläsaren
 * visar som ett mellanslag. Ett Enter ska bli en ny rad — ett nytt stycke
 * ska fortfarande bli ett nytt stycke, och en hård brytning ska inte bli två.
 */
it('ritar en enkel radbrytning som en ny rad i samma stycke', function () {
    $html = (new RenderItemNotes)->handle("rad ett\nrad två");

    expect($html)->toContain("<p>rad ett<br />\nrad två</p>");
});

it('låter ett nytt stycke bli två stycken utan radbrytning', function () {
    $html = (new RenderItemNotes)->handle("a\n\nb");

    expect($html)->toContain('<p>a</p>');
    expect($html)->toContain('<p>b</p>');
    expect($html)->not->toContain('<br />');
});

it('ritar en enkel radbrytning som en ny rad också i pärmen', function () {
    $html = (new RenderItemNotes)->handleForExport("rad ett\nrad två");

    expect($html)->toContain('rad ett<br />');
    expect($html)->toContain('rad två');
});

it('låter en hård brytning bli en enda radbrytning', function () {
    $html = (new RenderItemNotes)->handle("rad ett  \nrad två");

    expect(substr_count((string) $html, '<br />'))->toBe(1);
});
