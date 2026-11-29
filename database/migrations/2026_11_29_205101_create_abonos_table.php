<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('abonos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_ingreso_id')->constrained('ordenes_ingreso');
            $table->string('numero_recibo', 30)->unique();   // un recibo anulado conserva su número
            $table->date('fecha')->index();

            // Desglose del pago - se necesita para el libro diario y la tarjeta control de pago
            $table->decimal('valor_tierra', 14, 2)->default(0);
            $table->decimal('gastos_admon', 14, 2)->default(0);
            $table->decimal('otros_ingresos', 14, 2)->default(0);
            $table->decimal('monto', 14, 2)->default(0);     // lo calcula el modelo (suma del desglose)

            $table->string('forma_pago', 30)->nullable();
            $table->string('descripcion', 255)->nullable();

            $table->string('estado', 20)->default('activo')->index(); // activo o anulado
            $table->text('motivo_anulacion')->nullable();

            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abonos');
    }
};
