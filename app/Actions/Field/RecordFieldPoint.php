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
 * Skriver ett värde i en serie, se [[ADR-0115 Seriefält]] § 4–6 och issue
 * 618.
 *
 * **En tidpunkt som redan finns ersätter värdet och anteckningen.** En agent
 * som skickar samma avläsning två gånger får ett värde, inte två — och
 * svaret skiljer sig: ett nytt värde är `created` (201), en ersättning är
 * `updated` (200).
 *
 * **Serien har högst `fields.max_points_per_series` värden.** Ett NYTT värde
 * över gränsen avvisas med 422 `field.limit_reached`; att ersätta ett
 * befintligt värde prövas aldrig mot gränsen.
 *
 * **Ingen tidpunkt avvisas för att den ligger i framtiden.** Serien är en
 * logg över mätningar, och en mätning kan vara planerad eller inrapporterad
 * i förväg.
 *
 * Det speglade värdet i `item_field_value` skrivs i samma transaktion av
 * App\Actions\Field\SyncFieldSeriesValue, och händelseloggen skriver
 * `field_point.recorded` respektive `field_point.updated` i samma
 * transaktion. Agenten loggas som agenten, som i andra skrivningar
 * ([[ADR-0087 MCP-server för agenter]] § Riktning 3).
 */
class RecordFieldPoint
{
    public function __construct(
        private readonly RecordAuditEvent $recordAuditEvent,
        private readonly SyncFieldSeriesValue $syncFieldSeriesValue,
    ) {}

    /**
     * @return array{0: ItemFieldPoint, 1: bool} värdet och om det skapades
     *
     * @throws ApiException 422 `field.not_applicable`, `field.limit_reached`
     */
    public function handle(
        Item $item,
        ItemField $field,
        mixed $value,
        ?string $at,
        ?string $note,
        User $actor,
        ?Agent $agent = null,
    ): array {
        FieldPointRules::assertApplicable($item, $field);

        $recordedAt = FieldPointTime::parse($at, $actor);

        if ($recordedAt === null) {
            throw ApiException::make('validation.failed', ['fields' => (object) []], 422);
        }

        return DB::transaction(function () use ($item, $field, $value, $recordedAt, $note, $actor, $agent): array {
            // Låset serialiserar två samtidiga skrivningar mot samma fält, så
            // att gränsen och den speglade raden ser samma mängd värden.
            ItemField::query()->whereKey($field->getKey())->lockForUpdate()->first();

            $existing = ItemFieldPoint::query()
                ->where('item_id', $item->id)
                ->where('item_field_id', $field->id)
                ->where('recorded_at', $recordedAt)
                ->first();

            if ($existing === null) {
                $this->assertWithinLimit($item, $field);

                $point = new ItemFieldPoint;
                $point->item_id = $item->id;
                $point->item_field_id = $field->id;
                $point->recorded_at = $recordedAt;
                $point->value = FieldPointRules::decimal($value);
                $point->note = $note;
                $point->billed_account_id = $item->billed_account_id;

                MetadataLedger::save($point);

                $created = true;
                $previous = null;
                $action = AuditLog::ACTION_FIELD_POINT_RECORDED;
            } else {
                $previous = ['at' => $existing->apiValue()['at'], 'value' => $existing->value];

                $existing->value = FieldPointRules::decimal($value);
                $existing->note = $note;

                MetadataLedger::save($existing);

                $point = $existing;
                $created = false;
                $action = AuditLog::ACTION_FIELD_POINT_UPDATED;
            }

            // Det senaste värdet speglas i item_field_value i samma
            // transaktion — serien och itemets svar får aldrig glida isär.
            $this->syncFieldSeriesValue->handle($item, $field);

            $this->recordAuditEvent->handle(
                action: $action,
                account: $item->container->account,
                user: $actor,
                container: $item->container,
                item: $item,
                meta: FieldPointRules::meta($field, $point, $previous),
                agent: $agent,
            );

            return [$point, $created];
        });
    }

    private function assertWithinLimit(Item $item, ItemField $field): void
    {
        $limit = (int) config('fields.max_points_per_series');
        $count = ItemFieldPoint::query()
            ->where('item_id', $item->id)
            ->where('item_field_id', $field->id)
            ->count();

        if ($count < $limit) {
            return;
        }

        throw ApiException::make('field.limit_reached', [
            'limit' => $limit,
            'value' => $count,
        ], 422);
    }
}
