<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 2198 · M135. Sökningens sparade omfång och containerurval, se
 * [[ADR-0121 Sökningens omfång och filter]] § 7.
 *
 * Formen är `{"scope": "all"|"owned"|"shared", "containers": [ULID, …]}`, och
 * `NULL` betyder att inget är sparat — en `scope=all` utan urval skriver
 * `NULL` i stället för en tom form. Inget standardvärde: frånvaron av ett val
 * är `NULL`, inte ett val som ser ut som ett.
 *
 * Kolumnen ritas inte ut i API:et och ligger utanför `#[Fillable]` på
 * App\Models\User; bara App\Http\Controllers\SearchController skriver den.
 * Raderas med personen, eftersom den hänger på `user`-raden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->json('search_filter')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->dropColumn('search_filter');
        });
    }
};
