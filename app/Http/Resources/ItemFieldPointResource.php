<?php

namespace App\Http\Resources;

use App\Models\ItemFieldPoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resursformatet för ett värde i en serie, se [[ADR-0115 Seriefält]] § 9 och
 * issue 618.
 *
 * `{ "id": "<ulid>", "at": "2026-09-30T12:05:00Z", "value": "1301.000000",
 * "note": null }` — tidpunkten i UTC med sekunder, talet som decimalsträng
 * som för talfälten. Löpnumret `id` syns aldrig.
 *
 * @mixin ItemFieldPoint
 */
class ItemFieldPointResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'at' => $this->apiValue()['at'],
            'value' => $this->value,
            'note' => $this->note,
        ];
    }
}
