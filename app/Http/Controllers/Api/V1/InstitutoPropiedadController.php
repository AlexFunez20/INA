<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\EnvioIpRequest;
use App\Http\Requests\RetornoIpRequest;
use App\Models\EnvioIp;
use App\Models\EnvioIpTitulo;
use App\Models\Titulo;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Títulos que se envían al Instituto de la Propiedad (IP) para su inscripción y regresan después.
 * Corresponde a la hoja "Títulos en Tegus" del Excel del INA.
 *
 *  - Al enviar, el título pasa de "en existencia" (o "pagado no entregado") a "en el IP".
 *  - Al regresar, vuelve a "pagado no entregado" si su orden de ingreso ya está pagada y a "en existencia" si no.
 * El estado del título solo lo cambian estas operaciones, nunca el formulario del título.
 */
class InstitutoPropiedadController extends Controller
{
    use ApiResponse;

    private const ESTADOS = [
        Titulo::ESTADO_EN_EXISTENCIA => 'en existencia',
        Titulo::ESTADO_EN_IP => 'en el IP',
        Titulo::ESTADO_PAGADO_NO_ENTREGADO => 'pagado, no entregado',
        Titulo::ESTADO_ENTREGADO => 'entregado',
        Titulo::ESTADO_ANULADO => 'anulado',
    ];

    // Registra el envío de uno o varios títulos. Solo se pueden enviar los que están en las oficinas (en existencia o pagados no entregados).
    public function enviar(EnvioIpRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $ids = $datos['titulos'];

        $envio = DB::transaction(function () use ($datos, $ids) {
            $titulos = Titulo::whereIn('id', $ids)->lockForUpdate()->get();

            if ($titulos->count() !== count($ids) || $titulos->pluck('regional_id')->unique()->count() !== 1) {
                throw ValidationException::withMessages(['titulos' => 'Seleccione títulos de una misma regional autorizada.']);
            }

            $errores = $titulos
                ->reject(fn (Titulo $t) => in_array($t->estado, [Titulo::ESTADO_EN_EXISTENCIA, Titulo::ESTADO_PAGADO_NO_ENTREGADO], true))
                ->map(fn (Titulo $t) => "El expediente {$t->expediente} está ".(self::ESTADOS[$t->estado] ?? $t->estado).' y no se puede enviar.')
                ->values()
                ->all();

            if ($errores) {
                throw ValidationException::withMessages(['titulos' => $errores]);
            }

            $envio = new EnvioIp(collect($datos)->only(['fecha', 'referencia', 'responsable', 'observaciones'])->all());
            $envio->regional_id = $titulos->first()->regional_id;
            $envio->save();

            foreach ($ids as $id) {
                $envio->titulos()->create(['titulo_id' => $id]);
            }

            // Uno por uno (no un update masivo) para que cada cambio de estado quede en el historial.
            $titulos->each(fn (Titulo $t) => $t->forceFill(['estado' => Titulo::ESTADO_EN_IP])->save());

            return $envio;
        });

        return $this->success($this->presentarEnvio($envio->load('titulos.titulo.beneficiario', 'titulos.titulo.municipio')), 'Envío registrado.', 201);
    }

