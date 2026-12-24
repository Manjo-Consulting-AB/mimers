<?php

// rott-pa-basen: vaktprovet läser app/ och klassar det som redan finns; det är grönt på basen med flit och fälls först när en ny klass blir oklassad (provet "fälls av en oklassad klass" bevisar det).

use Illuminate\Support\Facades\File;

/*
 * Issue 880 · Vaktprov för [[ADR-0138 Vilande containrar]] § 5. En ny klass
 * som frågar efter containrar användaren når (`accessibleBy(`) eller efter
 * uppgifter hen når (`todoFor(`) måste ta ställning till de vilande: antingen
 * lämnar den dem utanför sin sammanställning, eller så visar den dem med ett
 * skäl. Klassar du inte klassen fäller provet — det är hela poängen.
 *
 * `Container::scopeAccessibleBy()` avgör ÅTKOMST, och en vilande container är
 * åtkomlig; filtret sitter därför i varje sammanställning och inte i scopet.
 *
 * Provet läser filtext, så även en kommentar som nämner anropet räknas.
 */

/**
 * Klasser som lämnar den vilande containern utanför sin sammanställning.
 *
 * @return array<string, string> sökväg → skäl
 */
function vilandeVaktUtesluter(): array
{
    return [
        'app/Actions/Attachment/ListAccessibleAttachments.php' => 'dokumentöversikten över alla containrar',
        'app/Actions/Audit/ListAuditEvents.php' => 'den samlade historiken (forContainer är oförändrad)',
        'app/Actions/Container/ListContainerSummaries.php' => 'dashboardens kort: noll objekt och inte med i siffran',
        'app/Actions/Dashboard/HeroFigures.php' => 'dashboardens och containerns ekonomisiffror',
        'app/Actions/Item/ListCreatableItems.php' => 'valet av objekt när något skapas',
        'app/Actions/Item/ListFavorites.php' => 'favoriter',
        'app/Actions/Item/ListRecentVisits.php' => 'senast besökta',
        'app/Actions/Item/SearchAccessibleItems.php' => 'sökningen i webben, API:et och MCP',
        'app/Actions/Schedule/ListTodo.php' => '/tasks, dashboardens uppgifter, containerns Tasks och räknarna (filtret bor i ExcludeDormantOccurrences)',
        'app/Actions/Transaction/ResolveFinanceScopes.php' => 'Finances över alla containrar',
        'app/Http/Controllers/Api/TodoController.php' => 'API:ets todo',
        'app/Http/Controllers/CalendarFeedDownloadController.php' => 'kalenderflödet: tomt men 200',
        'app/Http/Middleware/HandleInertiaRequests.php' => 'menyns räknare går genom ListTodo; frågan med todoFor gäller inboxen, som aldrig vilar',
    ];
}

/**
 * Klasser som visar den vilande containern, med skälet.
 *
 * @return array<string, string> sökväg → skäl
 */
function vilandeVaktVisar(): array
{
    return [
        'app/Actions/Container/ListShellContainers.php' => 'containern står kvar i listan med märket Paused och går att öppna',
        'app/Actions/GettingStarted/EvaluateProgress.php' => 'Kom igång räknar vad kontot gjort, inte en sammanställning av innehåll',
        'app/Actions/Item/ResolveFieldFilters.php' => 'fältdefinitioner för sökfiltret, inget innehåll; sökningen utesluter objekten',
        'app/Actions/Trash/ListAllTrash.php' => 'papperskorgen: i en vilande container går det att ta bort',
        'app/Console/GeneratesTaskNotifications.php' => 'hittar förekomsterna för att skapa notisen tyst (silent), så dedupe_key finns när containern vaknar',
        'app/Http/Controllers/Api/ContainerController.php' => 'containerlistan, med märket Paused',
        'app/Http/Controllers/ContainerController.php' => 'containerlistan och öppnandet; översiktens paneler läser ListTodo och ResolveCostScope',
        'app/Http/Controllers/GettingStartedController.php' => 'Kom igång, ingen sammanställning av innehåll',
        'app/Http/Controllers/HistoryController.php' => 'containerväljaren i historikens filter; själva raderna utesluter den vilande i ListAuditEvents',
        'app/Http/Controllers/StartController.php' => 'startsidans val av container att öppna',
        'app/Http/Resources/ContainerResource.php' => 'containern ritas i listan med sitt märke',
        'app/Models/Container.php' => 'scopeAccessibleBy avgör åtkomst, och en vilande container är åtkomlig',
        'app/Models/ScheduleOccurrence.php' => 'scopeTodoFor avgör åtkomst; filtret får inte sitta här, påminnelserna behöver förekomsterna',
        'app/Policies/UserPolicy.php' => 'behörighet, inte en sammanställning',
        'app/Support/Frontend/ActiveContainer.php' => 'valet av container i skalet; den vilande går att öppna',
        'app/Support/Plan/DormantContainers.php' => 'regeln själv: hittar de vilande bland de åtkomliga',
    ];
}

/**
 * @return list<string> alla filer under app/ som frågar efter åtkomliga containrar eller uppgifter
 */
function vilandeVaktTraffar(): array
{
    $traffar = [];

    foreach (File::allFiles(base_path('app')) as $fil) {
        if ($fil->getExtension() !== 'php') {
            continue;
        }

        if (preg_match('/\b(accessibleBy|todoFor)\(/', $fil->getContents()) === 1) {
            $traffar[] = 'app/'.str_replace('\\', '/', $fil->getRelativePathname());
        }
    }

    sort($traffar);

    return $traffar;
}

it('varje klass som frågar efter åtkomliga containrar eller uppgifter är klassad som utesluter eller visar vilande', function () {
    $klassade = [...array_keys(vilandeVaktUtesluter()), ...array_keys(vilandeVaktVisar())];

    $oklassade = array_values(array_diff(vilandeVaktTraffar(), $klassade));

    expect($oklassade)->toBe([], 'Klassa i tests/Feature/Container/VilandeVaktprovTest.php (utesluter eller visar vilande, med skäl): '.implode(', ', $oklassade));
});

it('ingen klass står i båda listorna, och varje skäl är skrivet', function () {
    $bada = array_intersect(array_keys(vilandeVaktUtesluter()), array_keys(vilandeVaktVisar()));

    expect($bada)->toBe([]);

    foreach ([...vilandeVaktUtesluter(), ...vilandeVaktVisar()] as $sokvag => $skal) {
        expect(trim($skal))->not->toBe('', "{$sokvag} saknar skäl");
    }
});

it('en klassad klass som inte längre frågar efter åtkomliga containrar tas bort ur listan', function () {
    $klassade = [...array_keys(vilandeVaktUtesluter()), ...array_keys(vilandeVaktVisar())];

    $foraldrade = array_values(array_diff($klassade, vilandeVaktTraffar()));

    expect($foraldrade)->toBe([], 'Ta bort ur listan: '.implode(', ', $foraldrade));
});

it('provet fälls av en oklassad klass', function () {
    $klassade = [...array_keys(vilandeVaktUtesluter()), ...array_keys(vilandeVaktVisar())];

    $traffar = [...vilandeVaktTraffar(), 'app/Actions/Ny/ListNagot.php'];

    expect(array_values(array_diff($traffar, $klassade)))->toBe(['app/Actions/Ny/ListNagot.php']);
});
