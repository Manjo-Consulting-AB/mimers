<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * M119 · Dödsboärendet och pausen (issue 585). Se [[ADR-0112 Konto efter
 * dödsfall]] § 6, § 7 och § 9 samt [[Konton och åtkomst]] § account och
 * § Konto efter dödsfall.
 *
 * **Kontots två steg.** `deceased_status` är NULL, `reported` eller
 * `confirmed`, och de två tidsstämplarna säger när respektive steg togs.
 * `reported` pausar hårdraderingen och gör ingenting annat; `confirmed` låser
 * kontot (issue 586). Kolumnerna sätts bara av `estate:*`-kommandona.
 *
 * **Två tabeller med flit.** Ett dödsboärende är inte ett integritetsärende:
 * GDPR gäller inte för avlidna, fristerna och parterna är andra, och därför
 * finns ingen ny typ i `privacy_request` (ADR-0112 § 6).
 *
 * `estate_case.account_id` och `user_id` är identifierare UTAN främmande
 * nycklar, som i `legal_hold` och `privacy_request`: ärendet överlever den
 * radering det kan beställa.
 *
 * `estate_case_event` är append-only och försvinner med sitt ärende. Ingen
 * `updated_at` och ingen `deleted_at`: en händelse som kan ändras är inget
 * bevis.
 *
 * **Ingen kolumn för en fil.** `death_document` och `authority_document` är
 * beskrivningar av handlingen — typ, utfärdare och datum — inte en kopia
 * (ADR-0112 § 7). Det finns ingen sökväg och ingen bilaga.
 *
 * CHECK-villkoren ligger bara på mysql, som i de andra migrationerna: sqlite
 * (testsviten) har inget motsvarande, och modellernas listor prövar värdet i
 * stället. `DROP CONSTRAINT` och inte `DROP CHECK` — servern kör MariaDB, som
 * bara förstår den förra (samma resonemang som 2026_09_18_000000).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('account', function (Blueprint $table) {
            $table->string('deceased_status', 20)->nullable()->after('read_only_reason');
            $table->timestamp('deceased_reported_at')->nullable()->after('deceased_status');
            $table->timestamp('deceased_confirmed_at')->nullable()->after('deceased_reported_at');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE account ADD CONSTRAINT account_deceased_status_check CHECK (deceased_status IN ('reported', 'confirmed'))");
        }

        Schema::create('estate_case', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('reference', 11)->unique();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status', 30);
            $table->string('requester_name', 255);
            $table->string('requester_email', 255);
            $table->char('jurisdiction', 2)->nullable();
            // Handlingens typ, utfärdare och datum — aldrig en kopia.
            $table->string('death_document', 255)->nullable();
            $table->string('authority_document', 255)->nullable();
            $table->timestamp('death_verified_at')->nullable();
            $table->timestamp('authority_verified_at')->nullable();
            $table->timestamp('objection_at')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            // Listans sortering, kopplingen till kontot och gallringens frist.
            $table->index(['status']);
            $table->index(['account_id']);
            $table->index(['closed_at']);
        });

        Schema::create('estate_case_event', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estate_case_id')->constrained('estate_case')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('by', 120);
            $table->text('note')->nullable();
            $table->json('meta');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['estate_case_id', 'created_at']);
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE estate_case ADD CONSTRAINT estate_case_status_check CHECK (status IN ('received', 'death_verified', 'authority_verified', 'awaiting_requester', 'disputed', 'in_progress', 'completed', 'rejected', 'closed'))");
            DB::statement("ALTER TABLE estate_case_event ADD CONSTRAINT estate_case_event_type_check CHECK (type IN ('opened', 'viewed', 'death_verified', 'authority_verified', 'objection', 'exported', 'transferred', 'deleted', 'reverted', 'note', 'closed'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('estate_case_event');
        Schema::dropIfExists('estate_case');

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE account DROP CONSTRAINT account_deceased_status_check');
        }

        Schema::table('account', function (Blueprint $table) {
            $table->dropColumn(['deceased_status', 'deceased_reported_at', 'deceased_confirmed_at']);
        });
    }
};
