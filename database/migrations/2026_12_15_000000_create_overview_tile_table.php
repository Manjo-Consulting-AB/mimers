<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Personens plats och storlek för varje panel i översiktens fria rutnät, se
 * [[ADR-0126 Översiktens fria rutnät]] och [[Konton och åtkomst]] §
 * overview_tile. En rad per panel och person; ingen `ulid` och ingen
 * `deleted_at`. Inga CHECK-villkor: gränserna är panelens och står i koden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('overview_tile', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('user')->onDelete('restrict');
            $table->string('panel_key', 40);
            $table->unsignedTinyInteger('x');
            $table->unsignedSmallInteger('y');
            $table->unsignedTinyInteger('w');
            $table->unsignedTinyInteger('h');
            $table->boolean('hidden')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'panel_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overview_tile');
    }
};
