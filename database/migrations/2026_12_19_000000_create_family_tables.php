<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Issue #2557 (M177) · Pro+ Familj. Se [[ADR-0128 Pro+ Familj]] och
 * [[Planer och kvoter]] § family_member och § family_invitation.
 *
 * **Familjen hänger på betalarens konto.** `family_member` är raderna som
 * pekar på betalarens konto; betalaren är ingen egen rad. Ett konto är med i
 * högst en familj, därför är `account_id` unik.
 *
 * **`family_invitation` är en obesvarad inbjudan** i samma form som för en
 * betrodd kontakt: mottagaren är en adress, token lagras som SHA-256 och
 * `accepted_at` / `revoked_at` står kvar som historik.
 *
 * Båda tabellerna kaskaderar när ett konto raderas, och en borttagen person
 * nollar `invited_by_user_id`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('family_member', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();

            // Betalarens konto. Familjen hänger på kontot, inte på
            // subscription-raden, så att ett planbyte inte bryter den.
            $table->foreignId('payer_account_id')->constrained('account')->cascadeOnDelete();

            // Medlemmens konto. Ett konto är med i högst en familj.
            $table->foreignId('account_id')->unique()->constrained('account')->cascadeOnDelete();

            $table->unsignedBigInteger('storage_cap_bytes')->nullable();
            $table->timestamp('joined_at');
            $table->timestamps();

            $table->index('payer_account_id');
        });

        Schema::create('family_invitation', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();

            $table->foreignId('payer_account_id')->constrained('account')->cascadeOnDelete();
            $table->foreignId('invited_by_user_id')->nullable()->constrained('user')->nullOnDelete();

            $table->string('email', 255);
            $table->char('token_hash', 64)->unique();
            $table->unsignedBigInteger('storage_cap_bytes')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['payer_account_id', 'accepted_at', 'revoked_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('family_invitation');
        Schema::dropIfExists('family_member');
    }
};
