<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M197 · issue #2987. Rabattkoden ur en kampanjlänk, se [[Konton och åtkomst]]
 * § pending_registration och § account.
 *
 * Bara tillägg: kolumnerna får vara NULL, så den gamla koden går vidare.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pending_registration', function (Blueprint $table) {
            $table->string('discount_code', 32)->nullable()->after('voucher_code');
        });

        Schema::table('account', function (Blueprint $table) {
            $table->string('discount_code', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pending_registration', function (Blueprint $table) {
            $table->dropColumn('discount_code');
        });

        Schema::table('account', function (Blueprint $table) {
            $table->dropColumn('discount_code');
        });
    }
};
