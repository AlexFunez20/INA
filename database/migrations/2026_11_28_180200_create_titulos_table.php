<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('titulos', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('numero')->nullable();
            $table->string('expediente', 50)->index();
            $table->foreignId('beneficiario_id')->constrained('beneficiarios');
            $table->foreignId('municipio_id')->constrained('municipios');
            $table->foreignId('tipo_titulo_id')->nullable()->constrained('tipos_titulo');
            $table->string('aldea', 150)->nullable();
            $table->decimal('area_has', 12, 6)->default(0);
            $table->date('fecha_incoado')->nullable();
            $table->date('fecha_emision')->nullable()->index();
            $table->decimal('valor_tierra', 14, 2)->default(0);
            $table->decimal('gastos_admon', 14, 2)->default(0);

            $table->string('estado', 30)->default('en_existencia')->index();
            $table->string('ubicacion_fisica', 150)->nullable();
            $table->text('observaciones')->nullable();
            $table->text('motivo_anulacion')->nullable();

            $table->string('reg_prop_numero', 50)->nullable();
            $table->string('reg_prop_tomo', 50)->nullable();
            $table->date('reg_prop_fecha')->nullable();
            $table->string('ina_numero', 50)->nullable();
            $table->string('ina_lista', 50)->nullable();
            $table->string('ina_rollo', 50)->nullable();
            $table->date('ina_fecha')->nullable();

            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('titulos');
    }
};