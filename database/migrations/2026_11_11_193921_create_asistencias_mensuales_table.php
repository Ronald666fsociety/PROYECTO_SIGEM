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
        Schema::create('asistencias_mensuales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('iglesia_id')->constrained('iglesias')->restrictOnDelete();
            $table->unsignedInteger('anio');
            $table->unsignedTinyInteger('mes');
            $table->unsignedInteger('total_asistencias');
            $table->unsignedTinyInteger('numero_reuniones');
            $table->date('fecha_registro');
            $table->string('fuente_datos', 150);
            $table->boolean('es_sintetico')->default(true);
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['iglesia_id', 'anio', 'mes']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('asistencias_mensuales');
    }
};
