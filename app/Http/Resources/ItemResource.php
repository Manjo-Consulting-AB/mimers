<?php

namespace App\Http\Resources;

use App\Actions\Item\ResolveItemLinks;
use App\Models\Item;
use App\Models\Tag;
use App\Models\User;
use App\Support\Field\ItemFieldValues;
use App\Support\Sort\NameOrder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The resource format for item, see issue 13a § Beslut 8 — becomes the
 * precedent for M2–M8. No sequential numbers, neither the item's own nor
 * any foreign key's: no `id`, `container_id`, `category_id`,
 * `created_by_user_id` or `created_by_account_id`. No `container` key —
 * the route already carries it. `category` is the category's ULID or
 * null, `created_by_account` is the account's ULID.
 *
 * Every nullable field is ALWAYS present as null, never omitted — a
 * client that must distinguish "missing" from "empty" should not have to
 * handle two cases.
 *
 * `notes` (issue 96) is a column on the item and belongs here, unlike issue
 * 93's cover image: `/api` reads and writes it exactly like `description`,
 * and a new column the resource says nothing about is half a column. The
 * cover, by contrast, is a derived presentation choice and lives beside the
 * resource. The two are separate fields and neither is derived from the
 * other — `description` says what the item IS, `notes` what the user KNOWS
 * about it.
 *
 * `created_by_user` is deliberately NOT exposed in this issue — the
 * creator's identity is a presentation question tied to the audit log
 * (issue 40) and the participant list's identity rules. `created_by_account`
 * is pure account data already visible in the participant list, see
 * § Beslut 8.
 *
 * `created_by_account` är `null` sedan issue 142, när kontot posten
 * tillskrevs har raderats och kolumnen nollställts ([[ADR-0045 Radering av
 * konto och person]] § Beslut 2). Nyckeln står kvar med sitt `null`, som
 * varje annan nullbar nyckel här: klienten ska aldrig behöva skilja
 * "saknas" från "tomt". Resursen hittar inget namn åt den — den som vill
 * visa *Removed account* formulerar det själv.
 *
 * Dates: `created_at`/`updated_at` are timestamps and keep
 * `toIso8601String()`, like ContainerResource.
 *
 * Sedan issue 420 ([[ADR-0089 Egna fält på items]] § Riktning 5) finns inte
 * `manufacturer`, `model`, `serial_number`, `purchased_at`, `warranty_until`
 * eller `position_note` som egna nycklar: de är containerns fält och står i
 * `fields` med sin rubrik, typ och sitt värde, som varje annat fält. Kolumnerna
 * på tabellen rörs inte förrän issue 425.
 *
 * `category` and `createdByAccount` are read through the relations, so
 * the controller must load them (index: `->with([...])`, show/update:
 * `loadMissing([...])`, store: `setRelation(...)`) — otherwise the list
 * becomes N+1, see App\Http\Controllers\Api\ItemController.
 *
 * `icon` and `icon_color` (issue 301 · [[ADR-0060 Itemets ikon]] § 7) are
 * itemets egna kolumner och står här som varje annan nullbar nyckel — alltid
 * med, även som `null`. Servern har redan validerat formatet och paletten;
 * resursen skickar vidare det som står i kolumnen.
 *
 * `tags` (issue 13b § Beslut 8) is always present — `[]` for an item with
 * no tags, never omitted, same rule as the nullable fields above. Each
 * entry is built INLINE here rather than reusing TagResource: that class
 * carries `created_at`/`updated_at`, which is noise inside an item, and
 * the frontend paints the tag with `name` and `color` only. Sorting by
 * name happens here so the controller's eager load stays a plain
 * `with('tags')` — the order is a presentation concern. The entries never
 * carry a sequential number.
 *
 * @mixin Item
 */
class ItemResource extends JsonResource
{
    /**
     * Laddar fältens relationer för HELA samlingen i ett fast antal frågor:
     * containern och dess fält, itemets egna fält och dess värden. Utan den
     * här raden hade `fields` blivit en lazy-load per item — sökningens och
     * översiktens frågeantal växer då med antalet träffar, och de proven
     * mäter just att det inte gör det (issue 15b, issue 285).
     *
     * Länkarna i fältens text och itemets beskrivning förladdas också för
     * hela samlingen (M134 · issue 648 och 649 · [[ADR-0120 Länkar mellan
     * items i fler fält]] § 4): en lista med många rader slår upp alla
     * ULID:er i EN fråga, och varje rads `item_links` kostar sedan noll
     * frågor (se `itemLinks()`).
     *
     * @param  mixed  $resource
     * @return AnonymousResourceCollection
     */
    public static function collection($resource)
    {
        if ($resource instanceof EloquentCollection) {
            $resource->loadMissing([
                'container.fields',
                // Ett seriefält visar sitt senaste värde ([[ADR-0115
                // Seriefält]] § 10): `latestFieldPoints` ger EN rad per fält
                // i EN fråga för hela listan, aldrig en fråga per item.
                'latestFieldPoints',
                'ownFields',
                'fieldValues',
            ]);

            self::preloadItemLinks($resource);
        }

        return parent::collection($resource);
    }

