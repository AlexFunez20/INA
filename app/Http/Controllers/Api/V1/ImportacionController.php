<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportacionArchivoRequest;
use App\Services\ImportacionInventarioService;
use App\Services\LectorExcel;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Importación del libro de Excel del INA (req. 39), en dos pasos:
 *  1. previsualizar: sube el archivo, lo valida entero y lista las filas con error. No guarda nada.
 *  2. confirmar: carga lo validado. Solo se puede si no hubo ninguna fila con error.
 */
class ImportacionController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ImportacionInventarioService $servicio,
        private readonly LectorExcel $lector,
    ) {
    }

    //POST importaciones/inventario/previsualizar
    public function previsualizar(ImportacionArchivoRequest $request): JsonResponse
    {
        $hoja = $request->input('hoja') ?: config('importacion.hoja_inventario');

        try {
            [$filas, $nombreHoja] = $this->lector->leerHoja($request->file('archivo')->getRealPath(), $hoja);
            $complementos = $request->filled('hoja') ? [] : $this->lector->complementosInventario($request->file('archivo')->getRealPath());
        } catch (RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        $prueba = app()->environment('local') && $request->boolean('modo_prueba');
        $analisis = $this->servicio->analizar($filas, $nombreHoja, $prueba, $complementos);
        $resultado = $analisis['resultado'];

        $resultado['token'] = null;

        if ($resultado['puede_confirmar']) {
            $resultado['token'] = (string) Str::uuid();
            Cache::put($this->llave($resultado['token']), $analisis['filas'], now()->addMinutes((int) config('importacion.minutos_vigencia', 30)));
        }

        $mensaje = match (true) {
            $prueba && $resultado['puede_confirmar'] => 'Carga de prueba disponible. Revisa los avisos. Las filas con errores se omitirán.',
            $resultado['resumen']['con_errores'] > 0 => 'El archivo tiene filas con errores. Corrígelas en el Excel y súbelo otra vez; no se cargó nada.',
            ! $resultado['puede_confirmar'] => 'No hay títulos nuevos para cargar.',
            default => 'Archivo revisado sin errores. Confirma para cargar los datos.',
        };

        return $this->success($resultado, $mensaje);
    }

    //POST importaciones/inventario/confirmar
    public function confirmar(Request $request): JsonResponse
    {
        $token = $request->validate(
            ['token' => ['required', 'uuid']],
            ['token.required' => 'Falta el código de la vista previa.', 'token.uuid' => 'El código de la vista previa no es válido.'],
        )['token'];

        $filas = Cache::get($this->llave($token));

        if ($filas === null) {
            return $this->error('La vista previa venció o no existe. Sube el archivo otra vez para revisarlo.', 422);
        }

        $limiteOriginal = (int) ini_get('max_execution_time');
        if ($limiteOriginal > 0 && $limiteOriginal < 120) {
            set_time_limit(120);
        }

        try {
            $creados = $this->servicio->importar($filas);
        } finally {
            if ($limiteOriginal > 0 && $limiteOriginal < 120) {
                set_time_limit($limiteOriginal);
            }
        }

        Cache::forget($this->llave($token));

        $mensaje = "Importación terminada: {$creados['titulos']} títulos cargados.";
        if (isset($creados['empresas_al_dia'])) {
            $mensaje .= " {$creados['empresas_al_dia']} expedientes de empresas al día procesados.";
        }

        if (isset($creados['recibos_historicos'])) {
            $mensaje .= " {$creados['recibos_historicos']} recibos históricos procesados.";
        }

        return $this->success($creados, $mensaje, 201);
    }

    private function llave(string $token): string
    {
        return "importacion:inventario:".auth()->id().":".request()->attributes->get("regional_id").":{$token}";
    }
}
