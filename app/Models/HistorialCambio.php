<?php

namespace App\Models;

use App\Models\Concerns\PerteneceARegional;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialCambio extends Model
{
    use PerteneceARegional;

    protected $table = 'historial_cambios';

    public const UPDATED_AT = null;

    public const ACCION_CREADO = 'creado';
    public const ACCION_MODIFICADO = 'modificado';
    public const ACCION_ANULADO = 'anulado';
    public const ACCION_ELIMINADO = 'eliminado';
    public const ACCION_RESTAURADO = 'restaurado';

    public const ACCIONES = [
        self::ACCION_CREADO => 'Creado',
        self::ACCION_MODIFICADO => 'Modificado',
        self::ACCION_ANULADO => 'Anulado',
        self::ACCION_ELIMINADO => 'Eliminado',
        self::ACCION_RESTAURADO => 'Restaurado',
    ];

    public const MODELOS = [
        'titulo' => 'Título',
        'beneficiario' => 'Beneficiario',
        'orden_ingreso' => 'Orden de ingreso',
        'abono' => 'Abono',
        'envio_ip' => 'Envío al Instituto de la Propiedad',
        'envio_ip_titulo' => 'Título en un envío al IP',
    ];

    public const ETIQUETAS = [
        'numero' => 'Número',
        'expediente' => 'Expediente',
        'beneficiario_id' => 'Beneficiario',
        'municipio_id' => 'Municipio',
        'tipo_titulo_id' => 'Tipo de título',
        'aldea' => 'Aldea',
        'area_has' => 'Área (Has)',
        'fecha_incoado' => 'Fecha de incoación',
        'fecha_emision' => 'Fecha de emisión',
        'valor_tierra' => 'Valor de la tierra',
        'gastos_admon' => 'Gastos administrativos',
        'otros_ingresos' => 'Otros ingresos',
        'estado' => 'Estado',
        'ubicacion_fisica' => 'Ubicación física',
        'observaciones' => 'Observaciones',
        'motivo_anulacion' => 'Motivo de anulación',
        'reg_prop_numero' => 'Registro de la Propiedad: número',
        'reg_prop_tomo' => 'Registro de la Propiedad: tomo',
        'reg_prop_fecha' => 'Registro de la Propiedad: fecha',
        'ina_numero' => 'Registro INA: número',
        'ina_lista' => 'Registro INA: lista',
        'ina_rollo' => 'Registro INA: rollo',
        'ina_fecha' => 'Registro INA: fecha',
        'nombre' => 'Nombre',
        'identidad' => 'Identidad',
        'rtn' => 'RTN',
        'sexo' => 'Sexo',
        'telefono' => 'Teléfono',
        'direccion' => 'Dirección',
        'tipo' => 'Tipo',
        'fecha' => 'Fecha',
        'forma_pago' => 'Forma de pago',
        'titulo_id' => 'Título',
        'orden_ingreso_id' => 'Orden de ingreso',
        'numero_recibo' => 'Número de recibo',
        'monto' => 'Monto',
        'total' => 'Total',
        'descripcion' => 'Descripción',
        'referencia' => 'Referencia',
        'responsable' => 'Responsable',
        'fecha_retorno' => 'Fecha de retorno',
        'observaciones_retorno' => 'Observaciones del retorno',
        'envio_ip_id' => 'Envío al IP',
    ];

    protected $fillable = ['modelo', 'registro_id', 'accion', 'cambios', 'motivo', 'usuario_id'];

    protected function casts(): array
    {
        return ['cambios' => 'array'];
    }

    public function regional(): BelongsTo
    {
        return $this->belongsTo(Regional::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id')->withTrashed();
    }

    /**
     * Guarda una fila del historial. También se usa a mano cuando un cambio se hace con una
     * consulta directa que no dispara los eventos del modelo.
     *
     * @param  array<string, array{antes: mixed, despues: mixed}>  $cambios
     */
    public static function registrar(string $modelo, int $registroId, string $accion, array $cambios = [], ?string $motivo = null): self
    {
        return self::create([
            'modelo' => $modelo,
            'registro_id' => $registroId,
            'accion' => $accion,
            'cambios' => $cambios ?: null,
            'motivo' => $motivo,
            'usuario_id' => auth('sanctum')->id(),
        ]);
    }
}