    /**
     * Förladdar länkkartan för fältens text och itemets beskrivning i HELA
     * samlingen (M134 · issue 648 och 649 · [[ADR-0120 Länkar mellan items i
     * fler fält]] § 4): en sida med många rader slår upp alla ULID:er i EN
     * fråga, och varje rads `item_links` kostar sedan noll frågor (se
     * `itemLinks()`).
     *
     * Regeln för vilka fält som kan bära en länk — typen `text` och
     * `description` — står här och på inget annat ställe. `collection()`
     * anropar metoden efter sin `loadMissing`; en sida som bygger sina rader
     * själv, som `/search`, gör samma anrop en gång efter sin egen eager load.
     *
     * @param  iterable<int, mixed>  $items
     */
    public static function preloadItemLinks(iterable $items): void
    {
        $values = app(ItemFieldValues::class);
        $texts = [];

        foreach ($items as $item) {
            if (! $item instanceof Item) {
                continue;
            }

            if (is_string($item->description)) {
                $texts[] = $item->description;
            }

            foreach ($values->forItem($item) as $field) {
                if ($field['type'] === 'text' && is_string($field['value'])) {
                    $texts[] = $field['value'];
                }
            }
        }

        app(ResolveItemLinks::class)->preload(self::reader(), $texts);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fields = $this->fields();

        return [
            'ulid' => $this->ulid,
            'name' => $this->name,
            'description' => $this->description,
            'notes' => $this->notes,
            'icon' => $this->icon,
            'icon_color' => $this->icon_color,
            'category' => $this->category?->ulid,
            'created_by_account' => $this->createdByAccount?->ulid,
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
            'tags' => NameOrder::sortBy($this->tags, $request->user(), 'name')
                ->values()
                ->map(fn (Tag $tag): array => [
                    'ulid' => $tag->ulid,
                    'name' => $tag->name,
                    'color' => $tag->color,
                ]),
            'fields' => $fields,
            // Kartan hör till ITEMET, inte till varje fält (ADR-0120 § 4):
            // textfälten och beskrivningen delar en karta, ULID → relativ
            // adress för de items läsaren får öppna. Värdet i `fields` och
            // `description` är orörd text.
            'item_links' => $this->itemLinks($request, $fields),
        ];
    }

    /**
     * Länkkartan för itemets beskrivning och fältens text (M134 · issue 648
     * och 649 · [[ADR-0120 Länkar mellan items i fler fält]] § 4).
     *
     * Beskrivningen är vanlig text sedan issue 649, och bara typen `text`
     * bland fälten kan bära en länk; tal, datum, ja/nej och serier har
     * aldrig en. Uppslaget är App\Actions\Item\ResolveItemLinks, samma
     * åtkomstprövning som anteckningens ritning — klienten får aldrig en
     * adress till ett item läsaren inte får öppna.
     *
     * @param  list<array{id: string, label: string, type: string, scope: string, value: string|bool|array{at: string, value: string}|null}>  $fields
     * @return array<string, string> ULID → relativ adress
     */
    private function itemLinks(Request $request, array $fields): array
    {
        $texts = [];

        if (is_string($this->description)) {
            $texts[] = $this->description;
        }

        foreach ($fields as $field) {
            if ($field['type'] === 'text' && is_string($field['value'])) {
                $texts[] = $field['value'];
            }
        }

        return app(ResolveItemLinks::class)->resolve(
            $request->user() instanceof User ? $request->user() : null,
            ...$texts,
        );
    }

    /**
     * Läsaren som förladdningen i `collection()` gäller. Resursen kan köras
     * utan en inloggad användare (API utan token, MCP), och då finns ingen
     * karta att förladda.
     */
    private static function reader(): ?User
    {
        $user = request()->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * Itemets fält med värden, containerns först i `position`-ordning och
     * sedan itemets egna ([[ADR-0089 Egna fält på items]] § Riktning 9 och
     * issue 418).
     *
     * Formen och värdeformatet bor i App\Support\Field\ItemFieldValues sedan
     * issue 574: kartans förhandsvisning visar samma fält, och två
     * formuleringar av samma rad hade glidit isär ([[ADR-0110 Kartans
     * förhandsvisning]] § 4).
     *
     * @return list<array{id: string, label: string, type: string, scope: string, value: string|bool|array{at: string, value: string}|null}>
     */
    private function fields(): array
    {
        /** @var Item $item */
        $item = $this->resource;

        return app(ItemFieldValues::class)->forItem($item);
    }
}
