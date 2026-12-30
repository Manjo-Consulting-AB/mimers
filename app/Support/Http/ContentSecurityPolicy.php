<?php

namespace App\Support\Http;

use App\Support\Files\FileOrigin;
use App\Support\Paddle\PaddleConfig;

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

        // Kassan ([[ADR-0139 Betalningen genom Paddle]] § Köpet): Paddles
        // adresser läggs till bara när betalningen är på.
        $paddle = PaddleConfig::enabled();
        $sandbox = $paddle && PaddleConfig::environment() === 'sandbox';

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", $paddle ? 'https://cdn.paddle.com' : null],
            'style-src' => ["'self'", "'unsafe-inline'", $paddle ? 'https://cdn.paddle.com' : null, $sandbox ? 'https://sandbox-cdn.paddle.com' : null],
            'img-src' => ["'self'", 'data:', 'blob:', $file],
            'font-src' => ["'self'", 'data:'],
            // API:et: plansidan frågar Paddle om valutan (`PricePreview`).
            'connect-src' => ["'self'", $sentry, ...($paddle ? [...self::paddleHosts(), PaddleConfig::baseUrl()] : [])],
            'frame-src' => ["'self'", 'https://www.youtube-nocookie.com', $file, ...($paddle ? self::paddleHosts() : [])],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
        ];

        return collect($directives)
            ->map(fn (array $sources, string $name) => $name.' '.implode(' ', array_filter($sources)))
            ->implode('; ');
    }

    /**
     * Paddles adresser för kassan, i miljön som gäller.
     *
     * @return list<string>
     */
    private static function paddleHosts(): array
    {
        return PaddleConfig::environment() === 'live'
            ? ['https://checkout.paddle.com', 'https://buy.paddle.com', 'https://checkout-service.paddle.com']
            : ['https://sandbox-checkout.paddle.com', 'https://sandbox-buy.paddle.com', 'https://sandbox-checkout-service.paddle.com'];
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
