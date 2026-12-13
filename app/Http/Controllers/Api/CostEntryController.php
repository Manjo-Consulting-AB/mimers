<?php

namespace App\Http\Controllers\Api;

use App\Actions\Transaction\CreateItemTransaction;
use App\Actions\Transaction\DeleteItemTransaction;
use App\Actions\Transaction\ListCostSuppliers;
use App\Actions\Transaction\UpdateItemTransaction;
use App\Actions\Usage\CountFeatureUse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\StoreItemTransactionRequest;
use App\Http\Requests\Transaction\UpdateItemTransactionRequest;
use App\Http\Resources\ItemTransactionResource;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Support\Usage\Features;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * CRUD-ytan för kostnadsrader, se issue 45a. INGEN behörighetslogik bor här —
 * de fyra itemnästlade metoderna anropar bara `Gate::authorize()` mot ITEMETS
 * egna grindar på App\Policies\ItemPolicy sedan issue 71 (andra halvan):
 * `view` (listning), `create` (POST), `update` (PATCH) och `delete` (DELETE).
 * Laddern avgör, se [[ADR-0028 Åtkomst på itemnivå]] § Beslut och issue 71
 * § Beslut 1 och 5. Ingen ny policymetod, ingen ItemTransactionPolicy — kostnaden
 * följer itemet. Registrering är fri på alla plannivåer — grinden sitter på
 * RAPPORTEN och byggs i issue 46.
 *
 * `suppliers()` ligger på CONTAINERN och behåller därför containerns `view`,
 * oförändrad (issue 45b § Beslut 1, issue 74 § Beslut 6) — den rutten har
 * ingen item-ULID att pröva en itemgrind mot, och urvalet filtreras per
 * omfång i frågan i stället.
 *
 * Fram till dess var grinden containerns `view`/`update` i alla fyra: en
 * omfångsbegränsad mottagare kunde läsa kostnaderna på vilket item som helst
 * i containern men inte bokföra en på sitt eget, och en `write`-mottagare kunde
 * radera en kostnadsrad. `Container $container` står kvar i signaturerna för
 * att ImplicitRouteBinding löser barnbindningen mot den redan lösta
 * föräldern; `store()` behöver den dessutom för att fylla valutan och
 * tillskriva kontot — se App\Actions\Transaction\CreateItemTransaction.
 *
 * routes/api.php nästlar `{item}` under `{container}` och `{cost}` under
 * `{item}` med gruppens `->scopeBindings()` — `{item}` löses genom
 * App\Models\Container::items() och `{cost}` genom
 * App\Models\Item::costs(). Det är HELA skyddet mot en kostnad på ett annat
 * item, eller ett item i en annan container: båda ger 404 (§ Beslut 7). En
 * kostnad nås bara genom den nästlade rutten, så ett mjukraderat item är inte
 * längre bindbart — papperskorgen kräver ingen kod här (§ Beslut 9).
 *
 * Ingen show(): listan hämtar hela uppsättningen, samma val som för lån
 * (§ Beslut 7). Listan sorteras `incurred_on` fallande med `id` fallande som
 * andrasortering.
 *
 * `amount` sätts ALDRIG via massilldelning: det som kommer in är en sträng i
 * huvudenhet ("1200,50") och det som lagras är heltalet i minsta enhet
 * (120050) från App\Support\Transaction\MinorUnits::parse() (§ Beslut 3–4).
 * `container_id` denormaliseras från itemet — aldrig ur kroppen (§ Beslut 2).
 * `created_by_user_id` sätts från token, och `created_by_account_id` härleds
 * ur HUR användaren når containern (ägarkontots medlem, managed-mottagare
 * eller eget konto), aldrig ur kroppen (§ Beslut 2; granskningens fynd 1).
 * Båda sätts sedan issue 168 i App\Actions\Transaction\CreateItemTransaction, som också
 * bär `attributedAccountId()`.
 */
class CostEntryController extends Controller
{
    /**
     * GET /api/containers/{container}/items/{item}/costs — 200. Sorterad
     * `incurred_on` fallande med `id` fallande som andrasortering, så den
     * senaste kostnaden står först och två kostnader samma dag ändå får en
     * stabil ordning (§ Beslut 7). Ingen paginering. Ett konstant antal
     * frågor oavsett antal rader: `createdByAccount` laddas i förväg
     * (§ Beslut 14).
     */
    public function index(Container $container, Item $item): JsonResponse
    {
        Gate::authorize('view', $item);

        $costs = $item->costs()
            ->expenses()
            ->with('createdByAccount')
            ->orderByDesc('incurred_on')
            ->orderByDesc('id')
            ->get();

        return ItemTransactionResource::collection($costs)->response();
    }

