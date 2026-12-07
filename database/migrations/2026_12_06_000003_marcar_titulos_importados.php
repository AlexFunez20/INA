<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('titulos', fn (Blueprint $table) => $table->boolean('importado_inventario')->default(false));
    }

    public function down(): void
    {
        Schema::table('titulos', fn (Blueprint $table) => $table->dropColumn('importado_inventario'));
    }
};
