<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 2207 · M137. Växeln i dashboardens uppgiftspanel, se
 * [[ADR-0052 Uppgifternas listor och uppgifter utan datum]]
 * § Uppföljning 2026-12-08 — dashboardens uppgiftspanel.
 *
 * **`DEFAULT TRUE` ger dagens beteende.** Panelen visar i dag alla rader
 * användaren når, och en befintlig användare ska inte se någon skillnad
 * förrän hon själv slår av växeln. Är flaggan sann lägger
 * App\Actions\Schedule\ListTodo inget filter på raderna; är den falsk tas
 * raderna där `can.update` är falsk bort.
 *
 * **Additiv, och det är kravet och inte en stilfråga** (AGENTS.md
 * § Databaskonventioner): en kolumn med ett standardvärde på en befintlig
 * tabell, utan att en enda rad skrivs om. Migreringen rullas aldrig tillbaka
 * i produktion; `down()` finns för testsviten och för en utvecklarmaskin.
 *
 * Kolumnen läggs efter `show_upcoming_tasks`: båda är växlar som styr vad
 * uppgiftslistorna visar, och ordningen i schemat ska visa att de hör ihop.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->boolean('show_read_only_tasks')->default(true)->after('show_upcoming_tasks');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->dropColumn('show_read_only_tasks');
        });
    }
};
