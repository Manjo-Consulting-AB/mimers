<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ägarens val av aktiv container, se [[ADR-0138 Vilande containrar]] § 2.
 *
 * Valet gäller bara så länge containern tillhör kontot och inte ligger i
 * papperskorgen; App\Support\Plan\DormantContainers prövar det. Raderas
 * containern för gott nollas kolumnen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account', function (Blueprint $table) {
            $table->foreignId('active_container_id')->nullable()->constrained('container')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('account', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_container_id');
        });
    }
};
