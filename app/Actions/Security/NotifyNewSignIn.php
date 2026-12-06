<?php

namespace App\Actions\Security;

use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\NewSignInNotification;

/**
 * Mejlet vid inloggning från en okänd webbläsare, se [[ADR-0104
 * Säkerhetslöften]] § 10 och [[ADR-0116 Känd webbläsare och Kom ihåg mig]]
 * § 3. Anropas EFTER att inloggningsraden skrivits (RecordSecurityEvent) och
 * jämför mot raderna före den.
 *
 * **Känd webbläsare** = en tidigare lyckad inloggning (`auth.login` eller
 * `auth.magic_link`) för användaren de senaste tolv månaderna med samma
 * `device_key`. `device_key` är pseudonymen för kakan `mimers_device`
 * (App\Support\Security\DeviceCookie), så adressbyten — IPv6 med privacy
 * extensions, mobilnät, wifi mot 4G — spelar ingen roll längre.
 *
 * **Reserven** gäller rader utan `device_key`, och en ny kaka som ingen
 * tidigare rad bär: då är inloggningen känd om enhetsnamnet OCH IP-gruppen
 * matchar en tidigare rad, som före ADR-0116. Det täcker API-token, en
 * webbläsare som rensat sina kakor och den första inloggningen efter
 * utrullningen.
 *
 * Finns ingen tidigare inloggning alls — den första efter registreringen —
 * skickas inget.
 */
class NotifyNewSignIn
{
    public const METHOD_PASSWORD = 'password';

    public const METHOD_MAGIC_LINK = 'magic_link';

    public const METHOD_API_TOKEN = 'api_token';

    /**
     * Returnerar true när mejlet skickades.
     */
    public function handle(User $user, SecurityLog $current, string $method): bool
    {
        $previous = SecurityLog::query()
            ->where('user_id', $user->id)
            ->whereIn('action', [SecurityLog::ACTION_LOGIN, SecurityLog::ACTION_MAGIC_LINK])
            ->where('id', '!=', $current->id)
            ->where('created_at', '>=', now()->subMonths(12));

        if (! (clone $previous)->exists()) {
            return false;
        }

        // Samma kaka räcker: webbläsaren är känd även om adressen bytts.
        if ($current->device_key !== null
            && (clone $previous)->where('device_key', $current->device_key)->exists()) {
            return false;
        }

        // Reserven: rader utan kaka, och en kaka som ingen tidigare rad bär.
        $known = (clone $previous)
            ->where('device_name', $current->device_name)
            ->where('ip_group', $current->ip_group);

        if ($current->device_name === null) {
            $known->whereNull('device_name');
        }
        if ($current->ip_group === null) {
            $known->whereNull('ip_group');
        }

        if ($known->exists()) {
            return false;
        }

        // Ett mejlavbrott får aldrig fälla själva inloggningen.
        try {
            $user->notify(new NewSignInNotification(
                $current->created_at,
                $current->device_name,
                $current->ip_group,
                $method,
            ));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
