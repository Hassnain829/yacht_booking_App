<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PLAN 6.1 (user, 2026-11-29): "Where is your boat kept?" offers every Chicago harbor where boats are kept, not our
 * boarding points. `owners_can_list` marks the harbors an owner may pick in List your boat; Navy Pier is a boarding
 * point only. The Chicago Park District harbors themselves come from ChicagoHarborsSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('harbors', 'owners_can_list')) {
            Schema::table('harbors', function (Blueprint $table) {
                $table->boolean('owners_can_list')->default(true)->after('is_active');
            });
        }
        DB::table('harbors')->where('slug', 'navypier')->update(['owners_can_list' => false]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('harbors', 'owners_can_list')) {
            Schema::table('harbors', function (Blueprint $table) {
                $table->dropColumn('owners_can_list');
            });
        }
    }
};
