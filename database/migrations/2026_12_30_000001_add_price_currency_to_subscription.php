<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue #2948 (M195) · Valutan abonnemanget betalas i. NULL räknas som euro.
 * Befintliga rader fylls i av nattens avstämning mot Paddle. Se
 * [[ADR-0141 Priser i kronor och dollar]] och [[Planer och kvoter]]
 * § subscription.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription', function (Blueprint $table): void {
            $table->char('price_currency', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscription', function (Blueprint $table): void {
            $table->dropColumn('price_currency');
        });
    }
};
