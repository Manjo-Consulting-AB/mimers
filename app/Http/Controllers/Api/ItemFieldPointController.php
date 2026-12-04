<?php

namespace App\Http\Controllers\Api;

use App\Actions\Field\DeleteFieldPoint;
use App\Actions\Field\FieldRules;
use App\Actions\Field\ListFieldPoints;
use App\Actions\Field\RecordFieldPoint;
use App\Actions\Field\UpdateFieldPoint;
use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Field\IndexFieldPointRequest;
use App\Http\Requests\Field\StoreFieldPointRequest;
use App\Http\Requests\Field\UpdateFieldPointRequest;
use App\Http\Resources\ItemFieldPointResource;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * API-ytan för en series värden, se [[ADR-0115 Seriefält]] § 9 och issue 618.
 *
 * **`{field}` är containerns fält ELLER itemets eget.** Den binds därför inte
 * av gruppens `scopeBindings()` — det gör bara `{ownField}` — utan slås upp
 * här med App\Actions\Field\FieldRules::applicableFields(), samma mängd som
 * App\Actions\Field\SyncItemFieldValues skriver mot. Ett fält som inte hör
 * till itemet, eller som inte är en serie, ger 422 `field.not_applicable`.
 *
 * **`{point}` binds genom fältet och itemet**, så ett värde från en annan
 * serie blir 404 i stället för att lösas upp mot containern.
 *
 * **INGEN behörighetslogik bor här.** Listningen kräver
 * `ItemPolicy::view()`, skrivningarna `ItemPolicy::update()` — samma pinnar
 * som itemets egna fält ([[ADR-0028 Åtkomst på itemnivå]]). Gränsen,
 * tidpunkten och speglingen bor i App\Actions\Field\*.
 */
class ItemFieldPointController extends Controller
{
    /**
     * GET …/fields/{field}/points — 200 med `data` och `meta.next_cursor`.
     * Värdena i tidsordning, högst 1 000 per svar.
     */
    public function index(
        IndexFieldPointRequest $request,
        Container $container,
        Item $item,
        string $field,
        ListFieldPoints $listFieldPoints,
    ): JsonResponse {
        Gate::authorize('view', $item);

        $resolved = $this->field($container, $item, $field);

        /** @var User $user */
        $user = $request->user();

        $list = $listFieldPoints->handle(
            $item,
            $resolved,
            $user,
            $request->validated('from'),
            $request->validated('to'),
            $request->validated('cursor'),
        );

        return response()->json([
            'data' => ItemFieldPointResource::collection($list['points'])->resolve($request),
            'meta' => ['next_cursor' => $list['next_cursor']],
        ]);
    }

    /**
     * POST …/fields/{field}/points — 201 med ett nytt värde, 200 när en
     * befintlig tidpunkt ersattes.
     */
    public function store(
        StoreFieldPointRequest $request,
        Container $container,
        Item $item,
        string $field,
        RecordFieldPoint $recordFieldPoint,
    ): JsonResponse {
        Gate::authorize('update', $item);

        $resolved = $this->field($container, $item, $field);

        /** @var User $user */
        $user = $request->user();

        [$point, $created] = $recordFieldPoint->handle(
            $item,
            $resolved,
            $request->validated('value'),
            $request->validated('at'),
            $request->validated('note'),
            $user,
        );

        return (new ItemFieldPointResource($point))
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }

    /**
     * PATCH …/fields/{field}/points/{point} — 200 med det ändrade värdet.
     */
    public function update(
        UpdateFieldPointRequest $request,
        Container $container,
        Item $item,
        string $field,
        string $point,
        UpdateFieldPoint $updateFieldPoint,
    ): ItemFieldPointResource {
        Gate::authorize('update', $item);

        $resolved = $this->field($container, $item, $field);
        $row = $this->point($item, $resolved, $point);

        /** @var User $user */
        $user = $request->user();

        $updated = $updateFieldPoint->handle(
            $item,
            $resolved,
            $row,
            $request->safe()->only(['value', 'at', 'note']),
            $user,
        );

        // Actionen läser om raden under låset och kan ha fått en annan rad
        // än den kontrollern löste upp; svaret ska bära den som skrevs.
        return new ItemFieldPointResource($updated);
    }

    /**
     * DELETE …/fields/{field}/points/{point} — 204, ingen kropp.
     */
    public function destroy(
        Request $request,
        Container $container,
        Item $item,
        string $field,
        string $point,
        DeleteFieldPoint $deleteFieldPoint,
    ): Response {
        Gate::authorize('update', $item);

        $resolved = $this->field($container, $item, $field);
        $row = $this->point($item, $resolved, $point);

        /** @var User $user */
        $user = $request->user();

        $deleteFieldPoint->handle($item, $resolved, $row, $user);

        return response()->noContent();
    }

    /**
     * Fältet ur mängden som hör till itemet — containerns eller itemets eget
     * — med 422 `field.not_applicable` när det inte finns där eller inte är
     * en serie.
     */
    private function field(Container $container, Item $item, string $ulid): ItemField
    {
        $field = FieldRules::applicableFields($container, $item)
            ->where('ulid', $ulid)
            ->first();

        if ($field === null || $field->type !== 'series') {
            throw ApiException::make('field.not_applicable', ['field' => $ulid], 422);
        }

        return $field;
    }

    /**
     * Värdet genom fältet och itemet, så en ULID från en annan serie blir
     * 404.
     */
    private function point(Item $item, ItemField $field, string $ulid): ItemFieldPoint
    {
        return ItemFieldPoint::query()
            ->where('ulid', $ulid)
            ->where('item_id', $item->id)
            ->where('item_field_id', $field->id)
            ->firstOrFail();
    }
}
