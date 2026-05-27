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
        Schema::create('driver_forfait_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_id')->index();
            $table->string('plan')->nullable();
            $table->json('category_ids')->nullable();
            $table->decimal('per_day_amount', 24, 8)->default(0);
            $table->unsignedInteger('days')->default(1);
            $table->decimal('total_amount', 24, 8)->default(0);
            $table->timestamp('previous_expires_at')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('driver_forfait_subscriptions');
    }
};
