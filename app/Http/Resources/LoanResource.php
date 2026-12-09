<?php

namespace App\Http\Resources;

use App\Actions\Item\ResolveItemLinks;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Svarets form för ett lån, se issue 76 § Beslut 10. Varje nyckel är ALLTID
 * närvarande, även när värdet är `null` — samma regel som ScheduleResource.
 * Inga löpnummer: varken lånets egen `id` eller `item_id`. Ingen `item`-
 * nyckel — rutten är nästlad under itemet, så klienten vet redan vilket det
 * är.
 *
 * `lent_at`/`due_at`/`returned_at` är DATE-kolumner och serialiseras med
 * `toDateString()` ("2026-09-07"), aldrig `toIso8601String()` — en
 * utlåningsdag har ingen tidszon (§ Beslut 1). `created_at`/`updated_at` är
 * tidsstämplar och serialiseras som resten av API:et.
 *
 * `is_open` är härlett (`returned_at === null`) så klienten slipper räkna ut
 * det själv (§ Beslut 10).
 *
 * **`note` bär itemlänkar** (M134 · issue 651 · [[ADR-0120 Länkar mellan
 * items i fler fält]] § 4): texten är orörd och kartan `item_links` följer
 * bredvid den, ULID → relativ adress för de länkade items läsaren får öppna.
 * Uppslaget är App\Actions\Item\ResolveItemLinks, samma åtkomstprövning som
 * anteckningens ritning. Kartan är alltid närvarande och tom när texten
 * saknar länkar.
 *
 * @mixin Loan
 */
class LoanResource extends JsonResource
{
    /**
     * Förladdar länkkartan för hela samlingen (M134 · issue 651 ·
     * [[ADR-0120 Länkar mellan items i fler fält]] § 4): en lista med många
     * rader slår upp alla ULID:er i EN fråga, och varje rads `item_links`
     * kostar sedan noll.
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
     * @param  iterable<int, mixed>  $loans
     */
    public static function preloadItemLinks(iterable $loans): void
    {
        $texts = [];

        foreach ($loans as $loan) {
            if ($loan instanceof Loan && is_string($loan->note)) {
                $texts[] = $loan->note;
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
            'borrower_name' => $this->borrower_name,
            'borrower_email' => $this->borrower_email,
            'lent_at' => $this->lent_at->toDateString(),
            'due_at' => $this->due_at?->toDateString(),
            'returned_at' => $this->returned_at?->toDateString(),
            'note' => $this->note,
            // Kartan hör till texten och inte till ett fält till (ADR-0120
            // § 4).
            'item_links' => $this->itemLinks(),
            'is_open' => $this->returned_at === null,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }

    /**
     * Länkkartan för lånets anteckning (M134 · issue 651 · [[ADR-0120 Länkar
     * mellan items i fler fält]] § 4). Utan inloggad läsare blir kartan tom.
     *
     * @return array<string, string> ULID → relativ adress
     */
    private function itemLinks(): array
    {
        return app(ResolveItemLinks::class)->resolve(
            self::reader(),
            (string) $this->note,
        );
    }

    /**
     * Läsaren som förladdningen i `collection()` gäller.
     */
    private static function reader(): ?User
    {
        $user = request()->user();

        return $user instanceof User ? $user : null;
    }
}
