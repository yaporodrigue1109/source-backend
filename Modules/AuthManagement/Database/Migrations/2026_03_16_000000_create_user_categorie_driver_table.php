<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUserCategorieDriverTable extends Migration
{
    public function up()
    {
        Schema::create('user_categorie_driver', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('categorie_driver_id');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('user_categorie_driver');
    }
}
