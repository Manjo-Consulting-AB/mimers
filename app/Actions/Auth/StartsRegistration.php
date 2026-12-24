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
     *
     * @throws ValidationException från AdmitRegistration.
     */
    public function handle(string $name, string $email, string $password, ?string $voucherCode, ?string $invitationToken, ?string $ip, ?int $replaces = null): PendingRegistration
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
            'invitation_token' => $invitationToken,
            'terms_accepted_at' => now(),
            'registration_ip' => $ip,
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

        $this->send($email, $token, $code);

        return $pending;
    }

    /**
     * Skickar rätt sorts mejl. Delas med nytt-mejl-rutten, så att de två vägarna
     * inte glider isär.
     */
    public function send(string $email, string $token, string $code): void
    {
        $existing = User::query()->where('email', $email)->first();

        if ($existing === null) {
            Notification::route('mail', $email)
                ->notify((new ConfirmRegistrationNotification(url('/register/confirm/'.$token), $code))
                    ->locale($this->locales->forAddress($email)));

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
