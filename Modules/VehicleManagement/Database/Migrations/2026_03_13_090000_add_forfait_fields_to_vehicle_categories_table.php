<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vehicle_categories', function (Blueprint $table) {
            if (!Schema::hasColumn('vehicle_categories', 'montant')) {
                $table->double('montant')->default(0)->after('type');
            }
            if (!Schema::hasColumn('vehicle_categories', 'ordre_priorite')) {
                $table->unsignedInteger('ordre_priorite')->default(1)->after('montant');
            }
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_categories', function (Blueprint $table) {
            if (Schema::hasColumn('vehicle_categories', 'ordre_priorite')) {
                $table->dropColumn('ordre_priorite');
            }
            if (Schema::hasColumn('vehicle_categories', 'montant')) {
                $table->dropColumn('montant');
            }
        });
    }
};
