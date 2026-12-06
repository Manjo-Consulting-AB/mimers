<?php

namespace App\Support\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Kakans `mimers_device` — se [[ADR-0116 Känd webbläsare och Kom ihåg mig]]
 * § 1 och § 2.
 *
 * **Kakan känner igen webbläsaren, inte personen.** Värdet är ett
 * slumpvärde på 40 tecken som skapas första gången webbläsaren loggar in och
 * sedan behålls. Det binder inte kakan till en användare, loggar inte in och
 * ger ingen behörighet; det enda den gör är att låta säkerhetsloggens rader
 * från samma webbläsare peka på samma pseudonym. Därför är den en *strictly
 * necessary cookie* för säkerheten enligt integritetspolicyn § 6.
 *
 * **Värdet sparas aldrig.** Säkerhetsloggen får bara de sexton första
 * hexatecknen av `hash_hmac('sha256', $värde, config('app.key'))`, samma form
 * som App\Support\Security\IpGroup::from() — se key() nedan. Kakan själv
 * krypteras av Laravels EncryptCookies som alla andra kakor, är `HttpOnly`,
 * `Secure` när sessionskakan är det och `SameSite=Lax`.
 *
 * **Utloggning tar inte bort kakan.** En ny inloggning från samma webbläsare
 * ska vara känd även efter en utloggning; annars hade mejlet kommit varje
 * gång webbläsaren stängdes.
 */
class DeviceCookie
{
    /** Kakans namn. */
    public const NAME = 'mimers_device';

    /** Värdets längd i tecken. */
    public const VALUE_LENGTH = 40;

    /**
     * Antalet hexatecken i pseudonymen — sextiofyra bitar, samma längd som
     * App\Support\Security\IpGroup::LENGTH. Ändras den här konstanten ändras
     * formen på `security_log.device_key`, och då är det ett beslut.
     */
    public const KEY_LENGTH = 16;

    /**
     * Tolv månader, säkerhetsloggens lagringstid — samma fönster som
     * App\Actions\Security\NotifyNewSignIn jämför inom.
     */
    public const LIFETIME_MINUTES = 60 * 24 * 365;

    /**
     * Läser kakans värde, skapar ett nytt om det saknas eller är tomt, och
     * köar kakan med tolv månaders livslängd. Returnerar värdet som ska
     * hashas till `device_key`.
     */
    public function ensure(Request $request): string
    {
        $value = $request->cookie(self::NAME);

        if (! is_string($value) || $value === '') {
            $value = Str::random(self::VALUE_LENGTH);
        }

        Cookie::queue(Cookie::make(
            name: self::NAME,
            value: $value,
            minutes: self::LIFETIME_MINUTES,
            path: '/',
            secure: (bool) config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        ));

        return $value;
    }

    /**
     * Pseudonymen för ett kakvärde — de sexton första hexatecknen av
     * `hash_hmac('sha256', $värde, config('app.key'))`. Samma form som
     * App\Support\Security\IpGroup::from(), men nycklad till kakans värde i
     * stället för IP-adressen.
     */
    public static function key(string $value): string
    {
        return substr(hash_hmac('sha256', $value, (string) config('app.key')), 0, self::KEY_LENGTH);
    }
}
