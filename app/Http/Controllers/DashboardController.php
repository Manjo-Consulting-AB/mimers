<?php

namespace App\Http\Controllers;

use App\Actions\Audit\ListAuditEvents;
use App\Actions\Audit\PresentAuditEvents;
use App\Actions\Container\ListContainerSummaries;
use App\Actions\Dashboard\HeroFigures;
use App\Actions\GettingStarted\EvaluateProgress;
use App\Actions\Schedule\ListTodo;
use App\Models\User;
use App\Support\Frontend\CreateTarget;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboarden — startsidan efter inloggning, `GET /dashboard`, issue 122.
 *
 * **Sidan är ny, men rutten och namnet är gamla.** `/dashboard` var todo-vyn
 * (App\Http\Controllers\TodoController, issue 64) fram till issue 122, och
 * todo-vyn flyttade till `/tasks`. Adressen står kvar därför att ramverket
 * skickar en nyinloggad användare hit (Beslut 1 i 64): byter startsidan namn
 * måste varje omdirigering i inloggningen, registreringen och magic link följa
 * med, och en inloggad användare som bokmärkt adressen hade mötts av en 404.
 * Sidkomponenten heter fortfarande `Dashboard`, av samma skäl.
 *
 * **Panelen är sin egen komponent och sin egen propp.** M19 lägger brickorna
 * (124), kostnaderna (125), händelserna (126), klockan (127) och
 * informationsytan (128) på den här sidan, och de byggs parallellt: varje panel
 * får en egen komponent och en egen propp, så att två issues krockar om en rad
 * i den här filen och en rad i `Dashboard.vue` — inte om varandras paneler.
 *
 * **Uppgiftspanelen formulerar ingen egen fråga.** Den visar de fem första
 * raderna ur samma urval som `/tasks`, i samma ordning, och urvalet kommer ur
 * App\Actions\Schedule\ListTodo — samma anrop som todo-vyn gör. Klippningen
 * sker i PHP och inte i SQL: frågan är den samma, och den konstanta
 * frågekostnaden ärvdes med den (issue 64 § Beslut 2 och 8, issue 70
 * § Beslut 2). Ett eget `limit` i frågan hade varit en andra fråga om samma
 * rader — och en andra sanning om ordningen.
 *
 * **Växeln för framtida uppgifter gäller panelen och inte brickorna** (issue
 * 134). Panelen visar vad användaren valt, precis som `/tasks` — urvalet
 * läser `user.show_upcoming_tasks` — och växeln själv ritas i panelens
 * rubrikrad ur `showUpcomingTasks`-proppen. Brickorna räknar däremot det som
 * är aktuellt nu, försenat plus i dag, oavsett växeln (issue 697), och
 * kontrollern frågar därför App\Actions\Schedule\ListTodo två gånger: en gång
 * med förvalet för panelen och en gång med `onlyCurrent: true` för
 * sammanfattningen. Två frågor i stället för en är priset för att listan ska
 * följa valet medan talet står stilla; listan är i båda fallen en och samma
 * fråga.
 *
 * **Växeln för läsbara uppgifter gäller också bara panelen** (issue 2207 ·
 * [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § Uppföljning
 * 2026-12-08). Är `user.show_read_only_tasks` falsk skickas
 * `hideReadOnly: true` med det FÖRSTA anropet — panelens — och
 * App\Actions\Schedule\ListTodo tar bort raderna där `can.update` är falsk
 * före klippningen. Det andra anropet (brickorna) får aldrig parametern, och
 * `/tasks`, containrarna och API:et läser inte växeln alls.
 *
 * **De två tomma lägena följer med** (issue 64 § Beslut 6). `hasContainers`
 * kommer ur samma anrop som listan, så panelen kan skilja "ingen container
 * alls" från "inget att göra" utan en egen räkning.
 *
 * **Brickorna och containerkorten kom med issue 124.** De är egna komponenter
 * med egna proppar, som panelen: `stats` bär de tre talen (containrar, öppna
 * uppgifter, försenade) och `containerGroups` bär korten grupperade på art.
 * Båda kommer ur App\Actions\Container\ListContainerSummaries, som får
 * `$todo` — todo-svaret som redan är hämtat — i stället för att ställa en
 * egen fråga: uppgiftsbrickan ska räkna urvalet, och det finns bara ett sätt
 * att vara säker på att den gör det. Sedan issue 697 är det urvalet det som
 * är aktuellt nu, se `$counted` i `index()`: talet är försenat plus i dag —
 * inte allt som finns, och inte det hon valt att visa.
 *
 * **Kostnaderna kom med issue 125**, som sin egen propp: `costs` bär
 * månadens totalsumma per valuta ur
 * App\Support\Transaction\CostReport::monthForContainers(). Sedan issue 474 bär den
 * bara `totals` — hjälten ritar en rad per valuta och ingen nedbrytning
 * ([[ADR-0090 Dashboardens hjälte]] § Tillägg 2026-11-24). Månaden är
 * INNEVARANDE KALENDARMÅNAD och servern bestämmer den — sidan tar ingen
 * parameter, och en period i querysträngen är därför ett värde ingen läser.
 * En månad som går att välja vore en fråga, och en fråga är Pro
 * ([[ADR-0038 Gränsen för Pro i kostnaderna]] § Beslut); den parametriserade
 * rapporten ligger orörd i CostReportController.
 *
 * **Händelserna kom med issue 126**, som sin egen propp: `events` bär de
 * senaste raderna ur händelseloggen över ALLA användarens konton
 * ([[ADR-0043 Tre loggar]] § Konsekvenser). Läsregeln bor i
 * App\Actions\Audit\ListAuditEvents och anropas med panelens gräns —
 * kontrollern filtrerar ingenting själv, precis som historikflikarna låter
 * bli (issue 108 och 116). Formen kommer ur
 * App\Actions\Audit\PresentAuditEvents, som också slår upp containernamnen:
 * en rad på den här sidan står utanför sin container och måste säga vilken
 * den gäller.
 *
 * **Informationsytan kom med issue 128 och ersattes av kom igång-kortet i
 * M130 · issue #2124.** `gettingStarted` bär rekommenderat steg och räknarna
 * ur App\Actions\GettingStarted\EvaluateProgress, eller `null` när kortet är
 * bortkryssat eller när det inte finns något att rekommendera
 * ([[ADR-0118 Kom igång-centret]] § 8 och § 9). Kontrollern formulerar ingen
 * egen lista och ingen egen fråga, precis som den inte formulerar någon annan
 * panels urval. Texten bor i `lang/en/ui.php` och slås upp i klienten:
 * servern skickar nycklar och aldrig färdiga meningar ([[ADR-0021
 * Frontendteknik]] § Beslut).
 */
class DashboardController extends Controller
{
    /**
     * Antalet rader panelen visar.
     *
     * Fem enligt mockupen (`docs/Design/main.jpeg`) — och ett tak, inte en
     * förhoppning: en dashboard som växte med antalet uppgifter vore en andra
     * todo-vy, och den finns på `/tasks`.
     */
    public const TASK_LIMIT = 5;

    /**
     * Antalet rader händelsepanelen visar.
     *
     * Fem, samma tak som uppgiftspanelen och av samma skäl: panelen är en
     * glimt av loggen och inte loggen själv. Gränsen går in i anropet till
     * App\Actions\Audit\ListAuditEvents — läsregeln har inget eget femtal, och
     * en yta som vill se färre rader säger det i sin egen ände (issue 126).
     */
    public const ACTIVITY_LIMIT = 5;

    /**
     * GET /dashboard — 200. Panelerna. Uppgiftspanelen visar de fem första
     * raderna ur todo-urvalet, brickorna och korten räknar samma urval,
     * kostnaderna är innevarande kalendermånad, och händelsepanelen visar de
     * fem senaste läsbara loggraderna över användarens konton.
     */
    public function index(
        Request $request,
        ListAuditEvents $listAuditEvents,
        PresentAuditEvents $presentAuditEvents,
        CreateTarget $createTarget,
        HeroFigures $heroFigures,
    ): Response {
        $user = $request->user();

        // Panelen följer växeln (issue 134) — samma urval som `/tasks`, precis
        // som förr. Brickorna gör det INTE: de räknar det som är aktuellt nu,
        // försenat plus i dag (issue 697), oavsett vad listan visar, och den
        // andra frågan nedan bär därför bara de raderna. Att låta brickan följa
        // växeln hade varit frestande och fel: "öppna uppgifter" är ett mått på
        // vad som är aktuellt nu, inte på vad hon valt att se, och ett tal som
        // krympte när hon fällde ihop listan vore ett annat tal än i går.
        //
        // Sedan issue 437 räknas brickorna och kostnaderna av
        // App\Actions\Dashboard\HeroFigures, som också de andra sidorna hämtar
        // sina tal ur. Sammanfattningen skickas in — korten behöver den — så
        // att frågan ställs en gång, precis som före flytten.
        $todo = app(ListTodo::class)->handle($user, $request, hideReadOnly: ! $user->show_read_only_tasks);
        $counted = app(ListTodo::class)->handle($user, $request, onlyCurrent: true);
        $summaries = app(ListContainerSummaries::class)->handle($user, $counted);
        $figures = $heroFigures->handle($user, $request, $summaries);

        return Inertia::render('Dashboard', [
            'tasks' => array_slice($todo['rows'], 0, self::TASK_LIMIT),
            'hasContainers' => $todo['hasContainers'],
            // Växelns läge, så att panelen kan rita sitt eget tillstånd
            // (issue 134) — samma propp och samma komponent som `/tasks`.
            'showUpcomingTasks' => $user->show_upcoming_tasks,
            // Växelns läge (issue 2207), så att panelen kan rita sin switch.
            // Filtret är redan lagt på det första urvalet ovan.
            'showReadOnlyTasks' => $user->show_read_only_tasks,
            'stats' => $figures['stats'],
            'containerGroups' => $summaries['groups'],
            'costs' => $figures['costs'],
            // Läsregeln, med panelens gräns: de fem senaste av det användaren
            // får läsa. ListAuditEvents svarar på vilka rader det är och
            // PresentAuditEvents på hur de ser ut — kontrollern gör inget av
            // det själv.
            'events' => $presentAuditEvents->handle(
                $listAuditEvents->forUser($user, self::ACTIVITY_LIMIT),
            ),
            // Kom igång-kortet (M130 · issue #2124 · [[ADR-0118
            // Kom igång-centret]] § 8 och § 9). Det ersätter informationsytan
            // och ritas ur samma App\Actions\GettingStarted\EvaluateProgress
            // som sidan `/getting-started` läser. Är kortet bortkryssat räknas
            // ingenting: frågan är onödig när ytan inte ritas, och svaret är
            // `null`. Utan en rekommendation — allt klart, eller ett konto i
            // `read_only` — finns heller inget kort.
            'gettingStarted' => $this->gettingStarted($user),
            // Plusknappens mål (issue 152): här skapar den en container.
            // Grinden — `ContainerPolicy::create()` på ett av användarens
            // konton — bor i App\Support\Frontend\CreateTarget, och
            // kontrollern vidarebefordrar bara svaret.
            'create' => $createTarget->forContainers($user),
        ]);
    }

    /**
     * Kortets innehåll, eller `null` när det inte ska ritas.
     *
     * Räknas bara när kortet inte är bortkryssat (§ 8): en dold yta ska inte
     * kosta de åtta `exists()`-frågor `EvaluateProgress` ställer. Utan en
     * rekommendation — allt är klart, eller kontot är `read_only` — finns
     * inget kort, och då behöver sidan inte heller veta talen.
     *
     * @return array{recommended: string, completed: int, total: int}|null
     */
    private function gettingStarted(User $user): ?array
    {
        if ($user->dismissedTips()->where('tip_key', 'getting_started')->exists()) {
            return null;
        }

        // En mottagare som nås via en delning men inte är medlem i något konto
        // har ingen egen data att pröva stegen mot; EvaluateProgress utgår
        // från personens konto (ADR-0118 § 3), så utan ett konto finns inget
        // kort. Dashboarden ska inte falla för henne.
        if ($user->accounts()->first() === null) {
            return null;
        }

        $progress = app(EvaluateProgress::class)->handle($user);

        if ($progress['recommended'] === null) {
            return null;
        }

        return [
            'recommended' => $progress['recommended'],
            'completed' => $progress['completed'],
            'total' => $progress['total'],
        ];
    }
}
