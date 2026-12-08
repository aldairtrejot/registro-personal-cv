<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $empleados = 'profesionalizacion.tbl_empleados';
        foreach (['nacionalidad', 'id_puesto_especifico', 'id_coordinacion'] as $column) {
            if (!Schema::hasColumn($empleados, $column)) {
                Schema::table($empleados, function (Blueprint $table) use ($column) {
                    if ($column === 'nacionalidad') {
                        $table->string($column, 20)->nullable();
                    } else {
                        $table->integer($column)->nullable();
                    }
                });
            }
        }

        $estudios = 'profesionalizacion.tbl_cv_estudios_academicos';
        foreach (['id_carrera_especifica', 'id_carrera_generica', 'id_area_estudios'] as $column) {
            if (!Schema::hasColumn($estudios, $column)) {
                Schema::table($estudios, fn (Blueprint $table) => $table->integer($column)->nullable());
            }
        }
    }

    public function down(): void
    {
        // Se conservan las selecciones capturadas al revertir la aplicación.
    }
};
