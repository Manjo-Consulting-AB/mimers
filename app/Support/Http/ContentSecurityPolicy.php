<?php

namespace App\Support\Http;

use App\Support\Files\FileOrigin;

/**
 * Värdet till `Content-Security-Policy-Report-Only` på appens HTML-sidor.
 * Ingenting blockeras: överträdelser rapporteras av webbläsaren till Sentry
 * (resources/js/app.js), och policyn slås på skarpt först när rapporterna är
 * genomgångna.
 *
 * Filoriginet och Sentrys origin tas som schema + värd (+ port), aldrig med
 * sökväg eller DSN-nyckel. Utan konfiguration utelämnas de.
 *
 * Inget `form-action` (prövas även mot omdirigeringen efter ett formulär, och
 * OAuth-godkännandet omdirigerar till klientens adress) och inget
 * `frame-ancestors` (gäller inte i rapportläge; X-Frame-Options står kvar).
 */
final class ContentSecurityPolicy
{
    public const HEADER = 'Content-Security-Policy-Report-Only';

    public static function value(): string
    {
        $file = self::origin(FileOrigin::url());
        $sentry = self::origin(config('sentry.tracing.js_dsn'));

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'"],
            'style-src' => ["'self'", "'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'blob:', $file],
            'font-src' => ["'self'", 'data:'],
            'connect-src' => ["'self'", $sentry],
            'frame-src' => ["'self'", 'https://www.youtube-nocookie.com', $file],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
        ];

        return collect($directives)
            ->map(fn (array $sources, string $name) => $name.' '.implode(' ', array_filter($sources)))
            ->implode('; ');
    }

    /**
     * Schema, värd och eventuell port ur en adress — inget annat.
     */
    private static function origin(mixed $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $parts = parse_url(trim($url));

        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
