<?php

namespace App\Services;

use App\Models\Abono;
use App\Models\OrdenIngreso;
use Carbon\Carbon;

/**
 * Prepara los datos que usan los PDF de la tarjeta de control de pago y la boleta BANADESA.
 * Los montos llegan de la API como texto con dos decimales; aquí solo se arman y se formatean.
 */
class DocumentosService
{
    /** Lps. 12,345.67 */
    public static function lps(mixed $valor): string
    {
        return 'Lps. '.number_format((float) $valor, 2, '.', ',');
    }

    /** 25/11/2026 */
    public static function fecha(mixed $fecha): string
    {
        return $fecha ? Carbon::parse($fecha)->format('d/m/Y') : '';
    }

    //Imagen de public/ lista para incrustar en el PDF. Devuelve null si el archivo no existe. 
    public static function imagen(?string $ruta): ?string
    {
        if (! $ruta || ! is_file(public_path($ruta))) {
            return null;
        }

        $mime = str_ends_with(strtolower($ruta), '.svg') ? 'image/svg+xml' : (mime_content_type(public_path($ruta)) ?: 'image/png');

        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents(public_path($ruta)));
    }

    //Datos del encabezado oficial (escudo, logo, nombre y lema). 
    public static function encabezado(): array
    {
        return [
            'gobierno' => config('institucion.gobierno'),
            'nombre' => config('institucion.nombre'),
            'lema' => config('institucion.lema'),
            'escudo' => self::imagen(config('institucion.escudo')),
            'logo' => self::imagen(config('institucion.logo')),
        ];
    }

    //Tarjeta de control de pago de una orden: datos del deudor, del título y tabla de pagos. 
    public function datosTarjeta(OrdenIngreso $orden): array
    {
        $orden->load('titulo.beneficiario', 'titulo.municipio');

        $titulo = $orden->titulo;
        $beneficiario = $titulo->beneficiario;
        $abonos = $orden->abonosConSaldo();
        $primerPago = $abonos->firstWhere('estado', Abono::ESTADO_ACTIVO);

        $extension = rtrim(rtrim((string) $titulo->area_has, '0'), '.');

        return [
            'encabezado' => self::encabezado(),
            'oficina_regional' => config('institucion.oficina_regional'),
            'nombre' => $beneficiario->nombre,
            'direccion' => $beneficiario->direccion,
            'expediente' => $titulo->expediente,
            'orden_numero' => $orden->numero,
            'incoado' => $titulo->fecha_incoado?->format('Y-m-d'),
            'emitido' => $titulo->fecha_emision?->format('Y-m-d'),
            'primer_pago' => $primerPago?->fecha?->format('Y-m-d'),
            'forma_pago' => $this->formaPago($orden),
            'hectareas' => ($extension === '' ? '0' : $extension),
            'ubicacion' => collect([$titulo->aldea, $titulo->municipio?->nombre])->filter()->implode(', '),
            'valor_tierra' => $orden->valor_tierra,
            'gastos_admon' => $orden->gastos_admon,
            'total' => $orden->total,
            'identidad' => $beneficiario->identidad,
            'celular' => $beneficiario->telefono,
            'anulada' => $orden->estado === OrdenIngreso::ESTADO_ANULADA,
            'saldo' => $orden->saldo(),
            'pagos' => $abonos->map(fn (Abono $a) => [
                'fecha' => $a->fecha?->format('Y-m-d'),
                'recibo' => $a->numero_recibo,
                'descripcion' => $a->descripcion,
                'valor_tierra' => $a->valor_tierra,
                'gastos_admon' => $a->gastos_admon,
                'otros_ingresos' => $a->otros_ingresos,
                'saldo' => $a->saldo_despues,
                'anulado' => $a->estado !== Abono::ESTADO_ACTIVO,
            ])->values()->all(),
        ];
    }

    private function formaPago(OrdenIngreso $orden): string
    {
        if ($orden->forma_pago !== OrdenIngreso::FORMA_CREDITO) {
            return 'Contado';
        }

        $partes = ['Crédito'];

        if ($orden->num_cuotas) {
            $partes[] = $orden->num_cuotas.' cuotas'.($orden->tipo_cuota ? ' '.$orden->tipo_cuota.'es' : '');
        }

        return implode(', ', $partes);
    }
}