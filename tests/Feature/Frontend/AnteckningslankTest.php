<?php

use App\Support\Help\HelpArticle;
use App\Support\Help\HelpLibrary;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;

/*
 * M127 · issue 627 · `[[` i anteckningens textfält, se
 * resources/js/components/ItemNotes.vue och
 * resources/js/components/ItemLinkSuggestions.vue samt
 * [[ADR-0117 Länkar mellan items i anteckningen]] § 7.
 *
 * **Det som prövas är formen, inte webbläsaren.** Sviten har ingen browser:
 * tangenttryckningen, markören och klicket går inte att köra här. Proven
 * läser därför källkoden med kommentarerna borta — samma sorts prov som
 * AnteckningsrutaTest gör på samma fil — och det som kräver en webbläsare
 * står i PR-kroppen. Rutten som listan frågar prövas i
 * tests/Feature/Item/ItemuppslagTest.php.
 *
 * Hjälparna har prefixet `anteckningslank` — Pest lägger alla testfiler i
 * samma namnrymd när hela sviten körs.
 */

/**
 * Källkoden med kommentarer borta — samma tre slag som GenomgangTest rensar.
 */
function anteckningslankKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/*
 * Klart när: `[[` i textfältet öppnar listan.
 *
 * Sökordet är texten efter `[[` fram till markören, och listan frågar
 * `GET /items/lookup` 200 ms efter senaste tangenttryckningen
 * (ADR-0117 § 7). Sedan M134 (issue 2188) bor logiken i
 * resources/js/composables/useItemLinkInput.js, som anteckningen och fälten
 * delar; ItemNotes.vue ritar bara listan och binder händelserna.
 */
it('öppnar listan på [[ och frågar rutten 200 ms efter sista tangenttryckningen', function () {
    $komponent = anteckningslankKod('components/ItemNotes.vue');
    $composable = anteckningslankKod('composables/useItemLinkInput.js');

    expect($composable)->toContain("lastIndexOf('[[')")
        ->and($composable)->toContain('setTimeout(() => loadSuggestions(context.term), 200)')
        ->and($composable)->toContain('let url = `/items/lookup?q=${encodeURIComponent(term)}`')
        ->and($composable)->toContain('fetch(url, {')
        ->and($composable)->toContain("headers: { Accept: 'application/json' }")
        ->and($komponent)->toContain('v-if="suggestionOpen"')
        ->and($komponent)->toContain('<ItemLinkSuggestions')
        ->and($komponent)->toContain('useItemLinkInput(');

    // Ett svar som hör till ett äldre sökord skrivs aldrig över det nyare.
    expect($composable)->toContain('request !== linkRequest || linkRange.value?.term !== term');
});

/*
 * Klart när: ett val infogar `[namn](item:<ULID>)` i stället för `[[` och
 * sökordet.
 *
 * Infogningen är en vanlig ändring: composablen sätter fältets text och
 * markören, och `onInsert` låter anteckningen sätta utkastet och
 * autosparningen (ADR-0117 § 7).
 */
it('ersätter [[ och sökordet med en itemlänk och lägger markören efter den', function () {
    $komponent = anteckningslankKod('components/ItemNotes.vue');
    $composable = anteckningslankKod('composables/useItemLinkInput.js');

    expect($composable)->toContain('const link = `[${escapeLinkText(item.name)}](item:${item.ulid})`')
        ->and($composable)->toContain('value.slice(0, context.start) + link + value.slice(context.caret)')
        ->and($composable)->toContain('const caret = context.start + link.length')
        ->and($composable)->toContain('element.setSelectionRange(caret, caret)')
        ->and($composable)->toContain('onInsert(next)');

    // Anteckningen gör infogningen till en vanlig ändring: utkast, höjd och
    // autosparning.
    expect($komponent)->toContain('draft.value = next')
        ->and($komponent)->toContain('scheduleSave()');
});

/*
 * Klart när: hakparenteser i namnet skyddas med `\[` och `\]` (ADR-0117 § 7).
 */
it('skyddar hakparenteser i itemets namn', function () {
    $composable = anteckningslankKod('composables/useItemLinkInput.js');

    expect($composable)->toContain("replaceAll('[', '\\\\[')")
        ->and($composable)->toContain("replaceAll(']', '\\\\]')");
});

