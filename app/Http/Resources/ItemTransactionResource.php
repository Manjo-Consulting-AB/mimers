<?php

namespace App\Http\Resources;

use App\Actions\Item\ResolveItemLinks;
use App\Models\Attachment;
use App\Models\ItemTransaction;
use App\Models\Tag;
use App\Models\User;
use App\Support\Sort\NameOrder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Svarets form för en kostnadsrad, se issue 45a § Beslut 13. Varje nyckel är
 * ALLTID närvarande, även när värdet är `null` (supplier). Inga löpnummer:
 * varken radens egen `id` eller `item_id`/`container_id`. Ingen `item`-nyckel
 * — rutten är nästlad under itemet, så klienten vet redan vilket det är.
 *
 * `amount` är HELTALET i minsta enhet, aldrig en formaterad sträng och aldrig
 * ett flyttal — avrundning sker först vid presentation ([[ADR-0016
 * Kostnadsregistrering]] § Konsekvenser), och den här ytan är inte
 * presentation. `incurred_on` är en DATE-kolumn och serialiseras med
 * `toDateString()` ("2026-04-12"), aldrig `toIso8601String()` — en kostnads
 * dag har ingen tidszon, samma regel som `purchased_at` (issue 13a § Beslut
 * 5). `created_at`/`updated_at` är tidsstämplar och serialiseras som resten
 * av API:et.
 *
 * `created_by_account` är kontots ULID, som i ItemResource — vilket KONTO
 * posten tillskrivs är hela poängen med kolumnen ("varvet, inte den
 * anställde"). Relationen ska vara förladdad (index: `->with(...)`, övriga:
 * `load(...)`) — annars blir listan N+1 (§ Beslut 14).
 *
 * `created_by_account` är `null` sedan issue 142, när kontot raderats och
 * kolumnen nollställts ([[ADR-0045 Radering av konto och person]]
 * § Beslut 2) — samma regel som ItemResource: nyckeln står kvar med sitt
 * `null`, och resursen hittar inget namn.
 *
 * `attachments` är transaktionens bilagor (issue 571 · [[ADR-0109 Bilagor på
 * transaktioner]] § Riktning 10): de levande bilagorna med `ulid`,
 * `filename` och `kind`, sorterade på filnamn. Nyckeln är `whenLoaded` och
 * inte alltid närvarande, eftersom resursen delas med `/costs`, som enligt
 * samma riktning inte får något av det här. Varje väg i
 * Api\TransactionController laddar relationen i förväg, så listningen gör
 * ett konstant antal frågor.
 *
 * `tags` är transaktionens levande taggar ([[ADR-0124 Taggar på
 * transaktioner]] § 8): `ulid`, `name` och `color`, sorterade på namn, samma
 * form som ItemResources `tags`. `whenLoaded` av samma skäl som
 * `attachments`. MCP-verktygen bygger sina svar med `tagList()`.
 *
 * **`description` bär itemlänkar** (M134 · issue 651 · [[ADR-0120 Länkar
 * mellan items i fler fält]] § 4): texten är orörd och kartan `item_links`
 * följer bredvid den, ULID → relativ adress för de länkade items läsaren får
 * öppna. Uppslaget är App\Actions\Item\ResolveItemLinks, samma
 * åtkomstprövning som anteckningens ritning — klienten får aldrig en adress
 * till ett item hon inte når. Kartan är alltid närvarande och tom när texten
 * saknar länkar.
 *
 * @mixin ItemTransaction
 */
class ItemTransactionResource extends JsonResource
{
    /**
     * Förladdar länkkartan för hela samlingen (M134 · issue 651 ·
     * [[ADR-0120 Länkar mellan items i fler fält]] § 4): en lista med många
     * rader slår upp alla ULID:er i EN fråga, och varje rads `item_links`
     * kostar sedan noll. Utan den hade listningen gjort en fråga per rad med
     * en egen länk.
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
     * @param  iterable<int, mixed>  $transactions
     */
    public static function preloadItemLinks(iterable $transactions): void
    {
        $texts = [];

        foreach ($transactions as $transaction) {
            if ($transaction instanceof ItemTransaction && is_string($transaction->description)) {
                $texts[] = $transaction->description;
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
            'incurred_on' => $this->incurred_on->toDateString(),
            'kind' => $this->kind,
            'amount' => $this->amount,
            'quantity' => $this->quantity,
            'currency' => $this->currency,
            'description' => $this->description,
            // Kartan hör till texten och inte till ett fält till (ADR-0120
            // § 4).
            'item_links' => $this->itemLinks(),
            'counterparty' => $this->counterparty,
            // Aliaset under avvecklingstiden, samma värde som `counterparty`
            // (ADR-0102; tas bort efter 90 dagar, ADR-0087 § Riktning 15).
            'supplier' => $this->counterparty,
            'created_by_account' => $this->createdByAccount?->ulid,
            'attachments' => $this->whenLoaded('attachments', fn (): array => NameOrder::sortBy($this->attachments, $request->user(), 'filename')
                ->map(fn (Attachment $attachment): array => [
                    'ulid' => $attachment->ulid,
                    'filename' => $attachment->filename,
                    'kind' => $attachment->kind,
                ])
                ->values()
                ->all()),
            'tags' => $this->whenLoaded('tags', fn (): array => self::tagList($this->tags, $request->user())),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }

    /**
     * Taggarna i svarets form, sorterade på namn (ADR-0124 § 8).
     *
     * @param  Collection<int, Tag>  $tags  Relationen har redan sållat bort
     *                                      papperskorgen.
     * @return list<array{ulid: string, name: string, color: string|null}>
     */
    public static function tagList(Collection $tags, ?User $viewer = null): array
    {
        return NameOrder::sortBy($tags, $viewer, 'name')
            ->values()
            ->map(static fn (Tag $tag): array => [
                'ulid' => $tag->ulid,
                'name' => $tag->name,
                'color' => $tag->color,
            ])
            ->all();
    }

    /**
     * Länkkartan för transaktionens beskrivning (M134 · issue 651 ·
     * [[ADR-0120 Länkar mellan items i fler fält]] § 4). Utan inloggad läsare
     * — en resurs som löses upp utanför en request — blir kartan tom.
     *
     * @return array<string, string> ULID → relativ adress
     */
    private function itemLinks(): array
    {
        return app(ResolveItemLinks::class)->resolve(
            self::reader(),
            (string) $this->description,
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