    // Registra que uno o varios títulos regresaron del IP. Vuelven a quedar en existencia, o pagados no entregados si ya se pagó la orden.
    public function retornar(RetornoIpRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $ids = $datos['titulos'];

        $retornados = DB::transaction(function () use ($datos, $ids) {
            $titulos = Titulo::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if ($titulos->count() !== count($ids) || $titulos->pluck('regional_id')->unique()->count() !== 1) {
                throw ValidationException::withMessages(['titulos' => 'Seleccione títulos de una misma regional autorizada.']);
            }

            $abiertos = EnvioIpTitulo::query()
                ->with(['envio', 'titulo'])
                ->whereIn('titulo_id', $ids)
                ->whereNull('fecha_retorno')
                ->lockForUpdate()
                ->get()
                ->keyBy('titulo_id');

            $errores = [];

            foreach ($titulos as $titulo) {
                $abierto = $abiertos->get($titulo->id);

                if ($titulo->estado !== Titulo::ESTADO_EN_IP || (! $abierto && ! $titulo->importado_inventario)) {
                    $errores[] = "El expediente {$titulo->expediente} no está en el IP.";
                } elseif ($abierto && $datos['fecha'] < $abierto->envio->fecha->format('Y-m-d')) {
                    $errores[] = "El expediente {$titulo->expediente} se envió el {$abierto->envio->fecha->format('Y-m-d')}: la fecha de retorno no puede ser anterior.";
                }
            }

            if ($errores) {
                throw ValidationException::withMessages(['titulos' => $errores]);
            }

            foreach ($abiertos as $fila) {
                $fila->update([
                    'fecha_retorno' => $datos['fecha'],
                    'observaciones_retorno' => $datos['observaciones'] ?? null,
                ]);
            }

            // Un solo cambio de estado por título (y una sola fila en el historial): el que le toca según el pago.
            foreach ($titulos as $titulo) {
                $titulo->forceFill(['estado' => $titulo->estadoSegunPago()]);
                if (isset($datos['ubicacion'])) {
                    $titulo->ubicacion_fisica = $datos['ubicacion'];
                }
                $titulo->save();

                if (! $abiertos->has($titulo->id)) {
                    \App\Models\MovimientoInventario::firstOrCreate(['titulo_id' => $titulo->id, 'tipo' => 'retorno_ip'], [
                        'fecha' => $datos['fecha'], 'lugar' => $titulo->ubicacion_fisica ?? 'Regional',
                        'responsable' => auth()->user()?->name ?? 'Operador regional',
                        'observaciones' => $datos['observaciones'] ?? null,
                    ]);
                }
            }

            return $titulos->count();
        });

        return $this->success(['titulos_retornados' => $retornados], 'Retorno registrado.');
    }


