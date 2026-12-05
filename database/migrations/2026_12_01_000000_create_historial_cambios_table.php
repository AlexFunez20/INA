<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Historial de cambios (req. 40). Solo se agregan filas: nunca se editan ni se borran.
        Schema::create('historial_cambios', function (Blueprint $table) {
            $table->id();
            $table->string('modelo', 40);                 // titulo, beneficiario, orden_ingreso, abono, envio_ip...
            $table->unsignedBigInteger('registro_id');
            $table->string('accion', 20);                 // creado, modificado, anulado, eliminado, restaurado
            $table->json('cambios')->nullable();          // { campo: { antes, despues } }
            $table->text('motivo')->nullable();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['modelo', 'registro_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_cambios');
    }
};