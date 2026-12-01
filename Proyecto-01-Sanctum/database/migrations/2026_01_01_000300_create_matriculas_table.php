<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('matriculas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estudiante_id')->constrained('estudiantes')->cascadeOnDelete();
            $table->foreignId('materia_id')->constrained('materias')->cascadeOnDelete();
            $table->string('periodo', 20);
            $table->date('fecha_matricula');
            $table->timestamps();

            $table->unique(['estudiante_id', 'materia_id', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matriculas');
    }
};
