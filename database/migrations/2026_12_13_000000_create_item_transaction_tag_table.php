<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 2365 · M155 Taggar på transaktioner. Se [[Items och organisation]]
 * § item_transaction_tag och [[ADR-0124 Taggar på transaktioner]] § 1.
 *
 * Kopplingen mellan en transaktion och en tagg i samma container. Ingen
 * `ulid` och ingen `deleted_at`: den adresseras genom sina två ändar, och
 * `ON DELETE CASCADE` på båda sköter gallringen.
 *
 * Indexen namnges explicit och kortare än MariaDB:s tak på 64 tecken — se
 * 2026_12_01_000000_create_item_transaction_attachment_table.php.
 *
 * Kvoten: tabellen är INTE med i MetadataSize eller CountedRows
 * ([[ADR-0081 All lagrad data räknas mot kvoten]] § 2).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('item_transaction_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_transaction_id')->constrained('item_transaction')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tag')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['item_transaction_id', 'tag_id'], 'item_transaction_tag_pair_unique');
            $table->index(['tag_id', 'item_transaction_id'], 'item_transaction_tag_tag_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_transaction_tag');
    }
};
