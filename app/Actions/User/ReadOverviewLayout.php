<?php

namespace App\Actions\User;

use App\Models\OverviewTile;
use App\Models\User;
use App\Support\Frontend\OverviewPanels;

/**
 * Personens layout för översiktens fria rutnät, se
 * [[ADR-0126 Översiktens fria rutnät]] § 4 och 12. Utan rader gäller
 * förvalet. Annars sorteras raderna på `y` och `x`, okända nycklar hoppas
 * över och en känd nyckel utan rad läggs under den lägsta synliga panelen.
 * `min_w` och `min_h` kommer alltid ur panellistan, aldrig ur sparad data.
 */
class ReadOverviewLayout
{
    /**
     * @return list<array{key: string, x: int, y: int, w: int, h: int, min_w: int, min_h: int, hidden: bool}>
     */
    public function handle(User $user): array
    {
        $rows = OverviewTile::query()
            ->where('user_id', $user->id)
            ->orderBy('y')
            ->orderBy('x')
            ->get(['panel_key', 'x', 'y', 'w', 'h', 'hidden']);

        if ($rows->isEmpty()) {
            return array_map(
                fn (array $tile): array => $this->tile($tile['key'], $tile, false),
                OverviewPanels::defaultLayout(),
            );
        }

        $layout = [];
        $seen = [];
        $bottom = 0;

        foreach ($rows as $row) {
            if (! OverviewPanels::knowsTile($row->panel_key) || isset($seen[$row->panel_key])) {
                continue;
            }

            $seen[$row->panel_key] = true;
            $hidden = (bool) $row->getAttribute('hidden');
            $layout[] = $this->tile($row->panel_key, [
                'x' => (int) $row->x,
                'y' => (int) $row->y,
                'w' => (int) $row->w,
                'h' => (int) $row->h,
            ], $hidden);

            if (! $hidden) {
                $bottom = max($bottom, (int) $row->y + (int) $row->h);
            }
        }

        foreach (OverviewPanels::TILES as $key => $default) {
            if (isset($seen[$key])) {
                continue;
            }

            $layout[] = $this->tile($key, [
                'x' => 0,
                'y' => $bottom,
                'w' => $default['w'],
                'h' => $default['h'],
            ], false);

            $bottom += $default['h'];
        }

        return $layout;
    }

    /**
     * @param  array{x: int, y: int, w: int, h: int}  $place
     * @return array{key: string, x: int, y: int, w: int, h: int, min_w: int, min_h: int, hidden: bool}
     */
    private function tile(string $key, array $place, bool $hidden): array
    {
        return [
            'key' => $key,
            'x' => (int) $place['x'],
            'y' => (int) $place['y'],
            'w' => (int) $place['w'],
            'h' => (int) $place['h'],
            'min_w' => OverviewPanels::TILES[$key]['min_w'],
            'min_h' => OverviewPanels::TILES[$key]['min_h'],
            'hidden' => $hidden,
        ];
    }
}
