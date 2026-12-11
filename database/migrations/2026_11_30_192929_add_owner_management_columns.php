<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manage a boat + re-approval (PLAN 6.5 / 6.6):
 *  - boats.pricing_mode (suggested | custom, Boatsetter's toggle), boats.captain_prices (the owner captain's price per
 *    trip length), boats.changes_submitted_at (a live boat's edits waiting for the team; the edits are in pending_changes);
 *  - addons.boat_id + type: an owner's own add-on, offered at checkout on that boat only (null = the platform's);
 *  - boat_insurances.reminded_at: the "your insurance expires soon" email went out (once per policy).
 * Resumable (MySQL runs DDL outside the transaction).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boats', function (Blueprint $table) {
            if (! Schema::hasColumn('boats', 'pricing_mode')) {
                $table->string('pricing_mode', 10)->nullable()->after('duration_prices');
            }
            if (! Schema::hasColumn('boats', 'captain_prices')) {
                $table->json('captain_prices')->nullable()->after('captain_rate_cents');
            }
            if (! Schema::hasColumn('boats', 'changes_submitted_at')) {
                $table->timestamp('changes_submitted_at')->nullable()->after('pending_changes');
            }
        });
        Schema::table('addons', function (Blueprint $table) {
            if (! Schema::hasColumn('addons', 'boat_id')) {
                $table->foreignId('boat_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            }
            if (! Schema::hasColumn('addons', 'type')) {
                $table->string('type', 30)->nullable()->after('unit');
            }
        });
        Schema::table('boat_insurances', function (Blueprint $table) {
            if (! Schema::hasColumn('boat_insurances', 'reminded_at')) {
                $table->timestamp('reminded_at')->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('boat_insurances', function (Blueprint $table) {
            if (Schema::hasColumn('boat_insurances', 'reminded_at')) {
                $table->dropColumn('reminded_at');
            }
        });
        Schema::table('addons', function (Blueprint $table) {
            if (Schema::hasColumn('addons', 'boat_id')) {
                $table->dropConstrainedForeignId('boat_id');
            }
            if (Schema::hasColumn('addons', 'type')) {
                $table->dropColumn('type');
            }
        });
        Schema::table('boats', function (Blueprint $table) {
            foreach (['pricing_mode', 'captain_prices', 'changes_submitted_at'] as $column) {
                if (Schema::hasColumn('boats', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
