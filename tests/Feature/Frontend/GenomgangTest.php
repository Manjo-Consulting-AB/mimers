<?php

// rott-pa-basen: regeländring i ett källkodsprov, ingen ny acceptanstest. Ändringen här är att `lg:` (M24 § 171 · [[ADR-0050 Desktopdesignen]] § 6) och `sm:` (issue 311 · [[ADR-0062 Kartans luft, listans ruta och den löpande sökningen]] § 8) blir tillåtna brytpunkter; det finns ingen applikationskod i regeln att fälla. Beteendet prövas i tests/Feature/Frontend/ItemfilterTest.php respektive DashboardTest.php, som är röda på basen.

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/*
 * Issue 68a · Mobilanpassning — telefonen. Genomgången av vyerna från 51 till
 * 67, se [[Backlog]] och M10 § 68.
 *
 * **Det här är ett källkodsprov, inte ett sidprov.** Issuen är en genomgång
 * och inte en funktion: det finns ingen ny rutt, ingen ny prop och inget nytt
 * svar att hämta. Det som går att pröva på serversidan är därför formen på
 * källkoden — att varje sida bär en titel, att varje skicka-knapp har ett
 * vänteläge, att varje `router`-anrop sätter en flagga, att `sm:`, `md:` och
 * `lg:` är brytpunkterna, att navigeringen går att fälla ihop, och att ingen
 * radåtgärd är mindre än en tumme.
 *
 * **Det som INTE prövas här** är det som kräver en webbläsare: att de fem
 * flödena i "Klart när" faktiskt går att genomföra vid 375 px, att inget
 * hamnar utanför skärmen, och att en långsam uppkoppling visar vänteläget.
 * Källkodsprovet är det som håller reglerna kvar när nästa issue rör en vy;
 * handprovet står i PR-kroppen.
 *
 * Kommentarer rensas bort före varje kontroll, precis som i
 * tests/Feature/Frontend/SprakTest.php: filerna är fulla av svenska docblock
 * som förklarar varför, och en regel som letar efter `min-h-11` ska inte
 * kunna nöjas av en mening i ett docblock.
 *
 * Hjälparna har prefixet `genomgang` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Alla filer under resources/js som renderar gränssnitt, med kommentarer
 * borttagna.
 *
 * @return array<string, string> relativ sökväg → källkod utan kommentarer
 */
function genomgangKod(): array
{
    $filer = [];

    foreach (File::allFiles(resource_path('js')) as $fil) {
        if (! in_array($fil->getExtension(), ['js', 'vue'], true)) {
            continue;
        }

        $filer[$fil->getRelativePathname()] = genomgangUtanKommentarer($fil->getContents());
    }

    return $filer;
}

/**
 * Källkoden med kommentarer borta. Samma tre slag som SprakTest rensar:
 * blockkommentarer, HTML-kommentarer och radkommentarer — docblocken är
 * svenska med flit (AGENTS.md § Språk i koden) och ska inte kunna räknas som
 * markup.
 */
