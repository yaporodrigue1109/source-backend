<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        $categories = ['Fariman', 'Choco', 'Gbonhi'];

        foreach ($categories as $name) {
            $existing = DB::table('vehicle_categories')->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();

            if ($existing) {
                DB::table('vehicle_categories')
                    ->where('id', $existing->id)
                    ->update([
                        'is_active' => 1,
                        'updated_at' => now(),
                    ]);
                continue;
            }

            DB::table('vehicle_categories')->insert([
                'id' => (string) Str::uuid(),
                'name' => $name,
                'description' => 'Catégorie véhicule ' . ucfirst($name),
                'image' => 'vehicle/category/default.png',
                'type' => 'ride_request',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
    }
};
