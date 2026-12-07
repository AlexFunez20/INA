<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('titulos', fn (Blueprint $table) => $table->json('datos_ip_excel')->nullable());
    }

    public function down(): void
    {
        Schema::table('titulos', fn (Blueprint $table) => $table->dropColumn('datos_ip_excel'));
    }
};
