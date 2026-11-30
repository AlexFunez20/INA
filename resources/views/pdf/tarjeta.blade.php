@php
    use App\Services\DocumentosService as D;
    $horizontal = ($formato ?? 'vertical') === 'horizontal';
    $fuente = $horizontal ? '11px' : '9px';
    $margen = $horizontal ? '34px' : '20px';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Tarjeta de control de pago</title>
    @include('pdf._estilos')
</head>
<body>
    @include('pdf._encabezado')

    <div class="titulo-doc">Tarjeta de control de pago</div>

    @if ($anulada)
        <div class="aviso">ORDEN ANULADA</div>
    @endif

    <table class="datos">
        <tr>
            <td colspan="2"><span class="etiqueta">Oficina regional:</span> <span class="campo">{{ $oficina_regional }}</span></td>
            <td><span class="etiqueta">Expediente:</span> <span class="campo">{{ $expediente }}</span></td>
        </tr>
        <tr>
            <td colspan="3"><span class="etiqueta">Nombre:</span> <span class="campo">{{ $nombre }}</span></td>
        </tr>
        <tr>
            <td colspan="3"><span class="etiqueta">Dirección:</span> <span class="campo">{{ $direccion }}</span></td>
        </tr>
        <tr>
            <td><span class="etiqueta">Incoado:</span> <span class="campo">{{ D::fecha($incoado) }}</span></td>
            <td><span class="etiqueta">Emitido:</span> <span class="campo">{{ D::fecha($emitido) }}</span></td>
            <td><span class="etiqueta">Primer pago:</span> <span class="campo">{{ D::fecha($primer_pago) }}</span></td>
        </tr>
        <tr>
            <td><span class="etiqueta">Forma de pago:</span> <span class="campo">{{ $forma_pago }}</span></td>
            <td><span class="etiqueta">Hectáreas:</span> <span class="campo">{{ $hectareas }}</span></td>
            <td><span class="etiqueta">Ubicación:</span> <span class="campo">{{ $ubicacion }}</span></td>
        </tr>
        <tr>
            <td><span class="etiqueta">Valor de la tierra:</span> <span class="campo">{{ D::lps($valor_tierra) }}</span></td>
            <td><span class="etiqueta">Gastos admón.:</span> <span class="campo">{{ D::lps($gastos_admon) }}</span></td>
            <td><span class="etiqueta">Total:</span> <span class="campo">{{ D::lps($total) }}</span></td>
        </tr>
        <tr>
            <td><span class="etiqueta">Identidad:</span> <span class="campo">{{ $identidad }}</span></td>
            <td><span class="etiqueta">Celular:</span> <span class="campo">{{ $celular }}</span></td>
            <td></td>
        </tr>
    </table>

    <br>

    {{-- La tabla se llena sola con los abonos registrados. --}}
    <table class="tabla">
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Recibo</th>
                <th>Descripción</th>
                <th>Valor tierra</th>
                <th>Gastos</th>
                <th>Saldo</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td></td><td></td><td>Saldo inicial</td><td></td><td></td>
                <td class="der">{{ D::lps($total) }}</td>
            </tr>
            @forelse ($pagos as $p)
                <tr class="{{ $p['anulado'] ? 'anulado' : '' }}">
                    <td class="centro">{{ D::fecha($p['fecha']) }}</td>
                    <td class="centro">{{ $p['recibo'] }}</td>
                    <td>{{ $p['anulado'] ? 'ANULADO' : $p['descripcion'] }}</td>
                    <td class="der">{{ $p['anulado'] ? '' : D::lps($p['valor_tierra']) }}</td>
                    <td class="der">{{ $p['anulado'] ? '' : D::lps($p['gastos_admon']) }}</td>
                    <td class="der">{{ $p['anulado'] ? '' : D::lps($p['saldo']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="centro">Todavía no hay pagos registrados.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>