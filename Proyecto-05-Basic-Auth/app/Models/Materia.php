<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Materia extends Model
{
    use HasFactory;

    protected $table = 'materias';

    protected $fillable = [
        'codigo',
        'nombre',
        'creditos',
    ];

    protected function casts(): array
    {
        return [
            'creditos' => 'integer',
        ];
    }

    /** Una materia puede aparecer en muchas matrículas. */
    public function matriculas(): HasMany
    {
        return $this->hasMany(Matricula::class);
    }
}
