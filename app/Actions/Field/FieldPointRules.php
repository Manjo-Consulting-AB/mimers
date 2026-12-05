<?php

namespace App\Actions\Field;

use App\Exceptions\Api\ApiException;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;

/**
 * Reglerna som är gemensamma för seriens skrivningar, se [[ADR-0115
 * Seriefält]] § 5, 6 och 8 och issue 618.
 *
 * **Fältet måste vara en serie och höra till itemet.** Annars kastas
 * `field.not_applicable`, samma kod som de andra fältskrivningarna
 * (App\Actions\Field\FieldAppliesToItem). Prövningen ligger här och inte bara
 * i kontrollern, eftersom actionerna också är ingången för MCP (issue 619).
 *
 * **Talet är en decimalsträng**, som SyncItemFieldValues gör för talfält: en
 * `int` blir som den är, en `float` skrivs utan exponent, och en sträng
 * trimmas. `DECIMAL(20,6)` tar aldrig ett flyttal.
 */
final class FieldPointRules
{
    /**
     * ISO 8601 med eller utan tidszon, och bara ett datum. Sekunder och
     * bråkdelar är frivilliga. Regeln bor här så att skrivningen och
     * filtreringen prövar samma form som App\Actions\Field\FieldPointTime
     * läser.
     */
    public const ISO_8601_PATTERN = '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?(\.\d{1,6})?(Z|[+-]\d{2}:?\d{2})?)?$/i';

    /**
     * Samma talform som talfälten: högst 14 heltalssiffror och 6 decimaler,
     * precis vad `DECIMAL(20,6)` rymmer.
     */
    public const VALUE_PATTERN = '/^[+-]?\d{1,14}(\.\d{1,6})?$/';

    public static function assertApplicable(Item $item, ItemField $field): void
    {
        if ($field->trashed()
            || $field->type !== 'series'
            || $field->container_id !== $item->container_id
            || ($field->item_id !== null && $field->item_id !== $item->id)) {
            throw ApiException::make('field.not_applicable', ['field' => $field->ulid], 422);
        }
    }

    public static function decimal(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return sprintf('%.6F', $value);
        }

        return trim((string) $value);
    }

    /**
     * `meta` för händelseloggen: fältets ULID och rubrik, tidpunkten, värdet
     * och det tidigare värdet och den tidigare tidpunkten. Fritexten — själva
     * mätningen — står i `value`, som loggen bär med flit: det är en
     * avläsning och inte användarens prosa (§ 8).
     *
     * `changed` bär ordet *the series value*, så att historikraden säger vad
     * som ändrades utan att avslöja mätningen i meningen.
     *
     * @param  array{at: string, value: string}|null  $previous
     * @return array<string, mixed>
     */
    public static function meta(ItemField $field, ItemFieldPoint $point, ?array $previous): array
    {
        return [
            'field' => $field->ulid,
            'label' => $field->label,
            'at' => $point->apiValue()['at'],
            'value' => $point->value,
            'previous_at' => $previous['at'] ?? null,
            'previous_value' => $previous['value'] ?? null,
            'changed' => ['series_value'],
        ];
    }
}
