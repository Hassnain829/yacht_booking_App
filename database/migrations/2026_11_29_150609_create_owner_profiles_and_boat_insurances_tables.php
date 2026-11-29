<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6.1 (PLAN §6.1 / §6.2, D24): owners and their listings.
 *
 * - owner_profiles: one per owner account — business details now; Stripe Connect and payout controls are filled
 *   in Phase 7.
 * - boat_insurances: one per boat — the insurance type, the Buoy-style owner and boat answers kept for the insurer,
 *   the commercial policy, the certificate (a private file) and whether the admin verified it. `provider` is for
 *   Buoy later (D24).
 * - boats: the marina name, slip and dock / pier of the location step (shown only for marina location types).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('business_type', 12)->nullable(); // individual | company
            $table->string('company_name', 120)->nullable();
            $table->string('street', 255)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 60)->nullable();
            $table->string('zip', 20)->nullable();
            $table->unsignedTinyInteger('years_operating')->nullable();
            $table->string('stripe_account_id', 100)->nullable()->unique();
            $table->string('connect_status', 12)->default('none'); // none | pending | active | restricted
            $table->boolean('payouts_enabled')->default(false);
            $table->boolean('payouts_paused')->default(false);
            $table->string('payouts_paused_reason', 500)->nullable();
            $table->dateTime('payouts_paused_at')->nullable();
            $table->unsignedSmallInteger('commission_bp')->nullable(); // null = Settings → commission
            $table->dateTime('verified_at')->nullable();
            $table->text('admin_notes')->nullable(); // encrypted
            $table->timestamps();
        });

        Schema::create('boat_insurances', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('boat_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('insurance_type', 12)->nullable(); // recreational | commercial
            $table->string('provider', 20)->nullable(); // e.g. buoy, once the client signs with Buoy (D24)
            $table->json('owner_answers')->nullable();
            $table->json('boat_answers')->nullable();
            $table->unsignedBigInteger('boat_value_cents')->nullable();
            $table->string('carrier', 120)->nullable();
            $table->text('policy_number')->nullable(); // encrypted
            $table->date('expires_on')->nullable();
            $table->string('liability_limit', 20)->nullable();
            $table->foreignId('coi_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->dateTime('certified_at')->nullable();
            $table->string('status', 10)->default('pending'); // pending | verified | expired
            $table->timestamps();

            $table->index(['status', 'expires_on']);
        });

        Schema::table('boats', function (Blueprint $table) {
            $table->string('marina_name', 120)->nullable()->after('location_type');
            $table->string('slip_number', 30)->nullable()->after('marina_name');
            $table->string('dock_pier', 60)->nullable()->after('slip_number');
        });
    }

    public function down(): void
    {
        Schema::table('boats', function (Blueprint $table) {
            $table->dropColumn(['marina_name', 'slip_number', 'dock_pier']);
        });
        Schema::dropIfExists('boat_insurances');
        Schema::dropIfExists('owner_profiles');
    }
};
