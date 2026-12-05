<?php

namespace App\Actions\Field;

use App\Actions\Audit\RecordAuditEvent;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\User;
use App\Support\Usage\MetadataLedger;
use Illuminate\Support\Facades\DB;

/**
 * Tar bort ett värde ur en serie, se [[ADR-0115 Seriefält]] § 5, 6 och 8 och
 * issue 618.
 *
 * **Ingen papperskorg.** Raden tas bort för gott, och händelseloggen bär
 * tidpunkten och värdet — det går att läsa och skriva in igen. Räknaren
 * minskas FÖRE raderingen, som för varje annan räknad rad.
 *
 * Det speglade värdet räknas om i samma transaktion: det borttagna värdet
 * kan ha varit seriens senaste, och då tar nästa värde dess plats — eller
 * försvinner raden i `item_field_value` när serien blir tom.
 */
class DeleteFieldPoint
{
    public function __construct(
        private readonly RecordAuditEvent $recordAuditEvent,
        private readonly SyncFieldSeriesValue $syncFieldSeriesValue,
    ) {}

    public function handle(
        Item $item,
        ItemField $field,
        ItemFieldPoint $point,
        User $actor,
        ?Agent $agent = null,
    ): void {
        FieldPointRules::assertApplicable($item, $field);

        DB::transaction(function () use ($item, $field, $point, $actor, $agent): void {
            ItemField::query()->whereKey($field->getKey())->lockForUpdate()->first();

            // Raden läses om under fältlåset: en samtidig DELETE hinner
            // radera den medan vi väntar, och då ska den här begäran få 404
            // i stället för att bokföra en andra minskning och en andra
            // loggrad för en rad som redan är borta.
            $locked = ItemFieldPoint::query()
                ->whereKey($point->getKey())
                ->where('item_id', $item->id)
                ->where('item_field_id', $field->id)
                ->lockForUpdate()
                ->firstOrFail();

            MetadataLedger::release($locked);
            $locked->delete();

            $this->syncFieldSeriesValue->handle($item, $field);

            $this->recordAuditEvent->handle(
                action: AuditLog::ACTION_FIELD_POINT_DELETED,
                account: $item->container->account,
                user: $actor,
                container: $item->container,
                item: $item,
                meta: FieldPointRules::meta($field, $locked, null),
                agent: $agent,
            );
        });
    }
}