/*
 * Klart när: pil upp och ned, Enter och Esc fungerar som i Mål punkt 3, och
 * Esc i listan lämnar inte redigeringsläget.
 *
 * Pilarna flyttar markeringen i listan, Enter väljer raden, och Esc stänger
 * listan. Composablem returnerar sant när den hanterade trycket, och
 * ItemNotes' egen Esc-gren — som lämnar redigeringsläget — ligger efter
 * anropet och nås alltså bara när listan redan är stängd.
 */
it('flyttar markeringen med pilarna, väljer med Enter och stänger med Esc', function () {
    $komponent = anteckningslankKod('components/ItemNotes.vue');
    $composable = anteckningslankKod('composables/useItemLinkInput.js');

    preg_match('/function onFieldKeydown\(event\) \{([\s\S]*?)\n    \}/', $composable, $träffar);
    $funktion = $träffar[1] ?? '';

    expect($funktion)->toContain('if (! suggestionOpen.value) {')
        ->and($funktion)->toContain("event.key === 'ArrowDown'")
        ->and($funktion)->toContain("event.key === 'ArrowUp'")
        ->and($funktion)->toContain("event.key === 'Enter'")
        ->and($funktion)->toContain("event.key === 'Escape'")
        ->and($funktion)->toContain('suggestionIndex.value = Math.min')
        ->and($funktion)->toContain('suggestionIndex.value = Math.max')
        ->and($funktion)->toContain('chooseSuggestion(suggestions.value[suggestionIndex.value])')
        ->and($funktion)->toContain('event.preventDefault()')
        ->and($funktion)->toContain('return true');

    // Esc i listan stänger bara listan. Redigeringsläget lämnas först av
    // ItemNotes' andra Esc-gren, som bara nås när composablen inte tog trycket.
    preg_match('/function onFieldKeydown\(event\) \{([\s\S]*?)\n\}/', $komponent, $komponentträffar);
    $anteckningen = $komponentträffar[1] ?? '';

    $delegerar = strpos($anteckningen, 'onLinkKeydown(event)');
    $lamnaRedigering = strpos($anteckningen, 'leaveEdit()');

    expect($delegerar)->toBeInt()
        ->and($lamnaRedigering)->toBeInt()
        ->and($delegerar)->toBeLessThan($lamnaRedigering);

    expect(substr_count($anteckningen, 'leaveEdit()'))->toBe(1);
});

/*
 * Esc som stänger listan gör inget annat (ADR-0117 § 7): trycket får inte
 * bubbla till ett omslag som InlineCreate och stänga formuläret. Med stängd
 * lista rör composablen inte trycket.
 */
it('hindrar Esc som stänger listan från att bubbla vidare', function () {
    $sokvag = json_encode(resource_path('js/composables/useItemLinkInput.js'), JSON_UNESCAPED_SLASHES);
    $kod = <<<JS
        const { pathToFileURL } = await import('node:url');
        const m = await import(pathToFileURL({$sokvag}).href);
        const field = { value: { value: '[[mo', selectionStart: 4 } };
        const lista = m.useItemLinkInput({ field });
        const tryck = () => {
            const anrop = [];
            lista.onFieldKeydown({
                key: 'Escape',
                preventDefault: () => anrop.push('preventDefault'),
                stopPropagation: () => anrop.push('stopPropagation'),
            });
            return anrop;
        };
        lista.refreshSuggestions();
        console.log(JSON.stringify([tryck(), tryck()]));
        JS;

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader))
        ->and(json_decode(implode("\n", $rader), true))->toBe([['preventDefault', 'stopPropagation'], []]);
});

/*
 * Klart när: listan stängs när `]]` skrivs, när `[[` raderas, när markören
 * flyttas ut ur sökordet eller när fältet lämnas.
 *
 * `]]` och radbrott fäller sökordet, och markören framför eller inne i `[[`
 * gör att `lastIndexOf` inte hittar paret. Fältets `blur` stänger också.
 */
it('stänger listan när sökordet tar slut eller fältet lämnas', function () {
    $komponent = anteckningslankKod('components/ItemNotes.vue');
    $composable = anteckningslankKod('composables/useItemLinkInput.js');

    expect($composable)->toContain("term.includes(']]')")
        ->and($composable)->toContain("term.includes('\\n')")
        ->and($komponent)->toContain('@keyup="onFieldKeyup"')
        ->and($komponent)->toContain('@click="onFieldClick"');

    preg_match('/function onBlur\([^)]*\) \{([\s\S]*?)\n\}/', $komponent, $träffar);

    expect($träffar[1] ?? '')->toContain('closeSuggestions();');
});

