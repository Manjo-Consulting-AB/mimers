<?php

use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\put;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2207 · Växeln för uppgifter användaren inte kan bocka av, se
 * [[ADR-0052 Uppgifternas listor och uppgifter utan datum]]
 * § Uppföljning 2026-12-08 — dashboardens uppgiftspanel,
 * App\Http\Controllers\Settings\TaskPreferenceController,
 * App\Actions\Schedule\ListTodo, App\Http\Controllers\DashboardController,
 * resources/js/components/ReadOnlyTasksToggle.vue,
 * resources/js/components/DashboardTasksPanel.vue och lang/en/ui.php.
 *
 * Filen bevisar gränserna issuen är byggd kring:
 *
 * 1. **Kolumnen har förvalet sant** — en ny användare ser samma rader som i
 *    dag utan att ha rört växeln.
 * 2. **Bara det fält som skickas skrivs** — de två växlarna är oberoende, och
 *    en tom kropp eller ett värde som inte är en boolean är ett fel.
 * 3. **Filtret läser `can.update`** — samma flagga som `TodoRow` ritar
 *    avbockningsknappen ur. En rad i en container delad med läsrätt och en
 *    rad i ett fryst ägarkonto döljs; en rad hon kan bocka av står kvar.
 * 4. **Filtret läggs på före klippningen** — dolda rader tar inte platser, så
 *    panelen fyller fortfarande upp till fem.
 * 5. **Bara panelen läser växeln** — `/tasks`, brickorna, containerkorten och
 *    `GET /api/todo` ger samma svar med växeln av som på.
 * 6. **Växeln är en switch** med `aria-checked` och etiketten ur `lang/`.
 *
 * Hjälparna med prefixet `todovy` kommer ur tests/Support/Delade/Todovy.php —
 * Pest lägger alla testfiler i samma namnrymd, och de delas med
 * tests/Feature/Frontend/UppgiftsvaxelTest.php. Bara `lasbar*` är nya här.
 *
 * **Klockan pinnas till mitt på dagen UTC** ([[ADR-0044 Användarens dag]]) av
 * samma skäl som i UppgiftsvaxelTest: urvalet och grupperingen räknar mot
 * användarens dag, och utan pinnen är filen väggklockeberoende.
 */