    public function titulosEnIp(Request $request): JsonResponse
    {
        $v = $request->validate([
            'buscar' => ['nullable', 'string'],
            'municipio_id' => ['nullable', 'integer', 'min:1'],
            'solo_pasados' => ['nullable', 'boolean'],
            'plazo_dias' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'fecha_corte' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $corte = $this->corte($v['fecha_corte'] ?? null);
        $plazo = (int) ($v['plazo_dias'] ?? config('ip.plazo_dias'));
        $limite = $corte->copy()->subDays($plazo)->toDateString();

        $envios = EnvioIpTitulo::query()->whereNull('fecha_retorno')
            ->selectRaw('titulo_id, MAX(id) as vinculo_id')->groupBy('titulo_id');

        $base = Titulo::query()->where('titulos.estado', Titulo::ESTADO_EN_IP)
            ->leftJoinSub($envios, 'pendientes', 'pendientes.titulo_id', '=', 'titulos.id')
            ->leftJoin('envio_ip_titulos as vinculo', 'vinculo.id', '=', 'pendientes.vinculo_id')
            ->leftJoin('envios_ip as envio', 'envio.id', '=', 'vinculo.envio_ip_id')
            ->when($v['municipio_id'] ?? null, fn ($q, $m) => $q->where('titulos.municipio_id', $m))
            ->when($request->filled('buscar'), fn ($q) => $q->where(function ($q) use ($request) {
                $texto = $request->input('buscar');
                $q->where('titulos.expediente', 'like', "%{$texto}%")
                    ->orWhereHas('beneficiario', fn ($b) => $b->where('nombre', 'like', "%{$texto}%")->orWhere('identidad', 'like', "%{$texto}%"));
            }));

        $total = (clone $base)->count();
        $pasados = (clone $base)->whereDate('envio.fecha', '<', $limite)->count();

        $filas = $base
            ->when($request->boolean('solo_pasados'), fn ($q) => $q->whereDate('envio.fecha', '<', $limite))
            ->with(['beneficiario', 'municipio', 'ordenIngresoVigente' => fn ($orden) => $orden->withSum([
                'abonos as total_abonado' => fn ($abonos) => $abonos->where('estado', \App\Models\Abono::ESTADO_ACTIVO),
            ], 'monto')])
            ->orderBy('envio.fecha')->orderBy('titulos.id')
            ->select('titulos.*', 'envio.id as envio_id', 'envio.referencia', 'envio.responsable', 'envio.fecha as fecha_envio')
            ->paginate((int) ($v['per_page'] ?? 50));


        return response()->json([
            'ok' => true,
            'message' => 'OK',
            'data' => $filas->getCollection()->map(fn (Titulo $f) => $this->presentarEnIp($f, $corte, $plazo))->values(),
            'meta' => [
                'current_page' => $filas->currentPage(),
                'per_page' => $filas->perPage(),
                'last_page' => $filas->lastPage(),
                'total' => $filas->total(),
            ],
            'resumen' => [
                'fecha_corte' => $corte->toDateString(),
                'plazo_dias' => $plazo,
                'en_ip' => $total,
                'pasados_de_plazo' => $pasados,
            ],
        ]);
    }

    // Envíos registrados, del más reciente al más antiguo. Filtros: buscar, desde, hasta. 
    public function envios(Request $request): JsonResponse
    {
        $v = $request->validate([
            'buscar' => ['nullable', 'string'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $envios = EnvioIp::query()
            ->withCount([
                'titulos as total_titulos',
                'titulos as retornados' => fn ($q) => $q->whereNotNull('fecha_retorno'),
            ])
            ->when($request->filled('buscar'), fn ($q) => $q->where(fn ($q) => $q
                ->where('referencia', 'like', '%'.$v['buscar'].'%')
                ->orWhere('responsable', 'like', '%'.$v['buscar'].'%')))
            ->when($v['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha', '>=', $d))
            ->when($v['hasta'] ?? null, fn ($q, $h) => $q->whereDate('fecha', '<=', $h))
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate((int) ($v['per_page'] ?? 15));

        return response()->json([
            'ok' => true,
            'message' => 'OK',
            'data' => $envios->getCollection()->map(fn (EnvioIp $e) => [
                'id' => $e->id,
                'fecha' => $e->fecha->format('Y-m-d'),
                'referencia' => $e->referencia,
                'responsable' => $e->responsable,
                'observaciones' => $e->observaciones,
                'total_titulos' => (int) $e->total_titulos,
                'retornados' => (int) $e->retornados,
                'pendientes' => (int) $e->total_titulos - (int) $e->retornados,
            ])->values(),
            'meta' => [
                'current_page' => $envios->currentPage(),
                'per_page' => $envios->perPage(),
                'last_page' => $envios->lastPage(),
                'total' => $envios->total(),
            ],
        ]);
    }

    // Detalle de un envío con cada título, su fecha de retorno y los días que estuvo en el IP. 
    public function envio(EnvioIp $envio): JsonResponse
    {
        return $this->success($this->presentarEnvio($envio->load('titulos.titulo.beneficiario', 'titulos.titulo.municipio')));
    }

    // Todas las veces que un título ha ido al IP y regresado. 
    public function historial(Titulo $titulo): JsonResponse
    {
        $hoy = $this->corte(null);

        $filas = EnvioIpTitulo::where('titulo_id', $titulo->id)
            ->with('envio')
            ->get()
            ->sortBy(fn ($f) => $f->envio->fecha->format('Y-m-d').'-'.str_pad((string) $f->id, 10, '0', STR_PAD_LEFT))
            ->map(fn (EnvioIpTitulo $f) => [
                'envio_id' => $f->envio_ip_id,
                'referencia' => $f->envio->referencia,
                'responsable' => $f->envio->responsable,
                'fecha_envio' => $f->envio->fecha->format('Y-m-d'),
                'fecha_retorno' => $f->fecha_retorno?->format('Y-m-d'),
                'observaciones_retorno' => $f->observaciones_retorno,
                'dias' => $this->dias($f->envio->fecha, $f->fecha_retorno, $hoy),
            ])
            ->values();

        return $this->success([
            'titulo_id' => $titulo->id,
            'expediente' => $titulo->expediente,
            'estado' => $titulo->estado,
            'envios' => $filas,
        ]);
    }

    /* ---------- Armado de respuestas ---------- */

    private function corte(?string $fecha): Carbon
    {
        return $fecha ? Carbon::createFromFormat('Y-m-d', $fecha)->startOfDay() : Carbon::now('America/Tegucigalpa')->startOfDay();
    }

    // Días entre el envío y el retorno (o hasta la fecha de corte si todavía está en el IP). 
    private function dias(\DateTimeInterface $fechaEnvio, ?\DateTimeInterface $fechaRetorno, Carbon $corte): int
    {
        $inicio = Carbon::parse($fechaEnvio->format('Y-m-d'))->startOfDay();
        $fin = $fechaRetorno ? Carbon::parse($fechaRetorno->format('Y-m-d'))->startOfDay() : $corte;

        return max(0, (int) $inicio->diffInDays($fin, false));
    }

    private function presentarEnIp(Titulo $titulo, Carbon $corte, int $plazo): array
    {
        $fecha = $titulo->fecha_envio ? Carbon::parse($titulo->fecha_envio) : null;
        $dias = $fecha ? $this->dias($fecha, null, $corte) : null;
        $diasMora = $titulo->fecha_incoado && $titulo->ina_fecha
            ? (int) $titulo->fecha_incoado->diff($titulo->ina_fecha)->format('%r%a')
            : null;
        $orden = $titulo->ordenIngresoVigente;
        $historico = $titulo->datos_ip_excel ?? [];

        return [
            'titulo_id' => $titulo->id,
            'expediente' => $titulo->expediente,
            'beneficiario' => $titulo->beneficiario?->nombre,
            'municipio' => $titulo->municipio?->nombre,
            'numero' => $titulo->numero,
            'identidad' => $titulo->beneficiario?->identidad,
            'aldea' => $titulo->aldea,
            'area_has' => $titulo->area_has,
            'fecha_incoado' => $titulo->fecha_incoado?->toDateString(),
            'fecha_emision' => $titulo->fecha_emision?->toDateString(),
            'tierra' => $titulo->valor_tierra,
            'gastos' => $titulo->gastos_admon,
            'total' => $titulo->total,
            'alta' => $titulo->importado_inventario ? null : $titulo->created_at?->toDateString(),
            'corte_excel' => $historico['corte'] ?? null,
            'dias_mora' => $historico['dias'] ?? $diasMora,
            'anios_mora' => $historico['anios'] ?? ($diasMora === null ? null : round($diasMora / 360, 4)),
            'cuota' => $historico['cuota'] ?? ($orden?->num_cuotas > 0 ? round((float) $orden->total / $orden->num_cuotas, 2) : null),
            'mora' => $historico['mora'] ?? $titulo->total,
            'saldo' => $historico['saldo'] ?? $orden?->saldo(),
            'reg_prop_numero' => $titulo->reg_prop_numero,
            'reg_prop_tomo' => $titulo->reg_prop_tomo,
            'reg_prop_fecha' => $titulo->reg_prop_fecha?->toDateString(),
            'ina_numero' => $titulo->ina_numero,
            'ina_lista' => $titulo->ina_lista,
            'ina_rollo' => $titulo->ina_rollo,
            'ina_fecha' => $titulo->ina_fecha?->toDateString(),
            'tipo' => $titulo->beneficiario?->tipo === 'empresa_campesina' ? 'Empresa campesina' : 'Persona',
            'tipo_excel' => $historico['tipo'] ?? null,
            'observaciones' => $titulo->observaciones,
            'ubicacion_fisica' => $titulo->ubicacion_fisica,
            'envio_id' => $titulo->envio_id,
            'referencia' => $titulo->referencia,
            'responsable' => $titulo->responsable,
            'fecha_envio' => $fecha?->toDateString(),
            'dias_en_ip' => $dias,
            'pasado_de_plazo' => $dias !== null && $dias > $plazo,
            'dias_de_retraso' => $dias === null ? null : max(0, $dias - $plazo),
        ];
    }


    private function presentarEnvio(EnvioIp $envio): array
    {
        $hoy = $this->corte(null);

        return [
            'id' => $envio->id,
            'fecha' => $envio->fecha->format('Y-m-d'),
            'referencia' => $envio->referencia,
            'responsable' => $envio->responsable,
            'observaciones' => $envio->observaciones,
            'total_titulos' => $envio->titulos->count(),
            'retornados' => $envio->titulos->whereNotNull('fecha_retorno')->count(),
            'titulos' => $envio->titulos->map(fn (EnvioIpTitulo $f) => [
                'titulo_id' => $f->titulo_id,
                'expediente' => $f->titulo->expediente,
                'beneficiario' => $f->titulo->beneficiario?->nombre,
                'municipio' => $f->titulo->municipio?->nombre,
                'estado_titulo' => $f->titulo->estado,
                'fecha_retorno' => $f->fecha_retorno?->format('Y-m-d'),
                'observaciones_retorno' => $f->observaciones_retorno,
                'dias' => $this->dias($envio->fecha, $f->fecha_retorno, $hoy),
            ])->values(),
        ];
    }
}