<?php

namespace App\Actions\Auth;

use App\Actions\Plan\GrantInternalPro;
use App\Actions\Voucher\RedeemVoucher;
use App\Models\PendingRegistration;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bekräftar en webbregistrering och skapar användaren och kontot, se
 * [[ADR-0137 Vägen in]] § 2 och [[ADR-0055 Inbjudningskoder och stängd
 * registrering]] § 2, 3 och 8.
 *
 * Allt sker i en transaktion med raden låst, så två samtidiga bekräftelser ger
 * ett konto: den andra hittar ingen rad. AdmitRegistration prövas en gång till
 * här — läget kan ha ändrats på den timme raden levt — och koden löses in först
 * nu. Inloggningen görs av anroparen, som äger requesten.
 */
class ConfirmsRegistration
{
    public function __construct(
        private readonly CreatesUserWithPersonalAccount $creator,
        private readonly AdmitRegistration $admitRegistration,
        private readonly RedeemVoucher $redeemVoucher,
        private readonly GrantInternalPro $grantInternalPro,
    ) {}

    /**
     * @return array{user: User, invitation_token: string|null}
     *
     * @throws InvalidPendingRegistrationException
     * @throws ValidationException från AdmitRegistration.
     */
    public function handle(int $pendingId): array
    {
        try {
            $result = DB::transaction(function () use ($pendingId): array {
                $row = PendingRegistration::query()->lockForUpdate()->find($pendingId);

                if ($row === null || $row->isExpired()) {
                    throw new InvalidPendingRegistrationException;
                }

                if (User::query()->where('email', $row->email)->exists()) {
                    throw new InvalidPendingRegistrationException;
                }

                $voucher = $this->admitRegistration->handle($row->email, $row->voucher_code, $row->invitation_token);

                // Radens hash går in som den är: `hashed`-casten på användaren
                // hashar inte om en färdig hash.
                $user = $this->creator->handle($row->name, $row->email, $row->password_hash, $row->registration_ip, $row->terms_accepted_at);

                $user->email_verified_at = now();

                if ($row->locale !== null) {
                    $user->locale = $row->locale;
                }

                $user->save();

                if ($row->discount_code !== null) {
                    $user->accounts()->firstOrFail()->forceFill(['discount_code' => $row->discount_code])->save();
                }

                if ($voucher !== null) {
                    $this->redeemVoucher->handle($voucher, $user->accounts()->firstOrFail(), $user);
                }

                $invitationToken = $row->invitation_token;
                $row->delete();

                return ['user' => $user, 'invitation_token' => $invitationToken];
            });
        } catch (UniqueConstraintViolationException) {
            // Två samtidiga bekräftelser: förloraren behandlas som ett ogiltigt token.
            throw new InvalidPendingRegistrationException;
        }

        $this->grantInternalPro->handle($result['user']);

        return $result;
    }
}
