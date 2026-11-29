<?php

namespace Database\Seeders;

use App\Models\Harbor;
use Illuminate\Database\Seeder;

/**
 * The ten Chicago Park District harbors (PLAN 6.1, user 2026-11-29): "Where is your boat kept?" in List your boat offers
 * all of them. A harbor the admin already has (same slug, the Trash too) is never touched, so the admin's edits stay.
 * New ones have no photo (the site shows the placeholder until the admin adds one) and appear on the public site
 * only once a boat there is listed (PublicCatalog). Safe to run again: `php artisan db:seed --class=ChicagoHarborsSeeder`.
 */
class ChicagoHarborsSeeder extends Seeder
{
    /** @var list<array{slug: string, name: string, area: string, address: ?string}> North to south. */
    public const HARBORS = [
        ['slug' => 'montrose', 'name' => 'Montrose Harbor', 'area' => 'Uptown', 'address' => null],
        ['slug' => 'belmont', 'name' => 'Belmont Harbor', 'area' => 'Lakeview', 'address' => '3600 N Recreation Dr, Chicago, IL'],
        ['slug' => 'diversey', 'name' => 'Diversey Harbor', 'area' => 'Lincoln Park', 'address' => null],
        ['slug' => 'dusable', 'name' => 'DuSable Harbor', 'area' => 'Downtown · Streeterville', 'address' => '111 N Jean Baptiste Pointe du Sable Lake Shore Dr, Chicago, IL'],
        ['slug' => 'monroe', 'name' => 'Monroe Harbor', 'area' => 'Grant Park', 'address' => null],
        ['slug' => 'burnham', 'name' => 'Burnham Harbor', 'area' => 'Museum Campus', 'address' => null],
        ['slug' => '31st-street', 'name' => '31st Street Harbor', 'area' => 'Bronzeville', 'address' => '3155 S DuSable Lake Shore Dr, Chicago, IL'],
        ['slug' => '59th-street', 'name' => '59th Street Harbor', 'area' => 'Jackson Park', 'address' => null],
        ['slug' => 'jackson-park-inner', 'name' => 'Jackson Park Inner Harbor', 'area' => 'Jackson Park', 'address' => '6400 S Lake Shore Dr, Chicago, IL'],
        ['slug' => 'jackson-park-outer', 'name' => 'Jackson Park Outer Harbor', 'area' => 'Jackson Park', 'address' => null],
    ];

    public function run(): void
    {
        $sort = (int) Harbor::withTrashed()->max('sort');
        foreach (self::HARBORS as $harbor) {
            if (Harbor::withTrashed()->where('slug', $harbor['slug'])->exists()) {
                continue;
            }
            Harbor::query()->create($harbor + [
                'map_query' => $harbor['name'].' Chicago IL',
                'is_active' => true,
                'owners_can_list' => true,
                'sort' => ++$sort,
            ]);
        }
    }
}
