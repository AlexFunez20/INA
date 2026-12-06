<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cierres_regionales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('regional_id')->constrained('regionales');
            $table->date('periodo');
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('datos');
            $table->timestamp('created_at');
            $table->unique(['regional_id', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cierres_regionales');
    }
};
