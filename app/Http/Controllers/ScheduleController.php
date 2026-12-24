<?php

namespace App\Http\Controllers;

use App\Actions\Inbox\SendToInbox;
use App\Actions\Schedule\CreateSchedule;
use App\Actions\Schedule\DeleteSchedule;
use App\Actions\Schedule\ListAssignableUsers;
use App\Actions\Schedule\MoveSchedule;
use App\Actions\Schedule\UpdateSchedule;
use App\Actions\Usage\CountFeatureUse;
use App\Exceptions\Api\ApiException;
use App\Http\Requests\Schedule\StoreScheduleRequest;
use App\Http\Requests\Schedule\UpdateScheduleRequest;
use App\Http\Requests\TargetItemRequest;
use App\Http\Resources\ContainerResource;
use App\Http\Resources\OccurrenceDependencyResource;
use App\Http\Resources\ScheduleDependencyResource;
use App\Http\Resources\ScheduleResource;
use App\Models\Container;
use App\Models\Item;
use App\Models\OccurrenceDependency;
use App\Models\Schedule;
use App\Models\ScheduleDependency;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Support\Frontend\ApiErrorTranslator;
use App\Support\Sort\NameOrder;
use App\Support\Usage\Features;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Webbens schemaytor — formulären, pausen, raderingen och, sedan issue 63c,
 * schemats sida med beroendena på båda nivåerna, se issue 63a § Beslut 1, 6, 7
 * och 8 och issue 63c § Beslut 1–9.
 *
 * **Ingenting av `/api` görs om.** `StoreScheduleRequest` och
 * `UpdateScheduleRequest` delas rakt av — inklusive deras
 * `prohibited_if`/`required_if`-par, som ÄR skillnaden mellan de tre
 * återkommandetyperna (issue 21 § Beslut 5). Skrivningen är Actionens:
 * App\Actions\Schedule\OpenNextOccurrence öppnar schemats första förekomst,
 * i SAMMA transaktion som schemat (issue 22 § Beslut 3 och 9). Den här
 * kontrollern anropar den, den skriver inte om den — och den räknar aldrig
 * ett förfallodatum själv.
 *
 * **Listan har ingen rutt.** Schemana kommer med detaljvyns props ur
 * App\Http\Controllers\ItemController::show(), av samma skäl som bilagorna
 * (issue 60 § Beslut 2) och relationerna (issue 58 § Beslut 1): en andra väg
 * till samma läsning är en andra sanning om sorteringen och om vad resursen
 * bär. Formulären har däremot egna sidor (Beslut 1): ett schema har åtta fält
 * och två beroende par, och det ryms inte i en rad som expanderar.
 *
 * **Fyra grindar, alla på ITEMET** (Beslut 7): `view` för listan, `create`
 * för att lägga till, `update` för att ändra OCH pausa, `delete` för att
 * radera — samma pinnar som detaljvyn redan bär i `can`, och samma som
 * App\Http\Controllers\Api\ScheduleController prövar sedan issue 71b. Ingen
 * SchedulePolicy skrivs: schemat följer itemet ([[ADR-0028 Åtkomst på
 * itemnivå]] § Beslut). En `create`-mottagare lägger till ett schema men rör
 * inte ett befintligt; en `write`-mottagare ändrar och pausar men raderar
 * inte.
 *
 * **Pausen är en `PATCH` som bär bara `is_active`** (Beslut 6). Den går
 * genom `update()` nedan och inte genom en egen rutt: `UpdateScheduleRequest`
 * har `sometimes` på allt, och en återaktivering som saknar en öppen förekomst
 * öppnar en — samma regel som `/api` (issue 22 § Beslut 3). Sedan issue 720
 * ritas pausen på schemats sida och svaret landar där; formulärets sparning
 * landar fortfarande på itemet (§ Beslut 3).
 *
 * **Raderingen lovar ingen papperskorg** (Beslut 8). Schemat mjukraderas
 * (SoftDeletes), men papperskorgen listar fyra typer och `schedule` är inte en
 * av dem (issue 20a § Beslut 3), så raden går inte att återställa ur en vy.
 * Bekräftelsetexten i vyn säger det som är sant — att schemat och dess
 * kommande förekomster tas bort — och nämner varken 30 dagar eller
 * papperskorgen.
 *
 * **Beroendena ritas på schemats sida och byggs här** (issue 63c § Beslut 1
 * och 2). `show()` nedan anropar 63b:s `ScheduleOccurrenceController::show()`
 * oförändrad och fogar till 63c:s fyra props — se docblocket för `show()` för
 * varför rutten pekar hit.
 */
