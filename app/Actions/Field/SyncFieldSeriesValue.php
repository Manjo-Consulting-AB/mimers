<?php

namespace App\Actions\Field;

use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\ItemFieldValue;
use App\Support\Usage\MetadataLedger;

/**
 * Speglar seriens senaste värde i `item_field_value`, se [[ADR-0115
 * Seriefält]] § 6 och issue 618.
 *
 * **Det senaste värdet är raden med den senaste `recorded_at`** — aldrig det
 * som skrevs sist (§ 4). Raden skrivs om i SAMMA transaktion som varje
 * skrivning i serien, så att filtret, sorteringen, itemets svar och
 * exporterna kan läsa det som redan fungerar för talfälten utan ny frågekod.
 * Utan värden i serien finns ingen rad.
 *
 * `value_date` lämnas tom: tidpunkten läses från värdet självt. Det speglade
 * värdet skrivs aldrig direkt — `fields` avvisar en serie med
 * `field.series_points_only`.
 *
 * Skrivningen går genom App\Support\Usage\MetadataLedger, så att kvoten
 * prövas och `metadata_bytes` bokförs i samma transaktion som raden.
 */
final class SyncFieldSeriesValue
{
    public function handle(Item $item, ItemField $field): ?ItemFieldPoint
    {
        $latest = ItemFieldPoint::query()
            ->where('item_id', $item->id)
            ->where('item_field_id', $field->id)
            ->orderByDesc('recorded_at')
            ->first();

        $row = ItemFieldValue::query()
            ->where('item_id', $item->id)
            ->where('item_field_id', $field->id)
            ->lockForUpdate()
            ->first();

        if ($latest === null) {
            if ($row !== null) {
                MetadataLedger::release($row);
                $row->delete();
            }

            return null;
        }

        if ($row === null) {
            $row = new ItemFieldValue;
            $row->item_id = $item->id;
            $row->item_field_id = $field->id;
            $row->billed_account_id = $item->billed_account_id;
        }

        $row->value_text = null;
        $row->value_number = $latest->value;
        $row->value_date = null;
        $row->value_boolean = null;

        MetadataLedger::save($row);

        return $latest;
    }
}
