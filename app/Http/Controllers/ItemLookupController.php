<?php

namespace App\Http\Controllers;

use App\Actions\Item\SearchAccessibleItems;
use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Itemuppslaget bakom `[[` i anteckningen — M127 · issue 627 ·
 * [[ADR-0117 Länkar mellan items i anteckningen]] § 7.
 *
 * **Urvalet är appens globala sökning, inte en egen formulering.**
 * App\Actions\Item\SearchAccessibleItems äger åtkomstfiltret — containrarna
 * användaren når, omfånget i var och en, mjukraderade items och containrar i
 * papperskorgen — och den här kontrollern skriver ingen andra variant av det.
 * En andra formulering är en andra chans att glömma ett villkor, och den som
 * glöms läcker ([[ADR-0012 Sök]] § Konsekvenser).
 *
 * **Högst åtta träffar.** Actionen har inget tak, för `/search` visar allt;
 * listan under fältet rymmer åtta rader, så snittet sker här. Actionen
 * laddar inte `container` (se dess docblock), så den laddas riktat efter
 * anropet — en enda extra fråga, konstant över antalet träffar.
 *
 * **En tom `q` ger en tom lista utan fråga.** Listan öppnas redan på `[[`,
 * innan något sökord finns, och ska då varken fråga databasen eller visa ett
 * fel. Trimningen sker före valideringen, som i
 * App\Http\Controllers\SearchController: annars prövas `max:255` mot det råa
 * värdet och en `q` som är kort nog efter trim nekas ändå.
 *
 * Rutten ligger bakom `auth` (routes/web.php) — en utloggad besökare skickas
 * till /login av middlewaren och når aldrig den här metoden. `throttle:60,1`
 * står på rutten, enligt § 7.
 */
class ItemLookupController extends Controller
{
    /**
     * GET /items/lookup?q=… — 200 med `[{ulid, name, container: {ulid, name}}]`.
     */
    public function __invoke(Request $request, SearchAccessibleItems $searchAccessibleItems): JsonResponse
    {
        if (is_string($request->query('q'))) {
            $request->merge(['q' => trim($request->query('q'))]);
        }

        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
        ]);

        $q = $request->query('q');
        $q = is_string($q) ? trim($q) : '';

        if ($q === '') {
            return response()->json([]);
        }

        $items = $searchAccessibleItems
            ->handle($request->user(), $q)
            ->take(8);

        $items->loadMissing('container');

        return response()->json(
            $items
                ->map(fn (Item $item): array => [
                    'ulid' => $item->ulid,
                    'name' => $item->name,
                    'container' => [
                        'ulid' => $item->container->ulid,
                        'name' => $item->container->name,
                    ],
                ])
                ->values()
                ->all(),
        );
    }
}
