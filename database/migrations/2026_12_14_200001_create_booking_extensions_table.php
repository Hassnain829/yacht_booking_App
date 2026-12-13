<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trip extensions (PLAN §6.5, §7.9, D20, 8.5): the guest adds whole hours during the trip and pays for them as a
 * separate payment. A hold takes the extra time from everyone else (AvailabilityService) until it is paid or runs
 * out; only the provider's word (ConfirmPaidExtension) moves the booking's end. One open hold per trip.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_extensions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('hours');
            $table->timestamp('old_ends_at');
            $table->timestamp('new_ends_at');
            $table->string('status', 12)->default('hold'); // ExtensionStatus
            $table->timestamp('hold_expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedInteger('subtotal_cents');
            $table->unsignedInteger('tax_cents')->default(0);
            $table->unsignedInteger('gratuity_cents')->default(0);
            $table->unsignedInteger('total_cents');
            $table->json('lines'); // the quote's lines, written to booking_items when paid
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 100)->unique();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['booking_id', 'status']);
            $table->index(['status', 'hold_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_extensions');
    }
};
