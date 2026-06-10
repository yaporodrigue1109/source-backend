<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePaymentOrdersTable extends Migration
{
    public function up(): void
    {
        Schema::create('payment_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_id', 36)->index();
            $table->string('payment_method', 50)->index();
            $table->decimal('amount', 24, 2);
            $table->string('currency', 3)->default('XOF');
            $table->string('payment_number', 20)->nullable();

            $table->string('provider_order_id', 120)->nullable()->index();
            $table->string('provider_session_id', 120)->nullable()->index();
            $table->string('reference', 191)->nullable()->index();

            $table->string('status', 30)->default('initiated')->index();
            $table->text('launch_url')->nullable();
            $table->string('error_code', 100)->nullable();
            $table->text('error_message')->nullable();

            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->json('webhook_payload')->nullable();

            $table->timestamp('credited_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_orders');
    }
}
