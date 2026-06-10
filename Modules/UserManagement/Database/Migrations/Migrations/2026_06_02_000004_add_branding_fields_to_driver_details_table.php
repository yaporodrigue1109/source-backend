<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('driver_details', function (Blueprint $table) {
            $table->boolean('branding_enabled')->default(false)->after('forfait_expires_at');
            $table->unsignedInteger('branding_months')->default(0)->after('branding_enabled');
            $table->decimal('branding_monthly_amount', 10, 2)->default(5000)->after('branding_months');
            $table->decimal('branding_total_amount', 10, 2)->default(0)->after('branding_monthly_amount');
            $table->timestamp('branding_started_at')->nullable()->after('branding_total_amount');
            $table->timestamp('branding_expires_at')->nullable()->after('branding_started_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('driver_details', function (Blueprint $table) {
            $table->dropColumn([
                'branding_enabled',
                'branding_months',
                'branding_monthly_amount',
                'branding_total_amount',
                'branding_started_at',
                'branding_expires_at',
            ]);
        });
    }
};
