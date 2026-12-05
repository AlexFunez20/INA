<?php

namespace App\Models;

use App\Models\Concerns\RegistraHistorial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class OrdenIngreso extends Model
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

    use RegistraHistorial, SoftDeletes;

    protected $table = 'ordenes_ingreso';

    public const ESTADO_PENDIENTE = 'pendiente';
    public const ESTADO_CON_ABONOS = 'con_abonos';
    public const ESTADO_PAGADA = 'pagada';
    public const ESTADO_ANULADA = 'anulada';

    public const FORMA_CONTADO = 'contado';
    public const FORMA_CREDITO = 'credito';

    // Los tres conceptos que se cobran coinciden con las cuentas de la boleta BANADESA
    public const CONCEPTOS = ['valor_tierra', 'gastos_admon', 'otros_ingresos'];

    // total y estado NO son fillable: los calcula el sistema.
    protected $fillable = [
        'numero', 'fecha', 'titulo_id',
        'valor_tierra', 'gastos_admon', 'otros_ingresos',
        'forma_pago', 'num_cuotas', 'tipo_cuota', 'observaciones',
    ];

    protected $attributes = ['estado' => self::ESTADO_PENDIENTE];

    protected function casts(): array
    {
        return [
            'fecha' => 'date:Y-m-d',
            'valor_tierra' => 'decimal:2',
            'gastos_admon' => 'decimal:2',
            'otros_ingresos' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $orden): void {
            $orden->total = self::aMonto(
                self::centavos($orden->valor_tierra)
                + self::centavos($orden->gastos_admon)
                + self::centavos($orden->otros_ingresos)
            );
        });
    }

    //Relaciones//

    public function titulo(): BelongsTo
    {
        return $this->belongsTo(Titulo::class)->withTrashed();
    }

    public function abonos(): HasMany
    {
        return $this->hasMany(Abono::class);
    }

    /* Cálculos, todos salen  de la orden y sus abonos (vigentes) */

    /* Convierte un monto a centavos enteros para comparar sin errores de decimales. */
    public static function centavos(mixed $valor): int
    {
        return (int) round(((float) ($valor ?? 0)) * 100);
    }

    public static function aMonto(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    /* Suma de abonos vigentes por concepto, en centavos. */
    public function abonadoCentavos(): array
    {
        $fila = Abono::query()
            ->where('orden_ingreso_id', $this->id)
            ->where('estado', Abono::ESTADO_ACTIVO)
            ->toBase()
            ->selectRaw('COALESCE(SUM(valor_tierra),0) as valor_tierra,
                         COALESCE(SUM(gastos_admon),0) as gastos_admon,
                         COALESCE(SUM(otros_ingresos),0) as otros_ingresos')
            ->first();

        return collect(self::CONCEPTOS)
            ->mapWithKeys(fn ($c) => [$c => self::centavos($fila->$c)])
            ->all();
    }

    /* Lo que falta pagar por concepto, en centavos. */
    public function saldosCentavos(): array
    {
        $abonado = $this->abonadoCentavos();

        return collect(self::CONCEPTOS)
            ->mapWithKeys(fn ($c) => [$c => max(0, self::centavos($this->$c) - $abonado[$c])])
            ->all();
    }

    public function totalAbonado(): string
    {
        // Si el listado ya trajo la suma (withSum), no se vuelve a consultar.
        if (array_key_exists('total_abonado', $this->attributes)) {
            return self::aMonto(self::centavos($this->attributes['total_abonado']));
        }

        return self::aMonto(array_sum($this->abonadoCentavos()));
    }

    public function saldo(): string
    {
        if ($this->estado === self::ESTADO_ANULADA) {
            return '0.00';
        }

        return self::aMonto(max(0, self::centavos($this->total) - self::centavos($this->totalAbonado())));
    }

    /* Valor de cada cuota cuando el pago es a crédito. */
    public function valorCuota(): ?string
    {
        if ($this->forma_pago !== self::FORMA_CREDITO || ! $this->num_cuotas) {
            return null;
        }

        return self::aMonto((int) round(self::centavos($this->total) / $this->num_cuotas));
    }

    /*
     * Abonos en orden de fecha, cada uno con el saldo que queda después de aplicarlo
     * (los anulados no restan y quedan con saldo_despues = null).
     */
    public function abonosConSaldo(): Collection
    {
        $pendiente = self::centavos($this->total);

        return $this->abonos()->orderBy('fecha')->orderBy('id')->get()
            ->map(function (Abono $abono) use (&$pendiente) {
                if ($abono->estado === Abono::ESTADO_ACTIVO) {
                    $pendiente -= self::centavos($abono->monto);
                    $abono->setAttribute('saldo_despues', self::aMonto($pendiente));
                }

                return $abono;
            });
    }

    /*Pendiente / con abonos / pagada, según lo abonado. No se edita a mano. */
    public function recalcularEstado(): void
    {
        if ($this->estado === self::ESTADO_ANULADA) {
            return;
        }

        $abonado = array_sum($this->abonadoCentavos());
        $total = self::centavos($this->total);

        $nuevo = match (true) {
            $abonado <= 0 => self::ESTADO_PENDIENTE,
            $abonado >= $total => self::ESTADO_PAGADA,
            default => self::ESTADO_CON_ABONOS,
        };

        if ($nuevo !== $this->estado) {
            $this->forceFill(['estado' => $nuevo])->save();
        }

        // Si la orden quedó pagada (o dejó de estarlo al anular un abono), el estado guardado del título se actualiza.
        Titulo::lockForUpdate()->find($this->titulo_id)?->sincronizarEstadoPago();
    }

    //Filtros//

    public function scopeFiltrar(Builder $query, array $f): Builder
    {
        return $query
            ->when(filled($f['buscar'] ?? null), function ($q) use ($f) {
                $t = $f['buscar'];

                $q->where(function ($q) use ($t) {
                    $q->where('numero', 'like', "%{$t}%")
                        ->orWhereHas('titulo', fn ($x) => $x->where('expediente', 'like', "%{$t}%"))
                        ->orWhereHas('titulo.beneficiario', fn ($b) => $b
                            ->where('nombre', 'like', "%{$t}%")
                            ->orWhere('identidad', 'like', "%{$t}%"));
                });
            })
            ->when($f['estado'] ?? null, fn ($q, $v) => $q->where('estado', $v))
            ->when($f['titulo_id'] ?? null, fn ($q, $v) => $q->where('titulo_id', $v))
            ->when($f['beneficiario_id'] ?? null, fn ($q, $v) => $q->whereHas('titulo', fn ($t) => $t->where('beneficiario_id', $v)))
            ->when($f['desde'] ?? null, fn ($q, $v) => $q->whereDate('fecha', '>=', $v))
            ->when($f['hasta'] ?? null, fn ($q, $v) => $q->whereDate('fecha', '<=', $v));
    }
}