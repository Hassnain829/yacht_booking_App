<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9.1 + 9.2 (PLAN §6.7): contact form messages with the team's replies, and newsletter subscribers (double
 * opt-in: `pending` until the emailed link is confirmed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 100);
            $table->string('email', 254);
            $table->string('phone', 30)->nullable();
            $table->date('preferred_date')->nullable();
            $table->string('guests_range', 20)->nullable();
            $table->foreignId('experience_id')->nullable()->constrained()->nullOnDelete();
            $table->text('message');
            $table->string('status', 10)->default('new'); // ContactStatus
            $table->timestamp('replied_at')->nullable();
            $table->string('source_page', 120)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('email');
        });

        Schema::create('contact_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('email', 254)->unique();
            $table->string('status', 14)->default('pending'); // SubscriberStatus
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_subscribers');
        Schema::dropIfExists('contact_replies');
        Schema::dropIfExists('contact_messages');
    }
};
