<x-filament-panels::page>
    <div class="ina-ops">
        <nav class="ina-ops-nav" aria-label="Operaciones regionales">
            @foreach (['comparacion' => 'Comparación', 'revision' => 'Expedientes pendientes', 'relevo' => 'Relevo de operadores', 'cierres' => 'Cierres mensuales'] as $clave => $nombre)
                <x-filament::button type="button" :color="$seccion === $clave ? 'primary' : 'gray'" :aria-pressed="$seccion === $clave ? 'true' : 'false'" wire:loading.attr="disabled" wire:click="seleccionar('{{ $clave }}')">
                    {{ $nombre }}
                </x-filament::button>
            @endforeach
        </nav>

        @if ($aviso)
            <p class="ina-ops-note" role="status">{{ $aviso }}</p>
        @endif
        @if ($errors->any())
            <ul role="alert" class="space-y-1 text-danger-600 dark:text-danger-400">
                @foreach ($errors->all() as $mensaje)
                    <li>{{ $mensaje }}</li>
                @endforeach
            </ul>
        @endif

        @if ($seccion !== 'comparacion')
            <label class="ina-ops-filter">
                Regional
                <select wire:model.live="regionalId" class="ml-2 rounded-lg border border-gray-400 bg-white p-2 dark:bg-gray-900">
                    <option value="">Seleccioná una regional</option>
                    @foreach ($regionales as $regional)
                        <option value="{{ $regional->id }}">{{ $regional->nombre }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        @if ($seccion === 'comparacion')
            <x-filament::section heading="Comparación de regionales">
                <div class="ina-ops-grid">
                    <table class="ina-ops-comparacion w-full text-left text-sm">
                        <thead><tr>
                            <th scope="col" class="p-3">Regional</th>
                            @foreach (self::INDICADORES as $label)
                                <th scope="col" class="p-3 text-right">{{ $label }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($comparacion as $fila)
                                <tr class="border-t border-gray-300 dark:border-gray-700">
                                    <th scope="row" class="p-3">{{ $fila['regional']->nombre }}</th>
                                    @foreach (self::INDICADORES as $clave => $label)
                                        <td class="p-3 text-right">
                                            <button type="button" class="ina-ops-value" aria-pressed="{{ $regionalId === $fila['regional']->id && $indicador === $clave ? 'true' : 'false' }}" wire:loading.attr="disabled" wire:click="verIndicador({{ $fila['regional']->id }}, '{{ $clave }}')"
                                                aria-label="{{ $label }} de {{ $fila['regional']->nombre }}">
                                                {{ $clave === 'saldo' ? 'L '.number_format((float) $fila[$clave], 2) : $fila[$clave] }}
                                            </button>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif

        @if ($titulos)
            <x-filament::section :heading="$seccion === 'revision' ? 'Expedientes pendientes' : self::INDICADORES[$indicador].' · '.$regionales->firstWhere('id', $regionalId)?->nombre">
                @if ($titulos->isEmpty())
                    <p class="ina-ops-empty">No hay expedientes para mostrar.</p>
                @else
                    <div class="ina-ops-grid">
                        <table class="w-full text-left text-sm">
                            <thead><tr>
                                <th scope="col" class="p-3">Expediente</th>
                                <th scope="col" class="p-3">Beneficiario</th>
                                <th scope="col" class="p-3">Municipio</th>
                                @if ($seccion === 'revision')
                                    <th scope="col" class="p-3">Datos pendientes</th>
                                @endif
                            </tr></thead>
                            <tbody>
                                @foreach ($titulos as $titulo)
                                    <tr class="border-t border-gray-300 dark:border-gray-700">
                                        <td class="p-3"><button type="button" class="ina-ops-record" wire:click="verExpediente({{ $titulo->id }})">{{ $titulo->expediente }}</button></td>
                                        <td class="p-3">{{ $titulo->beneficiario?->nombre ?? '—' }}</td>
                                        <td class="p-3">{{ $titulo->municipio?->nombre ?? '—' }}</td>
                                        @if ($seccion === 'revision')
                                            <td class="p-3">
                                                <ul class="ina-ops-pending">
                                                    @foreach (self::pendientes($titulo) as $dato)
                                                        <li>{{ $dato }}</li>
                                                    @endforeach
                                                </ul>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($titulos->hasPages())
                        <div class="ina-ops-pagination">
                            <x-filament::pagination :paginator="$titulos" />
                        </div>
                    @endif
                @endif
            </x-filament::section>
        @endif

        @if ($detalle)
            <x-filament::section :heading="'Expediente '.$detalle->expediente">
                <dl class="grid gap-3 sm:grid-cols-2">
                    @foreach ([
                        'Beneficiario' => $detalle->beneficiario?->nombre, 'Municipio' => $detalle->municipio?->nombre,
                        'N.º del título' => $detalle->numero, 'Fecha de registro INA' => $detalle->ina_fecha?->format('d/m/Y'),
                        'Estado' => ucfirst(str_replace('_', ' ', $detalle->estado)),
                        'Orden de ingreso' => $detalle->ordenIngresoVigente?->numero,
                        'Monto pendiente' => 'L '.number_format((float) ($detalle->ordenIngresoVigente?->saldo() ?? $detalle->total), 2),
                    ] as $label => $valor)
                        <div><dt class="font-semibold">{{ $label }}</dt><dd>{{ $valor ?? '—' }}</dd></div>
                    @endforeach
                </dl>
            </x-filament::section>
        @endif

        @if ($seccion === 'relevo')
            <x-filament::section heading="Relevo de operadores">
                <form wire:submit="relevar" class="ina-ops-form">
                    <label>Operador saliente
                        <select required wire:model="saliente" class="ml-2 rounded-lg border border-gray-400 bg-white p-2 dark:bg-gray-900">
                            <option value="">Seleccioná un operador</option>
                            @foreach ($operadores->where('regional_id', $regionalId) as $operador)
                                <option value="{{ $operador->id }}">{{ $operador->name }} · {{ $operador->email }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Operador entrante
                        <select required wire:model="entrante" class="ml-2 rounded-lg border border-gray-400 bg-white p-2 dark:bg-gray-900">
                            <option value="">Seleccioná una cuenta existente</option>
                            @foreach ($operadores as $operador)
                                <option value="{{ $operador->id }}">{{ $operador->name }} · {{ $operador->email }} · {{ $regionales->firstWhere('id', $operador->regional_id)?->nombre ?? 'Sin regional' }}</option>
                            @endforeach
                        </select>
                    </label>
                    <p class="ina-ops-note ina-ops-wide">La cuenta saliente quedará deshabilitada. La cuenta entrante deberá volver a iniciar sesión.</p>
                    <div class="ina-ops-wide"><x-filament::button type="submit" wire:loading.attr="disabled" wire:confirm="¿Confirmás el relevo para esta regional?">Confirmar relevo</x-filament::button></div>
                </form>
            </x-filament::section>
        @endif

        @if ($cierres)
            <x-filament::section heading="Cierres mensuales">
                <form wire:submit="cerrarMes" class="flex flex-wrap items-center gap-3">
                    <label>Período
                        <input type="month" required wire:model="periodo" class="ml-2 rounded-lg border border-gray-400 bg-white p-2 dark:bg-gray-900">
                    </label>
                    <x-filament::button type="submit" wire:confirm="¿Guardar una copia del resumen y balance actuales?">Guardar cierre</x-filament::button>
                </form>
                <p class="ina-ops-note mt-3 text-sm">El resumen incluye las cifras hasta el mes seleccionado. El balance se guarda tal como está al momento del cierre.</p>
                <ul class="mt-3 divide-y divide-gray-300 dark:divide-gray-700">
                    @forelse ($cierres as $cierre)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                            <span><strong>{{ substr($cierre->periodo, 0, 7) }}</strong> · Guardado el {{ \Illuminate\Support\Carbon::parse($cierre->created_at, 'UTC')->timezone('America/Tegucigalpa')->format('d/m/Y H:i') }}</span>
                            <x-filament::button type="button" color="gray" wire:click="descargarCierre({{ $cierre->id }})">Descargar CSV</x-filament::button>
                        </li>
                    @empty
                        <li class="py-3">Todavía no hay cierres para esta regional.</li>
                    @endforelse
                </ul>
                @if ($cierres->hasPages())
                    <div class="ina-ops-pagination">
                        <x-filament::pagination :paginator="$cierres" />
                    </div>
                @endif
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
