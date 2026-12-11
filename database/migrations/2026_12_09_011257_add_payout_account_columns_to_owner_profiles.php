<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7.1 (PLAN 7.1, D9): the owner's Stripe Connect Express account, as Stripe reports it. The bank's name and
 * last 4 digits are shown on the payouts page (never the account number); what Stripe still asks for and why it
 * stopped payouts help the team answer the owner. `connected_at` = the first time payouts became active.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owner_profiles', function (Blueprint $table) {
            $table->string('payout_bank_name', 60)->nullable()->after('payouts_enabled');
            $table->string('payout_last4', 4)->nullable()->after('payout_bank_name');
            $table->unsignedSmallInteger('connect_requirements_due')->default(0)->after('payout_last4');
            $table->string('connect_disabled_reason', 60)->nullable()->after('connect_requirements_due');
            $table->dateTime('connect_checked_at')->nullable()->after('connect_disabled_reason');
            $table->dateTime('connected_at')->nullable()->after('connect_checked_at');
        });
    }

    public function down(): void
    {
        Schema::table('owner_profiles', function (Blueprint $table) {
            $table->dropColumn(['payout_bank_name', 'payout_last4', 'connect_requirements_due', 'connect_disabled_reason', 'connect_checked_at', 'connected_at']);
        });
    }
};
