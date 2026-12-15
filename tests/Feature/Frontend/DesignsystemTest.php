<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 424 · Designtokens i @theme, issue 425 · Primitiverna, issue
 * 426 · Ytorna och issue 182 · Itemets sektioner, se [[ADR-0042 Designsystemet]]
 * § Beslut.
 *
 * **Det här är ett källkodsprov, inte ett sidprov.** Issuerna bygger nästan
 * ingenting som syns: 424 flyttar fjorton färgroller, fem typsteg och tre
 * radier ur ADR:ens tabell och in i `@theme` och bevisar dem på två befintliga
 * komponenter; 425 bygger knappen och de fyra formulärkontrollerna och
 * migrerar fem formulär till dem; 426 bygger de fem ytorna — kortet, brickan,
 * listraden, tom-tillståndet och taltutan — och ritar containerns tal med den
 * sista. Det som går att pröva på serversidan är därför formen på källkoden —
 * att varje roll ADR:en namnger finns som token, att de migrerade filerna inte
 * bär råa färgklasser, att fokusringen blev en token i stället för en
 * nollställd outline, att ingen kontroll smugit in en egen validering, och att
 * var och en av de fem ytorna bär sina egna slots och tillstånd.
 *
 * **Det som INTE prövas här** är det som kräver en webbläsare: att värdena ser
 * ut som bilderna, att kontrasten håller, och att tangentbordet hittar ringen.
 * Handprovet står i PR-kroppen.
 *
 * Kommentarer rensas bort före varje kontroll, precis som i
 * tests/Feature/Frontend/GenomgangTest.php: filerna är fulla av svensk prosa
 * som förklarar varför, och en regel som letar efter `text-slate-800` ska inte
 * kunna nöjas av en mening i ett docblock.
 *
 * Hjälparna har prefixet `design` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Källkoden med kommentarer borta. Samma tre slag som GenomgangTest rensar:
 * blockkommentarer, HTML-kommentarer och radkommentarer.
 */
