<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 10.B.4: the promo bar at the top of the website comes from Admin → Promo codes (it was config/site.php).
 * One code at a time is in the bar, with a short message; the bar shows only while that code works.
 *
 * The code that was in the bar (config site.promo, WELCOME10 in the seeded catalog) is put in the bar with its
 * message, so the website looks the same after migrating.
 */
return new class extends Migration
{
    private const OLD_CODE = 'WELCOME10';

    private const OLD_TEXT = 'Early-bird season pricing — save 10% on your charter with code';

    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->boolean('in_promo_bar')->default(false)->after('is_active');
            $table->string('promo_bar_text', 90)->nullable()->after('in_promo_bar');
            $table->index('in_promo_bar');
        });

        DB::table('promo_codes')->where('code', self::OLD_CODE)->whereNull('deleted_at')
            ->update(['in_promo_bar' => true, 'promo_bar_text' => self::OLD_TEXT]);
    }

    public function down(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->dropIndex(['in_promo_bar']);
            $table->dropColumn(['in_promo_bar', 'promo_bar_text']);
        });
    }
};
