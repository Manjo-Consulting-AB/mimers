<?php

namespace App\Actions\User;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ersätter personens alla rader i `overview_tile` i en transaktion, och
 * återställer genom att radera dem. Listan är redan validerad av
 * App\Http\Requests\UpdateOverviewLayoutRequest
 * ([[ADR-0126 Översiktens fria rutnät]] § 11).
 */
class SaveOverviewLayout
{
    /**
     * @param  list<array{key: string, x: int, y: int, w: int, h: int, hidden: bool}>  $tiles
     */
    public function handle(User $user, array $tiles): void
    {
        DB::transaction(function () use ($user, $tiles): void {
            DB::table('overview_tile')->where('user_id', $user->id)->delete();

            $now = now();
            $rows = [];

            foreach ($tiles as $tile) {
                $rows[] = [
                    'user_id' => $user->id,
                    'panel_key' => $tile['key'],
                    'x' => $tile['x'],
                    'y' => $tile['y'],
                    'w' => $tile['w'],
                    'h' => $tile['h'],
                    'hidden' => $tile['hidden'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('overview_tile')->insert($rows);
        });
    }

    public function reset(User $user): void
    {
        DB::table('overview_tile')->where('user_id', $user->id)->delete();
    }
}
