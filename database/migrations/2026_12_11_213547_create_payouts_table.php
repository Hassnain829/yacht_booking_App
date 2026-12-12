<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7.5 (PLAN §6.6, §7.6, D26): withdrawals — an owner (captains in Phase 8) asks for their available earnings,
 * the admin approves them, and the money goes by a Stripe Connect transfer or, as the fallback, a bank transfer the
 * admin makes and records (`manual_reference`).
 *
 * The amount is reserved in the ledger when it is asked for (a − `payout` entry pointing back here through
 * ledger_entries.payout_id), so it can't be asked for twice; a rejected withdrawal reverses that entry. `destination`
 * is the bank's name + last 4 when it was asked for (never an account number). Each transfer attempt has its own
 * Stripe idempotency key (`payout-{ulid}-{attempts}`): a retry after a network error reuses it (never two
 * transfers), a retry after Stripe refused one takes the next.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('reference', 12)->unique(); // PO-7K3P9Q, what people quote
            $table->string('payee_type', 10)->default('owner'); // LedgerAccount
            $table->foreignId('payee_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->string('method', 16); // PayoutMethod: stripe_connect | manual (chosen when approved)
            $table->string('status', 12)->default('requested'); // PayoutStatus
            $table->string('destination', 80)->nullable();
            $table->string('provider', 10)->nullable(); // stripe | fake
            $table->string('provider_transfer_id', 100)->nullable()->unique();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('manual_reference', 100)->nullable();
            $table->string('owner_note', 500)->nullable(); // what the owner is told when it is held or rejected
            $table->string('failure_reason', 255)->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->dateTime('requested_at');
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'requested_at']);
            $table->index(['payee_type', 'payee_id', 'status']);
        });

        // The ledger's links to a withdrawal and to a report (7.4) become real foreign keys: neither is ever deleted.
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->foreign('payout_id')->references('id')->on('payouts')->restrictOnDelete();
            $table->foreign('complaint_id')->references('id')->on('booking_complaints')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->dropForeign(['payout_id']);
            $table->dropForeign(['complaint_id']);
        });
        Schema::dropIfExists('payouts');
    }
};
