<?php

namespace App\Filament\Pages;

use App\Http\Controllers\Api\V1\BalanceController;
use App\Http\Controllers\Api\V1\ResumenMensualController;
use App\Models\Abono;
use App\Models\MovimientoInventario;
use App\Models\OrdenIngreso;
use App\Models\Regional;
use App\Models\Titulo;
use App\Models\User;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\WithPagination;

class OperacionesRegionales extends Page
{
    use WithPagination;

    protected static ?string $title = 'Operaciones regionales';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.operaciones-regionales';

    public string $seccion = 'comparacion';
    public ?int $regionalId = null;
    public ?int $saliente = null;
    public ?int $entrante = null;
    public string $periodo = '';
    public string $indicador = '';
    public ?int $detalleId = null;
    public string $aviso = '';

    public static function canAccess(): bool
    {
        $usuario = auth()->user();

        return $usuario?->activo && $usuario->esAdministradorGeneral();
    }

    public function mount(): void
    {
        $this->periodo = now('America/Tegucigalpa')->format('Y-m');
        $this->regionalId = Regional::orderBy('nombre')->value('id');
        if (request()->query('seccion') === 'relevo') {
            $this->seccion = 'relevo';
            $this->regionalId = Regional::findOrFail(request()->integer('regional'))->id;
        }
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    public function seleccionar(string $seccion): void
    {
        abort_unless(in_array($seccion, ['comparacion', 'revision', 'relevo', 'cierres'], true), 404);
        $this->seccion = $seccion;
        $this->aviso = '';
        $this->detalleId = null;
        $this->indicador = '';
        $this->resetValidation();
        $this->resetPage();
    }

    public function updatedRegionalId(): void
    {
        $this->saliente = $this->entrante = null;
        $this->detalleId = null;
        $this->resetPage();
    }

    public function verIndicador(int $regional, string $indicador): void
    {
        abort_unless(array_key_exists($indicador, self::INDICADORES), 404);
        $this->regionalId = Regional::findOrFail($regional)->id;
        $this->indicador = $indicador;
        $this->detalleId = null;
        $this->resetPage();
    }

    public function verExpediente(int $id): void
    {
        $this->consultaTitulos()->findOrFail($id);
        $this->detalleId = $id;
    }

    public function relevar(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate([
            'regionalId' => 'required|exists:regionales,id',
            'saliente' => 'required|integer',
            'entrante' => 'required|integer|different:saliente',
        ]);

        DB::transaction(function (): void {
            $usuarios = User::whereIn('id', [$this->saliente, $this->entrante])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $anterior = $usuarios->get($this->saliente);
            $nuevo = $usuarios->get($this->entrante);

            if (! $anterior || $anterior->rol !== 'operador_regional' || ! $anterior->activo
                || (int) $anterior->regional_id !== $this->regionalId) {
                throw ValidationException::withMessages(['saliente' => 'Seleccioná un operador activo de esta regional.']);
            }
            if (! $nuevo || $nuevo->rol !== 'operador_regional' || ! $nuevo->activo) {
                throw ValidationException::withMessages(['entrante' => 'Seleccioná un operador activo con cuenta propia.']);
            }

            $anterior->update(['activo' => false]);
            $nuevo->update(['regional_id' => $this->regionalId]);
            foreach ([$anterior, $nuevo] as $usuario) {
                $usuario->tokens()->delete();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $usuario->id)->delete();
                }
            }
        });

