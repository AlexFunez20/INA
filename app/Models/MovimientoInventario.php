<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MovimientoInventario extends Model
{
    public const ENTRADA = 'entrada';
    public const ENTREGA = 'entrega';

    protected $table = 'movimientos_inventario';

    protected $fillable = ['titulo_id', 'tipo', 'fecha', 'lugar', 'responsable', 'observaciones'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d'];
    }
}
