<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 707 · M153. Slutdatum på den åtkomst en inbjudan leder till, se
 * [[ADR-0003 Åtkomstmodell]] § Tillägg 2026-12-11 punkt 1–3 och
 * [[Konton och åtkomst]] § invitation.
 *
 * **Två datum, två betydelser.** `expires_at` är hur länge inbjudan går att
 * svara på (14 dagar, App\Models\Invitation::TTL_DAYS). Den nya kolumnen
 * `access_expires_at` är när ÅTKOMSTEN dras in — värdet `AcceptInvitation`
 * för över till `container_access.expires_at`. `NULL` betyder tills vidare,
 * precis som på `container_access`.
 *
 * Additiv och utan backfill (punkt 1): befintliga rader får `NULL` och beter
 * sig som i dag. Kolumnen sätts direkt efter `expires_at` så de två datumen
 * läses bredvid varandra. Migrationer rullas aldrig tillbaka i produktion;
 * `down()` finns för testsviten och utvecklingsmaskinen.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invitation', function (Blueprint $table) {
            $table->timestamp('access_expires_at')->nullable()->after('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invitation', function (Blueprint $table) {
            $table->dropColumn('access_expires_at');
        });
    }
};
