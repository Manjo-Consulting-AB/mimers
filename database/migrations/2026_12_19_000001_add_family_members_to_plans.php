<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Issue #2557 (M177) · Pro+ Familj. Se [[ADR-0128 Pro+ Familj]] och
 * [[Planer och kvoter]] § family_member.
 *
 * `limits` läses som JSON och bara den nya nyckeln skrivs om; övriga nycklar
 * och priserna står kvar. `family_members` är antalet personer som får bjudas
 * in utöver betalaren: 4 på Pro+, 0 på övriga planer. B2B-raderna (broker,
 * yard, charter) rörs inte. Saknas en rad hoppas den över.
 */
return new class extends Migration
{
    /**
     * Gränsen per planrad.
     *
     * @var array<string, int>
     */
    private const PLANS = [
        'free' => 0,
        'pro' => 0,
        'pro_founder' => 0,
        'pro_plus' => 4,
        'pro_plus_founder' => 4,
    ];

    public function up(): void
    {
        foreach (self::PLANS as $code => $familyMembers) {
            $this->updatePlan($code, static function (array $limits) use ($familyMembers): array {
                $limits['family_members'] = $familyMembers;

                return $limits;
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::PLANS) as $code) {
            $this->updatePlan($code, static function (array $limits): array {
                unset($limits['family_members']);

                return $limits;
            });
        }
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    private function updatePlan(string $code, callable $change): void
    {
        $plan = DB::table('plan')->where('code', $code)->first();

        if ($plan === null) {
            return;
        }

        $limits = json_decode($plan->limits, true, flags: JSON_THROW_ON_ERROR);

        DB::table('plan')->where('code', $code)->update([
            'limits' => json_encode($change($limits), JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
    }
};
