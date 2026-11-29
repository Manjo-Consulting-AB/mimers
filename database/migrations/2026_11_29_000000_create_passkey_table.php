<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Personens passkeys (issue 549 · [[ADR-0105 Passkeys]] § 1). Raden bär
 * nyckelmaterialet som webbläsaren och servern behöver för att kontrollera
 * en signatur — den publika nyckeln, aldrig något hemligt. `credential_id`
 * är unik över hela tabellen: samma enhet kan inte ha samma credential hos
 * två personer.
 *
 * `public_key` är en BLOB (COSE-kodad nyckel, binär), inte text.
 * `ON DELETE RESTRICT` som standard; DeleteUser raderar raderna först.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passkey', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('user_id')->constrained('user')->onDelete('restrict');
            $table->string('name', 60);
            $table->string('credential_id', 512)->unique();
            $table->binary('public_key');
            $table->unsignedBigInteger('sign_count')->default(0);
            $table->json('transports');
            $table->char('aaguid', 36);
            $table->boolean('backup_eligible')->default(false);
            $table->timestamps();
            $table->timestamp('last_used_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passkey');
    }
};
