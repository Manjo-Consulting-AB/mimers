<?php

namespace App\Http\Controllers;

use App\Actions\Item\ListRecentVisits;
use App\Actions\Item\SearchAccessibleItems;
use App\Models\Container;
use App\Models\Item;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Itemuppslaget bakom `[[` i anteckningen — M127 · issue 627 ·
 * [[ADR-0117 Länkar mellan items i anteckningen]] § 7, utökat i M141 ·
 * issue 673 med [[ADR-0122 Relevans i sökningen]] § 5.
 *
 * **Urvalet är appens globala sökning, inte en egen formulering.**
 * App\Actions\Item\SearchAccessibleItems äger åtkomstfiltret — containrarna
 * användaren når, omfånget i var och en, mjukraderade items och containrar i
 * papperskorgen — och den här kontrollern skriver ingen andra variant av det.
 * En andra formulering är en andra chans att glömma ett villkor, och den som
 * glöms läcker ([[ADR-0012 Sök]] § Konsekvenser).
 *
 * **Högst åtta träffar, i frågan.** Actionen har inget tak, för `/search`
 * visar allt; listan under fältet rymmer åtta rader. Sedan issue 673 sätts
 * taket med `limit(8)` i SQL i stället för att alla träffar hämtas och kortas
 * i PHP ([[ADR-0122 Relevans i sökningen]] § 5). Actionen laddar inte
 * `container` (se dess docblock), så den laddas riktat efter anropet — en
 * enda extra fråga, konstant över antalet träffar.
 *
 * **En tom `q` ger de senast besökta itemen.** Listan öppnas redan på `[[`,
 * innan något sökord finns, och visar då upp till åtta av användarens senast
 * besökta items, nyast först (§ 5). Numren tas ur
 * App\Actions\Item\ListRecentVisits, som redan filtrerar besöken genom
 * åtkomstvillkoret; sedan skickas numren genom samma sökfråga som allt annat,
 * så att urvalet blir sökningens — inboxen, en låst container och
 * papperskorgen faller bort. Besöksordningen läggs på i PHP, eftersom
 * `recent_visit.visited_at` inte finns i itemfrågan. Finns inga besök svarar
 * rutten `[]` utan fler frågor. Trimningen sker före valideringen, som i
 * App\Http\Controllers\SearchController: annars prövas `max:255` mot det råa
 * värdet och en `q` som är kort nog efter trim nekas ändå.
 *
 * **Två frivilliga parametrar: `item` och `container`.** De bär ULID:er från
 * sidan man står på. `item` utesluter itemet man skriver i — en länk till sig
 * själv leder ingenstans — och `container` sätter items i containern man står
 * i före andra inom samma rang. Båda slås upp UTAN åtkomstprövning och utan
 * fel när de inte finns: de påverkar bara vad som utesluts och ordningen bland
 * träffar som redan har passerat åtkomstfiltret, så de kan inte användas för
 * att pröva om ett item eller en container finns. Ett okänt eller oåtkomligt
 * ULID ger därför samma svar som om parametern inte skickats (§ 5).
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
    public function __invoke(
        Request $request,
        SearchAccessibleItems $searchAccessibleItems,
        ListRecentVisits $listRecentVisits,
    ): JsonResponse {
        if (is_string($request->query('q'))) {
            $request->merge(['q' => trim($request->query('q'))]);
        }

        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'item' => ['nullable', 'string', 'max:26'],
            'container' => ['nullable', 'string', 'max:26'],
        ]);

        $q = $request->query('q');
        $q = is_string($q) ? trim($q) : '';

        // Utan åtkomstprövning och utan fel när de inte finns: parametrarna
        // påverkar bara uteslutningen och ordningen bland träffar som redan
        // har passerat åtkomstfiltret (ADR-0122 § 5).
        $itemUlid = $request->query('item');
        $excludeId = is_string($itemUlid) && $itemUlid !== ''
            ? Item::query()->where('ulid', $itemUlid)->value('id')
            : null;
        $excludeId = $excludeId === null ? null : (int) $excludeId;

        $containerUlid = $request->query('container');
        $preferContainerId = is_string($containerUlid) && $containerUlid !== ''
            ? Container::query()->where('ulid', $containerUlid)->value('id')
            : null;
        $preferContainerId = $preferContainerId === null ? null : (int) $preferContainerId;

        if ($q === '') {
            $visits = $listRecentVisits->handle($request->user());

            if ($visits->isEmpty()) {
                return response()->json([]);
            }

            $ids = $visits
                ->pluck('item_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

            $position = array_flip($ids);

            $items = $searchAccessibleItems
                ->query($request->user(), '', refine: function (Builder $query) use ($excludeId, $ids): void {
                    /** @var Builder<Item> $query */
                    if ($excludeId !== null) {
                        $query->where('item.id', '!=', $excludeId);
                    }

                    $query->whereIn('item.id', $ids);
                })
                ->get()
                ->sortBy(fn (Item $item): int => $position[(int) $item->getKey()] ?? PHP_INT_MAX)
                ->values()
                ->take(8);
        } else {
            $items = $searchAccessibleItems
                ->query($request->user(), $q, refine: function (Builder $query) use ($excludeId): void {
                    /** @var Builder<Item> $query */
                    if ($excludeId !== null) {
                        $query->where('item.id', '!=', $excludeId);
                    }
                })
                ->orderByRelevance($q, $preferContainerId, $request->user())
                ->limit(8)
                ->get();
        }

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
