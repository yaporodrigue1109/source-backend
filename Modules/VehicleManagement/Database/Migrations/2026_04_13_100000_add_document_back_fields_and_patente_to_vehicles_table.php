<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('registration_card_back')->nullable()->after('registration_card');
            $table->string('technical_inspection_document_back')->nullable()->after('technical_inspection_document');
            $table->string('insurance_document_back')->nullable()->after('insurance_document');
            $table->string('patente_document')->nullable()->after('insurance_expiry_date');
            $table->string('patente_document_back')->nullable()->after('patente_document');
            $table->date('patente_expiry_date')->nullable()->after('patente_document_back');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn([
                'registration_card_back',
                'technical_inspection_document_back',
                'insurance_document_back',
                'patente_document',
                'patente_document_back',
                'patente_expiry_date',
            ]);
        });
    }
};