<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * När ägaren och de som delar containern fick veta att den började vila, se
 * [[ADR-0138 Vilande containrar]] § 7 och issue 882. NULL = ingen sådan
 * notis har gått ut för den nuvarande vilan. App\Console\NotifiesDormantContainers
 * sätter kolumnen efter utskicket och nollar den när containern inte längre
 * vilar, så att en ny vila ger ett nytt besked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('container', function (Blueprint $table) {
            $table->timestamp('dormant_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('container', function (Blueprint $table) {
            $table->dropColumn('dormant_notified_at');
        });
    }
};
