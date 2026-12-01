<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 570 · M114 Bilagor på transaktioner. Se [[Items och organisation]]
 * § item_transaction_attachment och [[ADR-0109 Bilagor på transaktioner]]
 * § Riktning 1.
 *
 * Kopplingstabellen mellan en transaktion och en bilaga på samma item.
 * Förlagan är den andra pivoten i repot (`item_tag`): singular tabellnamn,
 * ingen `ulid` och ingen `deleted_at` — kopplingen adresseras alltid genom
 * sina två ändar och är ingen egen informationsresurs. Bara `created_at`:
 * kopplingen ändras aldrig, den läggs till eller raderas hårt (Riktning 6).
 *
 * Båda nycklarna är `ON DELETE CASCADE` (Riktning 7): gallras bilagan eller
 * transaktionen försvinner kopplingen med den, också när ett item gallras.
 * `UNIQUE (item_transaction_id, attachment_id)` hindrar samma par två gånger
 * och betjänar "vilka bilagor har transaktionen"; indexet på `attachment_id`
 * betjänar den omvända frågan, "vilka transaktioner har bilagan" — det
 * unika indexet hjälper inte där, eftersom `attachment_id` ligger sist.
 *
 * Det unika indexet namnges explicit: Laravels härledda
 * `{tabell}_{kolumner}_{typ}`-namn blir 68 tecken och spränger MySQL/MariaDB:s
 * tak på 64 för indexnamn (error 1059). SQLite, som testsviten kör, har inget
 * sådant tak — därför syns felet först i CI. Samma rättelse som
 * `webhook_delivery` fick (se 2026_09_06_010000_create_webhook_delivery_table).
 *
 * Kvoten: tabellen är INTE med i MetadataSize::COLUMNS eller
 * CountedRows::countedTables(). Raderna har ingen text och räknas inte
 * ([[ADR-0081 All lagrad data räknas mot kvoten]] § 2, Riktning 9).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('item_transaction_attachment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_transaction_id')->constrained('item_transaction')->cascadeOnDelete();
            $table->foreignId('attachment_id')->constrained('attachment')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['item_transaction_id', 'attachment_id'], 'item_transaction_attachment_pair_unique');
            $table->index('attachment_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_transaction_attachment');
    }
};
