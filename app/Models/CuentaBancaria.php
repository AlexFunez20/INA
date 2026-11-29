<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CuentaBancaria extends Model
{
    protected $table = 'cuentas_bancarias';

    // El concepto no se puede cambiar porque lo usa la boleta BANADESA para saber que cuenta va en cada renglon
    protected $fillable = ['nombre', 'numero_cuenta', 'banco'];
}
