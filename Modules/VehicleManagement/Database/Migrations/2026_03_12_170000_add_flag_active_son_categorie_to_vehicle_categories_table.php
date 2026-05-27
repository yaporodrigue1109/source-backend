<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vehicle_categories', function (Blueprint $table) {
            if (!Schema::hasColumn('vehicle_categories', 'flag_active_son_categorie')) {
                $table->boolean('flag_active_son_categorie')->default(false)->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_categories', function (Blueprint $table) {
            if (Schema::hasColumn('vehicle_categories', 'flag_active_son_categorie')) {
                $table->dropColumn('flag_active_son_categorie');
            }
        });
    }
};
