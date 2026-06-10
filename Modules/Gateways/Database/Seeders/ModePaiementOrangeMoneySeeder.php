<?php

namespace Modules\Gateways\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Gateways\Entities\ModePaiement;

class ModePaiementOrangeMoneySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $existing = ModePaiement::query()
            ->where('code_mode_paiement', 'orange_money')
            ->first();

        if ($existing) {
            $existing->update([
                'lib_mode_paiement' => 'Rechargement ORANGE MONNEY',
                'logo_mode_paiement' => null,
                'flag_mode_paiement' => 1,
            ]);

            return;
        }

        ModePaiement::query()->create([
            'id_mode_paiement' => (string) Str::uuid(),
            'lib_mode_paiement' => 'Rechargement ORANGE MONNEY',
            'code_mode_paiement' => 'orange_money',
            'logo_mode_paiement' => null,
            'flag_mode_paiement' => 1,
        ]);
    }
}
