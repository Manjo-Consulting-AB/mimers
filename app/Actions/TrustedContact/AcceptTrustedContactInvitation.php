<?php

namespace App\Actions\TrustedContact;

use App\Exceptions\Api\ApiException;
use App\Models\TrustedContact;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Accepterar en inbjudan till en betrodd kontakt, se [[ADR-0112 Konto efter
 * dödsfall]] § 2 och [[Konton och åtkomst]] § trusted_contact (issue 588).
 *
 * **Tre villkor, alla nödvändiga.** Raden ska finnas på tokenets hash, vara
 * obesvarad (`accepted_at` NULL) och levande (`revoked_at` NULL); den
 * inloggade ska ha verifierad e-post; och adressen ska vara den inbjudan
 * gick till. Det sista är inte en detalj: tokenet bevisar att någon nådde
 * brevlådan, och adressen binder det till rätt Mimers-konto. Utan
 * adressjämförelsen hade ett vidarebefordrat mejl kunnat göra vilket
 * verifierat konto som helst till betrodd kontakt.
 *
 * **Accepten nollar inbjudningskolumnerna.** `email` och `token_hash` sätts
 * till NULL, `contact_user_id` och `accepted_at` sätts — det är datamodellens
 * form, och det gör tokenet obrukbart utan en separat spärr.
 *
 * **Villkorlig UPDATE, som i ConfirmInvitation.** Två samtidiga accept av
 * samma token får bara skriva en gång; den andra ser `updated === 0` och får
 * samma svar som en redan besvarad inbjudan.
 */
class AcceptTrustedContactInvitation
{
    /**
     * @throws ApiException 404 `resource.not_found` (okänt, förbrukat eller
     *                      återkallat token), 403
     *                      `trusted_contact.email_unverified` eller
     *                      `trusted_contact.email_mismatch`
     */
    public function handle(User $user, string $rawToken): TrustedContact
    {
        $contact = TrustedContact::query()
            ->where('token_hash', hash('sha256', $rawToken))
            ->first();

        if (! $contact instanceof TrustedContact) {
            throw ApiException::make('resource.not_found', [], 404);
        }

        if ($contact->accepted_at !== null || $contact->revoked_at !== null || $contact->email === null) {
            throw ApiException::make('resource.not_found', [], 404);
        }

        if (! $user->hasVerifiedEmail()) {
            throw ApiException::make('trusted_contact.email_unverified', [], 403);
        }

        if (mb_strtolower((string) $user->email) !== mb_strtolower((string) $contact->email)) {
            throw ApiException::make('trusted_contact.email_mismatch', [], 403);
        }

        return DB::transaction(function () use ($contact, $user): TrustedContact {
            $updated = TrustedContact::query()
                ->whereKey($contact->getKey())
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update([
                    'contact_user_id' => $user->getKey(),
                    'accepted_at' => now(),
                    'email' => null,
                    'token_hash' => null,
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                // Raden hann ändras mellan uppslaget och skrivningen.
                throw ApiException::make('resource.not_found', [], 404);
            }

            return $contact->refresh();
        });
    }
}
