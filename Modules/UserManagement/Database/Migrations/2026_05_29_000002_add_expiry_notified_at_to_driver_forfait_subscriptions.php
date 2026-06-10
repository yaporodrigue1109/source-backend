<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute la colonne expiry_notified_at à driver_forfait_subscriptions
     * pour éviter d'envoyer la notification plusieurs fois.
     */
    public function up(): void
    {
        Schema::table('driver_forfait_subscriptions', function (Blueprint $table) {
            $table->timestamp('expiry_notified_at')->nullable()->after('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('driver_forfait_subscriptions', function (Blueprint $table) {
            $table->dropColumn('expiry_notified_at');
        });
    }
};
