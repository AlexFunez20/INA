<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordenes_ingreso', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 30)->unique();
            $table->date('fecha')->index();
            $table->foreignId('titulo_id')->constrained('titulos');

            $table->decimal('valor_tierra', 14, 2)->default(0);
            $table->decimal('gastos_admon', 14, 2)->default(0);
            $table->decimal('otros_ingresos', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);       // lo calcula el modelo

            $table->string('forma_pago', 20)->default('contado');  // contado o credito
            $table->unsignedSmallInteger('num_cuotas')->nullable();
            $table->string('tipo_cuota', 30)->nullable();           // anual, mensual, etc.

            $table->string('estado', 20)->default('pendiente')->index(); // pendiente, con_abonos, pagada, anulada
            $table->text('observaciones')->nullable();
            $table->text('motivo_anulacion')->nullable();

            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordenes_ingreso');
    }
};
