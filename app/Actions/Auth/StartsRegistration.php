<?php

namespace App\Actions\Auth;

use App\Models\PendingRegistration;
use App\Models\User;
use App\Notifications\ConfirmRegistrationNotification;
use App\Notifications\RegistrationAttemptNotification;
use App\Support\Notification\LocaleResolver;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Webbens registrering startar här, se [[ADR-0137 Vägen in]] § 2 och 3. Ingen
 * användare skapas: en rad i `pending_registration` skapas, alltid, och ett
 * mejl går ut. En ny adress får ConfirmRegistrationNotification med knapp och
 * kod, en befintlig RegistrationAttemptNotification (högst ett per adress och
 * timme). Samma arbete görs i båda fallen — hashning, rad och mejl — så att
 * svarstiden inte skiljer.
 *
 * Prövningen i AdmitRegistration är densamma som förut. En kod prövas men löses
 * inte in; det sker först när adressen är bekräftad.
 */
class StartsRegistration
{
    public function __construct(
        private readonly AdmitRegistration $admitRegistration,
        private readonly LocaleResolver $locales,
    ) {}

    /**
     * @param  int|null  $replaces  Id på sessionens tidigare rad; den raderas, så att dess länk slutar fungera.
     * @param  string|null  $locale  `sv_SE` för en gäst som registrerar sig på svenska, annars `null`.
     * @param  string|null  $discountCode  Rabattkoden ur sessionen. Sparas på raden och prövas inte; den är inte `$voucherCode`.
     *
     * @throws ValidationException från AdmitRegistration.
     */
    public function handle(string $name, string $email, string $password, ?string $voucherCode, ?string $invitationToken, ?string $ip, ?int $replaces = null, ?string $locale = null, ?string $discountCode = null): PendingRegistration
    {
        $voucherCode = $voucherCode !== null && $voucherCode !== '' ? $voucherCode : null;
        $invitationToken = $invitationToken !== null && $invitationToken !== '' ? $invitationToken : null;

        $this->admitRegistration->handle($email, $voucherCode, $invitationToken);

        $token = Str::random(64);
        $code = IssuedCode::make();

        $pending = new PendingRegistration([
            'email' => $email,
            'name' => $name,
            'password_hash' => Hash::make($password),
            'voucher_code' => $voucherCode,
            'discount_code' => $discountCode,
            'invitation_token' => $invitationToken,
            'terms_accepted_at' => now(),
            'registration_ip' => $ip,
            'locale' => $locale,
            'token_hash' => hash('sha256', $token),
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'sent_count' => 1,
            'last_sent_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        if ($replaces !== null) {
            PendingRegistration::query()->whereKey($replaces)->delete();
        }

        $pending->save();

        $this->send($pending, $token, $code);

        return $pending;
    }

    /**
     * Skickar rätt sorts mejl. Delas med nytt-mejl-rutten, så att de två vägarna
     * inte glider isär.
     *
     * Till en adress utan konto skrivs mejlet på radens språk, och en svensk
     * rads länk bär `?lang=sv`: den öppnas ofta utan session
     * ([[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26). En befintlig
     * användare får sitt på kontots språk, aldrig på besökarens.
     */
    public function send(PendingRegistration $pending, string $token, string $code): void
    {
        $email = $pending->email;
        $existing = User::query()->where('email', $email)->first();

        if ($existing === null) {
            $url = url('/register/confirm/'.$token);
            $locale = $this->locales->forAddress($email);

            if ($pending->locale !== null) {
                $locale = substr($pending->locale, 0, 2);
                $url .= '?lang='.$locale;
            }

            Notification::route('mail', $email)
                ->notify((new ConfirmRegistrationNotification($url, $code))->locale($locale));

            return;
        }

        RateLimiter::attempt(
            'register-notice:'.hash('sha256', mb_strtolower($email)),
            1,
            fn () => $existing->notify(new RegistrationAttemptNotification),
            3600,
        );
    }
}
