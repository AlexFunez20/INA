<?php

namespace App\Models;

use App\Models\Concerns\RegistraHistorial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;

class Abono extends Model
{
    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('regional', function ($query): void {
            if (request()->attributes->has('regional_id')) {
                $query->whereHas('orden.titulo');
            }
        });
    }

    use RegistraHistorial, SoftDeletes;

    protected $table = 'abonos';

    public const ESTADO_ACTIVO = 'activo';
    public const ESTADO_ANULADO = 'anulado';

    // monto y estado NO son fillable: el monto es la suma del desglose y el estado cambia solo al anular.
    protected $fillable = [
        'numero_recibo', 'fecha',
        'valor_tierra', 'gastos_admon', 'otros_ingresos',
        'forma_pago', 'descripcion', 'banco',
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

    /** Filtros del libro diario: año, rango de fechas, estado (activo o anulado) y búsqueda por recibo, nombre, identidad o RTN. */
    public function scopeLibroDiario(Builder $query, array $f): Builder
    {
        return $query
            ->when($f['anio'] ?? null, fn ($q, $v) => $q->whereYear('fecha', $v))
            ->when($f['desde'] ?? null, fn ($q, $v) => $q->whereDate('fecha', '>=', $v))
            ->when($f['hasta'] ?? null, fn ($q, $v) => $q->whereDate('fecha', '<=', $v))
            ->when($f['estado'] ?? null, fn ($q, $v) => $q->where('estado', $v))
            ->when(filled($f['buscar'] ?? null), function ($q) use ($f) {
                $t = $f['buscar'];

                $q->where(function ($q) use ($t) {
                    $q->where('numero_recibo', 'like', "%{$t}%")
                        ->orWhereHas('orden.titulo.beneficiario', fn ($b) => $b
                            ->where('nombre', 'like', "%{$t}%")
                            ->orWhere('identidad', 'like', "%{$t}%")
                            ->orWhere('rtn', 'like', "%{$t}%"));
                });
            });
    }
}