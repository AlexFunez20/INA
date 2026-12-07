<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('regionales', fn (Blueprint $table) => $table->unsignedInteger('ultimo_numero_titulo')->default(0));

        DB::transaction(function (): void {
            $regionales = DB::table('regionales')->orderBy('id')->lockForUpdate()->pluck('id');
            foreach ($regionales->push(null) as $regional) {
                $titulos = DB::table('titulos')->where('regional_id', $regional);
                $numero = (int) (clone $titulos)->max('numero');
                (clone $titulos)->where(fn ($query) => $query->whereNull('numero')->orWhere('numero', 0))
                    ->chunkById(500, function ($filas) use (&$numero): void {
                        foreach ($filas as $titulo) {
                            DB::table('titulos')->where('id', $titulo->id)->update(['numero' => ++$numero]);
                        }
                    });

                DB::table('regionales')->where('id', $regional)->update(['ultimo_numero_titulo' => $numero]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('regionales', fn (Blueprint $table) => $table->dropColumn('ultimo_numero_titulo'));
    }
};
