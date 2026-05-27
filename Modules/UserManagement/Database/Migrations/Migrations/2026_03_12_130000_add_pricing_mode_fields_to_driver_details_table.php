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
            $table->string('pricing_mode')->default('commission')->after('service');
            $table->string('forfait_plan')->nullable()->after('pricing_mode');
            $table->decimal('forfait_daily_amount', 10, 2)->default(0)->after('forfait_plan');
            $table->json('forfait_categories')->nullable()->after('forfait_daily_amount');
            $table->timestamp('forfait_started_at')->nullable()->after('forfait_categories');
            $table->timestamp('forfait_expires_at')->nullable()->after('forfait_started_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('driver_details', function (Blueprint $table) {
            $table->dropColumn([
                'pricing_mode',
                'forfait_plan',
                'forfait_daily_amount',
                'forfait_categories',
                'forfait_started_at',
                'forfait_expires_at',
            ]);
        });
    }
};
