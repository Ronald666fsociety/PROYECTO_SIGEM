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
        Schema::table('conteos_membresia', function (Blueprint $table) {
            $table->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fecha_validacion')->nullable();
            $table->string('observacion_validacion', 500)->nullable();
        });
        Schema::create('conteos_membresia_revisiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conteo_membresia_id')->constrained('conteos_membresia')->restrictOnDelete();
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos');
            $table->string('motivo', 500);
            $table->foreignId('realizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conteos_membresia_revisiones');
        Schema::table('conteos_membresia', function (Blueprint $table) {
            $table->dropConstrainedForeignId('validado_por');
            $table->dropColumn(['fecha_validacion', 'observacion_validacion']);
        });
    }
};