/*
 * Klart när: varje rad visar itemets namn och containerns namn, och raden är
 * minst 44 px hög (GenomgangTest). Listan rullar inte i sidled.
 */
it('ritar rader med itemets namn och containerns namn på minst 44 px', function () {
    $komponent = anteckningslankKod('components/ItemLinkSuggestions.vue');

    expect($komponent)->toContain('role="listbox"')
        ->and($komponent)->toContain('role="option"')
        ->and($komponent)->toContain('min-h-11')
        ->and($komponent)->toContain('highlightSegments(item.name, props.term)')
        ->and($komponent)->toContain('{{ item.container.name }}')
        ->and($komponent)->toContain('text-ink-muted')
        ->and($komponent)->toContain("t('item.notes.link.list')")
        ->and($komponent)->toContain("t('item.notes.link.empty')");

    expect($komponent)->not->toMatch('/overflow-x-(auto|scroll)/');
});

/*
 * #2155: hela listan syns, också nedanför anteckningskortet.
 *
 * Listan ligger kvar under fältet och följer det när sidan rullar — varken
 * `Teleport` eller fast positionering. Då får kortet inte klippa: ramen är fri
 * från `overflow-hidden` så länge anteckningskortet saknar `media`-slot.
 */
it('låter listan sträcka sig nedanför anteckningskortet', function () {
    $lista = anteckningslankKod('components/ItemLinkSuggestions.vue');
    $anteckning = anteckningslankKod('components/ItemNotes.vue');

    // Ett steg över mobilens bottenrad, som annars täcker sista träffen.
    expect(anteckningslankKod('components/MobileTabBar.vue'))->toContain('bottom-0 z-20');

    expect($lista)->toContain('absolute inset-x-0 top-full z-30')
        ->and($lista)->not->toMatch('/\bfixed\b/')
        ->and($lista.$anteckning)->not->toContain('<Teleport')
        ->and($anteckning)->not->toContain('#media');

    expect(anteckningslankKod('components/UiCard.vue'))
        ->not->toMatch('/\sclass="[^"]*\boverflow-hidden\b/');
});

/*
 * Klart när: raden under fältet nämner `[[`, och orden kommer ur
 * `lang/en/ui.php`.
 */
it('nämner [[ i raden under fältet och hämtar orden ur ui.php', function () {
    $rad = Lang::get('ui.item.notes.toolbar_hint', [], 'en');

    expect($rad)->toContain('[[')
        ->and($rad)->toContain('link to another item');

    foreach (['item.notes.link.list', 'item.notes.link.empty', 'item.notes.link.hint'] as $nyckel) {
        expect(Lang::get("ui.{$nyckel}", [], 'en'))
            ->not->toBe("ui.{$nyckel}", "ui.{$nyckel} saknas");
    }

    expect(anteckningslankKod('components/ItemNotes.vue'))
        ->toContain("t('item.notes.toolbar_hint')")
        ->toContain('/help/articles/how-do-i-format-a-note')
        ->toContain('@mousedown.prevent');
});

/*
 * Klart när: hjälpartikeln finns och nås från hjälpcentret.
 *
 * Artikeln ligger i kategorin containers-and-items, och startsidans
 * ankarkarta får en post för den — det är så en gammal adress till frågan
 * hittar fram (ADR-0094 § 3).
 */
it('har hjälpartikeln som förklarar [[ och når den från hjälpcentret', function () {
    $katalog = (new HelpLibrary)->catalog('en');

    $artikel = collect($katalog->inCategory('containers-and-items'))
        ->first(fn (HelpArticle $kandidat): bool => $kandidat->id === 'how-do-i-link-to-another-item-in-a-note');

    expect($artikel)->not->toBeNull();

    $markdown = File::get(lang_path('en/help/articles/how-do-i-link-to-another-item-in-a-note.md'));

    expect($markdown)->toContain('category: containers-and-items')
        ->and($markdown)->toContain('[[')
        ->and($markdown)->toContain('renames')
        ->and($markdown)->toContain('/containers/{container}/items/{item}')
        ->and($markdown)->toContain('struck through');

    withoutVite();

    /** @var array{props: array<string, mixed>} $sida */
    $sida = get('/help')->assertOk()->viewData('page');

    expect(array_keys($sida['props']['anchors']))
        ->toContain('how-do-i-link-to-another-item-in-a-note');
});
