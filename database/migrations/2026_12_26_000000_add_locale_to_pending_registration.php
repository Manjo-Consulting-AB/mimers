<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M193 · issue #2870. Språket registreringen gjordes på när det var ett annat
 * än engelska, se [[Konton och åtkomst]] § pending_registration.
 *
 * Bara ett tillägg: kolumnen får vara NULL, så den gamla koden går vidare.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pending_registration', function (Blueprint $table) {
            $table->string('locale', 10)->nullable()->after('registration_ip');
        });
    }

    public function down(): void
    {
        Schema::table('pending_registration', function (Blueprint $table) {
            $table->dropColumn('locale');
        });
    }
};
