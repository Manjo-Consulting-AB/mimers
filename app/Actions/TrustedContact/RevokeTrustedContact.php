<?php

namespace App\Actions\TrustedContact;

use App\Actions\Security\RecordSecurityEvent;
use App\Models\SecurityLog;
use App\Models\TrustedContact;
use App\Models\TrustedContactRequest;
use App\Models\User;
use App\Notifications\TrustedContactChangedNotification;
use Illuminate\Support\Facades\DB;

/**
 * Tar bort en betrodd kontakt, eller låter kontakten avböja, se
 * [[ADR-0112 Konto efter dödsfall]] § 2 (issue 588).
 *
 * **Raden raderas inte, den får `revoked_at`.** Datamodellen säger att en
 * kontakt som tagits bort eller avböjt står kvar; det är också det som gör
 * en väntande begäran avbruten utan en andra tabell. Återkallelsen är en
 * villkorlig UPDATE (`whereNull('revoked_at')`), så två samtidiga svar inte
 * skriver två rader i loggen.
 *
 * **Tre vägar hit, en regel:** ägaren tar bort kontakten, kontakten avböjer
 * från sin egen säkerhetssida, eller mottagaren avböjer inbjudan från
 * mejlets sida. Alla skriver `trusted_contact.removed` och mejlar ägaren.
 * `meta.reason` säger vilken väg det var; **adressen och tokenet finns aldrig
 * i loggen** ([[ADR-0043 Tre loggar]] § Säkerhetsloggen).
 */
class RevokeTrustedContact
{
    /** Ägaren tog bort kontakten. */
    public const REASON_OWNER_REMOVED = 'owner_removed';

    /** Kontakten avböjde från sin egen säkerhetssida. */
    public const REASON_CONTACT_DECLINED = 'contact_declined';

    /** Mottagaren avböjde inbjudan från mejlets sida. */
    public const REASON_INVITATION_DECLINED = 'invitation_declined';

    public function __construct(
        private readonly TrustedContactRules $rules,
        private readonly RecordSecurityEvent $recordSecurityEvent,
    ) {}

    /**
     * @return bool true när raden faktiskt återkallades.
     */
    public function handle(
        TrustedContact $contact,
        string $reason,
        ?User $actor = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): bool {
        $revoked = DB::transaction(function () use ($contact, $reason, $actor, $ip, $userAgent): bool {
            $updated = TrustedContact::query()
                ->whereKey($contact->getKey())
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                return false;
            }

            // En väntande begäran avbryts när kontakten försvinner — se
            // [[Konton och åtkomst]] § trusted_contact (issue 589). Utan det
            // hade en `pending`-rad kunnat verkställas efter återkallelsen.
            TrustedContactRequest::query()
                ->where('trusted_contact_id', $contact->getKey())
                ->whereIn('status', TrustedContactRequest::OPEN_STATUSES)
                ->update([
                    'status' => TrustedContactRequest::STATUS_CANCELLED,
                    'updated_at' => now(),
                ]);

            $this->recordSecurityEvent->handle(
                action: SecurityLog::ACTION_TRUSTED_CONTACT_REMOVED,
                account: $contact->account,
                user: $actor,
                ip: $ip,
                userAgent: $userAgent,
                meta: [
                    'trusted_contact' => $contact->ulid,
                    'reason' => $reason,
                ],
            );

            return true;
        });

        if (! $revoked) {
            return false;
        }

        $owner = $this->rules->ownerOf($contact->account);

        // Ägaren får alltid kvittot, också när det var kontakten som avböjde:
        // en återkallelse är en säkerhetshändelse för henne.
        $owner?->notify(new TrustedContactChangedNotification(
            TrustedContactChangedNotification::REMOVED,
            $contact->email ?? $contact->contactUser?->name,
            $contact->account->name,
        ));

        return true;
    }
}
