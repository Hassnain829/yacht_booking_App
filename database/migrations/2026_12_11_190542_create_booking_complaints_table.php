<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7.4 (PLAN §6.5, §7.6): a guest's problem report about a trip, sent within Settings → complaint window after
 * it ends. One report per trip (unique booking_id). While it is open the trip's owner earnings are on hold
 * (`held_entries`: the ledger entries put on hold, released when it is decided). The admin resolves it with no
 * action, a deduction from the owner (a − ledger entry pointing back here through ledger_entries.complaint_id) and /
 * or a refund to the guest (`refund_id`), or rejects it. Photos are private `media` rows (morph `booking_complaint`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_complaints', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('boat_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete(); // null for a house boat
            $table->string('category', 24); // ComplaintCategory
            $table->text('description');
            $table->text('owner_response')->nullable();
            $table->dateTime('owner_responded_at')->nullable();
            $table->string('status', 12)->default('open'); // ComplaintStatus
            $table->string('resolution', 24)->nullable(); // ComplaintResolution
            $table->text('resolution_note')->nullable(); // what the guest and the owner are told
            $table->unsignedInteger('deduction_cents')->default(0);
            $table->foreignId('refund_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('held_entries')->nullable();
            $table->dateTime('opened_at');
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'opened_at']);
            $table->index(['owner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_complaints');
    }
};
