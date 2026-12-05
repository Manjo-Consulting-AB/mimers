<?php

namespace App\Http\Controllers;

use App\Actions\Field\DeleteFieldPoint;
use App\Actions\Field\FieldRules;
use App\Actions\Field\ListFieldPoints;
use App\Actions\Field\RecordFieldPoint;
use App\Actions\Field\UpdateFieldPoint;
use App\Exceptions\Api\ApiException;
use App\Http\Requests\Field\IndexFieldPointRequest;
use App\Http\Requests\Field\StoreFieldPointRequest;
use App\Http\Requests\Field\UpdateFieldPointRequest;
use App\Http\Resources\ItemFieldPointResource;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\User;
use App\Support\Frontend\ApiErrorTranslator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Webbens yta för en series värden, se [[ADR-0115 Seriefält]] § 11 och issue
 * 620.
 *
 * **Rutterna ligger bredvid itemets fältrutter och gör ingenting av `/api`
 * om.** `IndexFieldPointRequest`, `StoreFieldPointRequest`,
 * `UpdateFieldPointRequest` och `ItemFieldPointResource` delas rakt av, och
 * alla skrivningar går genom App\Actions\Field\* — samma actions som
 * App\Http\Controllers\Api\ItemFieldPointController anropar. Skillnaden är
 * svaret ([[ADR-0020 Plattformsidentitet och frontendgräns]] § Konsekvenser):
 *
 * - **Listan svarar JSON** och hämtas av panelen när den öppnas, som itemets
 *   förhandsvisning (`ItemPreviewController`).
 * - **Skrivningarna svarar `back()` med en flash-kod**, och ett domänfel blir
 *   ett formulärfel på fältet det hör till — `at` för en upptagen tidpunkt,
 *   annars `value` — aldrig en JSON-kropp på en webbsida.
 *
 * **Grindarna är desamma som på `/api`**: `view` för listan och `update` för
 * skrivningarna på ITEMET ([[ADR-0028 Åtkomst på itemnivå]]). Kontrollern
 * upprepar dem med flit: att knapparna är dolda i vyn är presentation, och en
 * `read`-deltagare som postar ändå ska få 403.
 *
 * **`{field}` är containerns fält ELLER itemets eget**, och binds därför inte
 * av `scopeBindings()` i rutten — det gör bara `{ownField}`. Fältet slås upp
 * här med App\Actions\Field\FieldRules::applicableFields(), samma mängd som
 * actionerna skriver mot. `{point}` binds genom fältet och itemet, så ett
 * värde från en annan serie blir 404 i stället för att lösas upp mot
 * containern.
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
     * POST …/fields/{field}/points — `back()` med `field-point-saved` för ett
     * nytt värde och `field-point-updated` när tidpunkten redan fanns.
     */
    public function store(
        StoreFieldPointRequest $request,
        Container $container,
        Item $item,
        string $field,
        RecordFieldPoint $recordFieldPoint,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        Gate::authorize('update', $item);

        /** @var User $user */
        $user = $request->user();

        try {
            $resolved = $this->field($container, $item, $field);

            [, $created] = $recordFieldPoint->handle(
                $item,
                $resolved,
                $request->validated('value'),
                $request->validated('at'),
                $request->validated('note'),
                $user,
            );
        } catch (ApiException $e) {
            throw ValidationException::withMessages([
                $this->errorField($e) => $this->recordMessage($e, $translator),
            ]);
        }

        return back()->with('status', $created ? 'field-point-saved' : 'field-point-updated');
    }

    /**
     * PATCH …/fields/{field}/points/{point} — `back()` med
     * `field-point-updated`.
     */
    public function update(
        UpdateFieldPointRequest $request,
        Container $container,
        Item $item,
        string $field,
        string $point,
        UpdateFieldPoint $updateFieldPoint,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        Gate::authorize('update', $item);

        /** @var User $user */
        $user = $request->user();

        try {
            $resolved = $this->field($container, $item, $field);
            $row = $this->point($item, $resolved, $point);

            $updateFieldPoint->handle(
                $item,
                $resolved,
                $row,
                $request->safe()->only(['value', 'at', 'note']),
                $user,
            );
        } catch (ApiException $e) {
            throw ValidationException::withMessages([
                $this->errorField($e) => $translator->message($e),
            ]);
        }

        return back()->with('status', 'field-point-updated');
    }

    /**
     * DELETE …/fields/{field}/points/{point} — `back()` med
     * `field-point-deleted`. Ett domänfel blir ett formulärfel som i
     * `store()` och `update()`: fältet kan ha hamnat i papperskorgen medan
     * panelen var öppen, och då ska svaret vara en omdirigering — aldrig en
     * rå JSON-kropp på en webbsida ([[ADR-0020 Plattformsidentitet och
     * frontendgräns]] § Konsekvenser).
     */
    public function destroy(
        Request $request,
        Container $container,
        Item $item,
        string $field,
        string $point,
        DeleteFieldPoint $deleteFieldPoint,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        Gate::authorize('update', $item);

        /** @var User $user */
        $user = $request->user();

        try {
            $resolved = $this->field($container, $item, $field);
            $row = $this->point($item, $resolved, $point);

            $deleteFieldPoint->handle($item, $resolved, $row, $user);
        } catch (ApiException $e) {
            throw ValidationException::withMessages([
                $this->errorField($e) => $translator->message($e),
            ]);
        }

        return back()->with('status', 'field-point-deleted');
    }

    /**
     * Nyckeln ett domänfel hör till i formulärfelpåsen. En upptagen tidpunkt
     * hör till fältet `at`; seriens gräns och ett otillämpligt fält hör till
     * `value`. Dialogen ritar felet vid rätt fält och formulerar ingen egen
     * mening.
     */
    private function errorField(ApiException $exception): string
    {
        return $exception->errorCode() === 'field.point_time_taken' ? 'at' : 'value';
    }

    /**
     * Meningen för ett fel vid värdeskrivning. `field.limit_reached` delas
     * med fältgränsen, vars mening handlar om antalet fält — serien har
     * därför en egen.
     */
    private function recordMessage(ApiException $exception, ApiErrorTranslator $translator): string
    {
        if ($exception->errorCode() === 'field.limit_reached') {
            return (string) trans('ui.item.series.limit_reached', $exception->data());
        }

        return $translator->message($exception);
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
