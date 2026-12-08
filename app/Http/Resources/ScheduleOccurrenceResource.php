<?php

namespace App\Http\Resources;

use App\Actions\Item\ResolveItemLinks;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * Svarets form för en förekomst, se issue 22 § Beslut 8. Varje nyckel är
 * ALLTID närvarande, även när värdet är `null` — samma regel som
 * ScheduleResource och ItemResource. Inga löpnummer: varken förekomstens
 * egen `id` eller `schedule_id`. Ingen `schedule`-nyckel — rutten är nästlad
 * under schemat, så klienten vet redan vilket det är.
 *
 * `gtd_list` är förekomstens GTD-lista (ADR-0052 § 1) — ett läsfält här,
 * skrivningen kommer i issue 238. Nästa fält efter `status`, för de två
 * svarar på olika frågor om samma rad.
 *
 * `overdue` är INTE en kolumn utan en BERÄKNAD boolean: AKTIV (`open` eller
 * `in_progress`) `AND due_at < idag` (dokumentet § schedule_occurrence), där idag är
 * ANVÄNDARENS datum och inte serverns (issue 135, se `today()`). Ett lagrat
 * tillstånd som klockan ändrar kräver ett jobb som förr eller senare missar
 * en körning — därför beräknas det per rad vid läsning (Beslut 2). En
 * förekomst utan datum är aldrig försenad (ADR-0052 § 3) — `due_at < idag`
 * är inte sant för null.
 *
 * `visible_from` och `due_at` är DATE-kolumner och serialiseras med
 * `toDateString()` ("2027-05-05"), aldrig `toIso8601String()` — ett
 * förfallodatum har ingen tidszon (Beslut 8). Båda är nullbara sedan
 * ADR-0052 § 3: en uppgift utan datum svarar `null`, inte ett påhittat
 * datum. `completed_at` är en tidsstämpel och serialiseras som resten av
 * API:et.
 *
 * `completed_by_account` är kontots ULID och namn som ett objekt, eller
 * `null`. `completed_by_user` exponeras MEDVETET inte — attributionen utåt
 * är kontot, varvet och inte den anställde (samma val som ItemResource gör i
 * issue 13a § Beslut 6). Kolumnen finns ändå, för revisionsloggen i M6.
 *
 * **`completion_note` bär itemlänkar** (M134 · issue 650 ·
 * [[ADR-0120 Länkar mellan items i fler fält]] § 4): texten är orörd och
 * kartan `item_links` följer bredvid den, ULID → relativ adress för de
 * länkade items läsaren får öppna. Uppslaget är
 * App\Actions\Item\ResolveItemLinks, samma åtkomstprövning som anteckningens
 * ritning. Kartan är alltid närvarande och tom när kommentaren saknar
 * länkar.
 *
 * @mixin ScheduleOccurrence
 */
class ScheduleOccurrenceResource extends JsonResource
{
    /**
     * Förladdar länkkartan för hela samlingen (M134 · issue 650 ·
     * [[ADR-0120 Länkar mellan items i fler fält]] § 4): historiken slår upp
     * alla ULID:er i EN fråga, och varje rads `item_links` kostar sedan noll.
     * Utan den hade listningen gjort en fråga per förekomst med en egen länk,
     * och påståendet att den kostar ett konstant antal frågor hade inte
     * längre stämt.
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
     * @param  iterable<int, mixed>  $occurrences
     */
    public static function preloadItemLinks(iterable $occurrences): void
    {
        $texts = [];

        foreach ($occurrences as $occurrence) {
            if ($occurrence instanceof ScheduleOccurrence && is_string($occurrence->completion_note)) {
                $texts[] = $occurrence->completion_note;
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
            'visible_from' => $this->visible_from?->toDateString(),
            'due_at' => $this->due_at?->toDateString(),
            'status' => $this->status,
            'gtd_list' => $this->gtd_list,
            'overdue' => $this->resource->isActive()
                && $this->due_at !== null
                && $this->due_at->lessThan($this->today($request)),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'completed_by_account' => $this->completedByAccount === null
                ? null
                : [
                    'ulid' => $this->completedByAccount->ulid,
                    'name' => $this->completedByAccount->name,
                ],
            'completion_note' => $this->completion_note,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
            // Kartan hör till kommentaren: texten är orörd och `item_links`
            // säger vilka av dess länkade items läsaren får öppna
            // (ADR-0120 § 4).
            'item_links' => $this->itemLinks(),
        ];
    }

    /**
     * Länkkartan för kommentaren (M134 · issue 650 · [[ADR-0120 Länkar mellan
     * items i fler fält]] § 4). Utan inloggad läsare — en resurs som löses upp
     * utanför en request — blir kartan tom.
     *
     * @return array<string, string> ULID → relativ adress
     */
    private function itemLinks(): array
    {
        return app(ResolveItemLinks::class)->resolve(
            self::reader(),
            (string) $this->completion_note,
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

    /**
     * Användarens kalenderdatum, eller appens när ingen är inloggad.
     *
     * `overdue` är per definition "före ANVÄNDARENS idag" (issue 135): servern
     * är i UTC, och mellan midnatt och klockan två svensk tid är det ännu i går
     * där. Anropet går via `User::today()`, som bygger om datumet till appens
     * tidszon så att jämförelsen mot DATE-kolumnen blir en datumjämförelse och
     * inte en ögonblicksjämförelse.
     *
     * Utan användare — en resurs som löses upp utanför en autentiserad request
     * — gäller appens tidszon. Det är samma svar som före issue 135.
     */
    private function today(Request $request): Carbon
    {
        $user = $request->user();

        return $user instanceof User ? $user->today() : Carbon::today();
    }
}
