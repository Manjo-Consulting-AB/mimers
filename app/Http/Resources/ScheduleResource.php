<?php

namespace App\Http\Resources;

use App\Actions\Item\ResolveItemLinks;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Svarets form för schema, se issue 21 § Beslut 8. Varje nyckel är ALLTID
 * närvarande, även när värdet är `null` — samma regel som ItemResource.
 * Inga löpnummer: varken schemats egen `id` eller `item_id`. Ingen `item`-
 * nyckel — rutten är nästlad under itemet, så klienten vet redan vilket det
 * är. Inget `next_due_at`: nästa förfall bor på den öppna förekomsten (22a),
 * aldrig på schemat (§ Beslut 3 och 8).
 *
 * `default_gtd_list` (M26 · issue 235 § Beslut 6) är schemats förval och får
 * vara `null` — det betyder "inget förval ännu", samma tillstånd ett nytt
 * schema föds i. Ingen API-rutt för att ändra det byggs här; den kommer i
 * issue 238.
 *
 * `anchor_date` är en DATE-kolumn och serialiseras med `toDateString()`
 * ("2027-05-05"), aldrig `toIso8601String()` — ett förfallodatum har ingen
 * tidszon (§ Beslut 8). `created_at`/`updated_at` är tidsstämplar och
 * serialiseras som resten av API:et.
 *
 * **`notes` bär itemlänkar** (M134 · issue 650 · [[ADR-0120 Länkar mellan
 * items i fler fält]] § 4): texten är orörd och kartan `item_links` följer
 * bredvid den, ULID → relativ adress för de länkade items läsaren får öppna.
 * Uppslaget är App\Actions\Item\ResolveItemLinks, samma åtkomstprövning som
 * anteckningens ritning — klienten får aldrig en adress till ett item hon
 * inte når. Kartan är alltid närvarande och tom när texten saknar länkar.
 *
 * @mixin Schedule
 */
class ScheduleResource extends JsonResource
{
    /**
     * Förladdar länkkartan för hela samlingen (M134 · issue 650 ·
     * [[ADR-0120 Länkar mellan items i fler fält]] § 4): en lista med många
     * rader slår upp alla ULID:er i EN fråga, och varje rads `item_links`
     * kostar sedan noll. Utan den hade listningen gjort en fråga per rad med
     * en egen länk, och påståendet att den kostar ett konstant antal frågor
     * hade inte längre stämt.
     *
     * @param  mixed  $resource
     * @return AnonymousResourceCollection
     */
    public static function collection($resource)
    {
        if ($resource instanceof EloquentCollection) {
            self::preloadItemLinks($resource);
        }

        return parent::collection($resource);
    }

    /**
     * @param  iterable<int, mixed>  $schedules
     */
    public static function preloadItemLinks(iterable $schedules): void
    {
        $texts = [];

        foreach ($schedules as $schedule) {
            if ($schedule instanceof Schedule && is_string($schedule->notes)) {
                $texts[] = $schedule->notes;
            }
        }

        app(ResolveItemLinks::class)->preload(self::reader(), $texts);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'title' => $this->title,
            'notes' => $this->notes,
            'recurrence_type' => $this->recurrence_type,
            'interval_unit' => $this->interval_unit,
            'interval_count' => $this->interval_count,
            'anchor_date' => $this->anchor_date?->toDateString(),
            'lead_days' => $this->lead_days,
            'is_active' => $this->is_active,
            'default_gtd_list' => $this->default_gtd_list,
            // Den ansvarige som `{ulid, name}` eller `null`
            // ([[ADR-0123 Ansvarig för en uppgift]] § 10). Aldrig
            // e-postadressen — det är samma identitet deltagarlistan visar.
            // Relationen laddas i förväg av listningarna, så raden inte
            // kostar en fråga var; ett enskilt svar slår upp den lat.
            'assignee' => $this->assignee === null ? null : [
                'ulid' => $this->assignee->ulid,
                'name' => $this->assignee->name,
            ],
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
            // Kartan hör till texten och inte till ett fält till: `notes`
            // är orörd och `item_links` säger vilka av dess länkade items
            // läsaren får öppna (ADR-0120 § 4).
            'item_links' => $this->itemLinks(),
        ];
    }

    /**
     * Länkkartan för schemats anteckning (M134 · issue 650 ·
     * [[ADR-0120 Länkar mellan items i fler fält]] § 4). Utan inloggad
     * läsare — en resurs som löses upp utanför en request, som i en export —
     * blir kartan tom.
     *
     * @return array<string, string> ULID → relativ adress
     */
    private function itemLinks(): array
    {
        return app(ResolveItemLinks::class)->resolve(
            self::reader(),
            (string) $this->notes,
        );
    }

    /**
     * Läsaren som förladdningen i `collection()` gäller. Resursen kan köras
     * utan en inloggad användare (API utan token, export), och då finns ingen
     * karta.
     */
    private static function reader(): ?User
    {
        $user = request()->user();

        return $user instanceof User ? $user : null;
    }
}
