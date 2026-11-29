<?php

namespace App\Actions\Auth\Passkey;

use App\Actions\Security\RecordSecurityEvent;
use App\Models\Passkey;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Auth\TwoFactorRequirement;

/**
 * Tar bort en passkey (issue 549 · [[ADR-0105 Passkeys]] § 4). Raden och
 * spåret `auth.passkey_removed` skrivs i samma transaktion; loggen bär
 * namnet och enheten, aldrig nyckelmaterialet.
 *
 * Spärren för den sista starka metoden (issue 551): har ägaren ett krav och
 * saknar TOTP går hennes sista passkey inte att ta bort, se
 * {@see TwoFactorRequirement::assertMayRemovePasskey()}.
 */
final class DeletePasskey
{
    public function __construct(private readonly RecordSecurityEvent $recordSecurityEvent) {}

    public function handle(User $user, Passkey $passkey, ?string $ip, ?string $userAgent): void
    {
        TwoFactorRequirement::removePasskeyGuarded($user, function () use ($user, $passkey, $ip, $userAgent): void {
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
