<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Abono extends Model
{
    use SoftDeletes;

    protected $table = 'abonos';

    public const ESTADO_ACTIVO = 'activo';
    public const ESTADO_ANULADO = 'anulado';

    // monto y estado NO son fillable: el monto es la suma del desglose y el estado cambia solo al anular.
    protected $fillable = [
        'numero_recibo', 'fecha',
        'valor_tierra', 'gastos_admon', 'otros_ingresos',
        'forma_pago', 'descripcion',
    ];

    protected $attributes = ['estado' => self::ESTADO_ACTIVO];

    protected function casts(): array
    {
        return [
            'fecha' => 'date:Y-m-d',
            'valor_tierra' => 'decimal:2',
            'gastos_admon' => 'decimal:2',
            'otros_ingresos' => 'decimal:2',
            'monto' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $abono): void {
            $abono->monto = OrdenIngreso::aMonto(
                OrdenIngreso::centavos($abono->valor_tierra)
                + OrdenIngreso::centavos($abono->gastos_admon)
                + OrdenIngreso::centavos($abono->otros_ingresos)
            );
        });
    }

    public function orden(): BelongsTo
    {
        return $this->belongsTo(OrdenIngreso::class, 'orden_ingreso_id')->withTrashed();
    }
}
