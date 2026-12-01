<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Matricula extends Model
{
    use HasFactory;

    protected $table = 'matriculas';

    protected $fillable = [
        'estudiante_id',
        'materia_id',
        'periodo',
        'fecha_matricula',
    ];

    protected function casts(): array
    {
        return [
            'fecha_matricula' => 'date:Y-m-d',
        ];
    }

    /** Cada matrícula pertenece a un estudiante. */
    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class);
    }

    /** Cada matrícula pertenece a una materia. */
    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }
}
