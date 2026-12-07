<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anexos_inventario_excel', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('regional_id')->constrained('regionales')->restrictOnDelete();
            $table->string('hoja', 30);
            $table->longText('filas');
            $table->unique(['regional_id', 'hoja']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anexos_inventario_excel');
    }
};
