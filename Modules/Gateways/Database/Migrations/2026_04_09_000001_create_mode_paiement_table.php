<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CreateModePaiementTable extends Migration
{
    public function up()
    {
        Schema::create('mode_paiement', function (Blueprint $table) {
            $table->uuid('id_mode_paiement')->primary();
            $table->string('lib_mode_paiement')->nullable();
            $table->string('code_mode_paiement')->unique();
            $table->string('logo_mode_paiement')->nullable();
            $table->tinyInteger('flag_mode_paiement')->default(1);
            $table->timestamps();
        });

        // seed a default Wave entry
        DB::table('mode_paiement')->insert([
            'id_mode_paiement' => (string) Str::uuid(),
            'lib_mode_paiement' => 'WAVE',
            'code_mode_paiement' => 'wave',
            'logo_mode_paiement' => null,
            'flag_mode_paiement' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down()
    {
        Schema::dropIfExists('mode_paiement');
    }
}

