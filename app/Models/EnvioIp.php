<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EnvioIp extends Model
{
    protected $table = 'envios_ip';

    protected $fillable = ['fecha', 'referencia', 'responsable', 'observaciones'];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d'];
    }

    public function titulos(): HasMany
    {
        return $this->hasMany(EnvioIpTitulo::class, 'envio_ip_id');
    }
}