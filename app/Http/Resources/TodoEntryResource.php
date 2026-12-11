<?php

namespace App\Http\Resources;

use App\Models\ScheduleOccurrence;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * En post i todo-listan, se issue 24 § Beslut 5. Beskriver en förekomst med
 * hela kontexten — schemat, itemet och containern — för utan `item` och
 * `container` är "Byt impeller" i en lista över fyra containers obrukbart (samma
 * resonemang som `context` i issue 20a § Beslut 4). Varje nyckel är ALLTID
 * närvarande: en förekomst har alltid ett schema, och en rad i listan har per
 * definition ett levande schema, item och container (Beslut 3) — objekten
 * nedan är därför aldrig null.
 *
 * Inga löpnummer: varken förekomstens, schemats, itemets eller containerns
 * `id` exponeras (Beslut 5).
 *
 * `status` och `gtd_list` följer med raden (ADR-0052 § 1, issue 232
 * § Beslut 4) — ett läsfält här, skrivningen kommer i issue 238. `gtd_list`
 * står direkt efter `status`, för de två svarar på olika frågor om samma rad.
 *
 * `overdue` är INTE en kolumn utan en BERÄKNAD boolean: AKTIV (`open` eller
 * `in_progress`) `AND due_at < idag` (dokumentet § schedule_occurrence, 22a
 * § Beslut 2), där idag
 * är ANVÄNDARENS datum och inte serverns (issue 135, se `today()`). Ett lagrat
 * tillstånd som klockan ändrar kräver ett jobb som förr eller senare missar en
 * körning — därför beräknas det per rad vid läsning.
 *
 * `upcoming` är `overdue`s spegelbild och beräknas på samma sätt: aktiv `AND
 * due_at > idag`, samma `today()` (issue 133). De två är varandras
 * komplement men möts inte — en rad som förfaller i dag är varken eller. Vyn
 * jämför inga datum själv (issue 64 § Beslut 3); den ritar den prick servern
 * pekar ut, och färgen är aldrig den enda bäraren av den. En förekomst utan
 * datum är varken försenad eller kommande (ADR-0052 § 3): båda är false, och
 * raden hör till gruppen *No date* — som issue 234 ger den.
 *
 * `visible_from` och `due_at` är DATE-kolumner och serialiseras med
 * `toDateString()` ("2027-05-05"), aldrig `toIso8601String()` — ett
 * förfallodatum har ingen tidszon (Beslut 5). Båda är nullbara sedan
 * ADR-0052 § 3 och svarar `null` för en uppgift utan datum.
 *
 * @mixin ScheduleOccurrence
 */
class TodoEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'due_at' => $this->due_at?->toDateString(),
            'visible_from' => $this->visible_from?->toDateString(),
            'status' => $this->status,
            'gtd_list' => $this->gtd_list,
            // Den ansvarige som `{ulid, name}` eller `null`
            // ([[ADR-0123 Ansvarig för en uppgift]] § 10). Ansvarig sitter på
            // schemat (§ 2), så raden läser den genom relationen — laddad i
            // förväg av listningarna. Aldrig e-postadressen.
            'assignee' => $this->schedule->assignee === null ? null : [
                'ulid' => $this->schedule->assignee->ulid,
                'name' => $this->schedule->assignee->name,
            ],
            'overdue' => $this->resource->isActive()
                && $this->due_at !== null
                && $this->due_at->lessThan($this->today($request)),
            'upcoming' => $this->resource->isActive()
                && $this->due_at !== null
                && $this->due_at->greaterThan($this->today($request)),
            'schedule' => [
                'ulid' => $this->schedule->ulid,
                'title' => $this->schedule->title,
            ],
            'item' => [
                'ulid' => $this->schedule->item->ulid,
                'name' => $this->schedule->item->name,
            ],
            'container' => [
                'ulid' => $this->schedule->item->container->ulid,
                'name' => $this->schedule->item->container->name,
            ],
        ];
    }

    /**
     * Användarens kalenderdatum, eller appens när ingen är inloggad.
     *
     * Både `overdue` och `upcoming` räknas mot ANVÄNDARENS idag (issue 135) —
     * det ena före, det andra efter. Servern är i UTC, och mellan midnatt och
     * klockan två svensk tid är det ännu i går där. Anropet går via
     * `User::today()`, som bygger om datumet till appens tidszon så att
     * jämförelsen mot DATE-kolumnen blir en datumjämförelse och inte en
     * ögonblicksjämförelse.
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
