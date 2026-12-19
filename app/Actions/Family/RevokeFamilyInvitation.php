<?php

namespace App\Actions\Family;

use App\Exceptions\Api\ApiException;
use App\Models\FamilyInvitation;
use Illuminate\Support\Facades\DB;

/**
 * Drar tillbaka en obesvarad familjeinbjudan — se [[ADR-0128 Pro+ Familj]]
 * § Utformat av Claude och [[Planer och kvoter]] § family_invitation
 * (issue 794).
 *
 * **Två vägar hit, en regel:** betalaren drar tillbaka inbjudan från
 * inställningarna, och mottagaren avböjer från sidan för att acceptera.
 * Båda sätter `revoked_at`; raden står kvar som historik.
 *
 * Villkorlig UPDATE (`whereNull('accepted_at')` och `whereNull('revoked_at')`)
 * så att en inbjudan som hunnit accepteras eller återkallas aldrig ändras av
 * en andra anropare.
 */
class RevokeFamilyInvitation
{
    /**
     * @throws ApiException 422 `family.invitation_invalid`
     */
    public function handle(FamilyInvitation $invitation): void
    {
        $updated = DB::transaction(fn (): int => FamilyInvitation::query()
            ->whereKey($invitation->getKey())
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => now(),
                'updated_at' => now(),
            ]));

        if ($updated === 0) {
            throw ApiException::make('family.invitation_invalid', [], 422);
        }
    }
}
