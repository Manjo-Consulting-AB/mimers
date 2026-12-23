<?php

namespace App\Http\Controllers\Api;

use App\Actions\Schedule\ListAssignableUsers;
use App\Http\Controllers\Controller;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * De möjliga ansvariga för en uppgift på ett item — [[ADR-0123 Ansvarig för
 * en uppgift]] § 4. `GET /api/containers/{container}/items/{item}/assignees`
 * svarar `{"data": [{"ulid", "name"}, …]}` ur
 * App\Actions\Schedule\ListAssignableUsers, som är samma regel som avgör vem
 * som får bocka av uppgiften.
 *
 * **Grinden är itemets `update`** (§ 5): den som inte får sätta en ansvarig
 * får inte heller veta vilka som kan bli det. Ingen egen policymetod — samma
 * `ItemPolicy::update()` som schemats PATCH prövar.
 *
 * **Bara ULID och namn.** Aldrig e-postadressen (§ 10). Ingen behörighetslogik
 * bor här; listan formulerar regeln på ett ställe och `{item}` binds av
 * gruppens `scopeBindings()`, så ett item i en annan container blir 404.
 */
class AssigneeController extends Controller
{
    /**
     * GET /api/containers/{container}/items/{item}/assignees — 200.
     */
    public function index(Request $request, Container $container, Item $item, ListAssignableUsers $assignableUsers): JsonResponse
    {
        Gate::authorize('update', $item);

        $rows = $assignableUsers->handle($item, $request->user())
            ->map(fn (User $user): array => [
                'ulid' => $user->ulid,
                'name' => $user->name,
            ])
            ->values()
            ->all();

        return response()->json(['data' => $rows]);
    }
}
