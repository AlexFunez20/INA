<?php

namespace App\Models;

use App\Models\Concerns\PerteneceARegional;
use App\Models\Concerns\RegistraHistorial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Beneficiario extends Model
{
    use PerteneceARegional, RegistraHistorial, SoftDeletes;

    protected $fillable = ['nombre', 'identidad', 'rtn', 'sexo', 'telefono', 'direccion', 'tipo'];

    public function titulos(): HasMany
    {
        return $this->hasMany(Titulo::class);
    }
}