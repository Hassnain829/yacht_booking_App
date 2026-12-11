<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7.2 (PLAN §6.6, §7.5–7.6): the ledger — the money truth for owners (and captains in Phase 8).
 *
 * Append-only: an entry's amount, account and type never change, and entries are never deleted (LedgerEntry
 * refuses it); only its status and release time move (LedgerService). Every entry has a unique idempotency key
 * ("booking:12:earning", "refund:7:reversal"…), so a webhook replay or a retry can never write one twice.
 * A balance is the sum of its entries. Payouts (7.5) and complaints (7.4) get their foreign keys with their tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('account_type', 10); // LedgerAccount
            $table->foreignId('account_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('payout_id')->nullable(); // 7.5
            $table->unsignedBigInteger('complaint_id')->nullable(); // 7.4
            $table->string('type', 16); // LedgerEntryType
            $table->bigInteger('amount_cents'); // signed
            $table->string('status', 10); // LedgerEntryStatus
            $table->dateTime('available_at')->nullable();
            $table->string('description', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->timestamps();

            $table->index(['account_type', 'account_id', 'status']);
            $table->index(['status', 'available_at']);
            $table->index('payout_id');
            $table->index('complaint_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
