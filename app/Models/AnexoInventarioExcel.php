<?php

namespace App\Models;

use App\Models\Concerns\PerteneceARegional;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class AnexoInventarioExcel extends Model
{
    use PerteneceARegional;

    protected $table = 'anexos_inventario_excel';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['filas' => 'array'];
    }

    public static function filasDe(string $hoja): Collection
    {
        return static::query()->where('hoja', $hoja)->orderBy('id')->get()
            ->flatMap(fn (self $anexo) => $anexo->filas);
    }

    public static function recibos(array $filtros): Collection
    {
        $buscar = mb_strtolower(trim($filtros['buscar'] ?? ''));

        return static::filasDe('libro_diario')->filter(function (array $r) use ($filtros, $buscar): bool {
            $fecha = $r['fecha'];
            return (! isset($filtros['anio']) || ($fecha !== null && (int) substr($fecha, 0, 4) === (int) $filtros['anio']))
                && (! isset($filtros['desde']) || ($fecha !== null && $fecha >= $filtros['desde']))
                && (! isset($filtros['hasta']) || ($fecha !== null && $fecha <= $filtros['hasta']))
                && (! isset($filtros['estado']) || $r['estado'] === $filtros['estado'])
                && ($buscar === '' || str_contains(mb_strtolower($r['numero_recibo'].' '.$r['beneficiario'].' '.$r['identidad']), $buscar));
        })->values();
    }
}
