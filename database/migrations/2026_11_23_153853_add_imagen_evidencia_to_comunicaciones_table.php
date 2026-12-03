<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comunicaciones', function (Blueprint $table): void {
            if (! Schema::hasColumn('comunicaciones', 'imagen_evidencia')) {
                $table->string('imagen_evidencia')->nullable()->after('contenido');
            }
        });
    }

    public function down(): void
    {
        Schema::table('comunicaciones', function (Blueprint $table): void {
            if (Schema::hasColumn('comunicaciones', 'imagen_evidencia')) {
                $table->dropColumn('imagen_evidencia');
            }
        });
    }
};