    /**
     * POST /api/containers/{container}/items/{item}/costs — 201.
     * StoreItemTransactionRequest har bevisat att `amount` är en sträng; själva
     * beloppstolkningen, valutan och tillskrivningen av kontot ligger sedan
     * issue 168 i App\Actions\Transaction\CreateItemTransaction — samma action som
     * webbens kostnadsflik anropar, så de två ytorna inte kan glida isär
     * ([[ADR-0024 Tunna controllers och actions]]).
     *
     * Grinden är itemets `create` (issue 71 § Beslut 1 och 5): en kostnadsrad
     * är ny information som läggs till itemet, inte en ändring av det.
     */
    public function store(StoreItemTransactionRequest $request, Container $container, Item $item, CreateItemTransaction $createItemTransaction): JsonResponse
    {
        Gate::authorize('create', $item);

        // `/costs` får ingen bilagekoppling (issue 570 · ADR-0109 § Riktning
        // 10): requesten delas med `/transactions`, men `attachment_ids` tas
        // bort innan actionen, så här varken skapas eller tas kopplingar bort.
        // `/costs` är under avveckling och får inte det nya fältet. Samma sak
        // gäller `tags` (ADR-0124 § 8).
        $data = Arr::except(
            [...$request->validated(), 'kind' => ItemTransaction::KIND_EXPENSE],
            ['attachment_ids', 'tags'],
        );

        $cost = $createItemTransaction->handle($container, $item, $data, $request->user());

        app(CountFeatureUse::class)->handle(Features::COST_CREATE, $request->user());

        return (new ItemTransactionResource($cost))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PATCH /api/containers/{container}/items/{item}/costs/{cost} — 200.
     * Bara dokumenterade fält, alla valfria. `amount` och `currency` ändras
     * ALLTID tillsammans — UpdateItemTransactionRequest kräver paret med
     * `required_with` åt båda hållen (§ Beslut 12) — så här räcker det att
     * fråga efter `amount`: finns det finns också `currency` i `validated()`
     * och beloppet kan tolkas mot den nya valutan.
     *
     * Inga tvärfältsregler mot radens befintliga tillstånd, så ingen
     * validationData()-sammanslagning som UpdateLoanRequest behövde
     * (§ Beslut 12).
     *
     * Skrivningen och loggraden ligger sedan issue 168 i
     * App\Actions\Transaction\UpdateItemTransaction — samma action som webbens
     * kostnadsflik anropar. En PATCH som inte ändrar något skriver ingen rad.
     *
     * Grinden är itemets `update` (issue 71 § Beslut 1 och 5).
     */
    public function update(UpdateItemTransactionRequest $request, Container $container, Item $item, ItemTransaction $cost, UpdateItemTransaction $updateItemTransaction): ItemTransactionResource
    {
        Gate::authorize('update', $item);

        $this->expenseOr404($cost);

        // `attachment_ids` tas bort innan actionen — samma skäl som i
        // store(): `/costs` får inga bilagekopplingar (issue 570 ·
        // ADR-0109 § Riktning 10), och `tags` likaså (ADR-0124 § 8). `kind` tas bort för att `/costs` bara ser
        // utgifter och aldrig byter riktning.
        return new ItemTransactionResource(
            $updateItemTransaction->handle($item, $cost, Arr::except($request->validated(), ['kind', 'attachment_ids', 'tags']), $request->user())
        );
    }

    /**
     * DELETE /api/containers/{container}/items/{item}/costs/{cost} — 204,
     * ingen kropp. Mjuk radering (SoftDeletes): `deleted_at` sätts och raden
     * ligger kvar. Kostnadsraderna hamnar INTE i papperskorgen — den listar
     * fyra typer och behåller fyra, se issue 45a § Beslut 9 och issue 76 §
     * Beslut 3. Raderas itemet följer raderna med till papperskorgen genom
     * SoftDeletes på itemet och återställs med det — utan att den här metoden
     * eller RestoreContent behöver veta att tabellen finns.
     *
     * Grinden är itemets `delete` (issue 71 § Beslut 1 och 5): `write` ändrar
     * en kostnadsrad men tar inte bort den.
     *
     * Raderingen och loggraden ligger sedan issue 168 i
     * App\Actions\Transaction\DeleteItemTransaction — samma action som webbens
     * kostnadsflik anropar.
     */
    public function destroy(Request $request, Container $container, Item $item, ItemTransaction $cost, DeleteItemTransaction $deleteItemTransaction): Response
    {
        Gate::authorize('delete', $item);

        $this->expenseOr404($cost);

        $deleteItemTransaction->handle($item, $cost, $request->user());

        return response()->noContent();
    }

    /**
     * GET /api/containers/{container}/costs/suppliers — 200. Distinkta
     * leverantörer i containern, sorterade på användningsfrekvens fallande
     * med leverantörsnamn stigande som andrasortering — uppslagsytan för
     * autocomplete, issue 45b.
     *
     * Ytan ligger på CONTAINERN, inte på itemet (issue 45b § Beslut 1), och
     * frågan bor sedan issue 168 i App\Actions\Transaction\ListCostSuppliers —
     * samma action som webbens kostnadsflik hämtar sin leverantörslista ur.
     *
     * Issue 74 § Beslut 6: ytan står kvar på containergrinden, men den
     * LÄCKER — en lista med "Advokatbyrån Ek & Partners" säger något om
     * containern som mottagaren av motorn inte ska veta. Urvalet filtreras
     * därför per omfång i frågan; se actionen.
     */
    public function suppliers(Request $request, Container $container, ListCostSuppliers $listCostSuppliers): JsonResponse
    {
        Gate::authorize('view', $container);

        return response()->json([
            'data' => $listCostSuppliers->handle($request->user(), $container, ItemTransaction::KIND_EXPENSE),
        ]);
    }

    /**
     * `/costs` ser bara utgifter (ADR-0102): en intäktsrad ger 404, i samma
     * format som en rad som inte finns. Intäkter nås genom `/transactions`.
     */
    private function expenseOr404(ItemTransaction $cost): void
    {
        abort_if($cost->kind !== ItemTransaction::KIND_EXPENSE, 404);
    }
}
