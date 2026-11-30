<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UbicacionFisica extends Model
{
    protected $table = 'ubicaciones_fisicas';

    protected $fillable = ['nombre'];
}