class ScheduleController extends Controller
{
    /**
     * GET /containers/{container}/items/{item}/schedules/{schedule} — schemats
     * sida: regeln, den öppna förekomsten, historiken och BEROENDENA på båda
     * nivåerna (issue 63c § Beslut 1–5).
     *
     * **Basen är 63b:s och byggs fortfarande av den.** Regeln, förekomsterna
     * och historiken kommer ur App\Http\Controllers\ScheduleOccurrenceController
     * ::show(), som anropas OFÖRÄNDRAD — 63c:s omfångsruta namnger den här
     * filen och rör inte den. En andra kopia av samma props vore en andra
     * sanning om sorteringen, om `overdue` och om vilken förekomst som är
     * öppen, och en utbrytning ur 63b:s sida ligger utanför den här issuen.
     * Rutten pekar därför hit, och det här svaret är basen plus 63c:s fyra
     * props: en sida, ett svar.
     *
     * **Grinden är ITEMETS `view`, och den prövas i basen** — innan en enda
     * beroenderad läses. En `read`-mottagare ser beroendena men ingen
     * skrivyta (Beslut 8): `can.update` är samma pinne som 63a och 63b bar.
     *
     * **Beroendena kommer med sidan och har ingen egen rutt** (Beslut 1), av
     * samma skäl som bilagorna (issue 60 § Beslut 2) och relationerna (issue
     * 58 § Beslut 1): en sida, ett svar, och ingen andra väg till samma
     * läsning. Formen är `/api`:s — samma två Resource-klasser som
     * Api\ScheduleDependencyController::index() och
     * Api\OccurrenceDependencyController::index() bygger.
     */
    public function show(
        Request $request,
        Container $container,
        Item $item,
        Schedule $schedule,
        ScheduleOccurrenceController $base,
    ): Response {
        $page = $base->show($request, $container, $item, $schedule);

        // Visningssidan väljer inga motparter: listan är läsbar och utan
        // formulär, så `counterparts` frågas inte fram (issue 1160).
        return $page->with([
            ...$this->returnProps($request, $container, $item),
            ...$this->dependencyProps($request, $container, $schedule, withCounterparts: false),
            ...$this->menuProps($request, $container, $schedule, $base),
        ]);
    }

    /**
     * GET /containers/{container}/items/{item}/schedules/create — formuläret,
     * se issue 63a § Beslut 3, 4 och 5.
     *
     * Grinden är ITEMETS `create`: att lägga till ett schema är att lägga
     * till, och en `create`-mottagare får göra det på sitt item utan att för
     * den skull få ändra det som redan står där.
     *
     * Sidan bär bara containern och itemet. Inga valutor och inga listor: ett
     * schema har inga relationer att välja ur, och de tre återkommandetyperna
     * är `Schedule::RECURRENCE_TYPES` — ett domänvärde, inte en lista ur
     * databasen.
     */
    public function create(Request $request, Container $container, Item $item, ListAssignableUsers $assignableUsers): Response
    {
        Gate::authorize('create', $item);

        $container->loadMissing(['account', 'coverAttachment.storedFile.derivatives']);

        return Inertia::render('Containers/Items/Schedules/Create', [
            'container' => ContainerResource::make($container)->resolve($request),
            'item' => ['ulid' => $item->ulid, 'name' => $item->name],
            // Vilka som får väljas som ansvarig ([[ADR-0123 Ansvarig för en
            // uppgift]] § 4). Sidan har itemet, så listan behöver ingen
            // partiell omladdning — till skillnad från `/tasks/create`, där
            // itemet kan bytas i formuläret.
            'assignableUsers' => $assignableUsers->handle($item, $request->user())
                ->map(fn (User $person): array => ['ulid' => $person->ulid, 'name' => $person->name])
                ->values()
                ->all(),
        ]);
    }

