<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCategorieDriverTable extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('categorie_driver')) {
            Schema::create('categorie_driver', function (Blueprint $table) {
                $table->id();
                $table->string('lib_categ_driver');
                $table->string('flag_categ_driver')->nullable();
                $table->string('code_categ_driver')->unique();
                $table->timestamps();
            });

            // Insert default categories
            DB::table('categorie_driver')->insert([
                ['lib_categ_driver' => 'Partenaire', 'flag_categ_driver' => '', 'code_categ_driver' => 'PART', 'created_at' => now(), 'updated_at' => now()],
                ['lib_categ_driver' => 'Chauffeur', 'flag_categ_driver' => '', 'code_categ_driver' => 'DRIVER', 'created_at' => now(), 'updated_at' => now()],
                ['lib_categ_driver' => 'Livreur', 'flag_categ_driver' => '', 'code_categ_driver' => 'LIVREUR', 'created_at' => now(), 'updated_at' => now()],
            ]);
        }
    }

    public function down()
    {
        Schema::dropIfExists('categorie_driver');
    }
}
