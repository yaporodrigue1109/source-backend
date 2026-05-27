<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'company_name')) {
                    $table->string('company_name')->nullable()->after('user_level_id');
                }
            });
        }

        if (Schema::hasTable('driver_details')) {
            Schema::table('driver_details', function (Blueprint $table) {
                if (!Schema::hasColumn('driver_details', 'partner_type')) {
                    $table->string('partner_type')->nullable()->after('availability_status');
                }
                if (!Schema::hasColumn('driver_details', 'partner_person_type')) {
                    $table->string('partner_person_type')->nullable()->after('partner_type');
                }
                if (!Schema::hasColumn('driver_details', 'partner_vehicle_count')) {
                    $table->integer('partner_vehicle_count')->nullable()->after('partner_person_type');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (Schema::hasColumn('users', 'company_name')) {
                    $table->dropColumn('company_name');
                }
            });
        }

        if (Schema::hasTable('driver_details')) {
            Schema::table('driver_details', function (Blueprint $table) {
                if (Schema::hasColumn('driver_details', 'partner_type')) {
                    $table->dropColumn('partner_type');
                }
                if (Schema::hasColumn('driver_details', 'partner_person_type')) {
                    $table->dropColumn('partner_person_type');
                }
                if (Schema::hasColumn('driver_details', 'partner_vehicle_count')) {
                    $table->dropColumn('partner_vehicle_count');
                }
            });
        }
    }
};