beforeEach(function () {
    Carbon::setTestNow(Carbon::today()->setTime(12, 0));
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Stänger av växeln på användaren — samma skrivning som
 * TaskPreferenceController gör, men utan en request emellan.
 */
function lasbarStangAv(User $anvandare): User
{
    $anvandare->update(['show_read_only_tasks' => false]);

    return $anvandare;
}

/**
 * Panelens rader ur svaret.
 *
 * @return list<array<string, mixed>>
 */
function lasbarRader(TestResponse $svar): array
{
    /** @var list<array<string, mixed>> $rader */
    $rader = $svar->inertiaProps()['tasks'];

    return $rader;
}

/**
 * ULID:n ur en lista rader, i den ordning de kommer.
 *
 * @param  list<array<string, mixed>>  $rader
 * @return list<string>
 */
function lasbarUlider(array $rader): array
{
    return array_column($rader, 'ulid');
}

/**
 * Titlarna ur en lista rader, i den ordning de kommer.
 *
 * @param  list<array<string, mixed>>  $rader
 * @return list<string>
 */
function lasbarTitlar(array $rader): array
{
    return array_map(fn (array $rad): string => $rad['schedule']['title'], $rader);
}

/**
 * En container på ett annat konto, delad med $mottagare på nivån $niva.
 * Returnerar itemet i den.
 */
function lasbarDeladContainer(User $mottagare, string $niva = 'read'): Item
{
    [$annatKonto] = todovyKonto();
    $container = todovyPärm($annatKonto);
    $item = todovyItem($container, 'Delad motor');

    todovyMottagare($container, null, $niva, $mottagare);

    return $item;
}

/**
 * `can.update` på raden med den titeln — flaggan som avgör om
 * avbockningsknappen ritas och som växeln filtrerar på.
 *
 * @param  list<array<string, mixed>>  $rader
 */
function lasbarKanBockas(array $rader, string $titel): bool
{
    foreach ($rader as $rad) {
        if ($rad['schedule']['title'] === $titel) {
            return (bool) $rad['can']['update'];
        }
    }

    return false;
}

// --- kolumnen --------------------------------------------------------------

/*
 * Klart när: `user.show_read_only_tasks` finns med förvalet `true`, och en ny
 * användare bär `true` utan att fältet skickas.
 *
 * Att kolumnen är additiv med ett standardvärde prövas av CI-jobbet
 * `Migreringar` mot MariaDB; testsviten kör sqlite och kan bara svara på att
 * kolumnen finns och att modellen speglar förvalet. Eloquent läser inte
 * databasens DEFAULT in i en ny modell, så `$attributes` på App\Models\User är
 * det som gör att en osparad instans inte filtrerar listan för en användare
 * som aldrig rört växeln.
 */
it('har kolumnen på user med standardvärdet true', function () {
    expect(Schema::hasColumn('user', 'show_read_only_tasks'))->toBeTrue();

    $kolumn = collect(Schema::getColumns('user'))->firstWhere('name', 'show_read_only_tasks');

    expect($kolumn)->not->toBeNull()
        ->and($kolumn['nullable'])->toBeFalse();

    $ny = User::factory()->create();

    expect($ny->show_read_only_tasks)->toBeTrue()
        ->and($ny->fresh()->show_read_only_tasks)->toBeTrue();
});

// --- skrivningen -----------------------------------------------------------

/*
 * Klart när: `PUT /settings/tasks` med bara `show_read_only_tasks: false`
 * sparar värdet och lämnar `show_upcoming_tasks` orört. Det omvända gäller
 * också.
 *
 * Routten tar emot ett av de två fälten eller båda, och den som bara rör den
 * ena växeln ska inte nollställa den andra. Provet går fram och tillbaka och
 * läser tillbaka ur databasen varje gång.
 */
it('sparar bara det fält som skickas och lämnar det andra orört', function () {
    withoutVite();

    [, $anvandare] = todovyKonto();

    actingAs($anvandare)
        ->from('/dashboard')
        ->put('/settings/tasks', ['show_read_only_tasks' => false])
        ->assertRedirect('/dashboard');

    $efter = $anvandare->fresh();

    expect($efter->show_read_only_tasks)->toBeFalse()
        ->and($efter->show_upcoming_tasks)->toBeTrue();

    // Bara den andra växeln: `show_read_only_tasks` står kvar som den var.
    actingAs($efter)
        ->put('/settings/tasks', ['show_upcoming_tasks' => false])
        ->assertRedirect();

    $efter = $efter->fresh();

    expect($efter->show_upcoming_tasks)->toBeFalse()
        ->and($efter->show_read_only_tasks)->toBeFalse();

    // Och tillbaka: den ena växeln påverkar aldrig den andra.
    actingAs($efter)
        ->put('/settings/tasks', ['show_read_only_tasks' => true])
        ->assertRedirect();

    $efter = $efter->fresh();

    expect($efter->show_read_only_tasks)->toBeTrue()
        ->and($efter->show_upcoming_tasks)->toBeFalse();
});

/*
 * Klart när: en tom kropp och ett värde som inte är en boolean ger
 * valideringsfel.
 *
 * `nullable` + `required_without` gör fältet frivilligt bara när det andra
 * finns: en tom kropp kräver minst ett av dem, och `boolean` avvisar en
 * sträng i stället för att tyst kasta den till sant. Ett avvisat värde skriver
 * ingenting.
 */
it('avvisar en tom kropp och ett värde som inte är en boolean', function () {
    withoutVite();

    [, $anvandare] = todovyKonto();

    actingAs($anvandare)
        ->put('/settings/tasks', [])
        ->assertSessionHasErrors('show_upcoming_tasks');

    actingAs($anvandare)
        ->put('/settings/tasks', ['show_read_only_tasks' => 'inte-en-boolean'])
        ->assertSessionHasErrors('show_read_only_tasks');

    actingAs($anvandare)
        ->put('/settings/tasks', ['show_upcoming_tasks' => 'inte-en-boolean'])
        ->assertSessionHasErrors('show_upcoming_tasks');

    $efter = $anvandare->fresh();

    expect($efter->show_read_only_tasks)->toBeTrue()
        ->and($efter->show_upcoming_tasks)->toBeTrue();
});

// --- filtret ---------------------------------------------------------------

/*
 * Klart när: med växeln av visar dashboardens panel inte en uppgift i en
 * container som delats med användaren med läsnivå, och en uppgift hon kan
 * bocka av i samma lista visas.
 *
 * Läsrätten syns i `can.update` — samma flagga som `TodoRow` ritar
 * avbockningsknappen ur. Provet prövar flaggan på raden och inte bara
 * antalet: en rad som ser rätt ut men bär `can.update = true` är precis felet
 * växeln finns för att undvika.
 */
it('döljer en läsdelad uppgift men behåller hennes egen', function () {
    withoutVite();

    [, $anvandare, , $egetItem] = todovyKontext();

    todovyUppgift($egetItem, todovyDatum(0), 'Egen uppgift');

    $delatItem = lasbarDeladContainer($anvandare);
    todovyUppgift($delatItem, todovyDatum(0), 'Läsbar uppgift');

    $pa = actingAs($anvandare)->get('/dashboard')->assertOk();

    $rader = lasbarRader($pa);

    expect(lasbarTitlar($rader))->toBe(['Egen uppgift', 'Läsbar uppgift'])
        ->and(lasbarKanBockas($rader, 'Egen uppgift'))->toBeTrue()
        ->and(lasbarKanBockas($rader, 'Läsbar uppgift'))->toBeFalse();

    lasbarStangAv($anvandare);

    $av = actingAs($anvandare)->get('/dashboard')->assertOk();

    expect(lasbarTitlar(lasbarRader($av)))->toBe(['Egen uppgift'])
        ->and($av->inertiaProps()['tasks'][0]['can']['update'])->toBeTrue();
});

/*
 * Klart när: med växeln av visar panelen inte heller en uppgift i ett fryst
 * ägarkonto (regel 4), medan `/tasks` fortfarande gör det.
 *
 * Den frusna kontospärren sitter på `account.status` och nekar `update` i
 * `ItemPolicy` utan att röra `view`. Växeln behöver därför ingen egen regel
 * för den — den läser samma `can.update` som allt annat. `/tasks` läser inte
 * växeln och visar raden som förut.
 */
it('döljer en uppgift i ett fryst ägarkonto utan att röra /tasks', function () {
    withoutVite();

    [$konto, $anvandare, , $item] = todovyKontext();

    $konto->update(['status' => 'read_only']);

    todovyUppgift($item, todovyDatum(0), 'Fryst uppgift');

    $pa = actingAs($anvandare)->get('/dashboard')->assertOk();

    expect(lasbarTitlar(lasbarRader($pa)))->toBe(['Fryst uppgift'])
        ->and(lasbarRader($pa)[0]['can']['update'])->toBeFalse();

    lasbarStangAv($anvandare);

    $av = actingAs($anvandare)->get('/dashboard')->assertOk();
    $lista = actingAs($anvandare)->get('/tasks')->assertOk();

    expect(lasbarRader($av))->toBe([])
        ->and($lista->getContent())->toContain('Fryst uppgift')
        ->and(todovyGrupp($lista, 'today'))->toHaveCount(1);
});

/*
 * Klart när: med växeln på (förvalet) visar panelen samma rader som i dag.
 *
 * Förvalet är dagens beteende: alla rader hon når, även de hon inte kan bocka
 * av. Provet ser samma ULID:n som `/tasks` ger, i samma ordning.
 */
it('visar samma rader som i dag när växeln är på', function () {
    withoutVite();

    [, $anvandare, , $egetItem] = todovyKontext();

    todovyUppgift($egetItem, todovyDatum(0), 'Egen uppgift');

    $delatItem = lasbarDeladContainer($anvandare);
    todovyUppgift($delatItem, todovyDatum(0), 'Läsbar uppgift');

    expect($anvandare->show_read_only_tasks)->toBeTrue();

    $panel = actingAs($anvandare)->get('/dashboard')->assertOk();
    $lista = actingAs($anvandare)->get('/tasks')->assertOk();

    expect(lasbarUlider(lasbarRader($panel)))->toBe(lasbarUlider(todovyRader($lista)))
        ->and(lasbarTitlar(lasbarRader($panel)))->toBe(['Egen uppgift', 'Läsbar uppgift'])
        ->and($panel->inertiaProps()['showReadOnlyTasks'])->toBeTrue();
});

/*
 * Klart när: med växeln av fyller panelen på upp till fem rader bland dem hon
 * kan bocka av. Dolda rader tar inte platser.
 *
 * Tre läsbara uppgifter ligger före de egna i ordningen, så en klippning
 * före filtret hade fyllt panelens femtal med dem. Med filtret först blir de
 * fem de fem första av de sex egna.
 */
it('fyller upp till fem rader bland dem hon kan bocka av', function () {
    withoutVite();

    [, $anvandare, , $egetItem] = todovyKontext();

    $delatItem = lasbarDeladContainer($anvandare);

    foreach (range(1, 3) as $i) {
        todovyUppgift($delatItem, todovyDatum(-10), "Läsbar {$i}");
    }

    foreach (range(1, 6) as $i) {
        todovyUppgift($egetItem, todovyDatum($i), "Egen {$i}");
    }

    lasbarStangAv($anvandare);

    $panel = actingAs($anvandare)->get('/dashboard')->assertOk();
    $rader = lasbarRader($panel);

    expect($rader)->toHaveCount(5)
        ->and(lasbarTitlar($rader))->toBe(['Egen 1', 'Egen 2', 'Egen 3', 'Egen 4', 'Egen 5']);

    foreach ($rader as $rad) {
        expect($rad['can']['update'])->toBeTrue();
    }

    foreach (range(1, 3) as $i) {
        expect($panel->getContent())->not->toContain("Läsbar {$i}");
    }
});

// --- de andra ytorna -------------------------------------------------------

/*
 * Klart när: brickorna (`stats`), `containerGroups`, `/tasks` och
 * `GET /api/todo` ger samma svar med växeln av som på.
 *
 * Talen mäter vad som är aktuellt nu och listan på `/tasks` är ett annat
 * urval; ingen av dem får röra sig när panelens växel slås av. Filtret bor
 * därför i dashboardens första anrop och ingen annanstans.
 */
it('lämnar brickorna, korten, /tasks och api orörda när växeln är av', function () {
    withoutVite();

    [, $anvandare, , $egetItem] = todovyKontext();

    todovyUppgift($egetItem, todovyDatum(0), 'Egen uppgift');

    $delatItem = lasbarDeladContainer($anvandare);
    todovyUppgift($delatItem, todovyDatum(0), 'Läsbar uppgift');

    $token = $anvandare->createToken('api');
    $apiHeaders = ['Authorization' => "Bearer {$token->plainTextToken}"];

    $panelPa = actingAs($anvandare)->get('/dashboard')->assertOk();
    $listaPa = actingAs($anvandare)->get('/tasks')->assertOk();
    $apiPa = getJson('/api/todo', $apiHeaders)->assertOk()->json('data');

    lasbarStangAv($anvandare);

    $panelAv = actingAs($anvandare)->get('/dashboard')->assertOk();
    $listaAv = actingAs($anvandare)->get('/tasks')->assertOk();
    $apiAv = getJson('/api/todo', $apiHeaders)->assertOk()->json('data');

    expect($panelAv->inertiaProps()['stats'])->toBe($panelPa->inertiaProps()['stats'])
        ->and($panelAv->inertiaProps()['containerGroups'])->toBe($panelPa->inertiaProps()['containerGroups'])
        ->and($listaAv->inertiaProps()['groups'])->toBe($listaPa->inertiaProps()['groups'])
        ->and($apiAv)->toBe($apiPa);

    // Panelen däremot följer växeln — det är hela skillnaden.
    expect(lasbarTitlar(lasbarRader($panelPa)))->toBe(['Egen uppgift', 'Läsbar uppgift'])
        ->and(lasbarTitlar(lasbarRader($panelAv)))->toBe(['Egen uppgift']);
});

// --- växeln som komponent --------------------------------------------------

/*
 * Klart när: panelen ritar `ReadOnlyTasksToggle` med `role="switch"` och
 * `aria-checked` ur `showReadOnlyTasks`, och etiketten är
 * `dashboard.tasks.read_only_toggle`.
 *
 * Komponenten är byggd som UpcomingTasksToggle: läget kommer ur proppen,
 * inget eget tillstånd, och skrivningen går till `PUT /settings/tasks` med det
 * motsatta värdet. Den står mellan den andra växeln och *View all*.
 */
it('ritar växeln som en switch i panelens rubrikrad', function () {
    $vaxel = File::get(resource_path('js/components/ReadOnlyTasksToggle.vue'));

    expect($vaxel)->toContain('role="switch"')
        ->toContain('aria-checked')
        ->toContain('props.enabled')
        ->toContain('show_read_only_tasks')
        ->toContain("form.put('/settings/tasks'")
        ->toContain("t('dashboard.tasks.read_only_toggle')");

    // Ingen localStorage: valet följer användaren och inte webbläsaren.
    // Kommentarerna bort före kontrollen — docblocken talar med flit om vad
    // komponenten INTE gör, och det är koden som prövas.
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $vaxel);

    expect($kod)->not->toContain('localStorage');

    $panel = File::get(resource_path('js/components/DashboardTasksPanel.vue'));

    expect($panel)->toContain("import ReadOnlyTasksToggle from './ReadOnlyTasksToggle.vue'")
        ->toContain('<ReadOnlyTasksToggle :enabled="props.showReadOnlyTasks" />')
        ->toContain("import UpcomingTasksToggle from './UpcomingTasksToggle.vue'")
        ->toContain('<UpcomingTasksToggle :enabled="props.showUpcomingTasks" />')
        ->toContain("t('dashboard.tasks.view_all')");

    // Växeln står mellan den andra växeln och *View all*.
    $mellan = strpos($panel, '<UpcomingTasksToggle');
    $ny = strpos($panel, '<ReadOnlyTasksToggle');
    $alla = strpos($panel, "t('dashboard.tasks.view_all')");

    expect($mellan)->not->toBeFalse()
        ->and($ny)->not->toBeFalse()
        ->and($alla)->not->toBeFalse()
        ->and($mellan)->toBeLessThan($ny)
        ->and($ny)->toBeLessThan($alla);

    // Läget skickas vidare från sidan som en egen propp.
    $sida = File::get(resource_path('js/pages/Dashboard.vue'));

    expect($sida)->toContain(':show-read-only-tasks="props.showReadOnlyTasks"');

    // Etiketten är den nya nyckeln, och ordet är detsamma som i issuen.
    expect(trans('ui.dashboard.tasks.read_only_toggle', [], 'en'))
        ->toBe("Show tasks I can't complete");
});
