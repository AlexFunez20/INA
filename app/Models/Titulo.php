<?php

namespace App\Models;

use App\Models\Concerns\PerteneceARegional;
use App\Models\Concerns\RegistraHistorial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Titulo extends Model
{
    use PerteneceARegional, RegistraHistorial, SoftDeletes;

    protected $table = 'titulos';

    // Estados del título (los mismos nombres los usan Laura y Jose Daniel)
    public const ESTADO_EN_EXISTENCIA = 'en_existencia';
    public const ESTADO_EN_IP = 'en_ip';
    public const ESTADO_PAGADO_NO_ENTREGADO = 'pagado_no_entregado';
    public const ESTADO_ENTREGADO = 'entregado';
    public const ESTADO_ANULADO = 'anulado';

    // El estado NO se puede modificar desde el formulario: lo cambian los movimientos.
    protected $fillable = [
        'cartera_empresa_excel',
        'expediente', 'beneficiario_id', 'municipio_id', 'tipo_titulo_id',
        'aldea', 'area_has', 'fecha_incoado', 'fecha_emision', 'valor_tierra', 'gastos_admon',
        'ubicacion_fisica', 'observaciones',
        'reg_prop_numero', 'reg_prop_tomo', 'reg_prop_fecha',
        'ina_numero', 'ina_lista', 'ina_rollo', 'ina_fecha',
    ];

    protected $attributes = ['estado' => self::ESTADO_EN_EXISTENCIA];

    protected function casts(): array
    {
        return [
            'area_has' => 'decimal:6',
            'cartera_empresa_excel' => 'array',
            'datos_ip_excel' => 'array',
            'valor_tierra' => 'decimal:2',
            'gastos_admon' => 'decimal:2',
            'fecha_incoado' => 'date:Y-m-d',
            'fecha_emision' => 'date:Y-m-d',
            'reg_prop_fecha' => 'date:Y-m-d',
            'ina_fecha' => 'date:Y-m-d',
        ];
    }

    protected function performInsert(Builder $query): bool
    {
        return $this->getConnection()->transaction(function () use ($query): bool {
            $this->regional_id ??= request()->attributes->get('regional_id')
                ?? Regional::query()->oldest('id')->value('id');
            $regionales = $this->getConnection()->table('regionales')->where('id', $this->regional_id);
            $ultimo = $regionales->lockForUpdate()->value('ultimo_numero_titulo');

            $this->numero ??= (int) $ultimo + 1;
            if (! parent::performInsert($query)) {
                return false;
            }

            if ($this->numero > $ultimo) {
                $regionales->update(['ultimo_numero_titulo' => $this->numero]);
            }

            return true;
        });
    }

    public function beneficiario(): BelongsTo
    {
        return $this->belongsTo(Beneficiario::class)->withTrashed();
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
    }

    public function tipoTitulo(): BelongsTo
    {
        return $this->belongsTo(TipoTitulo::class);
    }

    /**
     * Estado que le toca al título cuando está en las oficinas del INA: "pagado no entregado" si tiene una
     * orden de ingreso pagada (vigente) y "en existencia" si no. Las órdenes anuladas no cuentan.
     */
    public function estadoSegunPago(): string
    {
        $pagado = OrdenIngreso::where('titulo_id', $this->id)
            ->where('estado', OrdenIngreso::ESTADO_PAGADA)
            ->exists();

        return $pagado ? self::ESTADO_PAGADO_NO_ENTREGADO : self::ESTADO_EN_EXISTENCIA;
    }

    /**
     * Guarda el estado según el pago. Solo toca los títulos que están en las oficinas: uno que está en el IP,
     * entregado o anulado conserva su estado (el del IP se resuelve al registrar el retorno).
     */
    public function puedeEntregarseSinSaldo(): bool
    {
        $orden = $this->ordenIngresoVigente;
        if ($orden) {
            return $orden->estado === OrdenIngreso::ESTADO_PAGADA && OrdenIngreso::centavos($orden->saldo()) === 0;
        }

        return $this->total === 0.0 || ($this->importado_inventario && $this->estado === self::ESTADO_PAGADO_NO_ENTREGADO);
    }

    public function scopePendientesSinOrden(Builder $query): Builder
    {
        return $query->whereIn('estado', [self::ESTADO_EN_EXISTENCIA, self::ESTADO_EN_IP])
            ->whereDoesntHave('ordenIngresoVigente')
            ->whereRaw('valor_tierra + gastos_admon > 0');
    }

    public function sincronizarEstadoPago(): void
    {
        if (! in_array($this->estado, [self::ESTADO_EN_EXISTENCIA, self::ESTADO_PAGADO_NO_ENTREGADO], true)) {
            return;
        }

        $nuevo = $this->estadoSegunPago();

        if ($nuevo !== $this->estado) {
            $this->forceFill(['estado' => $nuevo])->save();
        }
    }

    public function getTotalAttribute(): float
    {
        return round((float) $this->valor_tierra + (float) $this->gastos_admon, 2);
    }

    public function ordenIngresoVigente(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(OrdenIngreso::class)->ofMany(
            ['fecha' => 'max', 'id' => 'max'],
            fn (Builder $query) => $query->where('estado', '!=', OrdenIngreso::ESTADO_ANULADA),
        );
    }

    public function datosCarteraEmpresa(): array
    {
        $importado = $this->cartera_empresa_excel ?? [];
        $orden = $this->ordenIngresoVigente;
        $saldo = $this->total;
        $original = $importado['a_pagar'] ?? $orden?->total ?? $saldo;
        $cuotas = $importado['cuotas'] ?? $orden?->num_cuotas;
        $fechaAlExcel = $importado['fecha_al_excel'] ?? null;
        $corte = $this->ina_fecha ?? ($fechaAlExcel ? \Illuminate\Support\Carbon::parse($fechaAlExcel) : null);
        $dias = $corte && $this->fecha_emision
            ? (int) $this->fecha_emision->diff($corte)->format('%r%a')
            : null;

        return [
            'original' => $original,
            'cuotas' => $cuotas,
            'tierra' => (float) $this->valor_tierra,
            'gastos' => (float) $this->gastos_admon,
            'saldo' => $saldo,
            'pagado' => $importado['pagado'] ?? $orden?->totalAbonado(),
            'corte' => $corte,
            'corte_historico' => $corte !== null && $this->ina_fecha === null,
            'dias' => $dias,
            'anios' => $dias === null ? null : $dias / 360,
            'cuota' => $cuotas > 0 ? round((float) $original / $cuotas, 2) : null,
            'mora' => $saldo,
        ];
    }


    public function entradaInventario(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(MovimientoInventario::class)->where('tipo', MovimientoInventario::ENTRADA);
    }

    public function scopeIngresadosEntre(Builder $query, string $desde, string $hasta): Builder
    {
        return $query->where(function (Builder $query) use ($desde, $hasta): void {
            $query->whereHas('entradaInventario', fn (Builder $entrada) => $entrada->whereBetween('fecha', [$desde, $hasta]))
                ->orWhere(fn (Builder $alta) => $alta->where('titulos.importado_inventario', false)
                    ->whereDoesntHave('entradaInventario')
                    ->whereDate('titulos.created_at', '>=', $desde)->whereDate('titulos.created_at', '<=', $hasta));
        });
    }


    public function scopeFiltrar(Builder $query, array $f): Builder
    {
        return $query
            ->when(filled($f['buscar'] ?? null), function ($q) use ($f) {
                $t = $f['buscar'];

                $q->where(function ($q) use ($t) {
                    $q->where('expediente', 'like', "%{$t}%")
                        ->orWhereHas('beneficiario', fn ($b) => $b
                            ->where('nombre', 'like', "%{$t}%")
                            ->orWhere('identidad', 'like', "%{$t}%"));
                });
            })
            ->when(filled($f['beneficiario'] ?? null), fn ($q) => $q->whereHas('beneficiario', fn ($b) =>
                $b->where('nombre', 'like', "%{$f['beneficiario']}%")))
            ->when($f['registro_desde'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['registro_hasta'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when(filled($f['expediente'] ?? null), fn ($q) => $q->where('expediente', 'like', "%{$f['expediente']}%"))
            ->when($f['municipio_id'] ?? null, fn ($q, $v) => $q->where('municipio_id', $v))
            ->when($f['tipo_titulo_id'] ?? null, fn ($q, $v) => $q->where('tipo_titulo_id', $v))
            ->when($f['estado'] ?? null, fn ($q, $v) => $q->where('estado', $v))
            ->when($f['anio'] ?? null, fn ($q, $v) => $q->whereYear('fecha_emision', $v))
            ->when($f['desde'] ?? null, fn ($q, $v) => $q->whereDate('fecha_emision', '>=', $v))
            ->when($f['hasta'] ?? null, fn ($q, $v) => $q->whereDate('fecha_emision', '<=', $v));
    }
}
