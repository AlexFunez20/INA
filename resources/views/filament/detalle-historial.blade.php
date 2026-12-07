<div class="ina-audit">
    @if (filled($registro->motivo))
        <div class="ina-audit-note">
            <p><strong>Motivo</strong></p>
            <p class="whitespace-pre-wrap">{{ $registro->motivo }}</p>
        </div>
    @endif

    @if ($registro->cambios)
        <div class="ina-audit-table">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-gray-700">
                        <th scope="col" class="px-3 py-2">Campo</th>
                        <th scope="col" class="px-3 py-2">Antes</th>
                        <th scope="col" class="px-3 py-2">Después</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($registro->cambios as $campo => $cambio)
                        <tr class="border-b border-gray-200 dark:border-gray-700">
                            <th scope="row" class="px-3 py-2 align-top">{{ \App\Models\HistorialCambio::ETIQUETAS[$campo] ?? str_replace('_', ' ', $campo) }}</th>
                            @foreach (['antes', 'despues'] as $momento)
                                @php($valor = $cambio[$momento] ?? null)
                                <td class="ina-audit-value">{{ match (true) {
                                    $valor === null || $valor === '' => '—',
                                    is_bool($valor) => $valor ? 'Sí' : 'No',
                                    is_array($valor) => json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                                    default => $valor,
                                } }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="ina-audit-note">Esta operación no tiene valores anteriores y nuevos registrados.</p>
    @endif
</div>
