<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8.3 + 8.4 (PLAN §7.8, D29):
 *  - bookings.captain_pay_cents: the captain's pay for the trip, fixed when they get it (the offer's pay, or the pay
 *    rate × hours when the team assigns them) — what their ledger earning is when the trip runs.
 *  - bookings.guest_reminded_at / captain_reminded_at: the T-24 h trip reminders, sent once each.
 *  - booking_complaints.captain_deduction_cents: a deduction from our captain's pay for that trip (D29).
 * Trips that already have a captain get the pay their rate gives now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedInteger('captain_pay_cents')->nullable()->after('captain_ack_reminded_at');
            $table->timestamp('captain_reminded_at')->nullable()->after('captain_pay_cents');
            $table->timestamp('guest_reminded_at')->nullable()->after('captain_reminded_at');
        });
        Schema::table('booking_complaints', function (Blueprint $table) {
            $table->unsignedInteger('captain_deduction_cents')->default(0)->after('deduction_cents');
        });

        DB::table('bookings')->whereNotNull('captain_id')->whereNull('captain_pay_cents')->orderBy('id')
            ->select(['id', 'captain_id', 'hours'])->chunkById(200, function ($bookings) {
                $rates = DB::table('captains')->whereIn('id', $bookings->pluck('captain_id')->unique())->pluck('pay_rate_cents', 'id');
                foreach ($bookings as $booking) {
                    DB::table('bookings')->where('id', $booking->id)->update([
                        'captain_pay_cents' => max(0, (int) ($rates[$booking->captain_id] ?? 0)) * max(0, (int) $booking->hours),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('booking_complaints', function (Blueprint $table) {
            $table->dropColumn('captain_deduction_cents');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['captain_pay_cents', 'captain_reminded_at', 'guest_reminded_at']);
        });
    }
};
