<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Municipio extends Model
{
    protected $fillable = ['nombre'];

    public function titulos(): HasMany
    {
        return $this->hasMany(Titulo::class);
    }
}