<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use App\Models\Concerns\PerteneceARegional;
use App\Models\Concerns\RegistraHistorial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Beneficiario extends Model
{
    use PerteneceARegional, RegistraHistorial, SoftDeletes;

    protected $fillable = ['nombre', 'identidad', 'rtn', 'sexo', 'telefono', 'direccion', 'tipo'];

    protected function sexo(): Attribute
    {
        return Attribute::make(
            get: fn (?string $valor) => match ($valor) {
                'M', 'm' => 'masculino',
                'F', 'f' => 'femenino',
                default => $valor,
            },
            set: fn (?string $valor) => match ($valor) {
                'masculino' => 'M',
                'femenino' => 'F',
                default => $valor,
            },
        );
    }

    public function titulos(): HasMany
    {
        return $this->hasMany(Titulo::class);
    }
}
