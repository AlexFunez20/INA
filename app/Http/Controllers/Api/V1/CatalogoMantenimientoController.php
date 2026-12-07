<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Aldea;
use App\Models\Municipio;
use App\Models\OrdenIngreso;
use App\Models\TipoTitulo;
use App\Models\UbicacionFisica;
use App\Traits\ApiResponse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CatalogoMantenimientoController extends Controller
{
    use ApiResponse;

    private const CATALOGOS = [
        'municipios' => [Municipio::class, 'municipio'],
        'tipos-titulo' => [TipoTitulo::class, 'tipo de título'],
        'aldeas' => [Aldea::class, 'aldea'],
        'ubicaciones-fisicas' => [UbicacionFisica::class, 'ubicación física'],
    ];

    /** Formas de pago y tipos de cuota que entiende el sistema. */
    public function formasPago(): JsonResponse
    {
        return $this->success([
            'formas_pago' => [
                ['clave' => OrdenIngreso::FORMA_CONTADO, 'nombre' => 'De contado'],
                ['clave' => OrdenIngreso::FORMA_CREDITO, 'nombre' => 'A crédito'],
            ],
            'tipos_cuota' => collect(array_keys(config('mora.cuotas_por_anio')))
                ->map(fn ($c) => ['clave' => $c, 'nombre' => ucfirst($c)])
                ->values(),
        ]);
    }

    public function index(Request $request, string $catalogo): JsonResponse
    {
        [$modelo] = self::CATALOGOS[$catalogo];
        $request->validate(['municipio_id' => ['nullable', 'integer']]);

        $items = $modelo::query()
            ->when($catalogo === 'aldeas', fn ($q) => $q->with('municipio:id,nombre'))
            ->when($request->filled('buscar'), fn ($q) => $q->where('nombre', 'like', '%'.$request->input('buscar').'%'))
            ->when($catalogo === 'aldeas' && $request->filled('municipio_id'), fn ($q) => $q->where('municipio_id', $request->integer('municipio_id')))
            ->orderBy('nombre')
            ->get();

        $usos = $this->usos($catalogo);

        return $this->success($items->map(fn (Model $i) => $this->presentar($catalogo, $i, $usos)));
    }

    public function store(Request $request, string $catalogo): JsonResponse
    {
        [$modelo, $etiqueta] = self::CATALOGOS[$catalogo];

        $item = $modelo::create($this->validar($request, $catalogo));

        return $this->success($this->presentar($catalogo, $item, collect()), ucfirst($etiqueta).' creado.', 201);
    }

    public function update(Request $request, string $catalogo, int $id): JsonResponse
    {
        [$modelo, $etiqueta] = self::CATALOGOS[$catalogo];

        $item = $modelo::findOrFail($id);
        $datos = $this->validar($request, $catalogo, $item);
        $usos = $this->usos($catalogo)->get($this->clave($catalogo, $item), 0);

        if ($catalogo === 'aldeas' && (int) $datos['municipio_id'] !== (int) $item->municipio_id && $usos > 0) {
            return $this->error('No se puede cambiar el municipio de una aldea que ya usan títulos.', 409);
        }

        $nombreAnterior = $item->nombre;
        $municipioAnterior = $item->municipio_id ?? null;

        DB::transaction(function () use ($catalogo, $item, $datos, $nombreAnterior, $municipioAnterior): void {
            $item->update($datos);

            if ($datos['nombre'] !== $nombreAnterior) {
                if ($catalogo === 'ubicaciones-fisicas') {
                    DB::table('titulos')->where('ubicacion_fisica', $nombreAnterior)->update(['ubicacion_fisica' => $datos['nombre']]);
                }

                if ($catalogo === 'aldeas') {
                    DB::table('titulos')
                        ->where('municipio_id', $municipioAnterior)
                        ->where('aldea', $nombreAnterior)
                        ->update(['aldea' => $datos['nombre']]);
                }
            }
        });

        return $this->success($this->presentar($catalogo, $item->fresh(), collect()), ucfirst($etiqueta).' actualizado.');
    }

    public function destroy(string $catalogo, int $id): JsonResponse
    {
        [$modelo, $etiqueta] = self::CATALOGOS[$catalogo];

        $item = $modelo::findOrFail($id);
        $usos = (int) $this->usos($catalogo)->get($this->clave($catalogo, $item), 0);

        if ($usos > 0) {
            return $this->error("No se puede eliminar: lo usan {$usos} título(s).", 409);
        }

        if ($catalogo === 'municipios' && Aldea::where('municipio_id', $item->id)->exists()) {
            return $this->error('No se puede eliminar: el municipio tiene aldeas registradas.', 409);
        }

        $item->delete();

        return $this->success(null, ucfirst($etiqueta).' eliminado.');
    }

    private function validar(Request $request, string $catalogo, ?Model $actual = null): array
    {
        [$modelo] = self::CATALOGOS[$catalogo];
        $tabla = (new $modelo)->getTable();

        $request->merge(['nombre' => trim((string) preg_replace('/\s+/u', ' ', (string) $request->input('nombre')))]);

        $unico = Rule::unique($tabla, 'nombre')->ignore($actual?->id);
        $reglas = ['nombre' => ['required', 'string', 'max:100']];
        $mensajes = ['nombre.unique' => 'Ya existe un registro con ese nombre.'];

        if ($catalogo === 'municipios') {
            $reglas['nombre'][] = 'not_regex:/\p{N}/u';
            $mensajes['nombre.not_regex'] = 'El nombre del municipio no puede contener números.';
        }

        if ($catalogo === 'aldeas') {
            $reglas['municipio_id'] = ['required', 'integer', 'exists:municipios,id'];
            $unico = $unico->where('municipio_id', $request->input('municipio_id'));
            $mensajes['nombre.unique'] = 'Esa aldea ya existe en el municipio.';
        }

        $reglas['nombre'][] = $unico;

        return $request->validate($reglas, $mensajes);
    }

    private function usos(string $catalogo): Collection
    {
        $titulos = DB::table('titulos');

        return match ($catalogo) {
            'municipios' => $titulos->groupBy('municipio_id')
                ->selectRaw('municipio_id as k, COUNT(*) as c')->get()
                ->mapWithKeys(fn ($f) => [(string) $f->k => (int) $f->c]),
            'tipos-titulo' => $titulos->whereNotNull('tipo_titulo_id')->groupBy('tipo_titulo_id')
                ->selectRaw('tipo_titulo_id as k, COUNT(*) as c')->get()
                ->mapWithKeys(fn ($f) => [(string) $f->k => (int) $f->c]),
            'aldeas' => $titulos->whereNotNull('aldea')->groupBy('municipio_id', 'aldea')
                ->selectRaw('municipio_id as m, aldea as k, COUNT(*) as c')->get()
                ->mapWithKeys(fn ($f) => [$f->m.'|'.mb_strtolower($f->k) => (int) $f->c]),
            'ubicaciones-fisicas' => $titulos->whereNotNull('ubicacion_fisica')->groupBy('ubicacion_fisica')
                ->selectRaw('ubicacion_fisica as k, COUNT(*) as c')->get()
                ->mapWithKeys(fn ($f) => [mb_strtolower($f->k) => (int) $f->c]),
        };
    }

    private function clave(string $catalogo, Model $item): string
    {
        return match ($catalogo) {
            'aldeas' => $item->municipio_id.'|'.mb_strtolower($item->nombre),
            'ubicaciones-fisicas' => mb_strtolower($item->nombre),
            default => (string) $item->id,
        };
    }

    private function presentar(string $catalogo, Model $item, Collection $usos): array
    {
        $fila = ['id' => $item->id, 'nombre' => $item->nombre];

        if ($catalogo === 'aldeas') {
            $fila['municipio_id'] = $item->municipio_id;
            $fila['municipio'] = $item->relationLoaded('municipio') ? $item->municipio?->nombre : null;
        }

        $fila['titulos'] = (int) $usos->get($this->clave($catalogo, $item), 0);

        return $fila;
    }
}
