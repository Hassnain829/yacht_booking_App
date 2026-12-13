<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8.2 (PLAN §6.4, §7.8): trip offers — the first captain to accept gets the trip. One open offer per captain
 * per booking is kept by CaptainOfferService under the booking's row lock. `pay_cents` is the pay shown on the offer
 * (R13: pay rate × hours, fixed when it was sent).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('captain_trip_offers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('captain_id')->constrained()->restrictOnDelete();
            $table->string('status', 10)->default('offered'); // offered | accepted | declined | filled | withdrawn | expired
            $table->unsignedInteger('pay_cents');
            $table->timestamp('expires_at');
            $table->foreignId('offered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->string('decline_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['captain_id', 'status']);
            $table->index(['booking_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('captain_trip_offers');
    }
};
