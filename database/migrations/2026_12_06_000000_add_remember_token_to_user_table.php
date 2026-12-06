<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M126 · 623. Laravels remember-token, se [[ADR-0116 Känd webbläsare och Kom
 * ihåg mig]] § 4–§ 7.
 *
 * Kolumnen är den enda token Laravel har för sin remember-kaka: en per
 * användare och inte en per webbläsare (§ 7). Den ligger efter
 * `password_hash` i schemat, och `VARCHAR(100)` är ramverkets egen bredd —
 * `rememberToken()` skriver den.
 *
 * Nullbar och utan DEFAULT: en rad som aldrig kryssat i *Remember me* har
 * ingen token, och den som loggat ut får sin nollställd av Laravel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->rememberToken()->after('password_hash');
        });
    }

    public function down(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->dropColumn('remember_token');
        });
    }
};
