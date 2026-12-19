<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * 10.C.3–10.C.4: the website's page copy the admin edits (Admin → Website → Home page / Pages), one row per page
 * holding only what was changed (the rest is SiteContentService::DEFAULTS), and the home page's photo gallery
 * (Admin → Website → Gallery). The current gallery is copied in, so the website looks the same after migrating.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_contents', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('gallery_photos', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('image_path');
            $table->string('alt', 120);
            $table->string('caption', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'sort']);
        });

        $now = now();
        $photos = [
            ['images/site/skyline-night.webp', 'The Chicago skyline at dusk from Lake Michigan', 'Skyline at dusk'],
            ['images/site/woman-boat.webp', 'A guest standing on the bow of a yacht on open water', 'On the bow'],
            ['images/site/river-sunset.webp', 'The Chicago River reflecting the city at sunset', 'River at sunset'],
            ['images/site/motor-yacht.webp', 'A white motor yacht cruising at speed', 'Full speed ahead'],
            ['images/site/sunset-bigboat.webp', 'A large yacht at sunset', 'Golden hour'],
            ['images/site/ferris-wheel.webp', 'The Navy Pier Ferris wheel against a blue sky', 'Navy Pier'],
            ['images/site/river-boats.webp', 'Boats on the Chicago River between the bridges', 'River architecture'],
            ['images/site/yacht-dock-sunset.webp', 'A yacht at the dock at sunset', 'Back at the harbor'],
        ];
        DB::table('gallery_photos')->insert(array_map(fn (array $photo, int $i) => [
            'ulid' => strtolower((string) Str::ulid()), 'image_path' => $photo[0], 'alt' => $photo[1], 'caption' => $photo[2],
            'is_active' => true, 'sort' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
        ], $photos, array_keys($photos)));
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_photos');
        Schema::dropIfExists('site_contents');
    }
};
