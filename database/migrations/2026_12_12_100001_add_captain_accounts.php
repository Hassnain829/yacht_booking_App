<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8.1 (D19, PLAN §6.4, §7.8): captain accounts.
 *
 *  - captains: the login (`user_id`), the application (pending | approved | rejected — profiles the team made
 *    before are approved), the invite time (its signed link carries it, so a new invite voids the old link), license
 *    changes waiting for the team (encrypted JSON: the number is in it) and the last license alert sent.
 *  - captain_unavailability: days off, entered by the captain or the team.
 *  - notifications: Laravel's database notifications — the bell.
 *  - bookings: who provides the captain (the price snapshot's `captain_source`, so an owner-captained trip never
 *    "needs a captain") and when the acknowledge reminder went out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('captains', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->unique()->constrained()->restrictOnDelete();
            $table->string('application_status', 10)->default('approved')->after('sort'); // pending | approved | rejected
            $table->timestamp('approved_at')->nullable()->after('application_status');
            $table->string('rejection_reason', 500)->nullable()->after('approved_at');
            $table->timestamp('invited_at')->nullable()->after('rejection_reason');
            $table->text('license_changes')->nullable()->after('invited_at'); // encrypted JSON, waits for the team
            $table->timestamp('license_changes_at')->nullable()->after('license_changes');
            $table->string('license_alert', 24)->nullable()->after('license_changes_at'); // "2027-03-01|soon" — sent once
            $table->index('application_status');
        });

        Schema::create('captain_unavailability', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('captain_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['captain_id', 'starts_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('captain_source', 10)->default('platform')->after('captain_id'); // owner | platform
            $table->timestamp('captain_ack_reminded_at')->nullable()->after('captain_acknowledged_at');
            $table->index(['status', 'captain_id', 'starts_at']);
        });

        // Trips booked before this step: the price snapshot says whose captain drives (plain PHP, no JSON SQL).
        DB::table('bookings')->whereNotNull('pricing_snapshot')->orderBy('id')->select(['id', 'pricing_snapshot'])
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $snapshot = json_decode((string) $row->pricing_snapshot, true);
                    if (is_array($snapshot) && ($snapshot['captain_source'] ?? null) === 'owner') {
                        DB::table('bookings')->where('id', $row->id)->update(['captain_source' => 'owner']);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['status', 'captain_id', 'starts_at']);
            $table->dropColumn(['captain_source', 'captain_ack_reminded_at']);
        });
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('captain_unavailability');
        // The key, then its unique index, then the columns (MySQL keeps an index while a key uses it; SQLite can't
        // drop a column an index still names).
        Schema::table('captains', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });
        Schema::table('captains', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
            $table->dropIndex(['application_status']);
        });
        Schema::table('captains', function (Blueprint $table) {
            $table->dropColumn(['user_id', 'application_status', 'approved_at', 'rejection_reason', 'invited_at', 'license_changes', 'license_changes_at', 'license_alert']);
        });
    }
};
