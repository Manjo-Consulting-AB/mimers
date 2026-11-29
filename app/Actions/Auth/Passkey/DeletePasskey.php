<?php

namespace App\Actions\Auth\Passkey;

use App\Actions\Security\RecordSecurityEvent;
use App\Models\Passkey;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Tar bort en passkey (issue 549 · [[ADR-0105 Passkeys]] § 4). Raden och
 * spåret `auth.passkey_removed` skrivs i samma transaktion; loggen bär
 * namnet och enheten, aldrig nyckelmaterialet.
 *
 * Spärren för den sista starka metoden när ett tvåfaktorkrav gäller byggs i
 * issue 551 och hör inte hit.
 */
final class DeletePasskey
{
    public function __construct(private readonly RecordSecurityEvent $recordSecurityEvent) {}

    public function handle(User $user, Passkey $passkey, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($user, $passkey, $ip, $userAgent): void {
            $name = $passkey->name;
            $passkey->delete();

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_PASSKEY_REMOVED,
                user: $user,
                ip: $ip,
                userAgent: $userAgent,
                meta: ['name' => $name],
            );
        });
    }
}
