<?php

namespace App\Http\Controllers;

use App\Actions\Item\ResolveItemLinks;
use App\Actions\Item\ResolveItemPreview;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use App\Support\Api\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Kartans förhandsvisning för ett item — M115 · issue 574 ·
 * [[ADR-0110 Kartans förhandsvisning]] § 1.
 *
 * **En tunn kontroller** ([[ADR-0024 Tunna controllers och actions]]): den
 * prövar itemets `view` och lämnar resten till App\Actions\Item\
 * ResolveItemPreview. Ingen egen regel för vad förhandsvisningen innehåller
 * bor här.
 *
 * **Samma grind som itemets sida.** `ItemPolicy::view` är den enda grinden, så
 * förhandsvisningen kan aldrig visa mer än detaljvyn. Ett item i en annan
 * container eller i papperskorgen stoppas redan av rutternas `scopeBindings()`
 * och SoftDeletes' globala scope, och blir 404 innan kontrollern körs.
 *
 * **Felen är API-höljet, också för en rutt i web.php** (AGENTS.md § Felformat
 * i API:et): kartan hämtar svaret med `fetch` och översätter koden själv.
 * Därför byggs 403 här och 404 i rutternas `missing()`-callback, i stället för
 * att `abort()` får rendera en HTML-sida.
 */
class ItemPreviewController extends Controller
{
    /**
     * GET /containers/{container}/items/{item}/preview — 200 med
     * förhandsvisningen, `auth.forbidden` när `view` nekar.
     */
    public function __invoke(
        Request $request,
        Container $container,
        Item $item,
        ResolveItemPreview $resolveItemPreview,
        ResolveItemLinks $resolveItemLinks,
    ): JsonResponse {
        if (! Gate::forUser($request->user())->allows('view', $item)) {
            return ApiError::response('auth.forbidden', [], 403);
        }

        $preview = $resolveItemPreview->handle($request->user(), $container, $item);

        // Länkkartan för de visade fältens text (M134 · issue 648 ·
        // [[ADR-0120 Länkar mellan items i fler fält]] § 4). EN karta per
        // item, inte en per fält: fälten delar den, och uppslaget är samma
        // åtkomstprövning som itemets sida använder. Värdet i `fields` är
        // orörd text; bara typen `text` kan bära en länk.
        $reader = $request->user() instanceof User ? $request->user() : null;
        $texts = [];

        foreach ($preview['fields'] as $field) {
            if ($field['type'] === 'text' && is_string($field['value'])) {
                $texts[] = $field['value'];
            }
        }

        $preview['item_links'] = $resolveItemLinks->resolve($reader, ...$texts);

        return response()->json($preview);
    }
}
