<?php

namespace App\Services;

use App\Models\MovimientoInventario;
use App\Models\Titulo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HistorialMovimientosService
{
    public const TIPOS = [
        MovimientoInventario::ENTRADA, 'envio_ip', 'retorno_ip', 'abono', MovimientoInventario::ENTREGA,
    ];

    public function consultar(array $filtros): Builder
    {
        $inventario = DB::table('movimientos_inventario')
            ->select('titulo_id', 'id as registro_id', 'tipo', 'fecha', 'lugar', 'responsable', 'observaciones')
            ->selectRaw('NULL AS referencia, NULL AS monto, NULL AS estado');

        $movimientos = $inventario;

        if (Schema::hasTable('envios_ip') && Schema::hasTable('envio_ip_titulos')) {
            $ip = DB::table('envio_ip_titulos as detalle')
                ->join('envios_ip as envio', 'envio.id', '=', 'detalle.envio_ip_id');

            $envios = (clone $ip)->selectRaw(
                "detalle.titulo_id, detalle.id, 'envio_ip', envio.fecha, 'Instituto de la Propiedad',
                envio.responsable, envio.observaciones, envio.referencia, NULL, NULL"
            );

            $retornos = $ip->whereNotNull('detalle.fecha_retorno')->selectRaw(
                "detalle.titulo_id, detalle.id, 'retorno_ip', detalle.fecha_retorno, 'INA',
                NULL, detalle.observaciones_retorno, envio.referencia, NULL, NULL"
            );
            $movimientos->unionAll($envios)->unionAll($retornos);
        }

        if (Schema::hasTable('ordenes_ingreso') && Schema::hasTable('abonos')) {
            $abonos = DB::table('abonos')
                ->join('ordenes_ingreso as orden', 'orden.id', '=', 'abonos.orden_ingreso_id')
                ->whereNull('abonos.deleted_at')
                ->selectRaw(
                    "orden.titulo_id, abonos.id, 'abono', abonos.fecha, NULL, NULL,
                    abonos.descripcion, abonos.numero_recibo, abonos.monto, abonos.estado"
                );
            $movimientos->unionAll($abonos);
        }

        return DB::query()->fromSub($movimientos, 'movimiento')
            ->join('titulos', 'titulos.id', '=', 'movimiento.titulo_id')
            ->select('movimiento.*', 'titulos.expediente')
            ->whereIn('titulos.id', Titulo::query()->select('titulos.id'))
            ->when($filtros['expediente'] ?? null, fn ($q, $valor) => $q->where('titulos.expediente', $valor))
            ->when($filtros['tipo'] ?? null, fn ($q, $tipo) => $q->where('movimiento.tipo', $tipo))
            ->when($filtros['desde'] ?? null, fn ($q, $fecha) => $q->where('movimiento.fecha', '>=', $fecha))
            ->when($filtros['hasta'] ?? null, fn ($q, $fecha) => $q->where('movimiento.fecha', '<=', $fecha))
            ->orderBy('movimiento.fecha')
            ->orderByRaw("CASE movimiento.tipo WHEN 'entrada' THEN 1 WHEN 'envio_ip' THEN 2
                WHEN 'retorno_ip' THEN 2 WHEN 'abono' THEN 3 ELSE 4 END")
            ->orderBy('movimiento.registro_id')
            ->orderBy('movimiento.tipo');
    }
}
