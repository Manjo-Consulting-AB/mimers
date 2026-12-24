<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * När nedgraderingen gick igenom hela förloppet (steg 5, EnforcesDowngrades).
 * Det nattliga jobbet för konton över Free:s utrymme läser det för att inte
 * frysa ett konto som redan gått igenom nedgraderingen — se
 * [[Planer och kvoter]] § Nedgradering. Ett senare abonnemang har ett senare
 * `current_period_end`, så ett gammalt märke gäller aldrig mot det.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription', function (Blueprint $table) {
            $table->timestamp('downgraded_at')->nullable();
        });

        $this->backfill();
    }

    /**
     * Avslutade rader vars konto inte är skrivskyddat har redan gått igenom
     * nedgraderingen; utan märke skulle det nattliga jobbet frysa dem igen.
     */
    public function backfill(): void
    {
        DB::table('subscription')
            ->where('status', 'cancelled')
            ->whereNull('downgraded_at')
            ->whereNotIn('account_id', DB::table('account')->where('status', 'read_only')->select('id'))
            ->update(['downgraded_at' => DB::raw('COALESCE(current_period_end, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('subscription', function (Blueprint $table) {
            $table->dropColumn('downgraded_at');
        });
    }
};
