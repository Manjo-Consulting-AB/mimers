<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
    }

    public function down(): void
    {
        Schema::table('subscription', function (Blueprint $table) {
            $table->dropColumn('downgraded_at');
        });
    }
};
