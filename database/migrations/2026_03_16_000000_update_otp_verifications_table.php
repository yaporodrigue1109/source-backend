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
        if (!Schema::hasTable('otp_verifications')) {
            Schema::create('otp_verifications', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('phone_or_email', 255);
                $table->string('otp', 255);
                $table->tinyInteger('is_used')->default(0);
                $table->tinyInteger('is_temp_blocked')->default(0);
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
                $table->integer('failed_attempt')->default(0);
                $table->timestamp('blocked_at')->nullable();
            });
        } else {
            Schema::table('otp_verifications', function (Blueprint $table) {
                if (!Schema::hasColumn('otp_verifications', 'phone_or_email')) {
                    $table->string('phone_or_email', 255)->after('id');
                }
                if (!Schema::hasColumn('otp_verifications', 'otp')) {
                    $table->string('otp', 255)->after('phone_or_email');
                }
                if (!Schema::hasColumn('otp_verifications', 'is_used')) {
                    $table->tinyInteger('is_used')->default(0)->after('otp');
                }
                if (!Schema::hasColumn('otp_verifications', 'is_temp_blocked')) {
                    $table->tinyInteger('is_temp_blocked')->default(0)->after('is_used');
                }
                if (!Schema::hasColumn('otp_verifications', 'expires_at')) {
                    $table->timestamp('expires_at')->nullable()->after('is_temp_blocked');
                }
                if (!Schema::hasColumn('otp_verifications', 'failed_attempt')) {
                    $table->integer('failed_attempt')->default(0)->after('expires_at');
                }
                if (!Schema::hasColumn('otp_verifications', 'blocked_at')) {
                    $table->timestamp('blocked_at')->nullable()->after('failed_attempt');
                }
                if (!Schema::hasColumn('otp_verifications', 'created_at')) {
                    $table->timestamp('created_at')->nullable()->after('blocked_at');
                }
                if (!Schema::hasColumn('otp_verifications', 'updated_at')) {
                    $table->timestamp('updated_at')->nullable()->after('created_at');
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
        if (Schema::hasTable('otp_verifications')) {
            Schema::dropIfExists('otp_verifications');
        }
    }
};
