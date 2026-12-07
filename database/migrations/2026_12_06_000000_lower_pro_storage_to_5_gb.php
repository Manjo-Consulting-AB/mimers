<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Issue #2120 (M129) · Pro får 5 GB. Se [[ADR-0086 Pro, Pro+ och grundarpris]]
 * § Tillägg 2026-12-06.
 *
 * Bara `storage_bytes` skrivs om på `pro` och `pro_founder`; övriga nycklar i
 * `limits` och priserna står kvar. Inga konton flyttas och inga bilagor rörs.
 * Saknas en rad hoppas den över.
 */
return new class extends Migration
{
    private const GB = 1024 * 1024 * 1024;

    private const CODES = ['pro', 'pro_founder'];

    public function up(): void
    {
        $this->setStorage(5 * self::GB);
    }

    public function down(): void
    {
        $this->setStorage(10 * self::GB);
    }

    private function setStorage(int $bytes): void
    {
        foreach (self::CODES as $code) {
            $plan = DB::table('plan')->where('code', $code)->first();

            if ($plan === null) {
                continue;
            }

            $limits = json_decode($plan->limits, true, flags: JSON_THROW_ON_ERROR);
            $limits['storage_bytes'] = $bytes;

            DB::table('plan')->where('code', $code)->update([
                'limits' => json_encode($limits, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        }
    }
};
