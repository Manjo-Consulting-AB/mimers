<?php

namespace App\Support\Database;

use App\Support\Api\ApiError;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Issue 2838 · Svaret när databasen saknar lediga anslutningar: 503 med
 * `Retry-After` och `Cache-Control: no-store`. `/api` och `/mcp` får höljet ur
 * AGENTS.md § Felformat i API:et, allt annat den fristående sidan
 * `errors/unavailable`.
 *
 * Ingenting här får röra databasen, sessionen, den inloggade användaren eller
 * Inertia — det är just de som inte går att lita på nu. Sidan heter inte
 * `errors/503`, för det namnet tar Laravel till underhållsläget.
 *
 * Inget försöks om automatiskt: nya försök lägger mer last på en full server.
 */
final class UnavailableResponse
{
    private const RETRY_AFTER_SECONDS = 60;

    public static function for(Request $request): Response
    {
        $response = $request->is('api/*', 'mcp')
            ? ApiError::response('server.unavailable', ['retry_after_seconds' => self::RETRY_AFTER_SECONDS], 503)
            : response()->view('errors.unavailable', ['retryUrl' => self::retryUrl($request)], 503);

        $response->headers->set('Retry-After', (string) self::RETRY_AFTER_SECONDS);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * Vart "försök igen" leder, eller `null` när ingen länk ska visas.
     *
     * Inertia visar svaret i en sandlåda utan rätt att navigera sidan
     * (`sandbox="allow-scripts"`), så en länk där vore död — och en som
     * fungerade hade kastat det användaren skrivit. Efter ett vanligt
     * formulärinlämnande går länken tillbaka till formuläret; adressen tas ur
     * `Referer`, aldrig ur sessionen.
     */
    private static function retryUrl(Request $request): ?string
    {
        if ($request->headers->has('X-Inertia')) {
            return null;
        }

        if ($request->isMethodSafe()) {
            return $request->fullUrl();
        }

        $referer = (string) $request->headers->get('Referer');

        return str_starts_with($referer, $request->getSchemeAndHttpHost().'/') ? $referer : url('/');
    }
}
