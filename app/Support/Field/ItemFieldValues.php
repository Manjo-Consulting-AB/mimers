<?php

namespace App\Support\Field;

use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\ItemFieldValue;

/**
 * Itemets fält med värden, i fältordningen — containerns fält efter
 * `position`, därefter itemets egna ([[ADR-0089 Egna fält på items]]
 * § Riktning 9 och issue 418).
 *
 * **Formen är `ItemResource::fields()`:s och bor här av ett skäl:** kartans
 * förhandsvisning (M115 · issue 574 · [[ADR-0110 Kartans förhandsvisning]]
 * § 4) visar samma fält med samma värdeformat som itemets sida. Två
 * formuleringar av samma rad hade glidit isär, och den ena hade tappat
 * typen eller gjort ett tal till ett flyttal. Resursen och actionen läser
 * därför den här klassen, aldrig var sin kopia.
 *
 * **Ett fält utan värde finns med som `value: null`** — klienten ska kunna
 * rita alla fält som hör till itemet utan en andra lista. Fält i
 * papperskorgen saknas helt: relationerna `container.fields` och
 * `ownFields` bär SoftDeletes' globala scope, och värdet kommer tillbaka
 * när fältet återställs.
 *
 * Relationerna (`container.fields`, `ownFields`, `fieldValues` och
 * `latestFieldPoints`) måste vara laddade av anroparen; annars kostar varje
 * fält en fråga.
 */
final class ItemFieldValues
{
    /**
     * Itemets fält i fältordningen.
     *
     * `id` är fältets ULID, aldrig löpnumret. `scope` säger om fältet hör
     * till containern eller bara itemet. Ett seriefält bär sitt senaste värde
     * som `{at, value}` ([[ADR-0115 Seriefält]] § 10).
     *
     * @return list<array{id: string, label: string, type: string, scope: string, value: string|bool|array{at: string, value: string}|null}>
     */
    public function forItem(Item $item): array
    {
        $values = $item->fieldValues->keyBy('item_field_id');
        $latestPoints = $item->latestFieldPoints->keyBy('item_field_id');

        return $item->container->fields
            ->concat($item->ownFields)
            ->map(fn (ItemField $field): array => [
                'id' => $field->ulid,
                'label' => $field->label,
                'type' => $field->type,
                'scope' => $field->item_id === null ? 'container' : 'item',
                'value' => $this->value($field, $values->get($field->id), $latestPoints->get($field->id)),
            ])
            ->values()
            ->all();
    }

    /**
     * Värdet som en sträng, eller null när raden saknas. Ett ja/nej-fält är
     * undantaget: det ger alltid `true` eller `false`, en saknad rad är
     * `false` ([[ADR-0099 Kryssrutefält]]).
     *
     * **Ett tal är alltid en sträng.** `DECIMAL(20,6)` ryms inte i en
     * JSON-flyttal utan att decimalerna tappas, så klienten får samma
     * decimalsträng servern lagrade ([[ADR-0089 Egna fält på items]]
     * § Riktning 9). Ett datum är `Y-m-d`, en dag har ingen tidszon.
     *
     * **En serie ger `{at, value}`** från värdet med den senaste tidpunkten,
     * eller `null` utan värden ([[ADR-0115 Seriefält]] § 10). Det läses ur
     * itemets `latestFieldPoints` — EN rad per fält — så att en lista över
     * items inte drar in hela serien per fält.
     *
     * @return string|bool|array{at: string, value: string}|null
     */
    public function value(ItemField $field, ?ItemFieldValue $row, ?ItemFieldPoint $latestPoint = null): string|bool|array|null
    {
        if ($field->type === 'series') {
            return $latestPoint?->apiValue();
        }

        if ($field->type === 'boolean') {
            return $row !== null && $row->value_boolean === true;
        }

        if ($row === null) {
            return null;
        }

        return match ($field->type) {
            'number' => $row->value_number,
            'date' => $row->value_date?->toDateString(),
            default => $row->value_text,
        };
    }
}
