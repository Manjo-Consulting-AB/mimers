<?php

namespace App\Actions\Field;

use App\Actions\Audit\RecordAuditEvent;
use App\Exceptions\Api\ApiException;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\User;
use App\Support\Usage\MetadataLedger;
use Illuminate\Support\Facades\DB;

/**
 * Ändrar ett värde i en serie: talet, anteckningen och/eller tidpunkten, se
 * [[ADR-0115 Seriefält]] § 4–6 och issue 618.
 *
 * **Att flytta ett värde till en tidpunkt som redan finns avvisas** med 422
 * `field.point_time_taken`. Den unika nyckeln
 * `(item_field_id, item_id, recorded_at)` bär samma regel i schemat; koden
 * ger klienten något att formulera i stället för ett databasfel.
 *
 * Det speglade värdet räknas om i samma transaktion — flytten kan göra ett
 * annat värde till seriens senaste.
 *
 * Händelseloggen skriver `field_point.updated` med det nya och det tidigare
 * värdet och tidpunkten.
 */
class UpdateFieldPoint
{
    public function __construct(
        private readonly RecordAuditEvent $recordAuditEvent,
        private readonly SyncFieldSeriesValue $syncFieldSeriesValue,
    ) {}

    /**
     * @param  array{value?: mixed, at?: string, note?: string|null}  $changes
     *
     * @throws ApiException 422 `field.not_applicable`, `field.point_time_taken`
     */
    public function handle(
        Item $item,
        ItemField $field,
        ItemFieldPoint $point,
        array $changes,
        User $actor,
        ?Agent $agent = null,
    ): ItemFieldPoint {
        FieldPointRules::assertApplicable($item, $field);

        return DB::transaction(function () use ($item, $field, $point, $changes, $actor, $agent): ItemFieldPoint {
            ItemField::query()->whereKey($field->getKey())->lockForUpdate()->first();

            $previous = ['at' => $point->apiValue()['at'], 'value' => $point->value];

            if (array_key_exists('at', $changes)) {
                $recordedAt = FieldPointTime::parse($changes['at'], $actor);

                if ($recordedAt === null) {
                    throw ApiException::make('validation.failed', ['fields' => (object) []], 422);
                }

                $taken = ItemFieldPoint::query()
                    ->where('item_id', $item->id)
                    ->where('item_field_id', $field->id)
                    ->where('recorded_at', $recordedAt)
                    ->whereKeyNot($point->getKey())
                    ->exists();

                if ($taken) {
                    throw ApiException::make('field.point_time_taken', [
                        'at' => $recordedAt->format('Y-m-d\TH:i:s\Z'),
                    ], 422);
                }

                $point->recorded_at = $recordedAt;
            }

            if (array_key_exists('value', $changes)) {
                $point->value = FieldPointRules::decimal($changes['value']);
            }

            if (array_key_exists('note', $changes)) {
                $point->note = $changes['note'];
            }

            MetadataLedger::save($point);

            $this->syncFieldSeriesValue->handle($item, $field);

            $this->recordAuditEvent->handle(
                action: AuditLog::ACTION_FIELD_POINT_UPDATED,
                account: $item->container->account,
                user: $actor,
                container: $item->container,
                item: $item,
                meta: FieldPointRules::meta($field, $point, $previous),
                agent: $agent,
            );

            return $point;
        });
    }
}
