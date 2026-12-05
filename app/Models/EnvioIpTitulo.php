<?php

namespace App\Models;

use App\Models\Concerns\RegistraHistorial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnvioIpTitulo extends Model
{
    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('regional', function ($query): void {
            if (request()->attributes->has('regional_id')) {
                $query->whereHas('titulo');
            }
        });
    }

    use RegistraHistorial;

    protected $table = 'envio_ip_titulos';

    protected $fillable = ['envio_ip_id', 'titulo_id', 'fecha_retorno', 'observaciones_retorno'];

    protected function casts(): array
    {
        return ['fecha_retorno' => 'date:Y-m-d'];
    }

    public function envio(): BelongsTo
    {
        return $this->belongsTo(EnvioIp::class, 'envio_ip_id');
    }

    public function titulo(): BelongsTo
    {
        return $this->belongsTo(Titulo::class)->withTrashed();
    }
}