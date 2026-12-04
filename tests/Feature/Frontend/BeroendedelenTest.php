<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Issue 611 · Beroendena för sig, se
 * resources/js/components/ScheduleDependencySection.vue,
 * resources/js/pages/Containers/Items/Schedules/Edit.vue,
 * resources/js/pages/Containers/Items/Schedules/Show.vue och lang/en/ui.php.
 *
 * **Delen bor utanför formuläret.** Beroendena sparas direkt när de läggs
 * till eller tas bort (issue 1160). Ligger de under formulärets Save med
 * samma vikt som fälten ser de ut att höra till den sparoperationen, och en
 * användare som fyller i en titel och lägger till ett beroende tror att
 * titeln följde med. Därför står de i en egen `<section>` med rubriken
 * *Dependencies* efter formuläret, och redigeringssidan säger rakt ut att
 * ändringarna sparas direkt.
 *
 * **Sektionsrubrikerna blir h3.** Sidans egen rubrik är `<h1>`, den nya
 * delens är `<h2>`; de två nivåerna under den är då `<h3>`.
 *
 * **Förekomstnivån ritas inte när det inte finns någon öppen förekomst.** I
 * dag står rubriken kvar med en mening om att det inte finns några undantag.
 * En rubrik över en yta som inte finns säger att den finns. Meningen och
 * nyckeln `occurrence_none` tas bort, och komponenten ritar ingenting.
 *
 * Filen är ett källkodsprov, som BeroendevyTest: vyerna är Vue-filer utan
 * serveravgörande, och det som går att pröva är deras form och katalogens
 * texter. Beteendet — att ett tillägg sparas direkt och behåller formulärets
 * osparade ändringar — prövas i BeroendevyTest, som också äger rutt-proverna.
 */

const BEROENDEDELEN_SIDOR = [
    'pages/Containers/Items/Schedules/Edit.vue',
    'pages/Containers/Items/Schedules/Show.vue',
];

function beroendedelenKod(string $fil): string
{
    return File::get(resource_path("js/{$fil}"));
}

/*
 * Klart när: på Edit.vue och Show.vue står de två sektionerna i en <section>
 * med h2 *Dependencies* efter formuläret respektive uppgiftens innehåll, och
 * sektionernas rubriker är h3.
 */
it('ställer de två sektionerna i en egen del med h2 över h3 på båda sidorna', function () {
    foreach (BEROENDEDELEN_SIDOR as $fil) {
        $kod = beroendedelenKod($fil);

        // Delen är en <section> med en linje och luft ovanför, och h2:an är
        // det första som står i den.
        expect($kod)->toMatch('/<section\b[^>]*class="[^"]*\bborder-t\b[^"]*\bpt-\d[^"]*"[^>]*>\s*<h2\b[^>]*>\{\{ t\(\'item\.schedule\.dependency\.heading\'\) \}\}<\/h2>/');
    }

    // Redigeringssidan: delen ligger efter formuläret.
    $redigera = beroendedelenKod(BEROENDEDELEN_SIDOR[0]);

    expect(strpos($redigera, 'item.schedule.dependency.heading'))
        ->toBeGreaterThan(strpos($redigera, '<ScheduleForm'));

    // Visningssidan: delen ligger efter uppgiftens innehåll, alltså efter
    // historiken som är det sista som ritas ovanför.
    $visa = beroendedelenKod(BEROENDEDELEN_SIDOR[1]);

    expect(strpos($visa, 'item.schedule.dependency.heading'))
        ->toBeGreaterThan(strpos($visa, 'item.schedule.occurrence.history'));

    // Båda sektionerna står inne i delen, efter h2:an.
    foreach ([$redigera, $visa] as $kod) {
        $rubrik = strpos($kod, 'item.schedule.dependency.heading');

        expect(substr_count($kod, '<ScheduleDependencySection'))->toBe(2);

        preg_match_all('/<ScheduleDependencySection\b/', $kod, $traffar, PREG_OFFSET_CAPTURE);

        foreach ($traffar[0] as $traff) {
            expect($traff[1])->toBeGreaterThan($rubrik);
        }
    }

    // Komponentens egen rubrik är en h3: h2:an ägs av delen runt omkring.
    $sektion = beroendedelenKod('components/ScheduleDependencySection.vue');

    expect($sektion)->toContain('<h3 class="text-base font-semibold">{{ title(\'heading\') }}</h3>');
    expect($sektion)->not->toContain('<h2');
});

/*
 * Klart när: på Edit.vue står *Changes here are saved right away. They are not
 * part of Save above.* under *Dependencies*, och på Show.vue gör den inte det.
 */
