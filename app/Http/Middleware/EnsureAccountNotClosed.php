<?php

namespace App\Http\Middleware;

use App\Models\Account;
use App\Models\User;
use App\Support\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ett bekräftat dödsfall låser kontot: ingen session, token eller
 * agentanslutning ska kunna använda det, se [[ADR-0112 Konto efter
 * dödsfall]] § 9 och [[Konton och åtkomst]] § Konto efter dödsfall.
 *
 * **Sessioner och tokens raderas redan när dödsfallet bekräftas**, så det
 * här middlewaret är den andra spärren — för en rad som hann skapas mellan
 * låsningen och återkallandet, och för varje väg in som inte läser
 * sessionstabellen. Det frågar personens EGNA konton, aldrig ett konto som
 * råkar ägas av någon annan: en mottagare med giltig åtkomst till en låst
 * container är medlem i sitt eget, levande konto och ska fortfarande kunna
 * läsa containern enligt regel 4.
 *
 * **Webben loggas ut och får formulärfelet**, samma form som ett felaktigt
 * lösenord (webben använder inte API-höljet, se AGENTS.md § Felformat i
 * API:et). **`/api` svarar `auth.account_closed`** med 403, och ett anrop
 * som ber om JSON får samma svar.
 *
 * Middlewaret ligger i både webb- och api-gruppen, före `UpdateLastActiveAt`
 * så att en låst persons aktivitet inte skrivs. En begäran utan inloggad
 * person — inloggningsrutterna själva — passerar oförändrad.
 */
class EnsureAccountNotClosed
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! Account::hasConfirmedDeceased($user)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return ApiError::response('auth.account_closed', [], 403);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login.create')
            ->withErrors(['email' => __('auth.account_closed')]);
    }
}
