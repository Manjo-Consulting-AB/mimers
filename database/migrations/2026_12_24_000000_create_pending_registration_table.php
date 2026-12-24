<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * M190 · Vägen in. En webbregistrering som väntar på att adressen bekräftas,
 * se [[Konton och åtkomst]] § pending_registration och [[ADR-0137 Vägen in]]
 * § 2 och 3. Kontot skapas först när adressen är bekräftad.
 *
 * Ingen `ulid`: raden exponeras aldrig. Ingen `deleted_at`: en kortlivad
 * artefakt, samma undantag som `magic_link_token`. Lösenordet lagras hashat
 * redan här, koden och tokenet bara som hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pending_registration', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->string('name');
            $table->string('password_hash');
            $table->text('voucher_code')->nullable();
            $table->text('invitation_token')->nullable();
            $table->timestamp('terms_accepted_at');
            $table->string('registration_ip', 45)->nullable();
            $table->char('token_hash', 64)->unique();
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('sent_count')->default(1);
            $table->timestamp('last_sent_at');
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_registration');
    }
};
