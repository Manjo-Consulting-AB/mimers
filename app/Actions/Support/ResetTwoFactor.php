<?php

namespace App\Actions\Support;

use App\Actions\Security\RecordSecurityEvent;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Auth\RecoveryCodeBroker;
use Illuminate\Support\Facades\DB;

/**
 * Stänger av tvåfaktorn åt den som tappat både appen och återställningskoderna,
 * för `support:reset-two-factor` — se [[ADR-0140 Supportens kommandon]] § 3.
 *
 * **Prövar ingenting.** Identiteten styrks för hand, och vägrandena och
 * bekräftelsen bor i kommandot.
 *
 * TotpBroker::disable() går inte att använda: den kräver en giltig kod, och
 * det är just den som saknas.
 *
 * Alla skrivningar och loggraden ligger i samma transaktion. Varje
 * webbsession avslutas och `remember_token` nollas. API-token och anslutna
 * agenter rörs inte. Mejlet skickas av anroparen, efter transaktionen.
 */
class ResetTwoFactor
{
    public function __construct(
        private readonly RecordSecurityEvent $recordSecurityEvent,
    ) {}

    /**
     * @return int antalet raderade passkeys
     */
    public function handle(User $user, string $by, bool $removePasskeys): int
    {
        return DB::transaction(function () use ($user, $by, $removePasskeys): int {
            $user->totp_secret = null;
            $user->totp_confirmed_at = null;
            $user->remember_token = null;
            $user->save();

            RecoveryCodeBroker::purge($user);

            DB::table(config('session.table'))->where('user_id', $user->id)->delete();

            $removed = $removePasskeys ? (int) $user->passkeys()->delete() : 0;

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_TWO_FACTOR_RESET,
                user: $user,
                meta: ['by' => $by, 'passkeys_removed' => $removed],
            );

            return $removed;
        });
    }
}