    /**
     * POST /containers/{container}/items/{item}/schedules — 302 tillbaka till
     * den yta anropet kom från, annars till itemets detaljvy.
     *
     * **`return` är den nya ytans väg tillbaka** (M27 · issue 246 § Beslut 3):
     * formuläret på `/tasks/create` postar hit när platsen är ett item, och
     * bär med sig adressen användaren kom från. Den valideras av
     * App\Http\Controllers\TaskCreateController::safeReturn() — en relativ
     * adress släpps igenom, allt annat blir `/tasks` — så en extern värd
     * varken kan eller får styra omdirigeringen.
     *
     * **Utan `return` är svaret oförändrat.** Itemets egen skaparsida
     * (resources/js/pages/Containers/Items/Schedules/Create.vue, issue 63a)
     * skickar ingen `return`, och en sådan POST landar på itemet som förut.
     * Frånvaron av fältet är alltså hela skillnaden mellan den gamla ytan och
     * den nya — ingen flagga, ingen egen rutt.
     *
     * Ordningen och transaktionen är `/api`:s (App\Http\Controllers\Api\
     * ScheduleController::store()), och det är inte en detalj: ett schema som
     * sparats UTAN sin öppna förekomst är ett tillstånd användaren varken kan
     * se eller laga, så `OpenNextOccurrence` körs i samma transaktion och
     * kastar den rullar schemat tillbaka.
     *
     * Formuläret skickar aldrig `is_active` (Beslut 6: pausen är en knapp och
     * inte ett kryss), så ett schema som skapas här är alltid aktivt och
     * öppnar alltid sin första förekomst. Modellens standardvärde gäller —
     * vyn hittar inget eget.
     *
     * `item_id` sätts explicit av App\Actions\Schedule\CreateSchedule, aldrig
     * via massildelning: fältet är uteslutet ur Schedule#[Fillable]
     * (§ Att se upp med). Sedan issue 110 skriver actionen också loggraden,
     * så att webben och `/api` skriver exakt samma rad.
     */
    public function store(StoreScheduleRequest $request, Container $container, Item $item, CreateSchedule $createSchedule, ApiErrorTranslator $translator): RedirectResponse
    {
        Gate::authorize('create', $item);

        // `gtd_list` är den lista användaren valde för den första förekomsten
        // (ADR-0052 § 2, M26 · issue 235 § Beslut 4). Fältet hör till
        // FÖREKOMSTEN och inte till schemat, så det kan inte följa med i
        // `new Schedule(...)` — det skickas som eget argument till actionen.
        // `assignee` är en ULID som actionen slår upp; inte heller den är en
        // schemakolumn.
        try {
            $createSchedule->handle(
                $item,
                $request->user(),
                new Schedule(Arr::except($request->validated(), ['assignee'])),
                $request->validated('gtd_list'),
                $request->validated('assignee'),
            );
        } catch (ApiException $e) {
            throw ValidationException::withMessages([
                $this->fieldFor($e) => $translator->message($e),
            ]);
        }

        app(CountFeatureUse::class)->handle(Features::forTaskCreate($request->validated()), $request->user());

        if ($request->has('return')) {
            return redirect(TaskCreateController::safeReturn($request->input('return')) ?? '/tasks')
                ->with('status', 'schedule-created');
        }

        return redirect()
            ->route('containers.items.show', [$container, $item])
            ->with('status', 'schedule-created');
    }

    /**
     * Fältet ett domänfel hör till i formuläret — [[ADR-0123 Ansvarig för en
     * uppgift]] § 5.
     *
     * `schedule.assignee_not_eligible` gäller den ansvarige och ska markera
     * `assignee`; alla andra koder som når hit hör till textkvoten (issue
     * 1303) och därmed titelfältet.
     */
    private function fieldFor(ApiException $e): string
    {
        return $e->errorCode() === 'schedule.assignee_not_eligible' ? 'assignee' : 'title';
    }

    /**
     * Det uppgiftens meny behöver, delat av schemats sida och redigeringen
     * (issue 1159): grindarna, och om uppgiften redan ligger i inboxen.
     * `containerIsInbox` döljer *Back to Inbox* (ADR-0054 § 1) och ligger
     * BREDVID resursen och inte i den: `ContainerResource` är `/api`:s format.
     *
     * @return array{can: array{update: bool, delete: bool}, containerIsInbox: bool}
     */
    private function menuProps(Request $request, Container $container, Schedule $schedule, ScheduleOccurrenceController $base): array
    {
        return [
            'can' => $base->can($request, $schedule),
            'containerIsInbox' => $container->isInbox(),
        ];
    }

    /**
     * `returnTo` och `back` för uppgiftens sida och redigeringen (issue 1158):
     * den prövade `?return=`, och tillbakaadressen — den, eller itemets To
     * do-flik. `return` läses ur frågesträngen eller kroppen.
     *
     * @return array{returnTo: ?string, back: string}
     */
    private function returnProps(Request $request, Container $container, Item $item): array
    {
        $returnTo = TaskCreateController::safeReturn($request->input('return'));

        return [
            'returnTo' => $returnTo,
            'back' => $returnTo ?? "/containers/{$container->ulid}/items/{$item->ulid}?tab=schedules",
        ];
    }