        $this->saliente = $this->entrante = null;
        $this->aviso = 'Relevo completado. La información sigue disponible en la regional.';
    }

    public function cerrarMes(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['regionalId' => 'required|exists:regionales,id', 'periodo' => 'required|date_format:Y-m']);
        $periodo = Carbon::createFromFormat('!Y-m', $this->periodo, 'America/Tegucigalpa');
        if ($periodo->gt(now('America/Tegucigalpa')->startOfMonth())) {
            throw ValidationException::withMessages(['periodo' => 'Elegí el mes actual o uno anterior.']);
        }

        $regional = Regional::findOrFail($this->regionalId);
        $request = request();
        $regionalAnterior = $request->attributes->get('regional_id');
        $request->attributes->set('regional_id', $regional->id);
        try {
            $guardado = DB::transaction(function () use ($periodo, $regional): int {
                $consulta = request()->duplicate(['anio' => $periodo->year], []);
                $resumen = collect(app(ResumenMensualController::class)($consulta)->getData(true)['data']['grupos'])
                    ->filter(fn (array $fila) => (int) $fila['mes'] <= $periodo->month)->values()->all();
                $balance = app(BalanceController::class)()->getData(true)['data'];

                return DB::table('cierres_regionales')->insertOrIgnore([
                    'regional_id' => $regional->id, 'periodo' => $periodo->toDateString(),
                    'usuario_id' => auth()->id(), 'created_at' => now(),
                    'datos' => json_encode(['regional' => $regional->nombre, 'resumen' => $resumen, 'balance' => $balance], JSON_THROW_ON_ERROR),
                ]);
            });
        } finally {
            if ($regionalAnterior === null) {
                $request->attributes->remove('regional_id');
            } else {
                $request->attributes->set('regional_id', $regionalAnterior);
            }
        }

        $this->aviso = $guardado ? 'Cierre guardado.' : 'Ya existe un cierre para ese mes y regional.';
        $this->resetPage();
    }

    public function descargarCierre(int $id): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless(static::canAccess(), 403);
        $cierre = DB::table('cierres_regionales')->where('id', $id)->first();
        abort_unless($cierre, 404);
        $datos = json_decode($cierre->datos, true, flags: JSON_THROW_ON_ERROR);

        return response()->streamDownload(function () use ($datos, $cierre): void {
            $archivo = fopen('php://output', 'w');
            fwrite($archivo, "\xEF\xBB\xBF");
            $csv = fn (array $fila) => fputcsv($archivo, $fila, ';', '"', '');
            $csv(['Regional', preg_match('/^[=+@\-\s]/u', $datos['regional']) ? "'".$datos['regional'] : $datos['regional']]);
            $csv(['Período', substr($cierre->periodo, 0, 7), 'Capturado', $cierre->created_at]);
            $csv(['Resumen mensual']);
            $csv(['Beneficiario', 'Movimiento', 'Mes (00 = saldo inicial)', 'Cantidad', 'Hectáreas', 'Tierra', 'Gastos', 'Valor']);
            foreach ($datos['resumen'] as $fila) {
                $csv([$fila['beneficiario'], $fila['tipo'], $fila['mes'], $fila['cantidad'], $fila['hectareas'],
                    $fila['tierra'], $fila['gastos'], round((float) $fila['tierra'] + (float) $fila['gastos'], 2)]);
            }
            $csv([]);
            $csv(['Balance al momento del cierre']);
            $csv(['Municipio', 'Tramo', 'Categoría', 'Cantidad', 'Hectáreas', 'Tierra', 'Gastos', 'Valor']);
            foreach ($datos['balance'] as $fila) {
                $municipio = $fila['municipio'];
                $csv([preg_match('/^[=+@\-\s]/u', $municipio) ? "'".$municipio : $municipio, $fila['tramo'], $fila['categoria'],
                    $fila['cantidad'], $fila['hectareas'], $fila['tierra'], $fila['gastos'],
                    round((float) $fila['tierra'] + (float) $fila['gastos'], 2)]);
            }
            fclose($archivo);
        }, 'cierre-'.substr($cierre->periodo, 0, 7).'-regional-'.$cierre->regional_id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public const INDICADORES = [
        'recibidos' => 'Recibidos en el mes',
        'entregados' => 'Entregados en el mes',
        'pagados' => 'Pagados sin entregar',
        'saldo' => 'Saldo de cartera',
    ];

    public static function pendientes(Titulo $titulo): array
    {
        $faltantes = [];
        if (blank($titulo->numero)) {
            $faltantes[] = 'N.º del título';
        }
        if ($titulo->ina_fecha === null) {
            $faltantes[] = 'Fecha de registro INA';
        }
        if (! $titulo->ordenIngresoVigente && OrdenIngreso::centavos($titulo->total) > 0
            && ! in_array($titulo->estado, [Titulo::ESTADO_ENTREGADO, Titulo::ESTADO_ANULADO], true)) {
            $faltantes[] = 'Orden de ingreso';
        }

        return $faltantes;
    }

    private function consultaTitulos(): Builder
    {
        $query = Titulo::query()->where('titulos.regional_id', $this->regionalId)
            ->with(['beneficiario', 'municipio', 'ordenIngresoVigente']);
        if ($this->seccion === 'revision') {
            return $query->where(function (Builder $query): void {
                $query->whereNull('numero')->orWhereRaw("TRIM(numero) = ''")->orWhereNull('ina_fecha')
                    ->orWhere(fn (Builder $query) => $query->whereRaw('COALESCE(valor_tierra, 0) + COALESCE(gastos_admon, 0) > 0')
                        ->whereNotIn('estado', [Titulo::ESTADO_ENTREGADO, Titulo::ESTADO_ANULADO])
                        ->whereDoesntHave('ordenIngresoVigente'));
            });
        }

        return $this->aplicarIndicador($query, $this->indicador);
    }

    private function aplicarIndicador(Builder $query, string $indicador): Builder
    {
        if ($indicador === 'pagados') {
            return $query->where('estado', Titulo::ESTADO_PAGADO_NO_ENTREGADO);
        }
        if ($indicador === 'saldo') {
            return $query->whereHas('ordenIngresoVigente', fn (Builder $orden) => $this->ordenesConSaldo($orden));
        }
        abort_unless(in_array($indicador, ['recibidos', 'entregados'], true), 404);
        $mes = now('America/Tegucigalpa')->startOfMonth();
        $tipo = $indicador === 'recibidos' ? MovimientoInventario::ENTRADA : MovimientoInventario::ENTREGA;
        $movimientos = MovimientoInventario::query()->whereColumn('titulo_id', 'titulos.id')->where('tipo', $tipo);

        return $query->where(function (Builder $query) use ($movimientos, $mes, $indicador): void {
            $query->whereExists((clone $movimientos)->whereBetween('fecha', [$mes->toDateString(), $mes->copy()->endOfMonth()->toDateString()])->selectRaw('1')->toBase());
            if ($indicador === 'recibidos') {
                $query->orWhere(fn (Builder $query) => $query
                    ->whereBetween('titulos.created_at', [$mes->toDateTimeString(), $mes->copy()->endOfMonth()->toDateTimeString()])
                    ->whereNotExists($movimientos->selectRaw('1')->toBase()));
            }
        });
    }

    private function ordenesConSaldo(Builder $orden): Builder
    {
        $abonos = Abono::query()->whereColumn('orden_ingreso_id', 'ordenes_ingreso.id')
            ->where('estado', Abono::ESTADO_ACTIVO)->selectRaw('COALESCE(SUM(monto), 0)');
        $total = 'COALESCE(ordenes_ingreso.valor_tierra, 0) + COALESCE(ordenes_ingreso.gastos_admon, 0) + COALESCE(ordenes_ingreso.otros_ingresos, 0)';

        return $orden->whereRaw("($total) > (".$abonos->toSql().')', $abonos->getBindings());
    }

    protected function getViewData(): array
    {
        $regionales = Regional::orderBy('nombre')->get();
        $operadores = $this->seccion === 'relevo'
            ? User::where('rol', 'operador_regional')->where('activo', true)->orderBy('name')->get()
            : collect();
        $comparacion = $this->seccion === 'comparacion' ? $regionales->map(function (Regional $regional): array {
            $base = Titulo::where('titulos.regional_id', $regional->id);
            $datos = [];
            foreach (array_keys(self::INDICADORES) as $indicador) {
                $consulta = $this->aplicarIndicador(clone $base, $indicador);
                $datos[$indicador] = $indicador === 'saldo'
                    ? OrdenIngreso::aMonto($consulta->with(['ordenIngresoVigente' => fn ($orden) => $orden->withSum([
                        'abonos as total_abonado' => fn ($abonos) => $abonos->where('estado', Abono::ESTADO_ACTIVO),
                    ], 'monto')])->get()->sum(fn (Titulo $titulo) => OrdenIngreso::centavos($titulo->ordenIngresoVigente?->saldo())))
                    : $consulta->count();
            }

            return ['regional' => $regional] + $datos;
        }) : collect();
        $listado = $this->seccion === 'revision' || ($this->seccion === 'comparacion' && $this->indicador !== '');
        $titulos = $listado ? $this->consultaTitulos()->latest('id')->paginate(20) : null;
        $detalle = $listado && $this->detalleId ? $this->consultaTitulos()->find($this->detalleId) : null;
        $cierres = $this->seccion === 'cierres' ? DB::table('cierres_regionales')
            ->where('regional_id', $this->regionalId)->orderByDesc('periodo')->paginate(15) : null;

        return compact('regionales', 'operadores', 'comparacion', 'titulos', 'detalle', 'cierres');
    }
}
