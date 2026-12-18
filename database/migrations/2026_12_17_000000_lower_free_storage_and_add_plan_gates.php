<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Issue #2517 (M171) · Free får 500 MB och planerna får tre nya gränser. Se
 * [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-17.
 *
 * `limits` läses som JSON och bara de namngivna nycklarna skrivs om; övriga
 * nycklar och priserna står kvar. Inga konton flyttas och inga bilagor rörs.
 * B2B-raderna (broker, yard, charter) rörs inte. Saknas en rad hoppas den över.
 */
return new class extends Migration
{
    private const GB = 1024 * 1024 * 1024;

    private const FREE_STORAGE = 500 * 1024 * 1024;

    /**
     * Gränserna per rad: storage_bytes (null = oförändrat) och de tre nya
     * nycklarna.
     *
     * @var array<string, array{storage_bytes: int|null, versioning_max_versions: int, mcp_rate_factor: int, priority_support: bool}>
     */
    private const PLANS = [
        'free' => [
            'storage_bytes' => self::FREE_STORAGE,
            'versioning_max_versions' => 3,
            'mcp_rate_factor' => 0,
            'priority_support' => false,
        ],
        'pro' => [
            'storage_bytes' => null,
            'versioning_max_versions' => 10,
            'mcp_rate_factor' => 1,
            'priority_support' => false,
        ],
        'pro_founder' => [
            'storage_bytes' => null,
            'versioning_max_versions' => 10,
            'mcp_rate_factor' => 1,
            'priority_support' => false,
        ],
        'pro_plus' => [
            'storage_bytes' => null,
            'versioning_max_versions' => 20,
            'mcp_rate_factor' => 2,
            'priority_support' => true,
        ],
        'pro_plus_founder' => [
            'storage_bytes' => null,
            'versioning_max_versions' => 20,
            'mcp_rate_factor' => 2,
            'priority_support' => true,
        ],
    ];

    public function up(): void
    {
        foreach (self::PLANS as $code => $values) {
            $this->updatePlan($code, static function (array $limits) use ($values): array {
                if ($values['storage_bytes'] !== null) {
                    $limits['storage_bytes'] = $values['storage_bytes'];
                }

                $limits['versioning_max_versions'] = $values['versioning_max_versions'];
                $limits['mcp_rate_factor'] = $values['mcp_rate_factor'];
                $limits['priority_support'] = $values['priority_support'];

                return $limits;
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::PLANS) as $code) {
            $this->updatePlan($code, static function (array $limits) use ($code): array {
                if ($code === 'free') {
                    $limits['storage_bytes'] = self::GB;
                }

                unset(
                    $limits['versioning_max_versions'],
                    $limits['mcp_rate_factor'],
                    $limits['priority_support'],
                );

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
