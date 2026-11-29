<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Security\RevokeSession;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Raderar en av användarens andra webbsessioner, se [[ADR-0104 Säkerhetslöften]]
 * § 2. Aktiva sessioner. Controllern är tunn: allt avgörs av
 * App\Actions\Security\RevokeSession, och ModelNotFoundException blir 404.
 */
class SessionController extends Controller
{
    public function destroy(Request $request, string $hash, RevokeSession $action): RedirectResponse
    {
        $action->handle($request->user(), $request->session()->getId(), $hash);

        return back();
    }
}
