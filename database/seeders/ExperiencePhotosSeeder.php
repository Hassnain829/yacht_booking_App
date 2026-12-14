<?php

namespace Database\Seeders;

use App\Models\Experience;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Phase 10.A: gives the starting experiences their new Chicago photos (config/demo.php → `image`), for a
 * database seeded before the redesign. CatalogSeeder never overwrites an existing experience, so this is a
 * separate, one-time step: `php artisan db:seed --class=ExperiencePhotosSeeder --force`.
 *
 * It replaces the photo of every experience listed in config/demo.php (matched by slug, the Trash included)
 * through MediaService and deletes the old file once the row is saved. A photo the admin uploaded is replaced
 * too — after this, change photos in Admin → Experiences.
 */
class ExperiencePhotosSeeder extends Seeder
{
    use SeedsImages;

    public function run(): void
    {
        foreach (config('demo.experiences') as $data) {
            $experience = Experience::withTrashed()->where('slug', $data['slug'])->first();
            if ($experience === null) {
                continue;
            }

            $old = $experience->image_path;
            $new = $this->media()->storeImage($this->designImage($data['image']), 'experiences', variants: false)->path;

            DB::transaction(fn () => $experience->update(['image_path' => $new])); // model events clear the catalog cache
            if ($old !== null && $old !== $new) {
                $this->media()->deleteFiles('public', [$old]);
            }
        }
    }
}
