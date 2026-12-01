<?php

namespace App\Http\Resources;

use App\Models\Attachment;
use App\Models\ItemTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Svarets form för en kostnadsrad, se issue 45a § Beslut 13. Varje nyckel är
 * ALLTID närvarande, även när värdet är `null` (supplier). Inga löpnummer:
 * varken radens egen `id` eller `item_id`/`container_id`. Ingen `item`-nyckel
 * — rutten är nästlad under itemet, så klienten vet redan vilket det är.
 *
 * `amount` är HELTALET i minsta enhet, aldrig en formaterad sträng och aldrig
 * ett flyttal — avrundning sker först vid presentation ([[ADR-0016
 * Kostnadsregistrering]] § Konsekvenser), och den här ytan är inte
 * presentation. `incurred_on` är en DATE-kolumn och serialiseras med
 * `toDateString()` ("2026-04-12"), aldrig `toIso8601String()` — en kostnads
 * dag har ingen tidszon, samma regel som `purchased_at` (issue 13a § Beslut
 * 5). `created_at`/`updated_at` är tidsstämplar och serialiseras som resten
 * av API:et.
 *
 * `created_by_account` är kontots ULID, som i ItemResource — vilket KONTO
 * posten tillskrivs är hela poängen med kolumnen ("varvet, inte den
 * anställde"). Relationen ska vara förladdad (index: `->with(...)`, övriga:
 * `load(...)`) — annars blir listan N+1 (§ Beslut 14).
 *
 * `created_by_account` är `null` sedan issue 142, när kontot raderats och
 * kolumnen nollställts ([[ADR-0045 Radering av konto och person]]
 * § Beslut 2) — samma regel som ItemResource: nyckeln står kvar med sitt
 * `null`, och resursen hittar inget namn.
 *
 * `attachments` är transaktionens bilagor (issue 571 · [[ADR-0109 Bilagor på
 * transaktioner]] § Riktning 10): de levande bilagorna med `ulid`,
 * `filename` och `kind`, sorterade på filnamn. Nyckeln är `whenLoaded` och
 * inte alltid närvarande, eftersom resursen delas med `/costs`, som enligt
 * samma riktning inte får något av det här. Varje väg i
 * Api\TransactionController laddar relationen i förväg, så listningen gör
 * ett konstant antal frågor.
 *
 * @mixin ItemTransaction
 */
class ItemTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'incurred_on' => $this->incurred_on->toDateString(),
            'kind' => $this->kind,
            'amount' => $this->amount,
            'quantity' => $this->quantity,
            'currency' => $this->currency,
            'description' => $this->description,
            'counterparty' => $this->counterparty,
            // Aliaset under avvecklingstiden, samma värde som `counterparty`
            // (ADR-0102; tas bort efter 90 dagar, ADR-0087 § Riktning 15).
            'supplier' => $this->counterparty,
            'created_by_account' => $this->createdByAccount?->ulid,
            'attachments' => $this->whenLoaded('attachments', fn (): array => $this->attachments
                ->sortBy('filename')
                ->map(fn (Attachment $attachment): array => [
                    'ulid' => $attachment->ulid,
                    'filename' => $attachment->filename,
                    'kind' => $attachment->kind,
                ])
                ->values()
                ->all()),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
