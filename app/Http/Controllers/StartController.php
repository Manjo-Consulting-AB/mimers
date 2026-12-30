<?php

namespace App\Http\Controllers;

use App\Models\Container;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Den första containern, `GET /start` — M190 · issue 875 ·
 * [[ADR-0137 Vägen in]] § 4. Steg tre efter bekräftelsen av adressen.
 *
 * Den som redan når en container, egen eller delad, har inget att välja och
 * skickas till dashboarden. Formuläret postar till den befintliga
 * `POST /containers`; ingenting skapas här.
 *
 * Har kontot en rabattkod säger sidan det och länkar till plansidan (M197).
 */
class StartController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $accounts = $user->accounts()->get();

        $reachesContainer = Container::query()
            ->accessibleBy($user, $accounts->pluck('id')->all())
            ->exists();

        if ($reachesContainer) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Start', [
            'account' => $accounts->first()?->ulid,
            'discount_saved' => $accounts->first()?->discount_code !== null,
        ]);
    }
}
