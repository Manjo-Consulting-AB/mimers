<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * M119 · Att utse en betrodd kontakt (issue 588 · GitHub #2013). Se
 * [[ADR-0112 Konto efter dödsfall]] § 2 och [[Konton och åtkomst]]
 * § Konto efter dödsfall.
 *
 * **Två tabeller med flit.** `trusted_contact` är personen användaren utser,
 * och `trusted_contact_container` är det valda omfånget när `scope` är
 * `selected`. `scope = all` läser inga rader i den andra tabellen: omfånget
 * är då kontots containrar, alltid utan inboxen (ADR-0054 § 2).
 *
 * **`contact_user_id` är NULL tills inbjudan accepterats.** Fram till dess är
 * `email` adressen inbjudan gick till och `token_hash` SHA-256 av tokenet i
 * länken. Vid accept sätts `contact_user_id` och `accepted_at`, och de två
 * inbjudningskolumnerna nollas — klartexttokenet finns aldrig i databasen.
 *
 * **`revoked_at` är den enda raderingen.** En kontakt som tagits bort eller
 * avböjt en inbjudan står kvar som historik; `NULL` betyder levande. Därför
 * finns inget `deleted_at`.
 *
 * **En container kan ha `transfer` till högst en levande kontakt.** Det kan
 * inte uttryckas som ett unikt index över två tabeller, så regeln prövas i
 * App\Actions\TrustedContact\TrustedContactRules och nekas med
 * `trusted_contact.transfer_conflict`.
 *
 * CHECK-villkoren ligger bara på mysql, som i de andra migrationerna: sqlite
 * (testsviten) har inget motsvarande, och modellernas listor prövar värdet i
 * stället. `DROP CONSTRAINT` och inte `DROP CHECK` — servern kör MariaDB, som
 * bara förstår den förra.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('trusted_contact', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('account_id')->constrained('account')->restrictOnDelete();

            // Kontakten ÄR ett konto, men först när inbjudan accepterats.
            $table->foreignId('contact_user_id')->nullable()->constrained('user')->restrictOnDelete();

            // Inbjudningens adress och hemlighet. Båda nollas vid accept.
            $table->string('email', 255)->nullable();
            $table->char('token_hash', 64)->nullable();

            $table->string('scope', 20);
            $table->string('permission', 20);
            $table->unsignedTinyInteger('wait_days')->default(30);

            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            // Listan över kontots levande kontakter, och kontaktens egna rad
            // på säkerhetssidan.
            $table->index(['account_id', 'revoked_at']);
            $table->index(['contact_user_id', 'revoked_at']);
        });

        Schema::create('trusted_contact_container', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trusted_contact_id')->constrained('trusted_contact')->cascadeOnDelete();
            $table->foreignId('container_id')->constrained('container')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['trusted_contact_id', 'container_id']);
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE trusted_contact ADD CONSTRAINT trusted_contact_scope_check CHECK (scope IN ('all', 'selected'))");
            DB::statement("ALTER TABLE trusted_contact ADD CONSTRAINT trusted_contact_permission_check CHECK (permission IN ('transfer', 'read'))");
            DB::statement('ALTER TABLE trusted_contact ADD CONSTRAINT trusted_contact_wait_days_check CHECK (wait_days IN (7, 14, 30, 60))');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trusted_contact_container');
        Schema::dropIfExists('trusted_contact');
    }
};
