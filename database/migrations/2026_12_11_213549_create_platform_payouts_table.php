<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7.6 (D27): "Pay out my share" — the platform's own money sent from its Stripe balance to the business bank
 * (the bank is added in the Stripe Dashboard only, never on our site). The amount can't be more than the Stripe
 * balance holds beyond what is owed to owners (PlatformFinance). Its status is Stripe's word (the create answer, then
 * the signed `payout.*` webhooks).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_payouts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->unsignedBigInteger('amount_cents');
            $table->string('provider', 10); // stripe | fake
            $table->string('provider_payout_id', 100)->nullable()->unique();
            $table->string('status', 12); // PlatformPayoutStatus
            $table->date('arrival_date')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_payouts');
    }
};
