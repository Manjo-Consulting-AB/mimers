<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 2033 · M122. Personens format för tal och datum, skilt från språket
 * ([[ADR-0114 Format för tal och datum]] § 1). Värdet är en BCP 47-tagg ur
 * config('formats.locales'), till exempel `sv-SE`.
 *
 * NULL betyder "följ webbläsaren" (§ 2) och är vad varje befintlig rad får —
 * ingen fylls i. Ingen DEFAULT med flit: frånvaron av ett val är NULL, inte
 * ett format som ser ut som ett val.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->string('format_locale', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->dropColumn('format_locale');
        });
    }
};
