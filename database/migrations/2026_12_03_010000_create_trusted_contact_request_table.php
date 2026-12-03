<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * M119 · Begäran och verkställigheten (issue 589 · GitHub #2014). Se
 * [[ADR-0112 Konto efter dödsfall]] § 3–5 och § 8 samt [[Konton och
 * åtkomst]] § trusted_contact_request.
 *
 * **En rad per begäran, inte per container.** Kontaktens omfång ligger kvar
 * på `trusted_contact` (och `trusted_contact_container`), så begäran gäller
 * det omfång kontakten hade när den gjordes. Verkställigheten läser omfånget
 * ur kontakten, aldrig ur en kopia här.
 *
 * **Bara en öppen begäran per kontakt.** Det kan inte uttryckas som ett
 * unikt index över statusar, så regeln prövas i
 * App\Actions\TrustedContact\RequestTrustedContactAccess. Efter `rejected`
 * får kontakten begära igen tidigast 30 dagar senare — också det en regel i
 * actionen, inte i schemat.
 *
 * **Indexet `(status, due_at)`** är jobbets enda fråga:
 * App\Console\ExecutesTrustedContactRequests letar `pending`-rader vars
 * `due_at` passerats.
 *
 * CHECK-villkoren ligger bara på mysql, som i de andra migrationerna: sqlite
 * (testsviten) har inget motsvarande, och modellens statuslista prövar värdet
 * i stället.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('trusted_contact_request', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('trusted_contact_id')->constrained('trusted_contact')->restrictOnDelete();

            $table->string('status', 30);
            $table->timestamp('requested_at');
            $table->timestamp('due_at');
            $table->timestamp('last_reminded_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            // Jobbet som verkställer: `pending` vars `due_at` passerats.
            $table->index(['status', 'due_at']);
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE trusted_contact_request ADD CONSTRAINT trusted_contact_request_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled', 'awaiting_approval', 'blocked_by_quota', 'executed'))",
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trusted_contact_request');
    }
};
