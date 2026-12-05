<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un envío al Instituto de la Propiedad puede llevar varios títulos.
        Schema::create('envios_ip', function (Blueprint $table) {
            $table->id();
            $table->date('fecha')->index();
            $table->string('referencia', 100);
            $table->string('responsable', 150);
            $table->text('observaciones')->nullable();
            $table->timestamps();
        });

        // Cada título del envío, con su fecha de retorno cuando regresa.
        Schema::create('envio_ip_titulos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('envio_ip_id')->constrained('envios_ip');
            $table->foreignId('titulo_id')->constrained('titulos');
            $table->date('fecha_retorno')->nullable()->index();
            $table->text('observaciones_retorno')->nullable();
            $table->timestamps();

            $table->index(['titulo_id', 'fecha_retorno']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('envio_ip_titulos');
        Schema::dropIfExists('envios_ip');
    }
};