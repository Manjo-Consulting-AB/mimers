<?php

namespace App\Actions\OwnershipTransfer;

use App\Actions\Usage\AdjustUsage;
use App\Models\Account;
use App\Models\Category;
use App\Models\Container;
use App\Models\ItemField;
use App\Models\Tag;
use App\Support\Usage\MetadataSize;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Kopierar en containers levande kategoriträd, taggar och containerfält till en
 * annan — [[ADR-0125 Det säljaren behåller vid ägarbyte]] § 1 (issue 721 och
 * 722).
 *
 * **Fälten** är containerns egna definitioner (`item_id` NULL). Ett items egna
 * fält flyttar med itemet och kopieras inte, och värden kopieras aldrig.
 * `fields.max_per_container` prövas inte: kopian har lika många fält som
 * originalet.
 *
 * **Kategorierna läses som mallen läser dem**
 * (App\Actions\Template\SaveContainerTemplate::contentOf()): trädet byggs från
 * rötterna, så en kategori vars förälder ligger i papperskorgen följer inte med,
 * och inte heller dess ättlingar.
 *
 * **Raderna skrivs i klump**, en INSERT per trädnivå, en för taggarna och en för
 * fälten, så att antalet frågor inte växer med antalet rader. Därför går de inte genom
 * MetadataLedger::save() en och en. Vikten räknas med samma MetadataSize och
 * bokförs i ett anrop på betalaren. Ingen kvotprövning (ADR-0125 § 3): det är
 * köparen som accepterar.
 *
 * Förutsätter att anroparen redan står i en transaktion.
 */
final class CopyContainerStructure
{
    /**
     * @param  Account  $payer  Betalaren för kopiorna — den nya containerns ägare.
     * @return array{categories: array<int, int>, tags: array<int, int>, fields: array<int, int>} Gammalt id → nytt id.
     */
    public function handle(Container $from, Container $to, Account $payer): array
    {
        $bytes = 0;

        $categories = $this->copyCategories($from, $to, $payer, $bytes);
        $tags = $this->copyTags($from, $to, $payer, $bytes);
        $fields = $this->copyFields($from, $to, $payer, $bytes);

        if ($bytes > 0) {
            (new AdjustUsage)->handle($payer->id, metadataDelta: $bytes);
        }

        return ['categories' => $categories, 'tags' => $tags, 'fields' => $fields];
    }

    /**
     * En nivå i taget: föräldrarnas nya id behövs innan barnen kan skrivas.
     *
     * @return array<int, int>
     */
    private function copyCategories(Container $from, Container $to, Account $payer, int &$bytes): array
    {
        $byParent = Category::query()
            ->where('container_id', $from->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Category $category): int => (int) $category->parent_id);

        $map = [];
        $level = collect($byParent->get(0, []));

        while ($level->isNotEmpty()) {
            $map += $this->insert('category', $level, fn (Category $category): array => [
                'container_id' => $to->id,
                'parent_id' => $category->parent_id === null ? null : $map[(int) $category->parent_id],
                'name' => $category->name,
                'position' => $category->position,
                'billed_account_id' => $payer->id,
            ], $bytes);

            $level = $level->flatMap(fn (Category $category) => $byParent->get((int) $category->id, []));
        }

        return $map;
    }

    /**
     * @return array<int, int>
     */
    private function copyTags(Container $from, Container $to, Account $payer, int &$bytes): array
    {
        $tags = Tag::query()->where('container_id', $from->id)->orderBy('id')->get();

        return $this->insert('tag', $tags, fn (Tag $tag): array => [
            'container_id' => $to->id,
            'name' => $tag->name,
            'color' => $tag->color,
            'billed_account_id' => $payer->id,
        ], $bytes);
    }

    /**
     * Bara containerns levande fält: SoftDeletes utesluter papperskorgen.
     *
     * @return array<int, int>
     */
    private function copyFields(Container $from, Container $to, Account $payer, int &$bytes): array
    {
        $fields = ItemField::query()
            ->where('container_id', $from->id)
            ->whereNull('item_id')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        return $this->insert('item_field', $fields, fn (ItemField $field): array => [
            'container_id' => $to->id,
            'item_id' => null,
            'label' => $field->label,
            'type' => $field->type,
            'position' => $field->position,
            'billed_account_id' => $payer->id,
        ], $bytes);
    }

    /**
     * Skriver en kopia per källrad i en enda INSERT och hämtar de nya id:na i en
     * fråga, parade med källorna genom ULID:erna.
     *
     * @template TModel of Category|Tag|ItemField
     *
     * @param  Collection<int, TModel>  $sources
     * @param  callable(TModel): array<string, mixed>  $attributes
     * @return array<int, int> Källans id → kopians id.
     */
    private function insert(string $table, Collection $sources, callable $attributes, int &$bytes): array
    {
        if ($sources->isEmpty()) {
            return [];
        }

        $now = now();
        $rows = [];
        $sourceIds = [];

        foreach ($sources as $source) {
            $ulid = (string) Str::ulid();
            $row = $attributes($source) + ['ulid' => $ulid, 'created_at' => $now, 'updated_at' => $now];

            $rows[] = $row;
            $sourceIds[$ulid] = (int) $source->id;
            $bytes += MetadataSize::ofAttributes($table, $row);
        }

        DB::table($table)->insert($rows);

        $map = [];

        foreach (DB::table($table)->whereIn('ulid', array_keys($sourceIds))->pluck('id', 'ulid') as $ulid => $id) {
            $map[$sourceIds[$ulid]] = (int) $id;
        }

        return $map;
    }
}
