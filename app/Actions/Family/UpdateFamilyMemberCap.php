<?php

namespace App\Actions\Family;

use App\Exceptions\Api\ApiException;
use App\Models\FamilyMember;

/**
 * Ändrar eller tar bort en medlems tak — se [[ADR-0128 Pro+ Familj]]
 * § Beslut 3 och § Utformat av Claude (issue 794).
 *
 * **Ett lägre tak än medlemmens nuvarande förbrukning är tillåtet.**
 * Ingenting raderas; den vanliga kvotregeln nekar bara nästa uppladdning
 * eller växande skrivning med `quota.family_cap_exceeded` (ADR-0128 § 8).
 *
 * `null` tar bort taket, och då gäller bara potten. Ett tak över planens
 * `storage_bytes` kan aldrig bli styrande och nekas med `family.cap_exceeded`.
 */
class UpdateFamilyMemberCap
{
    /**
     * @throws ApiException 422 `family.cap_exceeded`
     */
    public function handle(FamilyMember $member, ?int $storageCapBytes): FamilyMember
    {
        if ($storageCapBytes !== null) {
            $limit = $member->payer->ownPlan()->planLimit('storage_bytes');

            if (is_int($limit) && $storageCapBytes > $limit) {
                throw ApiException::make('family.cap_exceeded', ['limit_bytes' => $limit], 422);
            }
        }

        $member->storage_cap_bytes = $storageCapBytes;
        $member->save();

        return $member->refresh();
    }
}
