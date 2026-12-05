<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 618 · Tabellen `item_field_point`, se [[ADR-0115 Seriefält]] § 5 och
 * [[Items och organisation]] § item_field_point.
 *
 * Ett värde i en serie: en rad per item, fält och tidpunkt. Seriens alla
 * värden ligger här; `item_field_value` bär bara det senaste speglade värdet
 * ([[ADR-0115 Seriefält]] § 6). Ingen `deleted_at`: ett borttaget värde är
 * borta, och händelseloggen bär det (§ 8).
 *
 * Den unika nyckeln `(item_field_id, item_id, recorded_at)` är också indexet
 * för att läsa serien i tidsordning. Två värden får aldrig ha samma tidpunkt
 * för samma fält och item; en skrivning till en tidpunkt som redan finns
 * ersätter värdet i stället.
 *
 * `item_field.type` får `series` i CHECK-villkoret på mysql. sqlite
 * (testsviten) saknar stöd för CHECK och hoppar över det, samma
 * drivrutinsgrening som 2026_11_26_000000_add_value_boolean_to_item_field_value.php.
 * Migrationen lägger bara till, så expand/contract behövs inte; `down()`
 * återställer villkoret och tar bort tabellen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_field_point', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('item_id')->constrained('item')->cascadeOnDelete();
            $table->foreignId('item_field_id')->constrained('item_field')->cascadeOnDelete();
            $table->timestamp('recorded_at');
            $table->decimal('value', 20, 6);
            $table->string('note', 255)->nullable();
            $table->foreignId('billed_account_id')->index()->constrained('account')->onDelete('restrict');
            $table->timestamps();

            $table->unique(['item_field_id', 'item_id', 'recorded_at']);
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE item_field DROP CONSTRAINT item_field_type_check');
            DB::statement("ALTER TABLE item_field ADD CONSTRAINT item_field_type_check CHECK (type IN ('text', 'number', 'date', 'boolean', 'series'))");
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE item_field DROP CONSTRAINT item_field_type_check');
            DB::statement("ALTER TABLE item_field ADD CONSTRAINT item_field_type_check CHECK (type IN ('text', 'number', 'date', 'boolean'))");
        }

        Schema::dropIfExists('item_field_point');
    }
};
