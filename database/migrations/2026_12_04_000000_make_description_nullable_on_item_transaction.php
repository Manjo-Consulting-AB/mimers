<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 605 · M122 Format för tal och datum. Se
 * [[ADR-0114 Format för tal och datum]] § 8 och
 * [[Items och organisation]] § cost_entry.
 *
 * `description` får NULL: en transaktion ska gå att registrera med bara
 * motpart och belopp. `incurred_on` är oförändrat NOT NULL — utelämnas
 * datumet sätter servern dagens datum i användarens tidszon, kolumnen är
 * aldrig tom.
 *
 * INGEN RAD ÄNDRAS. Att göra en NOT NULL-kolumn nullbar är en vidgning:
 * varje värde som fick plats förut får plats nu, och MariaDB gör det som en
 * metadataändring.
 *
 * `down()` sätter tillbaka NOT NULL och är därför förlustbringande så fort en
 * rad står på NULL: den faller på MariaDB. Den finns för testsviten —
 * migrationer rullas aldrig tillbaka i produktion (AGENTS.md
 * § Databaskonventioner).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('item_transaction', function (Blueprint $table) {
            $table->string('description', 255)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('item_transaction', function (Blueprint $table) {
            $table->string('description', 255)->nullable(false)->change();
        });
    }
};
