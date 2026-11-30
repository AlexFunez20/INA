@php
    use App\Services\DocumentosService as D;
    $fuente = '11px';
    $margen = '34px';
    $nombres = ['valor_tierra' => 'Fondo de tierras', 'gastos_admon' => 'Gastos administrativos', 'otros_ingresos' => 'Otros ingresos'];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Boleta de pago BANADESA</title>
    @include('pdf._estilos')
</head>
<body>
    @include('pdf._encabezado')

    <div class="titulo-doc">Boleta de pago BANADESA</div>

    <table class="datos">
        <tr>
            <td colspan="2"><span class="etiqueta">Nombre:</span> <span class="campo">{{ $boleta['nombre'] }}</span></td>
            <td><span class="etiqueta">Fecha:</span> <span class="campo">{{ D::fecha($boleta['fecha']) }}</span></td>
        </tr>
        <tr>
            <td colspan="3"><span class="etiqueta">Concepto de pago:</span> <span class="campo">{{ $boleta['concepto_pago'] }}</span></td>
        </tr>
        <tr>
            <td><span class="etiqueta">Ubicación:</span> <span class="campo">{{ $boleta['ubicacion'] }}</span></td>
            <td><span class="etiqueta">Extensión:</span> <span class="campo">{{ $boleta['extension'] }}</span></td>
            <td><span class="etiqueta">Exp. No.:</span> <span class="campo">{{ $boleta['exp_no'] }}</span></td>
        </tr>
        <tr>
            <td><span class="etiqueta">Incoado:</span> <span class="campo">{{ D::fecha($boleta['incoado']) }}</span></td>
            <td><span class="etiqueta">Emitido:</span> <span class="campo">{{ D::fecha($boleta['emitido']) }}</span></td>
            <td></td>
        </tr>
        <tr>
            <td><span class="etiqueta">DNI:</span> <span class="campo">{{ $boleta['dni'] }}</span></td>
            <td><span class="etiqueta">Cel.:</span> <span class="campo">{{ $boleta['cel'] }}</span></td>
            <td></td>
        </tr>
    </table>

    <br>

    <table class="tabla">
        <thead>
            <tr>
                <th>Concepto</th>
                <th>Cuenta</th>
                <th>Banco</th>
                <th>Valor</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($boleta['lineas'] as $l)
                <tr>
                    <td>{{ $l['descripcion'] ?? $nombres[$l['concepto']] }}</td>
                    <td class="centro">{{ $l['cuenta'] }}</td>
                    <td>{{ $l['banco'] }}</td>
                    <td class="der">{{ D::lps($l['valor']) }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="3" class="der"><strong>TOTAL A PAGAR</strong></td>
                <td class="der"><strong>{{ D::lps($boleta['total_a_pagar']) }}</strong></td>
            </tr>
        </tbody>
    </table>

    <br><br><br>

    <table>
        <tr>
            <td class="centro" style="width: 50%;">
                <div style="border-top: 1px solid #333; margin: 0 30px; padding-top: 3px;">Preparado</div>
            </td>
            <td class="centro" style="width: 50%;">
                <div style="border-top: 1px solid #333; margin: 0 30px; padding-top: 3px;">Aprobado</div>
            </td>
        </tr>
    </table>
</body>
</html>