<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->unsignedSmallInteger('vehicle_year')->nullable()->after('fuel_type');
            $table->string('vehicle_color')->nullable()->after('vehicle_year');

            $table->string('registration_card')->nullable()->after('vehicle_color');
            $table->string('technical_inspection_document')->nullable()->after('registration_card');
            $table->date('technical_inspection_expiry_date')->nullable()->after('technical_inspection_document');
            $table->string('insurance_document')->nullable()->after('technical_inspection_expiry_date');
            $table->date('insurance_expiry_date')->nullable()->after('insurance_document');

            $table->string('vehicle_front_image')->nullable()->after('insurance_expiry_date');
            $table->string('vehicle_back_image')->nullable()->after('vehicle_front_image');
            $table->string('vehicle_left_image')->nullable()->after('vehicle_back_image');
            $table->string('vehicle_right_image')->nullable()->after('vehicle_left_image');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn([
                'vehicle_year',
                'vehicle_color',
                'registration_card',
                'technical_inspection_document',
                'technical_inspection_expiry_date',
                'insurance_document',
                'insurance_expiry_date',
                'vehicle_front_image',
                'vehicle_back_image',
                'vehicle_left_image',
                'vehicle_right_image',
            ]);
        });
    }
};
