@php
    $fecha = fn ($valor) => $valor ? \Illuminate\Support\Carbon::parse($valor)->format('d/m/Y') : null;
    $imagen = public_path('img/firma-banadesa.png');
    $firma = is_readable($imagen) ? 'data:image/png;base64,'.base64_encode(file_get_contents($imagen)) : null;
    $moneda = fn ($monto) => 'Lps. '.number_format((float) $monto, 2);
    $filas = [
        ['FECHA', $fecha($boleta['fecha']), 'INCOADO', $fecha($boleta['incoado'])],
        ['NOMBRE', $boleta['nombre'], 'EMITIDO', $fecha($boleta['emitido'])],
        ['CONCEPTO DE PAGO', $boleta['concepto_pago'], 'DNI', $boleta['dni']],
        ['UBICACIÓN', $boleta['ubicacion'], 'CEL', $boleta['cel']],
        ['EXTENSIÓN', $boleta['extension'], 'EXP. NO.', $boleta['exp_no']],
    ];
    $conceptos = [
        'valor_tierra' => 'FONDO DE TIERRAS',
        'gastos_admon' => 'GASTOS ADMINISTRATIVOS',
        'otros_ingresos' => 'OTROS INGRESOS',
    ];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Boleta de pago BANADESA</title>
    <style>
        @page { margin: 16pt 18pt; }
        body { margin: 0; font: 12pt DejaVu Sans, sans-serif; color: #111; }
        .marco { border: 1pt solid #111; padding: 26pt 50pt 41pt; }
        .marca { text-align: center; }
        .marca img { width: 470pt; }
        h1 { margin: 12pt 0 6pt; text-align: center; font-size: 24pt; color: #235572; }
        .lema { text-align: center; font-size: 15pt; font-style: italic; margin: 0 0 22pt; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .datos td, .firmas td { padding: 6pt 2pt; vertical-align: bottom; }
        .etiqueta { text-transform: uppercase; font-size: 10pt; font-weight: bold; }
        .valor { border-bottom: 0.7pt solid #111; min-height: 15pt; overflow-wrap: break-word; }
        .cuentas { margin: 24pt 0 20pt; }
        .cuentas th, .cuentas td { border: 0.9pt solid #111; padding: 4pt 6pt; }
        .cuentas th, .cuentas td:nth-child(2), .cuentas .total td:nth-child(3) { background: #efefef; }
        .cuentas td:nth-child(3) { text-align: right; }
        .cuentas .total { font-weight: bold; }
    </style>
</head>
<body>
    <div class="marco">
        <div class="marca">
            @if ($firma)
                <img src="{{ $firma }}" alt="Gobierno de Honduras e Instituto Nacional Agrario">
            @else
                {{ config('institucion.nombre') }}
            @endif
        </div>
        <h1>BOLETA DE PAGO BANADESA</h1>
        <p class="lema">Tierra y Trabajo por la Soberanía Alimentaria</p>

        <table class="datos">
            <colgroup><col style="width: 22%"><col style="width: 34%"><col style="width: 4%"><col style="width: 16%"><col style="width: 24%"></colgroup>
            @foreach ($filas as [$izquierda, $valorIzquierdo, $derecha, $valorDerecho])
                <tr>
                    <td class="etiqueta" style="width: 22%">{{ $izquierda }}:</td>
                    <td style="width: 34%"><div class="valor">{{ $valorIzquierdo }}&nbsp;</div></td>
                    <td style="width: 4%"></td>
                    <td class="etiqueta" style="width: 16%">{{ $derecha }}:</td>
                    <td style="width: 24%"><div class="valor">{{ $valorDerecho }}&nbsp;</div></td>
                </tr>
            @endforeach
        </table>

        <table class="cuentas">
            <colgroup><col style="width: 26%"><col style="width: 51%"><col style="width: 23%"></colgroup>
            <thead><tr><th style="width: 26%">CUENTA</th><th style="width: 51%">DESCRIPCIÓN</th><th style="width: 23%">VALOR</th></tr></thead>
            <tbody>
                @foreach ($boleta['lineas'] as $linea)
                    <tr>
                        <td>{{ $linea['cuenta'] }}</td>
                        <td>{{ $conceptos[$linea['concepto']] }}</td>
                        <td>{{ $moneda($linea['valor']) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td></td><td>TOTAL A PAGAR</td><td>{{ $moneda($boleta['total_a_pagar']) }}</td></tr>
            </tbody>
        </table>

        <table class="firmas">
            <colgroup><col style="width: 17%"><col style="width: 39%"><col style="width: 4%"><col style="width: 16%"><col style="width: 24%"></colgroup>
            <tr>
                <td class="etiqueta" style="width: 17%">Preparado:</td>
                <td style="width: 39%"><div class="valor">&nbsp;</div></td>
                <td style="width: 4%"></td>
                <td class="etiqueta" style="width: 16%">Aprobado:</td>
                <td style="width: 24%"><div class="valor">&nbsp;</div></td>
            </tr>
        </table>
    </div>
</body>
</html>