function designUtanKommentarer(string $kod): string
{
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * De två komponenter issuen migrerar — och bara dem — med kommentarer borta.
 *
 * Resten av resources/js bär råa färgklasser med flit: knappen och
 * formulärkontrollerna ägs av issue 98, kortet, brickan, listraden,
 * tom-tillståndet och taltutan av issue 99. En regel över hela katalogen hade
 * fällt trettiosex filer i dag och sagt ingenting om den här ändringen.
 *
 * @return array<string, string> relativ sökväg → källkod utan kommentarer
 */
function designKomponenter(): array
{
    $filer = [];

    foreach (['components/FormField.vue', 'components/FlashMessage.vue'] as $sokvag) {
        $filer[$sokvag] = designUtanKommentarer(File::get(resource_path("js/{$sokvag}")));
    }

    return $filer;
}

/**
 * De fem befintliga formulär issue 425 migrerar till primitiverna. En lista
 * och inte två: proven nedan pekar på samma fem filer, och en som glider isär
 * hade mätt något annat än det den påstår.
 *
 * @return array<int, string> relativa sökvägar
 */
function designFormular(): array
{
    return [
        'components/ItemForm.vue',
        'components/TagCreateForm.vue',
        'components/CategoryCreateForm.vue',
        'components/InvitationForm.vue',
        'components/ScheduleForm.vue',
    ];
}

/**
 * Filerna issue 425 äger: knappen, de fyra kontrollerna, och de fem befintliga
 * formulär som nu består av dem.
 *
 * Rutan är smal med flit och av samma skäl som i issue 424: resten av
 * resources/js bär råa färgklasser tills en sida ändå byggs om (ADR-0042
 * § Konsekvenser). Provet gäller den ändring som är gjord, och kontrollerna
 * räknas hit — en rå färgklass i knappen hade varit exakt samma fel som en i
 * formuläret.
 *
 * De fem namnges och globbas inte: `Ui*.vue` rymmer sedan issue 426 också
 * ytorna, och ett prov vars mängd växer av en annan issues filer mäter något
 * annat än det påstår. Ytorna har sitt eget prov strax nedanför, med sin egen
 * räkning.
 *
 * @return array<string, string> relativ sökväg → källkod utan kommentarer
 */
function designPrimitiverna(): array
{
    $filer = [];

    foreach (['UiButton', 'UiInput', 'UiSelect', 'UiTextarea', 'UiCheckbox'] as $namn) {
        $sokvag = "components/{$namn}.vue";
        $filer[$sokvag] = designUtanKommentarer(File::get(resource_path("js/{$sokvag}")));
    }

    foreach (designFormular() as $sokvag) {
        $filer[$sokvag] = designUtanKommentarer(File::get(resource_path("js/{$sokvag}")));
    }

    return $filer;
}

/**
 * De fem ytorna ur issue 426: kortet, brickan, listraden, tom-tillståndet och
 * taltutan. Se [[ADR-0042 Designsystemet]] § Beslut — kärnkomponenterna är
 * åtta och uttömmande för bilderna, och de fem här är de som återstår när
 * knappen, formulärkontrollen och flikraden (issue 100) räknats bort.
 *
 * Namngivna med flit, som i designPrimitiverna: provet ska bevisa att de FEM
 * finns — en glob över `Ui*.vue` hade blivit grön av fem filer med fel namn,
 * och den här issuen är till för att ingen sjätte byggs på spekulation.
 *
 * @return array<string, string> relativ sökväg → källkod utan kommentarer
 */
function designYtorna(): array
{
    $filer = [];

    foreach (['UiCard', 'UiBadge', 'UiListRow', 'UiEmptyState', 'UiStat'] as $namn) {
        $sokvag = "components/{$namn}.vue";
        $filer[$sokvag] = designUtanKommentarer(File::get(resource_path("js/{$sokvag}")));
    }

    return $filer;
}

/**
 * Flikraden ur issue 100. Den är den elfte `Ui*.vue` och den nollställer en
 * outline som knappen och kontrollerna — men den hör inte till någon av deras
 * listor: `designPrimitiverna` och `designYtorna` räknar fem var och ska
 * fortsätta göra det. Därför står den för sig, och är med i fokusringsprovet
 * nedan av samma skäl som de andra: en komponent som nollställer en outline
 * utan en ring som tar över river tangentbordsarbetet i issue 68a och 68b.
 *
 * @return array<string, string> relativ sökväg → källkod utan kommentarer
 */
function designFlikraden(): array
{
    return [
        'components/UiTabs.vue' => designUtanKommentarer(
            File::get(resource_path('js/components/UiTabs.vue')),
        ),
    ];
}

/**
 * Itemets sektioner ur issue 182: bilagorna, utlåningen, relationerna och
 * itemsidan själv. Fyra filer med flest råa färgklasser i frontenden, och den
 * sista gruppen i milstolpen som migreras i ett svep.
 *
 * Namngivna med flit, som designPrimitiverna och designYtorna: provet ska
 * bevisa att de FYRA finns — en glob hade blivit grön av fyra filer med fel
 * namn, och resten av resources/js bär råa färgklasser tills en sida ändå
 * byggs om ([[ADR-0042 Designsystemet]] § Konsekvenser).
 *
 * @return array<int, string> relativa sökvägar
 */
function designItemsektionerna(): array
{
    return [
        'components/ItemAttachmentSection.vue',
        'components/ItemLoanSection.vue',
        'components/ItemLinkForm.vue',
        'pages/Containers/Items/Show.vue',
    ];
}

/**
 * Råa färgklasser i en fil: en palettfärg, eller svart eller vitt, efter ett
 * verktyg som målar. Adressen till sanningen är ADR-0042 § Beslut — rollen ska
 * komma ur `@theme`, och en palettfärg är den färg rollen skulle ha ersatt.
 *
 * @return array<int, string> avvikelser som läsbara rader, tomt när filen är ren
 */
function designRaaFargklasser(string $sokvag, string $kod): array
{
    $palett = 'slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose';
    $verktyg = 'text|bg|border|ring|outline|divide|from|via|to|fill|stroke|placeholder|decoration|shadow|accent|caret';

    preg_match_all(
        '/\b(?:'.$verktyg.')-(?:(?:'.$palett.')-\d{2,3}|white|black)\b/',
        $kod,
        $träffar,
        PREG_OFFSET_CAPTURE,
    );

    return array_map(fn (array $träff): string => sprintf(
        '%s:%d använder %s — rollen ska komma ur @theme',
        $sokvag,
        substr_count(substr($kod, 0, $träff[1]), "\n") + 1,
        $träff[0],
    ), $träffar[0]);
}

/**
 * `<script setup>`-blocket i en .vue-fil, med kommentarer borta.
 */
function designScriptSetup(string $kod): string
{
    preg_match('#<script setup>(.*?)</script>#s', $kod, $träffar);

    return $träffar[1] ?? '';
}

/**
 * Varje `class`-attribut i en fil, som rå klass-sträng.
 *
 * Attributvärdet matchas med citattecken runt om, så ett `>` inuti ett värde
 * inte avslutar något i förtid — samma form som genomgangTaggar. `[^"]` går
 * över radbrytning, så ett attribut skrivet på flera rader fångas som ett.
 *
 * @return array<int, array{rad: int, klasser: string}>
 */
function designKlasser(string $kod): array
{
    preg_match_all('/class="([^"]*)"/', $kod, $träffar, PREG_OFFSET_CAPTURE);

    return array_map(fn (array $träff): array => [
        'rad' => substr_count(substr($kod, 0, $träff[1]), "\n") + 1,
        'klasser' => $träff[0],
    ], $träffar[1]);
}

/**
 * Varje anrop av en Ui-kontroll i en fil: komponentnamn, rå markup och rad.
 *
 * Attributen matchas med citattecken runt om, som i designKlasser: ett `>`
 * inuti ett attributvärde hade annars avslutat taggen i förtid, och en
 * kontroll vars id stod efter det hade setts som id-lös.
 *
 * @return array<int, array{namn: string, markup: string, rad: int}>
 */
function designKontrollanrop(string $kod): array
{
    preg_match_all(
        '#<(UiInput|UiSelect|UiTextarea|UiCheckbox)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#s',
        $kod,
        $träffar,
        PREG_OFFSET_CAPTURE,
    );

    $anrop = [];

    foreach ($träffar[0] as $i => $hel) {
        $anrop[] = [
            'namn' => $träffar[1][$i][0],
            'markup' => $hel[0],
            'rad' => substr_count(substr($kod, 0, $hel[1]), "\n") + 1,
        ];
    }

    return $anrop;
}

it('har varje roll i ADR-0042 som token', function () {
    // Adressen till sanningen är ADR-0042 § Beslut. VÄRDENA prövas inte här —
    // de bor i ADR:en, och en tabell som står på två ställen glider isär. Det
    // som prövas är att varje roll finns: en roll som saknas är en komponent
    // som faller tillbaka på en palettfärg, och då är issuen ogjord.
    $css = designUtanKommentarer(File::get(resource_path('css/app.css')));

    $fargroller = [
        '--color-shell',
        '--color-shell-active',
        '--color-surface',
        '--color-surface-muted',
        '--color-surface-sunken',
        '--color-border',
        '--color-ink',
        '--color-ink-muted',
        '--color-ink-subtle',
        '--color-accent',
        '--color-accent-soft',
        '--color-danger',
        '--color-warning',
        '--color-success',
    ];

    $typsteg = ['--text-meta', '--text-body', '--text-title', '--text-heading', '--text-display'];

    $radier = ['--radius-card', '--radius-control', '--radius-pill'];

    // Siffrorna är ADR:ens, inte mina: fjorton färgroller i tabellen, fem
    // typsteg och tre radier i meningen under den.
    expect(count($fargroller))->toBe(14);
    expect(count($typsteg))->toBe(5);
    expect(count($radier))->toBe(3);

    foreach ([...$fargroller, '--color-focus', ...$typsteg, ...$radier] as $token) {
        // Kolon följt av ett värde, inte bara namnet: en token som nämns i
        // förbigående är ingen token.
        expect($css)->toMatch(
            '/'.preg_quote($token, '/').':\s*\S/',
            "{$token} saknas i @theme — rollen står i ADR-0042 § Beslut",
        );
    }
});

it('bär inga råa färgklasser i FormField och FlashMessage', function () {
    // Ett `text-slate-800` är en färg någonstans i markupen; ett `text-ink` är
    // en roll. Provet gäller bara de två filerna — de trettiosex andra
    // migreras av issue 425 och 99, och att fälla dem här hade varit att göra
    // deras arbete i förväg.
    foreach (designKomponenter() as $sokvag => $kod) {
        expect(designRaaFargklasser($sokvag, $kod))->toBe([]);
    }
});

it('bär inga råa färgklasser i de fem migrerade formulären', function () {
    // Samma regel, men över de filer issue 425 rör: formulären och de
    // komponenter de nu består av. En rå färgklass kvar i någon av dem är den
    // sextonde knappen — arbetet halvgjort, och ingen regel hade sett det.
    $filer = designPrimitiverna();

    // Fyra kontroller och en knapp. Glober filerna bort blir loopen nedan
    // tyst, och ett tyst prov är värre än inget.
    expect(array_filter(
        array_keys($filer),
        fn (string $sokvag): bool => str_starts_with($sokvag, 'components/Ui'),
    ))->toHaveCount(5);

    foreach ($filer as $sokvag => $kod) {
        expect(designRaaFargklasser($sokvag, $kod))->toBe([]);
    }
});

it('bär inga råa färgklasser i taxonomiväljaren', function () {
    // Väljaren ur issue 336 är ny och bygger på rollerna ur @theme från början.
    // Den ligger utanför `designFormular()` med flit: den listan är de fem
    // formulär issue 425 migrerade, och provet för dem räknar fem.
    $sokvag = 'components/TaxonomyPicker.vue';
    $kod = designUtanKommentarer(File::get(resource_path("js/{$sokvag}")));

    expect($kod)->toContain('bg-accent-soft');
    expect(designRaaFargklasser($sokvag, $kod))->toBe([]);
});

it('bär inga råa färgklasser i itemets sektioner', function () {
    // Samma regel och samma `$palett` som provet för de fem migrerade
    // formulären ovan, men över de fyra filer issue 182 rör. De har flest råa
    // färgklasser i frontenden, och en kvarvarande `text-slate-600` i någon av
    // dem är samma halvgjorda arbete som den sextonde knappen: rollen ska
    // komma ur @theme, inte ur en palett.
    $filerna = designItemsektionerna();

    // Fyra, namngivna och räknade — glider listan isär blir loopen nedan tyst,
    // och ett tyst prov är värre än inget.
    expect($filerna)->toHaveCount(4);

    foreach ($filerna as $sokvag) {
        $kod = designUtanKommentarer(File::get(resource_path("js/{$sokvag}")));

        expect(designRaaFargklasser($sokvag, $kod))->toBe([]);
    }
});

it('bär ingen egen klientvalidering i Ui-kontrollerna', function () {
    // Mönstret från issue 51 § Beslut 9 står kvar: valideringen bor på
    // servern, i samma FormRequest som `/api` använder ([[ADR-0021
    // Frontendteknik]]). En kontroll som smyger in en egen regel i JavaScript
    // bygger den sextonde varianten av samma fel — den avvisar något servern
    // hade accepterat, eller tvärtom, och `/api` och webben börjar svara olika
    // på samma kropp.
    //
    // `required` och `min` i markupen är tillåtna och syns därför inte här:
    // de ger tangentbords- och skärmläsarstöd. Provet gäller `<script setup>`.
    $förbjudna = ['watch(', 'new RegExp', '.test(', 'minlength', 'maxlength', 'pattern', 'useForm'];

    $kontroller = array_filter(
        designPrimitiverna(),
        fn (string $sokvag): bool => str_starts_with($sokvag, 'components/Ui'),
        ARRAY_FILTER_USE_KEY,
    );

    expect($kontroller)->toHaveCount(5);

    foreach ($kontroller as $sokvag => $kod) {
        $script = designScriptSetup($kod);

        foreach ($förbjudna as $markör) {
            expect($script)->not->toContain($markör, sprintf(
                '%s bär %s i <script setup> — valideringen bor i FormRequesten',
                $sokvag,
                $markör,
            ));
        }
    }
});

it('bär id på varje Ui-kontroll i de fem migrerade formulären', function () {
    // `id` är en `required` prop på de fyra kontrollerna, och det är ett
    // dev-läges-kontrakt: en varning ingen läser är inget skydd, och 68a
    // § Beslut 3 valde ett källkodsprov av just det skälet. Regeln flyttade
    // från formulären in i komponenterna när issue 425 byggde dem, och provet
    // följer med.
    //
    // Skälet står i issue 51 § Beslut 9: FormField äger etiketten och binder
    // den med `for`, och en kontroll utan `id` får ett `for` som pekar på
    // ingenting — skärmläsaren får ett namnlöst fält.
    //
    // GenomgangTests *"knyter varje etikett till sitt fält med for och id"*
    // står kvar orörd: den mäter fortfarande de komponenter som inte
    // migrerats, och den hade slutat se de här fälten i samma stund de bytte
    // till en komponent.
    $formularen = designFormular();
    $anrop = 0;

    expect($formularen)->toHaveCount(5);

    foreach ($formularen as $sokvag) {
        $kod = designUtanKommentarer(File::get(resource_path("js/{$sokvag}")));

        foreach (designKontrollanrop($kod) as $kontroll) {
            $anrop++;

            expect($kontroll['markup'])->toMatch('/(^|\s):?id="/', sprintf(
                '%s:%d är en <%s> utan id — FormFields for pekar då på ingenting',
                $sokvag,
                $kontroll['rad'],
                $kontroll['namn'],
            ));
        }
    }

    // Ett prov som letar i en tom mängd är tyst, och ett tyst prov är värre än
    // inget. Golvet är de 19 anrop som finns sedan issue 420 tog bort de sex
    // fasta fälten ur ItemForm — de ritas nu som containerns fält av
    // FieldValueField i stället för av FormField + UiInput.
    expect($anrop)->toBeGreaterThanOrEqual(19);
});

it('ger UiButton fyra varianter och två storlekar', function () {
    $kod = designUtanKommentarer(File::get(resource_path('js/components/UiButton.vue')));

    // Fyra varianter, namngivna i ADR-0042 § Beslut: knappen är EN
    // kärnkomponent, och de femton uppsättningar klasser den ersätter var
    // varianter av samma sak. Ett namn till här är den sextonde.
    foreach (['primary', 'secondary', 'quiet', 'danger'] as $variant) {
        expect($kod)->toMatch(
            "/\b{$variant}:/",
            "UiButton saknar varianten {$variant} — den står i ADR-0042 § Beslut",
        );
    }

    // Två storlekar. Den mindre kan inte heta `sm`: GenomgangTest läser `sm:`
    // som en brytpunkt, och den enda brytpunkten uppåt är `md:`.
    expect($kod)->toMatch('/\bmd:/', 'UiButton saknar storleken md');
    expect($kod)->toMatch('/\bcompact:/', 'UiButton saknar storleken compact');

    // Träffytan är 44 px i BÅDA storlekarna (issue 68a § Beslut 3). Den bor i
    // den statiska klassen, alltså för varje knapp — en storlek som tappade
    // den vore en knapp en tumme inte träffar.
    expect($kod)->toMatch('/\bmin-h-11\b/', 'UiButton har en träffyta under 44 px');
});

it('gör fokusringen till en token och inte en nollställd outline', function () {
    // Regeln ur [[ADR-0042 Designsystemet]] § Beslut, och skälet till att den
    // står i FormFields docblock: 68a och 68b gick igenom hela frontenden med
    // tangentbord. En `outline-none` utan ersättning river det arbetet.
    //
    // Mängden växer med varje issue som migrerar en komponent: regeln gäller
    // varje fil som nollställer en outline, inte bara de två första. Issue 425
    // lägger till knappen och de fyra kontrollerna, och alla fem bär
    // `focus-visible:` — ringen hör till tangentbordet, och webbläsarens egen
    // heuristik låter ett textfält matcha den även vid musklick. FormFields
    // felmeddelande bär `focus:`; det fokuseras av kod, inte av en tabb.
    // Issue 426:s fem ytor är med av samma skäl: en yta som senare får en
    // fokuserbar rad ska mötas av regeln och inte av ett tomt prov. Issue
    // 100:s flikrad likaså: den nollställer en outline precis som knappen, och
    // en flik utan synlig ring är en flik tangentbordet tappar.
    $komponenter = [
        ...designKomponenter(),
        ...designPrimitiverna(),
        ...designYtorna(),
        ...designFlikraden(),
    ];

    foreach ($komponenter as $sokvag => $kod) {
        foreach (designKlasser($kod) as $klass) {
            if (! str_contains($klass['klasser'], 'outline-none')) {
                continue;
            }

            $var = "{$sokvag}:{$klass['rad']}";

            // Ringen tar över efter outline: två pixlar, som ADR:en säger.
            expect($klass['klasser'])->toMatch(
                '/focus(-visible)?:ring-2/',
                "{$var} nollställer outline utan en ring som tar över",
            );

            // Och den är `--color-focus`, inte en palettfärg. Utan de två
            // bokstäverna är ringen currentColor, alltså fel färg så fort
            // texten byter roll.
            expect($klass['klasser'])->toMatch(
                '/focus(-visible)?:ring-focus/',
                "{$var} sätter en ring utan --color-focus",
            );
        }
    }

    // Positivt prov, och det som håller regeln levande: FormField är filen
    // med en outline att ersätta — fältets felmeddelande fokuseras med kod
    // (useErrorFocus), och den som inte ser var fokus hamnade har tappat
    // tråden. Provet ovan blir tyst den dag `outline-none` försvinner; det
    // här fångar att ringen försvann med den.
    expect($komponenter['components/FormField.vue'])->toMatch(
        '/focus(-visible)?:(ring|outline)-focus/',
        'FormField sätter ingen fokusring i --color-focus',
    );
});

/*
 * ---------------------------------------------------------------------------
 * Issue 426 · Ytorna.
 *
 * Samma sorts källkodsprov och av samma skäl: de fem komponenterna är rena
 * former — vad som står i dem kommer ur slotarna, och bilderna skiljer sig
 * bara i vad som står där. Det som går att avgöra utan webbläsare är att
 * formen FINNS och att den bär roller och inte färger. Hur den ser ut mot
 * bilden, och att kontrasten håller, står i PR-kroppens handprov.
 * ---------------------------------------------------------------------------
 */

it('de fem ytkomponenterna finns och bär bara tokens', function () {
    // De FEM, namngivna och räknade. En glob över `Ui*.vue` hade blivit grön
    // av fem filer med fel namn, och en sjätte yta är precis vad issuen inte
    // vill ha.
    expect(array_keys(designYtorna()))->toBe([
        'components/UiCard.vue',
        'components/UiBadge.vue',
        'components/UiListRow.vue',
        'components/UiEmptyState.vue',
        'components/UiStat.vue',
    ]);

    // Och tokenregeln gäller katalogen, inte bara de fem: en rå färgklass i en
    // yta är samma fel som en i knappen — rollen ska komma ur `@theme`, och
    // `text-slate-800` är den färg rollen ersatte. Regeln står över globben så
    // att en femtonde `Ui*.vue` möts av den och inte av tystnad; SprakTest räknar
    // samma katalog och fäller den som en övertalig komponent.
    //
    // Fjorton i dag: de fem primitiverna (issue 425), de fem ytorna (issue
    // 426), flikraden (issue 100), arket (issue 152), ikonen (issue 282) och
    // bekräftelsedialogen (issue 330).
    $granskade = 0;

    foreach (File::glob(resource_path('js/components/Ui*.vue')) as $fil) {
        $granskade++;

        expect(designRaaFargklasser(
            'components/'.basename($fil),
            designUtanKommentarer(File::get($fil)),
        ))->toBe([]);
    }

    expect($granskade)->toBe(14);
});

it('kortet tar rubrik och åtgärd som slots', function () {
    $kod = designYtorna()['components/UiCard.vue'];

    // Rubriken och åtgärden är slots och inte proppar per variant: bilderna
    // skiljer sig bara i vad som står i raden, och en propp per variant hade
    // vuxit varje gång en femte bild kom.
    expect($kod)->toMatch('/<slot[^>]*name="heading"/', 'UiCard tar ingen rubrik som slot');
    expect($kod)->toMatch('/<slot[^>]*name="action"/', 'UiCard tar ingen åtgärd som slot');

    // Åtgärden är VALFRI: raden ritas utan den, och frågan gäller om slotten
    // finns och aldrig om den är tom.
    expect($kod)->toContain('$slots.action');

    // Innehållet under rubrikraden är standard-sloten.
    expect($kod)->toMatch('/<slot\s*\/>/', 'UiCard har ingen innehållsslot');

    // Och kortet har bara en propp, `fill` (issue 2412 · ADR-0126 § 6) — en
    // `variant` hade varit bildernas varianter gjorda till kod.
    expect($kod)->toContain('defineProps({')
        ->and($kod)->toContain('fill: { type: Boolean, default: false }')
        ->and(substr_count($kod, ': { type:'))->toBe(1);
});

/*
 * #2155: `overflow-hidden` finns för bildens hörn. Ovillkorlig skär den bort
 * allt som med flit ritas utanför ramen, som listan efter `[[`.
 */
it('kortet klipper sitt innehåll bara när det har en bild', function () {
    $kod = designYtorna()['components/UiCard.vue'];

    preg_match('/<section\b[^>]*>/', $kod, $träffar);
    $ram = $träffar[0] ?? '';

    // Villkoret är `media`-slotten, så kortet med bild skär fortfarande
    // bildens hörn mot sin radie.
    expect($ram)->toContain('\'overflow-hidden\': $slots.media')
        ->and($ram)->toContain('rounded-card');

    // Den fasta klasslistan klipper inte, men behåller minsta bredden noll
    // som klippningen gav kortet i ett rutnät.
    preg_match('/\sclass="([^"]*)"/', $ram, $fast);
    $klasser = explode(' ', $fast[1] ?? '');

    expect($klasser)->not->toContain('overflow-hidden')
        ->and($klasser)->toContain('min-w-0');

    // Och klippningen står ingen annanstans i filen än på ytan runt
    // standardslotten med `fill` (issue 2412), där panelens höjd är fast.
    expect(substr_count($kod, 'overflow-hidden'))->toBe(2)
        ->and($kod)->toContain('flex min-h-0 flex-1 flex-col overflow-hidden');
});

it('brickan har fyra tillstånd', function () {
    $kod = designYtorna()['components/UiBadge.vue'];

    // ADR-0042 § Beslut namnger rollerna: OK, varning, fara och neutral.
    foreach (['ok', 'warning', 'danger', 'neutral'] as $tillstand) {
        expect($kod)->toMatch(
            "/\b{$tillstand}:/",
            "UiBadge saknar tillståndet {$tillstand} — rollerna står i ADR-0042 § Beslut",
        );
    }

    // Fyra och inte fler. Ett femte tillstånd är en nyans någon hittade på,
    // och raderna nedan fäller både en femte roll och en roll som bytts bort
    // — även en femte roll vars färgklass inte står i listan här.
    preg_match('/const STATES = \{([^}]*)\};/s', $kod, $states);
    preg_match_all('/^\s*(\w+):/m', $states[1] ?? '', $nycklar);

    expect($nycklar[1])->toBe(['ok', 'warning', 'danger', 'neutral']);

    // Neutral bär `text-ink-on-sunken` och inte `text-ink`: `.shell-tone`
    // binder om `--color-ink` till vitt, och brickans yta är ljus också där
    // (issue 2154). `(?!-)` gör matchningen exakt, så ett återinfört
    // `text-ink` eller `text-ink-muted` inte kan passera som rätt roll.
    preg_match_all('/text-(success|warning|danger|ink-on-sunken)\b(?!-)/', $kod, $träffar);

    expect($träffar[1])->toBe(['success', 'warning', 'danger', 'ink-on-sunken']);
});

it('den neutrala brickans textroll är oberoende av skalet', function () {
    $css = File::get(resource_path('css/app.css'));

    // Rollen finns i `@theme` med brickans mörka textvärde.
    preg_match('/@theme\s*\{([^}]*)\}/s', $css, $tema);
    expect($tema[1] ?? '')->toMatch('/--color-ink-on-sunken:\s*#0f172a;/');

    // Och `.shell-tone` binder INTE om den: brickans yta är ljus också inuti
    // den mörka sidopanelen, så texten får inte följa skalets omkopplade
    // textroller. Utan den här raden hade ett `text-ink` kunnat smyga tillbaka
    // utan att något prov sade ifrån (issue 2154).
    preg_match('/\.shell-tone\s*\{([^}]*)\}/s', $css, $skal);
    expect($skal[1] ?? '')->not->toMatch('/--color-ink-on-sunken/');
});

it('tom-tillståndet skiljer inget alls från inget som matchar', function () {
    $kod = designYtorna()['components/UiEmptyState.vue'];

    // Två lägen. `empty` är första gången — här finns ingenting än. `filtered`
    // är en fråga utan träff: här FINNS rader, och det är filtret som ska
    // ändras. Att rita dem lika hade sagt till en användare med fyrtio items
    // att hon inte har några.
    expect($kod)->toMatch('/\bempty:/', 'UiEmptyState saknar läget empty');
    expect($kod)->toMatch('/\bfiltered:/', 'UiEmptyState saknar läget filtered');

    // Läget väljs ur proppen, och de två ger olika ytor — annars är de två
    // orden samma yta med två namn.
    expect($kod)->toContain('MODES[props.mode]');

    preg_match_all('/(empty|filtered):\s*\'([^\']+)\'/', $kod, $träffar);

    expect($träffar[1])->toBe(['empty', 'filtered']);
    expect($träffar[2][0])->not->toBe($träffar[2][1]);
});

/*
 * Klart när: `UiEmptyState` utan `headingLevel` ritar titeln som `<p>` med
 * samma klasser som förut, och med `headingLevel` 2–6 som motsvarande `<h2>`–
 * `<h6>` med samma klasser (issue 563).
 *
 * Ett källkodsprov: formen är en tabell 2–6 → `h2`–`h6` och ett förval som
 * faller tillbaka på `p`, ritat med `<component :is>` — en `v-if`-kedja hade
 * gjort samma sak med sex grenar att glömma en i.
 */
it('tom-tillståndets titel är en rubrik bara när nivån sägs', function () {
    $kod = designYtorna()['components/UiEmptyState.vue'];

    // Titeln ritas ur en computed genom `<component :is>`, inte ur en kedja
    // av `v-if`.
    expect($kod)->toContain('<component :is="titleTag"');
    expect($kod)->not->toContain('v-else-if');

    // Tabellen: 2–6 → h2–h6. Utan proppen — och med ett värde utanför 2–6 —
    // faller `?? 'p'` tillbaka på dagens `<p>`.
    preg_match_all("/\b([2-6]):\s*'(h[2-6])'/", $kod, $träffar);

    expect($träffar[1])->toBe(['2', '3', '4', '5', '6'])
        ->and($träffar[2])->toBe(['h2', 'h3', 'h4', 'h5', 'h6']);

    expect($kod)->toContain('headingLevel: { type: Number, default: null }')
        ->toContain("TITLE_TAGS[props.headingLevel] ?? 'p'");

    // Klasserna är desamma som `<p>`:n bar: utseendet ändras inte.
    expect($kod)->toContain('class="text-title text-ink"');
});

/*
 * Klart när: docblocket i `UiEmptyState` beskriver när `headingLevel` ska
 * användas och hänvisar till issue 563.
 *
 * Kommentarer rensas bort i varje annan kontroll här; det här provet läser
 * dem med flit. Stycket står före `defineProps`, så proppens egen rad kan
 * inte nöja kontrollen.
 */
it('tom-tillståndets docblock säger när titeln är en rubrik', function () {
    $rå = File::get(resource_path('js/components/UiEmptyState.vue'));
    $docblock = substr($rå, 0, (int) strpos($rå, 'defineProps'));

    expect($docblock)->toContain('headingLevel')
        ->toContain('issue 563');
});

/*
 * Klart när: ingen annan anropare av `UiEmptyState` än `Search.vue` skickar
 * `heading-level` (issue 563).
 *
 * De andra ytorna står under en sektions egen rubrik, och där är titeln text.
 * En glob över resources/js och inte en lista: en ny anropare som sätter
 * nivån ska mötas av det här provet och inte av tystnad.
 */
it('bara sökvyn säger vilken rubriknivå tomläget har', function () {
    $anropare = [];

    foreach (File::allFiles(resource_path('js')) as $fil) {
        if (str_ends_with($fil->getFilename(), 'UiEmptyState.vue')) {
            continue;
        }

        $kod = File::get($fil->getPathname());

        if (str_contains($kod, 'heading-level') || str_contains($kod, 'headingLevel')) {
            $anropare[] = str_replace(resource_path('js').'/', '', $fil->getPathname());
        }
    }

    expect($anropare)->toBe(['pages/Search.vue']);
});
