{{-- Encabezado oficial de todos los PDF (req. 27): escudo, logo del INA, nombre y lema. --}}
<table class="encabezado">
    <tr>
        <td class="enc-img">
            @if ($encabezado['escudo'])
                <img src="{{ $encabezado['escudo'] }}" alt="Escudo de Honduras">
            @endif
        </td>
        <td class="enc-texto">
            <div class="enc-gobierno">{{ $encabezado['gobierno'] }}</div>
            <div class="enc-nombre">{{ $encabezado['nombre'] }}</div>
            <div class="enc-lema">{{ $encabezado['lema'] }}</div>
        </td>
        <td class="enc-img">
            @if ($encabezado['logo'])
                <img src="{{ $encabezado['logo'] }}" alt="Logo del INA">
            @endif
        </td>
    </tr>
</table>