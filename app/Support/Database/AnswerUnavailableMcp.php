<?php

namespace App\Support\Database;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Issue 2838 · `/mcp` svarar 503 även när felet fångats på vägen.
 *
 * Ett MCP-verktyg gör om varje undantag till ett verktygsresultat
 * (App\Support\Mcp\ToolError) och paketets server resten till ett JSON-RPC-fel,
 * så felet når aldrig undantagshanterarens render(). Båda rapporterar det dock:
 * `remember()` märker anropet från rapporteringen i bootstrap/app.php, och
 * middlewaren byter sedan ut svaret.
 */
final class AnswerUnavailableMcp
{
    private const ATTRIBUTE = 'database.unavailable';

    public static function remember(Throwable $e): void
    {
        if (ConnectionLimit::matches($e)) {
            request()->attributes->set(self::ATTRIBUTE, true);
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        return $request->is('mcp') && $request->attributes->get(self::ATTRIBUTE)
            ? UnavailableResponse::for($request)
            : $response;
    }
}
