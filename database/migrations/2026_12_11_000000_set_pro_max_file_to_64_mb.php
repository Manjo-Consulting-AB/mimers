<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Issue #2303 · Pro och Pro+ visar 100 MB som största fil. Se
 * [[Planer och kvoter]] § plan, [[ADR-0086 Pro, Pro+ och grundarpris]] och
 * [[Pipeline]] § Uppladdningsgränser.
 *
 * `2026_09_03_030000_create_plan_table.php` satte först 100 MB och rättades
 * sedan i samma migration (PR #160), så databaser som redan var migrerade
 * behöll 100 MB. `2026_11_17_000000_add_pro_plus_and_founder_plans.php`
 * kopierade sedan `pro`-radens `limits` till de tre nya planerna och ärvde
 * felet. Bara `max_file_bytes` skrivs om; övriga nycklar i `limits` och
 * priserna står kvar. Saknas en rad hoppas den över.
 */
return new class extends Migration
{
    private const MB = 1024 * 1024;

    private const CODES = ['pro', 'pro_plus', 'pro_founder', 'pro_plus_founder'];

    public function up(): void
    {
        foreach (self::CODES as $code) {
            $plan = DB::table('plan')->where('code', $code)->first();

            if ($plan === null) {
                continue;
            }

            $limits = json_decode($plan->limits, true, flags: JSON_THROW_ON_ERROR);
            $limits['max_file_bytes'] = 64 * self::MB;

            DB::table('plan')->where('code', $code)->update([
                'limits' => json_encode($limits, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // 100 MB var ett fel, inte ett tillstånd att återställa. Migrationer
        // rullas aldrig tillbaka i produktion (AGENTS.md § Databaskonventioner).
    }
};
