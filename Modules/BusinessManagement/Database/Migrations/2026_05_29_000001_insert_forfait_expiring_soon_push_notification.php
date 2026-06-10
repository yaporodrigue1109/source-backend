<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('firebase_push_notifications')->insert([
            'name'           => 'forfait_expiring_soon',
            'value'          => 'Votre forfait expire dans 1 heure. Pensez à le renouveler pour continuer à recevoir des courses.',
            'dynamic_values' => json_encode(['{driverName}']),
            'status'         => 1,
            'type'           => 'others',
            'group'          => 'forfait',
            'action'         => 'forfait_expiring_soon',
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('firebase_push_notifications')
            ->where(['name' => 'forfait_expiring_soon', 'group' => 'forfait'])
            ->delete();
    }
};
