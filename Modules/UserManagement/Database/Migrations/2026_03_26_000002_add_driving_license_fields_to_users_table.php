<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'driving_license_number')) {
                    $table->string('driving_license_number', 191)
                        ->nullable()
                        ->after('identification_number');
                }

                if (!Schema::hasColumn('users', 'driving_license_expire_date')) {
                    $table->date('driving_license_expire_date')
                        ->nullable()
                        ->after('driving_license_number');
                }

                if (!Schema::hasColumn('users', 'driving_license_images')) {
                    $table->json('driving_license_images')
                        ->nullable()
                        ->after('identification_image');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (Schema::hasColumn('users', 'driving_license_images')) {
                    $table->dropColumn('driving_license_images');
                }

                if (Schema::hasColumn('users', 'driving_license_expire_date')) {
                    $table->dropColumn('driving_license_expire_date');
                }

                if (Schema::hasColumn('users', 'driving_license_number')) {
                    $table->dropColumn('driving_license_number');
                }
            });
        }
    }
};