    /**
     * GET /containers/{container}/items/{item}/schedules/{schedule}/edit —
     * formuläret.
     *
     * Grinden är ITEMETS `update`: en `create`-mottagare lägger till, men rör
     * aldrig ett schema som redan står där.
     *
     * `{schedule}` binds av rutternas `scopeBindings()` genom
     * App\Models\Item::schedules(): ett schema på ett annat item, eller ett
     * item i en annan container, ger 404 (issue 21 § Beslut 1).
     */
    public function edit(Request $request, Container $container, Item $item, Schedule $schedule, ScheduleOccurrenceController $base, ListAssignableUsers $assignableUsers): Response
    {
        Gate::authorize('update', $item);

        $container->loadMissing(['account', 'coverAttachment.storedFile.derivatives']);

        $open = $schedule->openOccurrence()->first();

        return Inertia::render('Containers/Items/Schedules/Edit', [
            'container' => ContainerResource::make($container)->resolve($request),
            'item' => ['ulid' => $item->ulid, 'name' => $item->name],
            'schedule' => (new ScheduleResource($schedule))->resolve($request),
            // Sidan har itemet; se create() ovan.
            'assignableUsers' => $assignableUsers->handle($item, $request->user())
                ->map(fn (User $person): array => ['ulid' => $person->ulid, 'name' => $person->name])
                ->values()
                ->all(),
            ...$this->returnProps($request, $container, $item),
            ...$this->menuProps($request, $container, $schedule, $base),
            // Beroendena redigeras här och inte på visningssidan (issue 1160).
            ...$this->dependencyProps($request, $container, $schedule, withCounterparts: true),
            /*
             * Den öppna förekomstens förfallodag, eller null när schemat
             * saknar en öppen förekomst (issue 702 § Beslut 3). Formuläret
             * förifyller `anchor_date` med den, så en orörd sparning inte
             * flyttar uppgiften.
             */
            'openDueAt' => $open?->due_at?->toDateString(),
            // Förekomstberoendets URL bärs av den öppna förekomstens ULID (issue 1160).
            'openOccurrenceUlid' => $open?->ulid,
        ]);
    }

    /**
     * PATCH /containers/{container}/items/{item}/schedules/{schedule} — 302
     * tillbaka till den yta anropet kom från (issue 720 § Beslut 3).
     *
     * Kroppen är antingen formulärets sju fält — de åtta minus `is_active`,
     * som formuläret aldrig ritar — eller `{"is_active": false}` från
     * pausknappen. Båda går genom samma metod och samma delade FormRequest
     * (Beslut 6): `UpdateScheduleRequest::validationData()` lägger radens
     * nuvarande värden under klientens, så en paus tvingar inte fram de
     * andra fälten och `validated()` bär ändå hela raden.
     *
     * **Pausen landar på schemats sida, formuläret på itemet.** När
     * förfrågan bara bär `is_active` kom den från pausknappen — sedan issue
     * 720 ritas den på schemats sida, och svaret går tillbaka dit så att
     * märkningen och knappens ord byts på samma yta (Beslut 3). En sparning
     * från formuläret bär fler fält och går till itemet som förut.
     * Raderingen (`destroy()`) går alltid till itemet: schemats sida finns
     * inte kvar att landa på.
     *
     * Skrivningen är App\Actions\Schedule\UpdateSchedule sedan issue 110 —
     * delad med `/api`, så att de två ytorna skriver exakt samma rad i
     * händelseloggen. Kontrollern behåller det som hör till requesten: den
     * nollar intervallkolumnerna när typen blir `none`, och den räknar ut
     * vilken flashkod användaren möts av.
     *
     * Ett PAUSAT schema som aktiveras och saknar en öppen förekomst öppnar en,
     * i samma transaktion (issue 22 § Beslut 3). Att pausa rör ALDRIG den
     * öppna förekomsten: raden ligger kvar, och en pausad förekomst blockerar
     * fortfarande de uppgifter som beror på den (Beslut 6, issue 63c).
     */
    public function update(
        UpdateScheduleRequest $request,
        Container $container,
        Item $item,
        Schedule $schedule,
        UpdateSchedule $updateSchedule,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        Gate::authorize('update', $item);

        $wasActive = $schedule->is_active;

        // `assignee` bärs av actionen, inte av `fill()`: en saknad nyckel
        // lämnar den ansvarige orörd, `null` tar bort henne ([[ADR-0123
        // Ansvarig för en uppgift]] § 5).
        $assignee = $request->validated('assignee');
        $assigneeGiven = $request->has('assignee');

        $schedule->fill(Arr::except($request->validated(), ['return', 'assignee']));

        if ($schedule->recurrence_type === 'none') {
            $schedule->interval_unit = null;
            $schedule->interval_count = null;
        }

        try {
            $updateSchedule->handle($schedule, $request->user(), $assignee, $assigneeGiven);
        } catch (ApiException $e) {
            throw ValidationException::withMessages([
                $this->fieldFor($e) => $translator->message($e),
            ]);
        }

        $reactivated = $schedule->is_active && ! $wasActive;

        // Pausen och återupptagningen är samma skrivning som en ändring av
        // titeln — bara `is_active` avgör vilken mening användaren möts av.
        // Formuläret ritar aldrig fältet, så en ändring som kommer därifrån
        // lämnar flaggan orörd och får `schedule-updated`.
        $status = match (true) {
            $reactivated => 'schedule-resumed',
            $wasActive && ! $schedule->is_active => 'schedule-paused',
            default => 'schedule-updated',
        };

        // `return` är vägen tillbaka och ingen fältändring, så den räknas inte.
        // Pausen och formulärsparningen landar båda på uppgiftens sida, med
        // returadressen kvar när den skickades och höll (issue 1158).
        $returnTo = TaskCreateController::safeReturn($request->input('return'));
        $show = route('containers.items.schedules.show', [$container, $item, $schedule]);

        return redirect($returnTo === null ? $show : $show.'?'.http_build_query(['return' => $returnTo]))
            ->with('status', $status);
    }