function genomgangUtanKommentarer(string $kod): string
{
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Varje `<button>`-element i en fil, som rå markup.
 *
 * @return array<int, array{rad: int, markup: string}>
 */
function genomgangKnappar(string $kod): array
{
    preg_match_all('/<button\b.*?<\/button>/s', $kod, $träffar, PREG_OFFSET_CAPTURE);

    return array_map(fn (array $träff): array => [
        'rad' => substr_count(substr($kod, 0, $träff[1]), "\n") + 1,
        'markup' => $träff[0],
    ], $träffar[0]);
}

/**
 * Varje skicka-knapp i en fil: råa `<button type="submit">` och den
 * `<UiButton type="submit">` formulären använder sedan issue 425.
 *
 * De två skiljer sig i VAR träffytan bor. En rå knapp bär `min-h-11` själv;
 * UiButton bär den i sin egen mall, en gång, och då prövas den på komponenten i
 * stället för på taggen — en knapp per formulär är rätt plats för ytan, fem är
 * fem ställen att glida isär på.
 *
 * @return array<int, array{rad: int, markup: string, ui: bool}>
 */
function genomgangSkickaknappar(string $kod): array
{
    $knappar = [];

    foreach (genomgangKnappar($kod) as $knapp) {
        if (str_contains($knapp['markup'], 'type="submit"')) {
            $knappar[] = [...$knapp, 'ui' => false];
        }
    }

    preg_match_all('/<UiButton\b.*?<\/UiButton>/s', $kod, $träffar, PREG_OFFSET_CAPTURE);

    foreach ($träffar[0] as $träff) {
        if (! str_contains($träff[0], 'type="submit"')) {
            continue;
        }

        $knappar[] = [
            'rad' => substr_count(substr($kod, 0, $träff[1]), "\n") + 1,
            'markup' => $träff[0],
            'ui' => true,
        ];
    }

    return $knappar;
}

/**
 * Varje `<li>`-element i en fil, som rå markup.
 *
 * @return array<int, array{rad: int, markup: string}>
 */
function genomgangRader(string $kod): array
{
    preg_match_all('/<li\b.*?<\/li>/s', $kod, $träffar, PREG_OFFSET_CAPTURE);

    return array_map(fn (array $träff): array => [
        'rad' => substr_count(substr($kod, 0, $träff[1]), "\n") + 1,
        'markup' => $träff[0],
    ], $träffar[0]);
}

/**
 * Varje SIDA under pages/ — alltså .vue-filerna, inte modulerna.
 * `pages/Auth/useErrorFocus.js` är en delad hjälpare som bor i katalogen men
 * inte renderar något, och den ska inte bära en sidtitel.
 *
 * @return array<string, string>
 */
function genomgangSidor(): array
{
    return array_filter(
        genomgangKod(),
        fn (string $sokvag): bool => str_starts_with($sokvag, 'pages/') && str_ends_with($sokvag, '.vue'),
        ARRAY_FILTER_USE_KEY,
    );
}

/**
 * Väntetexten för en skicka-knapp, eller null om knappen saknar den.
 *
 * Två former är tillåtna: en ternary rakt i knappen, eller en `computed` som
 * heter något och definieras i filens script — den senare behövs när
 * etiketten redan är en ternary (skapa/redigera), och en nästlad ternary i en
 * mall är svårare att läsa än en rad i scriptet.
 */
function genomgangVantetext(string $kod, string $markup): ?string
{
    if (preg_match('/common\.pending\.[a-z]+/', $markup, $traff) === 1) {
        return $traff[0];
    }

    if (preg_match('/\{\{\s*([A-Za-z_$][\w$]*)\s*\}\}/', $markup, $traff) !== 1) {
        return null;
    }

    $namn = $traff[1];

    if (preg_match('/const '.preg_quote($namn, '/').' = computed\(.*?common\.pending\.[a-z]+/s', $kod) === 1) {
        return 'computed '.$namn;
    }

    return null;
}

it('sätter en sidtitel på varje sida under pages/', function () {
    $sidor = genomgangSidor();

    expect($sidor)->not->toBeEmpty();

    foreach ($sidor as $sokvag => $kod) {
        expect($kod)->toMatch('/<Head[^>]*\s:title=/s', "{$sokvag} sätter ingen <Head :title>");
    }
});

it('ger varje skicka-knapp ett vänteläge med en text ur lang/', function () {
    $filer = genomgangKod();
    $granskade = 0;

    expect($filer['components/UiButton.vue'] ?? null)->not->toBeNull(
        'components/UiButton.vue saknas — den bär träffytan åt varje migrerad skicka-knapp',
    );

    foreach ($filer as $sokvag => $kod) {
        foreach (genomgangSkickaknappar($kod) as $knapp) {
            $granskade++;

            // Inaktiverad medan svaret hämtas — det är det som gör att samma
            // knapp inte går att trycka två gånger (Beslut 5). UiButton äger
            // mekanismen sedan issue 425: `pending` stänger den, och den råa
            // knappen stängs av `:disabled`.
            expect($knapp['markup'])->toMatch($knapp['ui'] ? '/:pending=/' : '/:disabled=/', sprintf(
                '%s:%d är en skicka-knapp utan %s — dubbeltryck är möjligt',
                $sokvag,
                $knapp['rad'],
                $knapp['ui'] ? ':pending' : ':disabled',
            ));

            // Och en text som säger att något händer. Etiketten står inte
            // still: en knapp som ser likadan ut medan svaret är på väg är
            // en användare som trycker igen (Beslut 4).
            expect(genomgangVantetext($kod, $knapp['markup']))->not->toBeNull(sprintf(
                '%s:%d saknar väntetext ur lang/ (common.pending.*)',
                $sokvag,
                $knapp['rad'],
            ));

            // 44 px träffyta (Beslut 3).
            expect($knapp['ui'] ? $filer['components/UiButton.vue'] : $knapp['markup'])
                ->toMatch('/\bmin-h-1[12]\b/', sprintf(
                    '%s:%d har en träffyta under 44 px',
                    $sokvag,
                    $knapp['rad'],
                ));
        }
    }

    expect($granskade)->toBeGreaterThan(20);
});

it('sätter ett vänteläge runt varje router-anrop', function () {
    $granskade = 0;

    foreach (genomgangKod() as $sokvag => $kod) {
        // Bara de anrop en ANVÄNDARE utlöser räknas. `router.reload` är
        // undantaget med flit: exportsidan pollar sin egen `exports`-prop med
        // den medan en rad packas (67c), och den pollningen är ingen knapp —
        // raden den hämtar ritar sitt eget `pending`/`running` ur serverns
        // svar, vilket är precis vad Beslut 4 vill se.
        if (preg_match('/router\.(get|post|put|patch|delete)\(/', $kod) !== 1) {
            continue;
        }

        $granskade++;

        // Två former, och båda nollställer flaggan när svaret kommit — även
        // när det blev ett fel:
        //
        //   onStart/onFinish   Inertias egna krokar. Standardformen.
        //   await + finally    Containers/Edit.vue, vars raderingsanrop är
        //                      låst till formen `router.delete(url)` av
        //                      ContainerpapperskorgTest. Ett options-objekt
        //                      där hade tvingat fram en uppluckring av det
        //                      testet (Beslut 7), och uppluckringen är
        //                      dyrare än den ena avvikande formen.
        //
        // `str_contains` och inte `toContain` — Pests `toContain` tar fler
        // nålar, inte ett felmeddelande.
        //   running-flagga     AttachmentUploadQueue.vue (issue 367): kön är
        //                      sekventiell, `running` sätts före varje anrop
        //                      och nollställs när kön tar slut eller stannar.
        $vantelage = str_contains($kod, 'onStart:') && str_contains($kod, 'onFinish:')
            || str_contains($kod, 'await router.') && str_contains($kod, '} finally {') && str_contains($kod, '= false')
            || str_contains($kod, 'running.value = true') && str_contains($kod, 'running.value = false');

        expect($vantelage)->toBeTrue(
            "{$sokvag} gör ett router-anrop utan vänteläge (onStart/onFinish eller await i try/finally)"
        );
        // `:pending=` räcker: UiButton stänger knappen själv när den är sann.
        //
        // En COMPOSABLE lämnar flaggan vidare i stället för att binda den:
        // kontrollen som stängs ritas i en annan fil, så `:disabled=` kan
        // inte stå här (issue 1247 · `useIncludeChildren.js`). Kravet är då
        // att flaggan heter `pending` och RETURNERAS, så konsumenten kan
        // binda den — `IncludeChildrenSwitch.vue` gör det med
        // `:disabled="pending"`.
        $vantelagetLamnasVidare = str_starts_with($sokvag, 'composables/')
            && preg_match('/return \{[^}]*\bpending\b/', $kod) === 1;

        expect($vantelagetLamnasVidare || preg_match('/:(disabled|pending)=/', $kod) === 1)
            ->toBeTrue("{$sokvag} gör ett router-anrop utan att inaktivera kontrollen (:disabled= eller :pending=)");
    }

    expect($granskade)->toBeGreaterThan(10);
});

/*
 * Tre brytpunkter uppåt, inte en. Genomgången (issue 68a § Beslut 2) satte
 * `md:` som den enda, och mobilskalet står kvar där. M24 lade till `lg:` för
 * skrivbordsrutnäten ([[ADR-0050 Desktopdesignen]] § 6), och issue 311 lade
 * till `sm:` för filterraden ([[ADR-0062 Kartans luft, listans ruta och den
 * löpande sökningen]] § 8). `xl:` och de grövre är fortfarande förbjudna —
 * de hade gjort brytpunkterna till en glidande skala i stället för tre beslut.
 * Container queries (`@xl:`, `@2xl:`) är panelens bredd och inte skärmens
 * ([[ADR-0126 Översiktens fria rutnät]] § 6) och räknas inte hit.
 *
 * Ett enda undantag: startsidans uppgiftskort får `xl:-right-12` (issue
 * #2464). Först från 1280 px är marginalen bredvid `max-w-6xl` bred nog för
 * att korten ska sticka ut utan att sidan rullar i sidled.
 */
it('använder sm:, md: och lg: som brytpunkter', function () {
    $avvikelser = [];

    foreach (genomgangKod() as $sokvag => $kod) {
        if ($sokvag === 'pages/Welcome.vue') {
            $kod = str_replace('xl:-right-12', '', $kod);
        }

        preg_match_all('/(?<![\w@-])(xl|2xl|3xl):/', $kod, $träffar, PREG_OFFSET_CAPTURE);

        foreach ($träffar[0] as $träff) {
            $avvikelser[] = sprintf(
                '%s:%d använder %s — genomgången har tre brytpunkter uppåt, sm:, md: och lg:',
                $sokvag,
                substr_count(substr($kod, 0, $träff[1]), "\n") + 1,
                $träff[0],
            );
        }
    }

    expect($avvikelser)->toBe([]);
});

it('fäller ihop navigeringen på en telefon i inställningslayouten', function () {
    // Den yta beslutet namnger: SettingsLayouts sidlista (Beslut 2). Den ska ha
    // en menyknapp som bara syns under `md:` (`md:hidden`), annonsera sitt läge
    // (`aria-expanded`) och peka ut listan den styr (`aria-controls`) — och
    // listan ska stå framme över `md:` (`md:flex`) och vara fälld under den.
    //
    // **ContainerLayout står inte längre här** (issue 101). Dess sektionsmeny
    // är en flikrad byggd av `UiTabs`, och den fälls inte ihop: ett band flikar
    // är samma svar på samma problem — nio rader man skrollar förbi är en vägg,
    // ett band är en rad.
    //
    // **AppLayout står inte längre här** (issue 151). Den hopfällda raden är
    // borta: under `md:` ritar skalet en flikrad i botten och en sidomeny
    // (resources/js/components/MobileTabBar.vue och MobileMenu.vue), och ingen
    // av dem fäller upp en lista — menyn är en `<dialog>` och flikraden en rad
    // mål. Att de två finns, att menyn går att stänga och att varje mål är
    // 44 px prövas i tests/Feature/Frontend/MobilskalTest.php, som äger
    // mobilskalet.
    $layouter = [
        'layouts/SettingsLayout.vue',
    ];

    foreach ($layouter as $layout) {
        $kod = genomgangKod()[$layout] ?? null;

        expect($kod)->not->toBeNull("{$layout} saknas");

        expect(str_contains($kod, 'md:hidden'))->toBeTrue("{$layout} har ingen menyknapp som bara syns på en telefon");
        expect(str_contains($kod, 'aria-controls'))->toBeTrue("{$layout} pekar inte ut listan menyknappen styr");
        expect(str_contains($kod, ':aria-expanded'))->toBeTrue("{$layout} annonserar inte om menyn är öppen");
        expect(str_contains($kod, 'md:flex'))->toBeTrue("{$layout} ställer inte tillbaka listan över md:");
        expect(str_contains($kod, 'min-h-11'))->toBeTrue("{$layout} har länkar under 44 px");
    }
});

it('ger varje knapp och länk i en radlista en träffyta på minst 44 px', function () {
    $granskade = 0;

    // Undantagna filer. Ett nytt undantag kräver ett nytt beslut från Tony och
    // läggs inte till för att få provet grönt.
    $undantagna = [
        // Legenden är en kompakt förklaring till ringen och ingen radlista, och
        // den behåller sin höjd enligt Tonys beslut 2026-11-12 (#1119).
        'components/TransactionDonut.vue',
    ];

    foreach (genomgangKod() as $sokvag => $kod) {
        if (in_array($sokvag, $undantagna, true)) {
            continue;
        }

        foreach (genomgangRader($kod) as $rad) {
            preg_match_all('/<(button|Link)\b.*?(?:\/>|<\/button>|<\/Link>)/s', $rad['markup'], $kontroller);

            foreach ($kontroller[0] as $kontroll) {
                $granskade++;

                expect($kontroll)->toMatch('/\bmin-h-11\b/', sprintf(
                    "%s:%d har en radåtgärd under 44 px:\n%s",
                    $sokvag,
                    $rad['rad'],
                    trim($kontroll),
                ));
            }
        }
    }

    expect($granskade)->toBeGreaterThan(10);
});

/*
 * Issue 426 · Ytorna. Provet ovan mäter en `<button>` eller `<Link>` inuti en
 * rad; den här mäter radens ROT. Listraden är formen radåtgärden ställs i, och
 * ytan ska inte bero på vad anroparen stoppar in i slotarna — en rad vars
 * träffyta kommer och går med innehållet är ingen träffyta.
 */
it('ger listraden en träffyta på minst 44 px', function () {
    $kod = genomgangKod()['components/UiListRow.vue'] ?? null;

    expect($kod)->not->toBeNull(
        'components/UiListRow.vue saknas — den bär träffytan åt varje listrad',
    );

    expect($kod)->toMatch('/<li[^>]*\bmin-h-11\b/', 'UiListRow har en träffyta under 44 px');
});

/*
 * Issue 100 · Flikraden. Samma prov som listraden ovanför och av samma skäl:
 * träffytan ska ligga på flikens egen rot och inte komma och gå med vad
 * anroparen stoppar in. Flikraden bär fler rader än någon annan yta — fem i
 * containern, sju på itemet — och en flik en tumme missar är en sektion som
 * inte går att nå på en telefon.
 */
it('ger varje flik i flikraden en träffyta på minst 44 px', function () {
    $kod = genomgangKod()['components/UiTabs.vue'] ?? null;

    expect($kod)->not->toBeNull(
        'components/UiTabs.vue saknas — den bär träffytan åt varje flik',
    );

    // Fliken fångas först och läses sedan, och det är två steg av ett skäl:
    // ett mönster som letar inuti ett attributvärde kan inte se förbi
    // citattecknen. `:ref="(element) => ..."` bär dessutom en pil, så ett
    // `[^>]*` hade stannat vid den. Samma form som genomgangTaggar.
    preg_match('/<Link\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*?>/s', $kod, $träff);

    $flik = $träff[0] ?? '';

    expect($flik)->toMatch('/<Link\b/', 'UiTabs ritar ingen <Link> — fliken är ingen flik');

    expect($flik)->toMatch(
        '/\bmin-h-11\b/',
        'UiTabs har en flik med en träffyta under 44 px',
    );
});

it('skrollar ingen sida i sidled', function () {
    // **Flikraden är undantaget, och det är ett beslut och inte ett
    // kryphål** (issue 151). Issue 101 svarade på samma problem genom att låta
    // bandet bryta rader i stället för att skrolla; på en telefon blev itemets
    // sju flikar tre rader ovanför innehållet, alltså samma vägg som menyn en
    // gång var svaret på. Under `md:` skrollar raden därför i sidled, och över
    // brytpunkten bryter den som förut — undantaget gäller alltså bara den
    // ena sidan av brytpunkten, och båda halvorna står i provet nedan.
    foreach (genomgangKod() as $sokvag => $kod) {
        if ($sokvag === 'components/UiTabs.vue') {
            expect($kod)->toMatch('/overflow-x-auto/', 'flikraden skrollar inte i sidled under md:')
                ->and($kod)->toMatch('/md:overflow-x-visible/', 'flikraden slutar inte skrolla över md:')
                ->and($kod)->toMatch('/md:flex-wrap/', 'flikraden bryter inte rader över md:');

            continue;
        }

        // **Fotobandet på startsidan är det andra namngivna undantaget**
        // ([[ADR-0132 Startsidans nya uttryck]] § 3): under `md:` sveps fotona
        // för hand i sidled. Över brytpunkten står alla sex i raden och
        // ingenting skrollar.
        if ($sokvag === 'components/landing/UseCases.vue') {
            expect($kod)->toMatch('/overflow-x-auto/', 'fotobandet skrollar inte i sidled under md:')
                ->and($kod)->toMatch('/md:overflow-x-visible/', 'fotobandet slutar inte skrolla över md:');

            continue;
        }

        // **Raden med delar i dialogen på startsidan** ([[ADR-0132 Startsidans
        // nya uttryck]] § 5): sex knappar på 44 px får inte plats på en smal
        // skärm, så raden skrollar i sidled inuti dialogen. Sidan gör det inte.
        if ($sokvag === 'components/landing/ItemMap.vue') {
            expect($kod)->toMatch('/overflow-x-auto/', 'dialogens rad skrollar inte i sidled');

            continue;
        }

        // **Containerns meny i hjälten är det tredje namngivna undantaget**
        // (M142 · issue #2243 · [[ADR-0050 Desktopdesignen]] § Uppföljning
        // 2026-12-09 § 3): menyn bryts ned under brickorna när hjälten är
        // smal, och får den inte plats på en egen rad skrollar den i sidled,
        // som flikraden under `md:`. Den ritas bara över `md:`, där hjälten
        // finns.
        if ($sokvag === 'components/ContainerHeroNav.vue') {
            expect($kod)->toMatch('/overflow-x-auto/', 'hjältens meny skrollar inte i sidled');

            continue;
        }

        // **Anteckningens verktygsrad är det fjärde namngivna undantaget**
        // (M167 · issue 2483 · [[ADR-0127 Anteckningens verktyg]] § 2): nio
        // knappar på 44 px får inte plats på en telefon, så raden skrollar i
        // sidled i stället för att bryta till flera rader ovanför fältet.
        if ($sokvag === 'components/MarkdownToolbar.vue') {
            expect($kod)->toMatch('/overflow-x-auto/', 'verktygsraden skrollar inte i sidled');

            continue;
        }

        // En sida som skrollar i sidled är det enklaste provet på att den inte
        // fungerar i en hand. Ett `<code>`-block som skrollade internt är
        // samma fel i miniatyr: det radbryts i stället (`break-all`).
        expect($kod)->not->toMatch('/overflow-x-(auto|scroll)/', "{$sokvag} skrollar i sidled");
    }
});

it('renderar sektionslistorna ur samma moduler som förut', function () {
    // Beslut 2:s andra mening: en ny sektion ska fortsätta fungera utan att
    // någon rör ytan som visar den (54 § Beslut 7). Genomgången får inte ha
    // flyttat kunskapen om sektionerna in i en vy.
    //
    // Sedan issue 101 finns sektionerna på TVÅ ytor, och båda läser sin lista
    // ur samma modul som förut: flikraden i ContainerLayout ritar
    // `containerTabs` (och mappar den till UiTabs i stället för att rendera
    // länkar själv), och inställningslayouten ritar `containerSettingsSections`
    // med `v-for` precis som SettingsLayout ritar `settingsSections`.
    $ytor = [
        'layouts/ContainerLayout.vue' => ['containerTabs', 'containerTabs.map('],
        'layouts/ContainerSettingsLayout.vue' => ['containerSettingsSections', 'v-for="section in containerSettingsSections"'],
        'layouts/SettingsLayout.vue' => ['settingsSections', 'v-for="section in group.sections"'],
    ];

    foreach ($ytor as $yta => [$modul, $rendering]) {
        $kod = genomgangKod()[$yta];

        expect(str_contains($kod, "import { {$modul} }"))->toBeTrue("{$yta} importerar inte {$modul}");
        expect(str_contains($kod, $rendering))->toBeTrue("{$yta} renderar inte sin lista ur {$modul}");
    }
});

/*
 * Undantaget `data/` i SprakTest gäller användarvänd svensk TEXT. Det här
 * provet gäller form, och där finns inget undantag — men filen nedan är en
 * modul och ingen komponent, så den bär inga knappar. Den är med här för att
 * bevisa att genomgången inte lämnade en enda fil utanför provet.
 */
it('läser varje fil under resources/js', function () {
    $filer = File::allFiles(resource_path('js'));

    /** @var array<int, SplFileInfo> $relevanta */
    $relevanta = array_values(array_filter(
        $filer,
        fn (SplFileInfo $fil): bool => in_array($fil->getExtension(), ['js', 'vue'], true),
    ));

    expect(genomgangKod())->toHaveCount(count($relevanta));
});

/*
 * ---------------------------------------------------------------------------
 * Issue 68b · Tangentbordet och skärmläsaren.
 *
 * Samma sorts källkodsprov som ovan och av samma skäl: det som går att avgöra
 * ur markupen prövas här, det som kräver en webbläsare — de fem flödena, den
 * faktiska kontrasten, att tangentbordet når fram — står i PR-kroppen.
 * ---------------------------------------------------------------------------
 */

/**
 * Varje öppningstag av en sort i en fil, som rå markup.
 *
 * Attributvärdena matchas med citattecken runt om, så ett `>` inuti ett värde
 * inte avslutar taggen i förtid. Det behövs för `:disabled="a === b"` och för
 * `:class="menuOpen ? 'flex' : 'hidden'"`, som båda står i repot.
 *
 * @return array<int, array{rad: int, markup: string}>
 */
function genomgangTaggar(string $kod, string $tag): array
{
    preg_match_all(
        '/<'.$tag.'\b((?:"[^"]*"|\'[^\']*\'|[^>"\'])*?)>/s',
        $kod,
        $träffar,
        PREG_OFFSET_CAPTURE,
    );

    return array_map(fn (array $träff): array => [
        'rad' => substr_count(substr($kod, 0, $träff[1]), "\n") + 1,
        'markup' => $träff[0],
    ], $träffar[0]);
}

it('håller fokusordningen i dokumentordningen — ingen positiv tabindex', function () {
    // Beslut 4. Ett `tabindex="1"` flyttar hela sidans ordning och går sönder
    // nästa gång någon lägger till ett fält; bara 0 och -1 är tillåtna. Provet
    // läser literala värden — ett bundet värde är 0 i PHP och faller igenom,
    // vilket är rätt: `:tabindex="-1"` är tillåtet.
    $granskade = 0;

    foreach (genomgangKod() as $sokvag => $kod) {
        preg_match_all('/:?tabindex="([^"]*)"/', $kod, $träffar, PREG_OFFSET_CAPTURE);

        foreach ($träffar[1] as $träff) {
            $granskade++;

            expect((int) $träff[0])->toBeLessThanOrEqual(0, sprintf(
                '%s:%d sätter tabindex="%s" — bara 0 och -1 är tillåtna',
                $sokvag,
                substr_count(substr($kod, 0, $träff[1]), "\n") + 1,
                $träff[0],
            ));
        }
    }

    expect($granskade)->toBeGreaterThan(10);
});

it('gör varje klickbar yta till en knapp, en länk eller ett inmatningsfält', function () {
    // Beslut 1. En `<div>` med `@click` är en knapp ingen kan nå med tabb.
    // `<input>` står med för radioknappens `@click` i
    // NotificationPreferenceRow, som kompletterar `@change` — fältet är
    // tabbbart och tangentbordet äger det.
    //
    // Listan är elementtypad med flit: bara webbläsarens egna element, aldrig
    // ett komponentnamn. Annars ärver en `<NotificationPreferenceRow>`-tagg
    // tillåtelsen den dag någon lägger `@click` på den, och en komponents
    // rot-element är precis den `<div>` regeln handlar om.
    $tillåtna = ['button', 'a', 'summary', 'input', 'label', 'select', 'textarea'];

    // Två komponentnamn står utanför listan: Inertias `<Link>`, som alltid
    // renderar ett `<a href>`, och `<UiButton>`, vars enda rot är en `<button>`
    // (issue 330, bekräftelsedialogen). Båda är därför tabbbara. Undantagen är
    // namngivna och motiverade för att det ska vara svårt att utöka i
    // förbigående.
    $tillåtnaKomponenter = ['Link', 'UiButton'];

    $granskade = 0;

    foreach (genomgangKod() as $sokvag => $kod) {
        preg_match_all('/@click[\w.]*=|v-on:click[\w.]*=/', $kod, $träffar, PREG_OFFSET_CAPTURE);

        foreach ($träffar[0] as $träff) {
            $start = strrpos(substr($kod, 0, $träff[1]), '<');

            expect($start)->not->toBeFalse("{$sokvag}: ett @click utanför en tagg");

            preg_match('/^<([a-zA-Z][\w-]*)/', (string) substr($kod, (int) $start), $namn);

            $granskade++;

            $tagg = $namn[1] ?? '?';
            $tillaten = in_array($tagg, $tillåtna, true) || in_array($tagg, $tillåtnaKomponenter, true);

            expect($tillaten)->toBeTrue(sprintf(
                '%s:%d har @click på en <%s> — den går inte att nå med tabb',
                $sokvag,
                substr_count(substr($kod, 0, $träff[1]), "\n") + 1,
                $tagg,
            ));
        }
    }

    expect($granskade)->toBeGreaterThan(20);
});

it('ger varje bild en alt-text', function () {
    // Beslut 8. `alt=""` är tillåtet och rätt för det som bara är pynt; en
    // `<img>` helt utan `alt` läser skärmläsaren upp som "bild".
    $granskade = 0;

    foreach (genomgangKod() as $sokvag => $kod) {
        foreach (genomgangTaggar($kod, 'img') as $bild) {
            $granskade++;

            expect($bild['markup'])->toMatch('/\b:?alt=/', sprintf(
                '%s:%d är en <img> utan alt',
                $sokvag,
                $bild['rad'],
            ));
        }
    }

    expect($granskade)->toBeGreaterThan(0);
});

it('knyter varje etikett till sitt fält med for och id', function () {
    // Beslut 3. En `<label>` utan `for` och ett fält utan `id` hör inte ihop:
    // skärmläsaren får ett namnlöst fält och en lös rad text.
    $etiketter = 0;
    $fält = 0;

    foreach (genomgangKod() as $sokvag => $kod) {
        foreach (genomgangTaggar($kod, 'label') as $etikett) {
            $etiketter++;

            expect($etikett['markup'])->toMatch('/(^|\s):?for="/', sprintf(
                '%s:%d är en <label> utan for',
                $sokvag,
                $etikett['rad'],
            ));
        }

        foreach (['input', 'select', 'textarea'] as $tag) {
            foreach (genomgangTaggar($kod, $tag) as $kontroll) {
                $fält++;

                expect($kontroll['markup'])->toMatch('/(^|\s):?id="/', sprintf(
                    '%s:%d är ett <%s> utan id',
                    $sokvag,
                    $kontroll['rad'],
                    $tag,
                ));
            }
        }
    }

    expect($etiketter)->toBeGreaterThan(20);
    expect($fält)->toBeGreaterThan(30);
});

it('ger varje sida exakt en h1', function () {
    // Beslut 5. `<h1>` är den som säger var man är, och två av dem säger
    // ingenting. Att rubriknivåerna inte hoppar över kontrolleras för hand i
    // PR:en — det kräver att komponenterna räknas in i sidan de ritas i.
    //
    // Dashboarden flyttade sin `<h1>` till hjälten i issue 435
    // ([[ADR-0090 Dashboardens hjälte]] § 1), och sedan issue 437 ritar
    // `AppHero` rubriken åt dashboarden och de tolv toppnivåsidorna. Sidorna
    // ritar den inte själva. Sedan issue 438 ritar `SettingsLayout` hjälten
    // åt de nio inställningssidorna, och där bor `<h1>` i sin tur i `AppHero`
    // — att layouten verkligen ritar den prövas i InstallningshjalteTest.
    // Sidornas egen rubrik är en `<h2>`. Undantagen är namngivna och räknar
    // komponentens rubrik MED sidans, så att en förlorad rubrik fortfarande
    // fälls.
    $rubrikenIDeladKomponent = [
        'pages/Dashboard.vue' => 'components/AppHero.vue',
        'pages/Containers/Index.vue' => 'components/AppHero.vue',
        'pages/Containers/Create.vue' => 'components/AppHero.vue',
        'pages/Inbox/Index.vue' => 'components/AppHero.vue',
        'pages/Tasks/Index.vue' => 'components/AppHero.vue',
        'pages/Tasks/Create.vue' => 'components/AppHero.vue',
        'pages/Info.vue' => 'components/PublicPage.vue',
        'pages/Changelog.vue' => 'components/PublicPage.vue',
        'pages/Help.vue' => 'components/PublicPage.vue',
        'pages/Pricing.vue' => 'components/PublicPage.vue',
        'pages/Contact.vue' => 'components/PublicPage.vue',
        'pages/Documents/Index.vue' => 'components/AppHero.vue',
        'pages/Finances/Index.vue' => 'components/AppHero.vue',
        'pages/History/Index.vue' => 'components/AppHero.vue',
        'pages/Search.vue' => 'components/AppHero.vue',
        'pages/Trash/Index.vue' => 'components/AppHero.vue',
        'pages/Notifications/Index.vue' => 'components/AppHero.vue',
        'pages/Transfers/Index.vue' => 'components/AppHero.vue',
        'pages/Settings/Profile.vue' => 'components/AppHero.vue',
        'pages/Settings/Security.vue' => 'components/AppHero.vue',
        'pages/Settings/Plan.vue' => 'components/AppHero.vue',
        'pages/Settings/Storage.vue' => 'components/AppHero.vue',
        'pages/Settings/Notifications.vue' => 'components/AppHero.vue',
        'pages/Settings/Agents.vue' => 'components/AppHero.vue',
        'pages/Settings/AgentShow.vue' => 'components/AppHero.vue',
        'pages/Settings/Webhooks.vue' => 'components/AppHero.vue',
        'pages/Settings/Templates.vue' => 'components/AppHero.vue',
    ];

    $sidor = genomgangSidor();

    expect($sidor)->not->toBeEmpty();

    foreach ($sidor as $sokvag => $kod) {
        $antal = preg_match_all('/<h1\b/', $kod);

        if (isset($rubrikenIDeladKomponent[$sokvag])) {
            $komponent = genomgangKod()[$rubrikenIDeladKomponent[$sokvag]] ?? null;

            expect($komponent)->not->toBeNull("{$rubrikenIDeladKomponent[$sokvag]} saknas");

            $antal += preg_match_all('/<h1\b/', $komponent);
        }

        // Issue 2884, 2887 och 2889: felsidan har sex grenar som utesluter
        // varandra (`v-if`/`v-else-if`/`v-else`), var och en med sin rubrik.
        if ($sokvag === 'pages/Error.vue') {
            expect($kod)->toContain('v-if="notFound && guest"')
                ->toContain('v-else-if="notFound && trashedContainer"')
                ->toContain('v-else-if="notFound && missingItem"')
                ->toContain('v-else-if="notFound && missingContainer"')
                ->toContain('v-else-if="notFound"')
                ->toContain('<div v-else ');

            $antal -= 5;
        }

        expect($antal)->toBe(1, "{$sokvag} har inte exakt en <h1>");
    }
});

it('annonserar flashmeddelanden och felsummeringar', function () {
    // Beslut 6. Ett "sparat" som bara syns är inget besked för den som inte
    // tittar på skärmen. Varje felrad bär antingen `role="alert"` — den
    // fristående summeringen — eller ett id som fältet pekar på med
    // `aria-describedby`, vilket är FormFields väg.
    $flash = genomgangKod()['components/FlashMessage.vue'] ?? null;

    expect($flash)->not->toBeNull()->toContain('role="status"');

    $granskade = 0;

    foreach (genomgangKod() as $sokvag => $kod) {
        foreach (genomgangTaggar($kod, 'p') as $rad) {
            if (stripos($rad['markup'], 'error') === false) {
                continue;
            }

            $granskade++;

            $harRoll = str_contains($rad['markup'], 'role="alert"');
            $harId = preg_match('/(^|\s):?id="/', $rad['markup']) === 1;
            $harBindning = str_contains($kod, 'aria-describedby') || str_contains($kod, 'describedBy');

            expect($harRoll || ($harId && $harBindning))->toBeTrue(sprintf(
                '%s:%d bär ett fel utan role="alert" och utan ett id ett fält kan peka på',
                $sokvag,
                $rad['rad'],
            ));
        }
    }

    expect($granskade)->toBeGreaterThan(10);
});

it('låter webbläsaren äga fokusfällan i varje overlay', function () {
    // Beslut 2. `<dialog>` fångar tabben medan den är öppen och släpper den
    // när den stängs — det är webbläsarens fokusfälla, inte vår. Ett eget
    // `aria-modal` eller en egen tabbhanterare är den fälla som fastnar.
    foreach (genomgangKod() as $sokvag => $kod) {
        expect($kod)->not->toContain('aria-modal', "{$sokvag} bygger en egen modal");

        expect($kod)->not->toMatch('/@keydown\.(tab|esc)/', "{$sokvag} hanterar tangentbordet i en egen fälla");
    }
});

it('stänger bildvisaren med Esc och lämnar fokus tillbaka till miniatyren', function () {
    $kod = genomgangKod()['components/AttachmentViewer.vue'] ?? null;

    expect($kod)->not->toBeNull()
        ->toContain('<dialog')
        ->toContain('@close=')
        ->toContain('showModal()')
        ->toContain('?.focus()');
});

it('förmedlar pausat, försenat och återkallat med ett ord och inte bara en nyans', function () {
    // Beslut 7:s andra stycke. Färgen får bära tillståndet bara tillsammans
    // med ett ord — den som inte ser nyansen ska ändå kunna läsa raden.
    $ord = [
        'components/TodoRow.vue' => 'item.schedule.paused',
        'components/OpenOccurrence.vue' => 'item.schedule.occurrence.overdue',
        'components/ItemLoanSection.vue' => 'item.loan.overdue',
        'components/CalendarFeedRow.vue' => 'calendar.row.revoked_badge',
        'components/WebhookEndpointRow.vue' => 'webhook.activate',
        'components/NotificationPreferenceRow.vue' => 'notifications.mode.',
    ];

    foreach ($ord as $fil => $nyckel) {
        expect(genomgangKod()[$fil] ?? null)->not->toBeNull("{$fil} saknas")->toContain($nyckel);
    }
});

it('sätter html lang ur den delade locale-propen även vid klientnavigering', function () {
    // Beslut 9. Rotvyn sätter attributet vid den första laddningen
    // (resources/views/app.blade.php, prövat i SprakTest); app.js håller det
    // färskt när språket byts med en Inertia-visit, vilket är vad
    // profilsidans locale-väljare gör.
    $kod = File::get(resource_path('js/app.js'));

    expect($kod)->toContain('document.documentElement.lang')
        ->toContain("'inertia:navigate'")
        ->toContain('props.locale');
});
