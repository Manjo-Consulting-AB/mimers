<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 2309 · M149. Uppgiftens ansvarige, se [[ADR-0123 Ansvarig för en
 * uppgift]] § 1–4 och [[Scheman och uppgifter]] § schedule.
 *
 * **En person, aldrig ett konto eller en agent** (§ 3): kolumnen pekar på
 * `user` och är NULLBAR. `NULL` är förvalet — ansvarig är valfritt, och alla
 * befintliga uppgifter saknar ansvarig och beter sig som i dag. Ingen
 * backfill.
 *
 * **RESTRICT är husets förval** (AGENTS.md § Databaskonventioner). Personen
 * kan alltså inte raderas medan hon bär ett ansvar; `DeleteUser` nollställer
 * kolumnen bland författarkolumnerna innan `user`-raden försvinner (§ 8).
 *
 * Indexet `(assignee_user_id)` är det svep som letar ansvariga
 * (App\Console\ReleasesUnreachableAssignees) och nollställningen som söker
 * per person.
 *
 * Additiv: en kolumn, en främmande nyckel och ett index, utan att en enda
 * rad skrivs om. Migrationer rullas aldrig tillbaka i produktion; `down()`
 * finns för testsviten och utvecklingsmaskinen.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('schedule', function (Blueprint $table) {
            $table->foreignId('assignee_user_id')
                ->nullable()
                ->after('item_id')
                ->index()
                ->constrained('user')
                ->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('schedule', function (Blueprint $table) {
            $table->dropForeign(['assignee_user_id']);
            $table->dropIndex(['assignee_user_id']);
            $table->dropColumn('assignee_user_id');
        });
    }
};
