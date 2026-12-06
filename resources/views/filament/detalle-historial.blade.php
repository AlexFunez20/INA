<div class="space-y-4">
    @if (filled($registro->motivo))
        <div>
            <p><strong>Motivo</strong></p>
            <p class="whitespace-pre-wrap">{{ $registro->motivo }}</p>
        </div>
    @endif

    @if ($registro->cambios)
        <div class="overflow-x-auto">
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
                                <td class="wrap-anywhere whitespace-pre-wrap px-3 py-2 align-top">{{ match (true) {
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
        <p>Esta operación no tiene valores anteriores y nuevos registrados.</p>
    @endif
</div>
