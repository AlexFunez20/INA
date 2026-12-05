@php
    use App\Services\ReporteService as R;
    $fuente = '9px';
    $margen = '26px';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $reporte['titulo'] }}</title>
    @include('pdf._estilos')
</head>
<body>
    @include('pdf._encabezado')

    <div class="titulo-doc">{{ $reporte['titulo'] }}</div>

    @if ($reporte['filtros'])
        <p class="centro">
            @foreach ($reporte['filtros'] as $etiqueta => $valor)
                <span class="etiqueta">{{ $etiqueta }}:</span> {{ $valor }}@if (! $loop->last) &nbsp;&nbsp;|&nbsp;&nbsp; @endif
            @endforeach
        </p>
    @endif

    @foreach ($reporte['secciones'] as $s)
        @if ($s['titulo'])
            <div class="etiqueta" style="font-size: 10px; margin: 10px 0 3px;">{{ $s['titulo'] }}</div>
        @endif

        <table class="tabla">
            <thead>
                <tr>
                    @foreach ($s['columnas'] as $c)
                        <th>{{ $c['etiqueta'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($s['filas'] as $f)
                    <tr>
                        @foreach ($s['columnas'] as $c)
                            <td class="{{ in_array($c['tipo'], ['monto', 'entero', 'decimal', 'porcentaje']) ? 'der' : '' }}">{{ R::formatear($f[$c['clave']] ?? null, $c['tipo']) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($s['columnas']) }}" class="centro">No hay datos con estos filtros.</td></tr>
                @endforelse

                @if ($s['totales'])
                    <tr style="background: #f3f4f6; font-weight: bold;">
                        @foreach ($s['columnas'] as $c)
                            <td class="{{ in_array($c['tipo'], ['monto', 'entero', 'decimal', 'porcentaje']) ? 'der' : '' }}">{{ R::formatear($s['totales'][$c['clave']] ?? null, $c['tipo']) }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach

    <p style="font-size: 8px; color: #777; margin-top: 10px;">Generado el {{ $generado }}</p>
</body>
</html>