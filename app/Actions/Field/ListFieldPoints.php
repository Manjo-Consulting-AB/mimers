<?php

namespace App\Actions\Field;

use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\User;
use App\Support\Mcp\Cursor;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Läser en serie i tidsordning, se [[ADR-0115 Seriefält]] § 4, 5 och 9 och
 * issue 618.
 *
 * **Ordningen är `recorded_at`, aldrig `id` eller `created_at`.** Från och
 * till tolkas som tidpunkterna i App\Actions\Field\FieldPointTime — ett
 * datum utan klockslag är användarens midnatt, samma regel som vid
 * skrivning.
 *
 * **Högst 1 000 värden per svar.** Markören är den sista radens tidpunkt,
 * ogenomskinlig för klienten; nästa sida börjar efter den. En trasig markör
 * är ett valideringsfel, inte en tom sida (App\Support\Mcp\Cursor).
 */
class ListFieldPoints
{
    public const LIMIT = 1000;

    /**
     * @return array{points: Collection<int, ItemFieldPoint>, next_cursor: string|null}
     */
    public function handle(
        Item $item,
        ItemField $field,
        User $viewer,
        mixed $from = null,
        mixed $to = null,
        ?string $cursor = null,
    ): array {
        $query = ItemFieldPoint::query()
            ->where('item_id', $item->id)
            ->where('item_field_id', $field->id)
            ->orderBy('recorded_at')
            ->orderBy('id');

        $fromAt = FieldPointTime::parseFilter($from, $viewer);
        $toAt = FieldPointTime::parseFilter($to, $viewer);

        if ($fromAt !== null) {
            $query->where('recorded_at', '>=', $fromAt);
        }

        if ($toAt !== null) {
            $query->where('recorded_at', '<=', $toAt);
        }

        $after = Cursor::decode($cursor);

        if ($after !== null) {
            $query->where('recorded_at', '>', Carbon::createFromTimestamp($after[0], 'UTC'));
        }

        $rows = $query->limit(self::LIMIT + 1)->get();
        $more = $rows->count() > self::LIMIT;
        $points = $rows->take(self::LIMIT)->values();

        $next = $more && $points->isNotEmpty()
            ? Cursor::encode([$points->last()->recorded_at->getTimestamp()])
            : null;

        return ['points' => $points, 'next_cursor' => $next];
    }
}
