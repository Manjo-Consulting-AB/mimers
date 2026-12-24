<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Betalningen genom Paddle, se [[ADR-0139 Betalningen genom Paddle]] och
 * [[Planer och kvoter]] § subscription. `paddle_cancellation` har med flit
 * ingen koppling till kontot: raden ska finnas kvar när kontot är raderat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account', function (Blueprint $table) {
            $table->string('paddle_customer_id', 40)->nullable()->unique();
            $table->timestamp('founder_price_until')->nullable();
        });

        Schema::table('subscription', function (Blueprint $table) {
            $table->timestamp('cancels_at')->nullable();
            $table->timestamp('paddle_updated_at')->nullable();
            $table->index('external_ref');
        });

        Schema::create('paddle_checkout', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('account')->onDelete('restrict');
            $table->foreignId('plan_id')->constrained('plan')->onDelete('restrict');
            $table->foreignId('user_id')->nullable()->constrained('user')->onDelete('restrict');
            $table->string('transaction_id', 40)->unique();
            $table->timestamps();
        });

        Schema::create('paddle_event', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 40)->unique();
            $table->string('event_type', 60);
            $table->string('subscription_id', 40)->nullable();
            $table->string('transaction_id', 40)->nullable();
            $table->string('adjustment_id', 40)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('processed_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();
        });

        Schema::create('paddle_cancellation', function (Blueprint $table) {
            $table->id();
            $table->string('subscription_id', 40)->unique();
            $table->string('reason', 20);
            $table->timestamp('done_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paddle_cancellation');
        Schema::dropIfExists('paddle_event');
        Schema::dropIfExists('paddle_checkout');

        Schema::table('subscription', function (Blueprint $table) {
            $table->dropIndex(['external_ref']);
            $table->dropColumn(['cancels_at', 'paddle_updated_at']);
        });

        Schema::table('account', function (Blueprint $table) {
            $table->dropUnique(['paddle_customer_id']);
            $table->dropColumn(['paddle_customer_id', 'founder_price_until']);
        });
    }
};
