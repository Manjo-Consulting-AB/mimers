<?php

namespace App\Actions\Family;

use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\FamilyInvitation;
use App\Models\FamilyMember;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Accepterar en inbjudan till en familj — se [[ADR-0128 Pro+ Familj]]
 * § Utformat av Claude och [[Planer och kvoter]] § family_member (issue 794).
 *
 * **Länken är beviset.** Adressen behöver inte vara samma som inbjudans, till
 * skillnad från en betrodd kontakt: den som nådde brevlådan har länken, och
 * hen behöver ett eget Mimers-konto med bekräftad e-post. Tokenet slås upp på
 * dess SHA-256.
 *
 * **Inbjudan ska vara obesvarad, icke återkallad och icke utgången.**
 * Okänt, förbrukat, återkallat och utgånget token ger samma svar —
 * `family.invitation_invalid` — så svaret inte skvallrar om skillnaden.
 *
 * **Ett konto är med i högst en familj.** Är kontot redan medlem, har egna
 * medlemmar eller är familjens betalare nekas accepten med
 * `family.already_member`.
 *
 * **Villkorlig UPDATE, som i AcceptTrustedContactInvitation.** Två samtidiga
 * accept av samma token får bara skriva en gång; den andra ser
 * `updated === 0` och får samma svar som en redan använd inbjudan. Kontoraden
 * låses också, så två samtidiga accept av olika inbjudningar till samma konto
 * inte båda passerar medlemskontrollen.
 *
 * **En egen prenumeration rörs inte** (ADR-0128 § 6), och accepten prövar
 * INTE potten eller taket (ADR-0128 § 8): ligger familjen redan över gränsen
 * går medlemmen med ändå.
 */
class AcceptFamilyInvitation
{
    public function __construct(
        private readonly RecordSecurityEvent $recordSecurityEvent,
        private readonly ResolveFamilyAccount $resolveAccount,
    ) {}

    /**
     * @throws ApiException 422 `family.invitation_invalid` eller
     *                      `family.already_member`, 403
     *                      `family.email_unverified`
     */
    public function handle(
        User $user,
        string $rawToken,
        ?string $ip = null,
        ?string $userAgent = null,
    ): FamilyMember {
        $invitation = FamilyInvitation::query()
            ->where('token_hash', hash('sha256', $rawToken))
            ->first();

        if (! $invitation instanceof FamilyInvitation || ! $this->isOutstanding($invitation)) {
            throw ApiException::make('family.invitation_invalid', [], 422);
        }

        if (! $user->hasVerifiedEmail()) {
            throw ApiException::make('family.email_unverified', [], 403);
        }

        $account = $this->resolveAccount->handle($user);

        return DB::transaction(function () use ($invitation, $user, $account, $ip, $userAgent): FamilyMember {
            $lockedInvitation = FamilyInvitation::query()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedInvitation instanceof FamilyInvitation || ! $this->isOutstanding($lockedInvitation)) {
                throw ApiException::make('family.invitation_invalid', [], 422);
            }

            // Lås medlemmens kontorad så att två samtidiga accept till samma
            // konto serialiseras, och läs om raden i minnet.
            $lockedAccount = Account::query()
                ->whereKey($account->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedAccount instanceof Account) {
                throw ApiException::make('family.already_member', [], 422);
            }

            $alreadyMember = FamilyMember::query()
                ->where('account_id', $lockedAccount->getKey())
                ->exists();

            $hasOwnMembers = FamilyMember::query()
                ->where('payer_account_id', $lockedAccount->getKey())
                ->exists();

            if ($alreadyMember || $hasOwnMembers || (int) $lockedAccount->getKey() === (int) $lockedInvitation->payer_account_id) {
                throw ApiException::make('family.already_member', [], 422);
            }

            $updated = FamilyInvitation::query()
                ->whereKey($lockedInvitation->getKey())
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->update([
                    'accepted_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                throw ApiException::make('family.invitation_invalid', [], 422);
            }

            $member = new FamilyMember([
                'payer_account_id' => $lockedInvitation->payer_account_id,
                'account_id' => $lockedAccount->getKey(),
                'storage_cap_bytes' => $lockedInvitation->storage_cap_bytes,
                'joined_at' => now(),
            ]);
            $member->save();

            $payer = Account::query()->find($lockedInvitation->payer_account_id);

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_FAMILY_MEMBER_JOINED,
                account: $payer,
                user: $user,
                ip: $ip,
                userAgent: $userAgent,
                meta: [
                    'member' => $member->ulid,
                    'payer' => $payer?->ulid,
                    'invitation' => $lockedInvitation->ulid,
                ],
            );

            return $member;
        });
    }

    private function isOutstanding(FamilyInvitation $invitation): bool
    {
        return $invitation->accepted_at === null
            && $invitation->revoked_at === null
            && $invitation->expires_at->greaterThan(now());
    }
}
