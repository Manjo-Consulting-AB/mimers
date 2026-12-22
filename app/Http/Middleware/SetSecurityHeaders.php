<?php

namespace App\Http\Middleware;

use App\Support\Http\ContentSecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Issue 1043 · Säkerhetshuvuden på varje svar från appen. Issue 1082 flyttade
 * middlewaren från web- och api-gruppen till den globala listan, så att också
 * svar som ett tidigare steg gett själv (401, 302, 419, 429, 404) bär dem.
 *
 * Ett huvud som svaret redan bär lämnas orört: den som satte det har
 * bestämt. X-Frame-Options sätts inte på ett svar med egen
 * Content-Security-Policy — App\Support\Files\AttachmentDelivery låter
 * appens egen origin rama in en PDF via frame-ancestors, och DENY hade
 * brutit det. HSTS sätts bara över https, utan includeSubDomains och
 * preload (driftbeslut). Appens HTML-sidor får bara
 * Content-Security-Policy-Report-Only (se ContentSecurityPolicy); ingen skarp
 * CSP, och X-Frame-Options påverkas inte.
 */
class SetSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $this->setIfMissing($response, 'X-Content-Type-Options', 'nosniff');
        $this->setIfMissing($response, 'Referrer-Policy', 'strict-origin-when-cross-origin');

        if (! $response->headers->has('Content-Security-Policy')) {
            $this->setIfMissing($response, 'X-Frame-Options', 'DENY');
        }

        if ($this->shouldReport($response)) {
            $response->headers->set(ContentSecurityPolicy::HEADER, ContentSecurityPolicy::value());
        }

        if ($request->isSecure()) {
            $this->setIfMissing($response, 'Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    private function shouldReport(Response $response): bool
    {
        return str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $response->headers->has('Content-Security-Policy')
            && ! $response->headers->has(ContentSecurityPolicy::HEADER)
            && ! Vite::isRunningHot();
    }

    private function setIfMissing(Response $response, string $name, string $value): void
    {
        if (! $response->headers->has($name)) {
            $response->headers->set($name, $value);
        }
    }
}
