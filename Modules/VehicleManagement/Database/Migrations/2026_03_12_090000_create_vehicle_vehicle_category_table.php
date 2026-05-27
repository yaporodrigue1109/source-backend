<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vehicle_vehicle_category', function (Blueprint $table) {
            $table->foreignUuid('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignUuid('vehicle_category_id')->constrained('vehicle_categories')->cascadeOnDelete();
            $table->primary(['vehicle_id', 'vehicle_category_id'], 'vehicle_vehicle_category_pk');
        });

        $vehicles = DB::table('vehicles')->select(['id', 'category_id', 'category_ids'])->get();

        foreach ($vehicles as $vehicle) {
            $categoryIds = [];

            if (!empty($vehicle->category_ids)) {
                $decoded = json_decode($vehicle->category_ids, true);
                if (is_array($decoded)) {
                    $categoryIds = $decoded;
                }
            }

            if (empty($categoryIds) && !empty($vehicle->category_id)) {
                $categoryIds = [$vehicle->category_id];
            }

            $categoryIds = array_values(array_unique(array_filter($categoryIds)));

            foreach ($categoryIds as $categoryId) {
                DB::table('vehicle_vehicle_category')->updateOrInsert([
                    'vehicle_id' => $vehicle->id,
                    'vehicle_category_id' => $categoryId,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_vehicle_category');
    }
};
