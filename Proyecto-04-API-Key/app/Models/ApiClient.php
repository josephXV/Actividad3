<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiClient extends Model
{
    protected $fillable = ['nombre', 'key_prefix', 'key_hash'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }
}
