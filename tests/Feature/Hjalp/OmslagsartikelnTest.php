<?php

use App\Support\Help\HelpLibrary;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\get;

/*
 * Issue 2109 — artikeln om vilken bild som passar som containerns bild, och
 * länken till den i arket där bilden väljs.
 *
 * Artikeln svarar på frågan som arket annars lämnar öppen: hjälten är bredare
 * på en dator än på en telefon, så det finns inget mått som passar perfekt
 * överallt. Provet läser fraserna som bär svaret — formatet, beskärningen, var
 * motivet ska ligga och var bilden kan justeras — och att arket länkar till
 * sammanhanget. Fraser och inte hela stycket, som KostnadsartikelnTest.
 */

/** Artikelns råa text, med front mattern. */
function omslagsArtikel(): string
{
    return (string) file_get_contents(lang_path('en/help/articles/what-image-works-best-as-a-container-cover.md'));
}

it('finns i katalogen med sammanhanget container.cover', function () {
    expect((new HelpLibrary)->catalog('en')->article('what-image-works-best-as-a-container-cover'))
        ->not->toBeNull();
});

it('säger vilket format som passar och att bilden beskärs', function () {
    expect(omslagsArtikel())
        ->toContain('id: what-image-works-best-as-a-container-cover')
        ->toContain('context: [container.cover]')
        ->toContain('2400 × 800')
        ->toContain('3:1')
        ->toContain('landscape')
        ->toContain('middle and to the right')
        ->toContain('*What to show*');
});

it('skickar sammanhanget vidare till artikeln', function () {
    get('/help/context/container.cover')
        ->assertRedirect('/help/articles/what-image-works-best-as-a-container-cover');
});

it('ritar hjälplänken mellan valen och utsnittet', function () {
    $ark = File::get(resource_path('js/components/ContainerCoverSheet.vue'));

    expect($ark)->toContain("import HelpLink from './HelpLink.vue'");

    // Kommentarerna bär samma ord, så positionerna läses ur koden som ritar:
    // sista valet, länken och utsnittets rubrik.
    $sistaValet = (int) strpos($ark, "t('container.cover.remove')");
    $lanken = (int) strpos($ark, '<HelpLink context="container.cover"');
    $utsnittet = (int) strpos($ark, "t('container.cover.crop_heading')");

    expect($lanken)->toBeGreaterThan(0)
        ->and($lanken)->toBeGreaterThan($sistaValet)
        ->and($lanken)->toBeLessThan($utsnittet);
});