    /**
     * DELETE /containers/{container}/items/{item}/schedules/{schedule} — 302
     * till itemets detaljvy.
     *
     * Grinden är ITEMETS `delete`, en egen pinne (Beslut 7): en
     * `write`-mottagare ändrar och pausar ett schema men tar inte bort det.
     *
     * Raderingen är MJUK (SoftDeletes): `deleted_at` sätts och raden ligger
     * kvar. Schemat hamnar INTE i papperskorgen — den listar fyra typer och
     * behåller fyra (issue 20a § Beslut 3) — och därför lovar varken
     * bekräftelsen eller flashkoden en väg tillbaka (Beslut 8).
     *
     * Raderingen och loggraden är App\Actions\Schedule\DeleteSchedule sedan
     * issue 110 — delad med `/api`, så att de två ytorna skriver exakt samma
     * rad i händelseloggen.
     */
    public function destroy(Request $request, Container $container, Item $item, Schedule $schedule, DeleteSchedule $deleteSchedule): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $request->validate(['return' => ['nullable', 'string']]);

        $deleteSchedule->handle($schedule, $request->user());

        $props = $this->returnProps($request, $container, $item);

        return redirect($props['back'])->with('status', 'schedule-deleted');
    }

    /**
     * POST /containers/{container}/items/{item}/schedules/{schedule}/move —
     * 302 tillbaka till ytan anropet kom från, annars till schemats sida på
     * det NYA itemet.
     *
     * **Två grindar, och pinnen skiljer sig från raderingens** ([[ADR-0053
     * Flytt och kopiering]] § 2): `delete` på KÄLLANS item — en flytt tar bort
     * något därifrån — och `create` på MÅLETS. Båda prövas innan actionen rör
     * något, och `delete` först: en anropare som inte får flytta från källan
     * ska inte kunna sondera vilka mål som finns.
     *
     * Målet kommer ur kroppens `target` och slås upp av
     * App\Http\Requests\TargetItemRequest — en ULID som inte finns eller är
     * mjukraderad ger 404, inte ett valideringsfel (ADR-0053 § 8). Målet kan
     * ligga i en annan container än ruttens `{container}`.
     *
     * **`return` är den nya ytans väg tillbaka** (M28 · issue 266 § Beslut
     * 1–3). Listan på `/tasks` postar `back`, och `back()` landar på samma
     * adress med samma frågesträng: servern filtrerar om listan, så en uppgift
     * som inte längre matchar försvinner medan en som matchar står kvar — och
     * användaren slits aldrig ur sin vy till uppgiftens nya sida. Utan fältet
     * är svaret oförändrat och landar på uppgiftens nya sida; uppgiftens egen
     * sida (resources/js/pages/Containers/Items/Schedules/Show.vue) skickar
     * inget `return`.
     *
     * Fältet valideras här och inte i TargetItemRequest, som delas med
     * bilagornas flytt (§ Beslut 2): `nullable` och `in:back`, så ett annat
     * värde ger 422 på `return`. Grindarna och ordningen mellan dem är
     * oförändrade.
     *
     * Domänfelet (beroenden mellan containrar, samma item) ritas som ett
     * fältfel på `schedule`, aldrig som en JSON-kropp mitt i sidan — samma väg
     * som bilagans flytt (issue 60 § Beslut 5 och issue 242), och oavsett
     * `return` (Beslut 4).
     */
    public function move(
        TargetItemRequest $request,
        Container $container,
        Item $item,
        Schedule $schedule,
        MoveSchedule $moveSchedule,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        $request->validate([
            'return' => ['nullable', 'in:back'],
        ]);

        Gate::authorize('moveFrom', $item);

        $target = $request->targetItem();

        Gate::authorize('create', $target);

        try {
            $moveSchedule->handle($schedule, $target, $request->user());
        } catch (ApiException $e) {
            throw ValidationException::withMessages(['schedule' => $translator->message($e)]);
        }

        if ($request->input('return') === 'back') {
            return back()->with('status', 'schedule-moved');
        }

        return redirect()
            ->route('containers.items.schedules.show', [$target->container, $target, $schedule])
            ->with('status', 'schedule-moved');
    }

    /**
     * POST /containers/{container}/items/{item}/schedules/{schedule}/inbox —
     * *Back to Inbox*, M27 · issue 244, se App\Actions\Inbox\SendToInbox och
     * [[ADR-0054 Inboxen]] § 6.
     *
     * **Grinden är `moveFrom` på källans item**, densamma som flytten intill:
     * uppgiften lämnar sin plats (ADR-0053 § 2). Målet är användarens EGEN
     * inbox och står därför inte i kroppen — det är hela skillnaden mot
     * `move()`, och väljaren (issue 242) visar aldrig en inbox.
     *
     * **Svaret är en redirect till `/inbox` och inte `back()`.** Uppgiften
     * ligger inte kvar på källan, och den nyss skickade raden finns inte
     * längre i listan användaren stod i — schemats sida på det gamla itemet
     * hade blivit 404. Sidan `/inbox` byggs i issue 245; adressen är densamma
     * och ruttnamnet kommer med den.
     *
     * Domänfelet — `schedule.has_dependencies` för en uppgift med beroenden,
     * `schedule.already_in_inbox` för en som redan ligger där — ritas på
     * fältet `schedule`, som vid en flytt.
     */
    public function toInbox(
        Request $request,
        Container $container,
        Item $item,
        Schedule $schedule,
        SendToInbox $sendToInbox,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        Gate::authorize('moveFrom', $item);

        try {
            $sendToInbox->schedule($schedule, $request->user());
        } catch (ApiException $e) {
            throw ValidationException::withMessages(['schedule' => $translator->message($e)]);
        }

        return redirect('/inbox')->with('status', 'schedule-in-inbox');
    }

    /**
     * Beroendena och, när sidan redigerar dem, motparterna att välja bland
     * (issue 1160). Gemensam för `show()` och `edit()`.
     *
     * Undantagen hör till den ÖPPNA förekomsten — den enda som går att lägga
     * ett beroende på (63c § Beslut 2). Samma definition av öppen som basens
     * lista räknar med: App\Models\Schedule::openOccurrence().
     *
     * @return array<string, mixed>
     */
    private function dependencyProps(Request $request, Container $container, Schedule $schedule, bool $withCounterparts): array
    {
        $scheduleDependencies = $this->scheduleDependencies($schedule, $request);

        $open = $schedule->openOccurrence()->first();

        $occurrenceDependencies = $this->occurrenceDependencies($open, $request);

        $props = [
            'scheduleDependencies' => $scheduleDependencies,
            'occurrenceDependencies' => $occurrenceDependencies,
            'hasOpenOccurrence' => $open !== null,
        ];

        if ($withCounterparts) {
            $props['counterparts'] = $this->counterparts($request, $container, $schedule, $scheduleDependencies, $occurrenceDependencies);
        }

        return $props;
    }

    /**
     * Schemats beroenden — REGELN som ärvs av varje ny förekomst (Beslut 2).
     *
     * Samma uppslag och samma form som
     * App\Http\Controllers\Api\ScheduleDependencyController::index(): raderna,
     * motparternas scheman och motparternas items i tre frågor, aldrig en per
     * rad, och motparter vars schema eller item är mjukraderat filtreras bort
     * medan raden ligger kvar i tabellen. Sorterat på motpartens titel.
     *
     * Logiken är `/api`:s och den är kopierad med flit och inte delad — samma
     * linje som ScheduleController::update(): `/api`-kontrollern svarar med en
     * JsonResponse och en utbrytning till en delad Action ligger utanför den
     * här issuen. Ändras den ena ska den andra ändras.
     *
     * @return list<array<string, mixed>>
     */
    private function scheduleDependencies(Schedule $schedule, Request $request): array
    {
        $rows = ScheduleDependency::query()
            ->where('schedule_id', $schedule->id)
            ->get();

        $schedulesById = Schedule::query()
            ->whereIn('id', $rows->pluck('depends_on_schedule_id')->unique()->values()->all())
            ->get(['id', 'ulid', 'title', 'item_id'])
            ->keyBy('id');

        $itemsById = Item::query()
            ->whereIn('id', $schedulesById->pluck('item_id')->unique()->values()->all())
            ->get(['id', 'ulid', 'name'])
            ->keyBy('id');

        $visible = $rows->filter(function (ScheduleDependency $row) use ($schedulesById, $itemsById): bool {
            $counterpart = $schedulesById->get($row->depends_on_schedule_id);

            return $counterpart !== null && $itemsById->has($counterpart->item_id);
        });

        $visible->each(function (ScheduleDependency $row) use ($schedulesById, $itemsById): void {
            $counterpart = $schedulesById->get($row->depends_on_schedule_id);
            $counterpartItem = $itemsById->get($counterpart->item_id);

            $row->setAttribute('counterpart_ulid', $counterpart->ulid);
            $row->setAttribute('counterpart_title', $counterpart->title);
            $row->setAttribute('counterpart_item_ulid', $counterpartItem->ulid);
            $row->setAttribute('counterpart_item_name', $counterpartItem->name);
        });

        return ScheduleDependencyResource::collection(NameOrder::sortBy($visible, $request->user(), 'counterpart_title')->values())->resolve($request);
    }

    /**
     * Den öppna förekomstens beroenden — UNDANTAGET som bara gäller den här
     * gången (Beslut 2).
     *
     * Samma uppslag och samma form som
     * App\Http\Controllers\Api\OccurrenceDependencyController::index(): `satisfied`
     * är härlett ur motpartens status, sorteringen är ouppfyllda först och
     * därefter `due_at` stigande, och en motpart under ett mjukraderat schema
     * eller item filtreras bort.
     *
     * **`schedule_ulid` läggs bredvid resursens fält.** Vyn länkar varje
     * motpart vidare till sitt eget schema (Beslut 5), och motparten här är en
     * FÖREKOMST: `depends_on.ulid` pekar på en förekomst och går inte att
     * navigera med. Resursen är `/api`:s form (issue 23b § Beslut 8) och rörs
     * inte, så den här kontrollern fogar till det enda fält vyn behöver utöver
     * den — raden är ändå självständig för sin läsare.
     *
     * @return list<array<string, mixed>>
     */
    private function occurrenceDependencies(?ScheduleOccurrence $open, Request $request): array
    {
        if ($open === null) {
            return [];
        }

        $rows = OccurrenceDependency::query()
            ->where('occurrence_id', $open->id)
            ->get();

        $counterpartsById = ScheduleOccurrence::query()
            ->whereIn('id', $rows->pluck('depends_on_occurrence_id')->unique()->values()->all())
            ->with(['schedule:id,title,item_id,ulid', 'schedule.item:id,ulid,name'])
            ->get()
            ->keyBy('id');

        $visible = $rows->filter(function (OccurrenceDependency $row) use ($counterpartsById): bool {
            $counterpart = $counterpartsById->get($row->depends_on_occurrence_id);

            return $counterpart !== null
                && $counterpart->schedule !== null
                && $counterpart->schedule->item !== null;
        });

        $visible->each(function (OccurrenceDependency $row) use ($counterpartsById): void {
            $counterpart = $counterpartsById->get($row->depends_on_occurrence_id);
            $counterpartSchedule = $counterpart->schedule;
            $counterpartItem = $counterpartSchedule->item;

            $row->setAttribute('counterpart_ulid', $counterpart->ulid);
            $row->setAttribute('counterpart_title', $counterpartSchedule->title);
            $row->setAttribute('counterpart_due_at', $counterpart->due_at?->toDateString());
            $row->setAttribute('counterpart_status', $counterpart->status);
            $row->setAttribute('counterpart_item_ulid', $counterpartItem->ulid);
            $row->setAttribute('counterpart_item_name', $counterpartItem->name);
            $row->setAttribute('counterpart_schedule_ulid', $counterpartSchedule->ulid);
            $row->setAttribute('satisfied', ! $counterpart->isActive());
        });

        $ordered = $visible->sortBy(fn (OccurrenceDependency $row): array => [
            $row->getAttribute('satisfied') ? 1 : 0,
            $row->getAttribute('counterpart_due_at'),
        ])->values();

        return array_map(
            fn (array $row, OccurrenceDependency $model): array => $row + [
                'schedule_ulid' => $model->getAttribute('counterpart_schedule_ulid'),
            ],
            OccurrenceDependencyResource::collection($ordered)->resolve($request),
            $ordered->all(),
        );
    }

    /**
     * Motparterna användaren får välja, en lista per nivå (Beslut 3).
     *
     * Samma regel som issue 58 § Beslut 3 och samma bygge som
     * App\Http\Controllers\ItemController::counterparts(): containerns scheman,
     * filtrerade med ITEMETS `update` — en motpart utanför omfånget visas inte
     * alls, inte som ett namnlöst spöke — och sorterade på itemets namn och
     * därefter schemats titel. Ett schema heter "Byt impeller" och betyder
     * ingenting utan sitt item.
     *
     * **Filtret är artighet och inte skydd.** Grinden i
     * App\Http\Controllers\ScheduleDependencyController::store() är den som
     * gäller, och den prövar samma sak igen — en kandidat som slinker igenom
     * här nekas där.
     *
     * **Fyra frågor och inga fler:** kandidaterna med sina items, schemats
     * egna beroenden (som redan är hämtade) och de öppna förekomsterna.
     * App\Actions\Access\ResolveItemScope är memoiserad per `{user}:{container}`,
     * så `update`-prövningen per kandidat kostar inga grant-frågor.
     *
     * @param  list<array<string, mixed>>  $scheduleDependencies
     * @param  list<array<string, mixed>>  $occurrenceDependencies
     * @return array{schedule: list<array<string, mixed>>, occurrence: list<array<string, mixed>>}
     */
    private function counterparts(
        Request $request,
        Container $container,
        Schedule $schedule,
        array $scheduleDependencies,
        array $occurrenceDependencies,
    ): array {
        // $user är nollbar därför att Request::user() är det; rutten ligger
        // bakom `auth`, så i drift är svaret aldrig tomt av den anledningen.
        $user = $request->user();

        if ($user === null) {
            return ['schedule' => [], 'occurrence' => []];
        }

        // Scheman som redan står i listan erbjuds inte igen — dubbletten är ett
        // valideringsfel, inte en tyst no-op (issue 23 § Beslut 9). De synliga
        // raderna räcker som underlag: en motpart vyn inte visar är heller inte
        // en kandidat här.
        $dependedOn = array_column(array_column($scheduleDependencies, 'depends_on'), 'ulid');
        $dependedOnOccurrences = array_column(array_column($occurrenceDependencies, 'depends_on'), 'ulid');

        $byName = NameOrder::comparator($user);

        $writable = Schedule::query()
            ->whereKeyNot($schedule->id)
            ->whereHas('item', fn ($query) => $query->where('container_id', $container->id))
            ->with('item:id,ulid,name,container_id')
            ->get()
            ->each(fn (Schedule $candidate) => $candidate->item->setRelation('container', $container))
            ->filter(fn (Schedule $candidate): bool => Gate::forUser($user)->allows('update', $candidate->item))
            ->sort(fn (Schedule $a, Schedule $b): int => $byName($a->item->name, $b->item->name) ?: $byName($a->title, $b->title))
            ->values();

        $openByScheduleId = ScheduleOccurrence::query()
            ->whereIn('schedule_id', $writable->pluck('id')->all())
            ->active()
            ->get(['id', 'ulid', 'schedule_id', 'due_at'])
            ->keyBy('schedule_id');

        $labels = fn (Schedule $candidate): array => [
            'title' => $candidate->title,
            'item' => ['ulid' => $candidate->item->ulid, 'name' => $candidate->item->name],
        ];

        return [
            'schedule' => $writable
                ->reject(fn (Schedule $candidate): bool => in_array($candidate->ulid, $dependedOn, true))
                ->map(fn (Schedule $candidate): array => ['ulid' => $candidate->ulid] + $labels($candidate))
                ->values()
                ->all(),

            // Bara scheman med en ÖPPEN förekomst kan väljas här: `depends_on`
            // är en förekomst-ULID, och en stängd motpart är inget undantag
            // någon väljer i förväg.
            'occurrence' => $writable
                ->filter(fn (Schedule $candidate): bool => $openByScheduleId->has($candidate->id))
                ->reject(fn (Schedule $candidate): bool => in_array($openByScheduleId->get($candidate->id)->ulid, $dependedOnOccurrences, true))
                ->map(fn (Schedule $candidate): array => [
                    'ulid' => $openByScheduleId->get($candidate->id)->ulid,
                    'due_at' => $openByScheduleId->get($candidate->id)->due_at?->toDateString(),
                ] + $labels($candidate))
                ->values()
                ->all(),
        ];
    }
}
