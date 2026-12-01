<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('titulo_id')->constrained('titulos');
            $table->string('tipo', 20);
            $table->date('fecha');
            $table->string('lugar', 150);
            $table->string('responsable', 150);
            $table->text('observaciones')->nullable();
            $table->timestamps();

            $table->unique(['titulo_id', 'tipo']);
            $table->index(['fecha', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_inventario');
    }
};
