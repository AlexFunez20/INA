<?php

namespace App\Models;

use App\Models\Concerns\PerteneceARegional;
use Illuminate\Database\Eloquent\Model;

class EmpresaAlDiaExcel extends Model
{
    use PerteneceARegional;

    protected $table = 'empresas_al_dia_excel';

    public $timestamps = false;

    protected $fillable = ['regional_id', 'expediente', 'nombre', 'filas'];

    protected function casts(): array
    {
        return ['filas' => 'array'];
    }
}
