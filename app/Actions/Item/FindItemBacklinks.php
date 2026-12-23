<?php

namespace App\Actions\Item;

use App\Models\Item;
use App\Models\User;
use App\Support\Sort\NameOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Itemen som länkar hit — M167 · issue 2486 · [[ADR-0127 Anteckningens
 * verktyg]] § 5.
 *
 * **Ingen egen åtkomst.** Urvalet går genom
 * SearchAccessibleItems::query() med tomt sökord, så åtkomstvillkoret är
 * sökningens, ord för ord: annat konto, grant på vissa items och
 * tvåfaktorskrav faller ut där. Här läggs bara länkvillkoren till i
 * `$refine`. Svaret bär ingen totalsumma: `more` är sant när en 21:a rad
 * fanns, aldrig ett antal ett obehörigt item kunnat påverka.
 */
class FindItemBacklinks
{
    public const LIMIT = 20;

    public function __construct(private readonly SearchAccessibleItems $search) {}

    /**
     * @return array{items: list<array{ulid: string, name: string, container: array{ulid: string, name: string}}>, more: bool}
     */
    public function handle(Item $target, User $reader): array
    {
        $ulid = $target->ulid;

        $needles = [];

        foreach (['item.notes', 'item.description'] as $column) {
            $needles[] = [$column, '%item:'.Item::escapeLike($ulid).'%'];
            $needles[] = [$column, '%/items/'.Item::escapeLike($ulid).'%'];
        }

        $rows = $this->search
            ->query($reader, '', refine: function (Builder $query) use ($target, $needles, $reader): void {
                $query->where('item.id', '<>', $target->id)
                    ->where(function (Builder $query) use ($needles): void {
                        foreach ($needles as [$column, $like]) {
                            $query->orWhereRaw($column." LIKE ? ESCAPE '!'", [$like]);
                        }
                    })
                    ->tap(fn (Builder $query) => NameOrder::orderBy($query, $reader, 'item.name'))
                    ->orderBy('item.id')
                    ->limit(self::LIMIT + 1);
            })
            ->with('container:id,ulid,name')
            ->get();

        return [
            'items' => $rows->take(self::LIMIT)->map(fn (Item $item): array => [
                'ulid' => $item->ulid,
                'name' => $item->name,
                'container' => [
                    'ulid' => $item->container->ulid,
                    'name' => $item->container->name,
                ],
            ])->values()->all(),
            'more' => $rows->count() > self::LIMIT,
        ];
    }
}
