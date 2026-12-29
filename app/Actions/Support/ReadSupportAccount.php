<?php

namespace App\Actions\Support;

use App\Actions\Plan\ReadPlanUsage;
use App\Actions\Security\RevokeSession;
use App\Models\Account;
use App\Models\EmailSuppression;
use App\Models\PendingRegistration;
use App\Models\SecurityLog;
use App\Models\TotpRecoveryCode;
use App\Models\User;

/**
 * Läget för en adress, till `support:show` — se [[ADR-0140 Supportens
 * kommandon]] § 1.
 *
 * **Ren läsning.** Ingen skrivning, inget utskick och inget anrop till Paddle
 * eller Mailgun.
 *
 * **Aldrig innehåll.** Svaret byggs fält för fält och bär aldrig en modell
 * vidare: inga namn på containrar, objekt, filer, konton eller personer, ingen
 * `ip_group` och inga hemligheter. Ett nytt fält läggs till här med flit, inte
 * genom att en modell råkar följa med ut.
 */
class ReadSupportAccount
{
    /** Inloggningshändelserna i säkerhetsloggen. */
    private const LOGIN_ACTIONS = [
        SecurityLog::ACTION_LOGIN,
        SecurityLog::ACTION_LOGIN_FAILED,
        SecurityLog::ACTION_MAGIC_LINK,
    ];

    private const LOGIN_LIMIT = 5;

    public function __construct(private readonly ReadPlanUsage $readPlanUsage) {}

    /**
     * `user` är null när ingen användare har adressen, och bara då slås en
     * väntande registrering upp.
     *
     * @return array{
     *     email: string,
     *     suppression: EmailSuppression|null,
     *     pending: PendingRegistration|null,
     *     user: array<string, mixed>|null,
     * }
     */
    public function handle(string $email): array
    {
        $email = EmailSuppression::normalize($email);
        $user = User::query()->where('email', $email)->first();

        return [
            'email' => $email,
            'suppression' => EmailSuppression::query()->where('email', $email)->first(),
            'pending' => $user !== null ? null : PendingRegistration::query()
                ->where('email', $email)
                ->where('expires_at', '>', now())
                ->orderByDesc('expires_at')
                ->first(),
            'user' => $user === null ? null : $this->user($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function user(User $user): array
    {
        return [
            'ulid' => $user->ulid,
            'createdAt' => $user->created_at,
            'emailVerifiedAt' => $user->email_verified_at,
            'lastActiveAt' => $user->last_active_at,
            'locale' => $user->locale,
            'twoFactorSince' => $user->totp_confirmed_at,
            'recoveryCodes' => TotpRecoveryCode::query()
                ->where('user_id', $user->id)
                ->whereNull('used_at')
                ->count(),
            'passkeys' => $user->passkeys()->count(),
            'sessions' => count(RevokeSession::sessionsOf($user)),
            'logins' => SecurityLog::query()
                ->where('user_id', $user->id)
                ->whereIn('action', self::LOGIN_ACTIONS)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(self::LOGIN_LIMIT)
                ->get(['action', 'device_name', 'created_at']),
            'accounts' => $user->accounts()
                ->orderBy('account.id')
                ->get()
                ->map(fn (Account $account): array => $this->account($account, (string) $account->getRelationValue('pivot')->role))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function account(Account $account, string $role): array
    {
        $plan = $this->readPlanUsage->handle($account);
        $subscription = $account->subscription;
        $reference = $subscription?->external_ref;

        return [
            'ulid' => $account->ulid,
            'type' => $account->type,
            'role' => $role,
            'status' => $account->status,
            'readOnlyReason' => $account->read_only_reason,
            'deceasedStatus' => $account->deceased_status,
            'planCode' => $plan['plan']['code'],
            'subscription' => $subscription === null ? null : [
                'source' => $subscription->source,
                'status' => $subscription->status,
                'currentPeriodEnd' => $subscription->current_period_end,
                'cancelsAt' => $subscription->cancels_at,
                'graceUntil' => $subscription->grace_until,
                // Andra referenser än Paddles abonnemang visas aldrig.
                'paddleReference' => is_string($reference) && str_starts_with($reference, 'sub_') ? $reference : null,
            ],
            'paddleCustomerId' => $account->paddle_customer_id,
            'founderPriceUntil' => $account->founder_price_until,
            'storage' => $plan['usage']['storage'],
            'containers' => $plan['usage']['containers'],
        ];
    }
}
