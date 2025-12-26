<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoadHazardCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name_en' => 'Speed bump', 'name_fr' => 'Dos d’âne', 'name_ar' => 'مطبة', 'slug' => 'speed_bump', 'icon' => 'speed-bump', 'is_active' => 1],
            ['name_en' => 'Pothole',    'name_fr' => 'Nid-de-poule', 'name_ar' => 'حفرة', 'slug' => 'pothole',    'icon' => 'pothole',    'is_active' => 1],
        ];

        foreach ($categories as $cat) {
            DB::table('road_hazard_categories')->updateOrInsert(
                ['slug' => $cat['slug']],
                [
                    'name_en' => $cat['name_en'],
                    'name_fr' => $cat['name_fr'],
                    'name_ar' => $cat['name_ar'],
                    'icon'    => $cat['icon'],
                    'is_active' => true,
                ]
            );
        }
    }
}
