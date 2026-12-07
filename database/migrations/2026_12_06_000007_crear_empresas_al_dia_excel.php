<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('empresas_al_dia_excel', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('regional_id')->constrained('regionales')->restrictOnDelete();
            $table->string('expediente', 50);
            $table->string('nombre', 200);
            $table->json('filas');
            $table->unique(['regional_id', 'expediente']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresas_al_dia_excel');
    }
};
