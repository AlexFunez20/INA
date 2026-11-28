<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TipoTitulo extends Model
{
    protected $table = 'tipos_titulo';

    protected $fillable = ['nombre'];
}