<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Rabattkoden ur en kampanjlänks `?discount=`, se [[ADR-0086 Pro, Pro+ och
 * grundarpris]] § Tillägg 2026-12-30. Den enda platsen där adressen läses;
 * de öppna sidorna och registreringen delar den.
 *
 * Koden bor i sessionen för en gäst. Den frågas aldrig mot Paddle här och
 * visas aldrig på en öppen sida; vad den ger hämtas fördröjt av
 * App\Actions\Billing\ReadPublicDiscount.
 */
final class DiscountCode
{
    private const SESSION_KEY = 'discount_code';

    /** Paddles egen regel för en rabattkod. */
    private const PATTERN = '/\A[A-Za-z0-9]{1,32}\z/';

    /**
     * Adressens kod, eller `null` när den saknas eller är ogiltig.
     */
    public static function fromQuery(Request $request): ?string
    {
        $code = $request->query('discount');

        return is_string($code) && preg_match(self::PATTERN, $code) === 1 ? $code : null;
    }

    /**
     * Sparar adressens kod i gästens session. En ogiltig kod rör inte den
     * som redan är sparad.
     */
    public static function remember(Request $request): void
    {
        $code = self::fromQuery($request);

        if ($code !== null && $request->user() === null) {
            $request->session()->put(self::SESSION_KEY, $code);
        }
    }

    public static function saved(Request $request): ?string
    {
        $code = $request->session()->get(self::SESSION_KEY);

        return is_string($code) ? $code : null;
    }

    /**
     * Den sparade koden för en gäst; en inloggad har ingen.
     */
    public static function forGuest(Request $request): ?string
    {
        return $request->user() === null ? self::saved($request) : null;
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
