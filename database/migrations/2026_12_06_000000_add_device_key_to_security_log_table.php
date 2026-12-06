<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 2101 · [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 2.
 *
 * `device_key` är pseudonymen för kakan `mimers_device`
 * (App\Support\Security\DeviceCookie): de sexton första hexatecknen av
 * `hash_hmac('sha256', $värde, config('app.key'))`. Kakans värde sparas
 * aldrig — samma regel som `ip_group` i
 * 2026_09_24_000000_create_security_log_table.
 *
 * Nullbart: API-inloggningar, misslyckade inloggningar och alla andra rader
 * som inte kommer från en webbläsare med kakan saknar nyckel.
 *
 * **Inget eget index.** Läsvägen går redan på `(user_id, created_at)` —
 * NotifyNewSignIn frågar efter användarens senaste tolv månader och jämför
 * `device_key` på de raderna. Ett index på den nya kolumnen hade inte hjälpt
 * den frågan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('security_log', function (Blueprint $table) {
            $table->char('device_key', 16)->nullable()->after('device_name');
        });
    }

    public function down(): void
    {
        Schema::table('security_log', function (Blueprint $table) {
            $table->dropColumn('device_key');
        });
    }
};