it('säger att beroendena sparas direkt på redigeringssidan och tiger om det på visningssidan', function () {
    $redigera = beroendedelenKod(BEROENDEDELEN_SIDOR[0]);
    $visa = beroendedelenKod(BEROENDEDELEN_SIDOR[1]);

    expect($redigera)->toContain("t('item.schedule.dependency.saved_directly')");

    // Meningen står under rubriken.
    expect(strpos($redigera, 'item.schedule.dependency.saved_directly'))
        ->toBeGreaterThan(strpos($redigera, 'item.schedule.dependency.heading'));

    // Visningssidan har ingen skrivyta alls och därför ingen sådan mening.
    expect($visa)->not->toContain('saved_directly');

    expect(Lang::get('ui.item.schedule.dependency.saved_directly', [], 'en'))
        ->toBe('Changes here are saved right away. They are not part of Save above.');
});

/*
 * Klart när: texterna är de i tabellen, nycklarna `heading` och
 * `saved_directly` finns, och `occurrence_none` finns inte.
 */
it('bär de nya texterna och har lämnat occurrence_none', function () {
    $texter = [
        'heading_schedule' => 'Always waits for',
        'heading_occurrence' => 'Waits for, this time only',
        'note_schedule' => 'Every time this task comes up, it waits for the other task to be completed first.',
        'note_occurrence' => 'Applies to the current due date only. The next time starts without it.',
        'empty_schedule' => 'Doesn’t wait for anything.',
        'empty_occurrence' => 'Doesn’t wait for anything this time.',
        'remove_confirm_occurrence' => 'The exception is removed. Both tasks remain. Continue?',
    ];

    foreach ($texter as $nyckel => $varde) {
        expect(Lang::get("ui.item.schedule.dependency.{$nyckel}", [], 'en'))
            ->toBe($varde, "item.schedule.dependency.{$nyckel}");
    }

    $katalog = Lang::get('ui.item.schedule.dependency', [], 'en');

    expect($katalog)->toBeArray();
    expect($katalog)->toHaveKey('heading');
    expect($katalog)->toHaveKey('saved_directly');
    expect($katalog)->not->toHaveKey('occurrence_none');

    // Nyckeln är borta ur katalogen, och den mening som bar den likaså:
    // rubriken ska inte stå kvar över en del som inte ritas.
    expect(Lang::get('ui.item.schedule.dependency.occurrence_none', [], 'en'))
        ->toBe('ui.item.schedule.dependency.occurrence_none');

    $sektion = beroendedelenKod('components/ScheduleDependencySection.vue');

    expect($sektion)->not->toContain('occurrence_none');
});

/*
 * Klart när: ingen ny eller ändrad text under `item.schedule.dependency`
 * innehåller ordet *occurrence*.
 */
it('nämner inte occurrence i någon text under dependency', function () {
    $katalog = Lang::get('ui.item.schedule.dependency', [], 'en');

    expect($katalog)->toBeArray();

    foreach ($katalog as $nyckel => $varde) {
        expect(str_contains(mb_strtolower((string) $varde), 'occurrence'))
            ->toBeFalse("item.schedule.dependency.{$nyckel} nämner occurrence");
    }
});

/*
 * Klart när: för en uppgift utan öppen förekomst ritas *Waits for, this time
 * only* inte på någon av sidorna. Med en öppen förekomst ritas den som i dag.
 *
 * Komponenten får `active` av båda sidorna, och nivån `occurrence` ritas bara
 * när flaggan är sann. Schemanivån ritas alltid.
 */
it('ritar inte delen för den här gången när uppgiften saknar öppen förekomst', function () {
    $sektion = beroendedelenKod('components/ScheduleDependencySection.vue');

    expect($sektion)->toContain('<section v-if="visible"');
    expect($sektion)->toContain("props.level !== 'occurrence' || props.active");

    // Ingen egen gren kvar för det tomma fallet: ingenting ritas.
    expect($sektion)->not->toContain('occurrence_none');
    expect($sektion)->not->toContain('v-if="! active"');

    // Båda sidorna skickar den öppna förekomstens flagga.
    foreach (BEROENDEDELEN_SIDOR as $fil) {
        expect(beroendedelenKod($fil))->toContain(':active="hasOpenOccurrence"');
    }

    // Visningssidan ritar inte heller rubriken över en del som blir tom.
    expect(beroendedelenKod(BEROENDEDELEN_SIDOR[1]))
        ->toContain('props.hasOpenOccurrence && occurrenceDependencyRows.value.length > 0');
});
