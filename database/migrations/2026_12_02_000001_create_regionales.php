<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regionales', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150)->unique();
            $table->timestamps();
        });

        $regional = DB::table('regionales')->insertGetId([
            'nombre' => 'Litoral Atlántico', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('regional_id')->nullable()->constrained('regionales')->restrictOnDelete();
            $table->string('rol', 30)->default('operador_regional');
            $table->string('telefono', 30)->nullable();
            $table->boolean('activo')->default(true);
        });
        DB::table('users')->update(['regional_id' => $regional]);
        $administrador = DB::table('users')->where('email', config('inventario.admin_email'))->value('id');
        if ($administrador) {
            DB::table('users')->where('id', $administrador)->update(['rol' => 'administrador_general']);
        }

        foreach (['titulos', 'beneficiarios', 'envios_ip', 'historial_cambios'] as $nombre) {
            Schema::table($nombre, function (Blueprint $table) {
                $table->foreignId('regional_id')->nullable()->constrained('regionales')->restrictOnDelete();
            });
            DB::table($nombre)->update(['regional_id' => $regional]);
        }
    }

    public function down(): void
    {
        foreach (['historial_cambios', 'envios_ip', 'beneficiarios', 'titulos', 'users'] as $nombre) {
            Schema::table($nombre, fn (Blueprint $table) => $table->dropConstrainedForeignId('regional_id'));
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['rol', 'telefono', 'activo']));
        Schema::dropIfExists('regionales');
    }
};
