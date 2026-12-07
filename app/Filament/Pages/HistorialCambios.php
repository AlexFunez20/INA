<?php

namespace App\Filament\Pages;

use App\Models\HistorialCambio;
use App\Models\Titulo;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class HistorialCambios extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Historial de cambios';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.historial-cambios';

    public static function canAccess(): bool
    {
        $usuario = auth()->user();

        return $usuario?->activo && $usuario->esAdministradorGeneral();
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(HistorialCambio::query()->with(['regional:id,nombre', 'usuario:id,name']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Fecha y hora')->dateTime('d/m/Y H:i', 'America/Tegucigalpa')->sortable(),
                TextColumn::make('regional.nombre')->label('Regional')->placeholder('Sin regional asignada')->wrap(),
                TextColumn::make('usuario.name')->label('Usuario')->placeholder('Sin usuario registrado')->wrap(),
                TextColumn::make('modelo')->label('Registro')->formatStateUsing(fn (string $state): string => HistorialCambio::MODELOS[$state] ?? $state),
                TextColumn::make('registro_id')->label('ID')->searchable(),
                TextColumn::make('accion')->label('Acción')->badge()
                    ->formatStateUsing(fn (string $state, HistorialCambio $record): string => $this->etiquetaAccion($state, $record))
                    ->color(fn (HistorialCambio $record): string => match ($this->etiquetaAccion($record->accion, $record)) {
                        'Creado', 'Restaurado', 'Entregado' => 'success',
                        'Anulado', 'Eliminado' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->searchPlaceholder('Buscar por ID de registro')
            ->filters([
                SelectFilter::make('regional_id')->label('Regional')->relationship('regional', 'nombre')->searchable(),
                SelectFilter::make('usuario_id')->label('Usuario')->relationship('usuario', 'name')->searchable(),
                SelectFilter::make('modelo')->label('Tipo de registro')->options(HistorialCambio::MODELOS),
                SelectFilter::make('accion')->label('Acción')->options(HistorialCambio::ACCIONES),
                Filter::make('periodo')->label('Fecha')->schema([
                    DatePicker::make('desde')->label('Desde'),
                    DatePicker::make('hasta')->label('Hasta')->afterOrEqual('desde'),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['desde'] ?? null, fn (Builder $query, string $fecha) => $query->where('created_at', '>=',
                        Carbon::parse($fecha, 'America/Tegucigalpa')->startOfDay()->utc()))
                    ->when($data['hasta'] ?? null, fn (Builder $query, string $fecha) => $query->where('created_at', '<=',
                        Carbon::parse($fecha, 'America/Tegucigalpa')->endOfDay()->utc()))),
            ])
            ->recordActions([
                Action::make('detalle')->label('Ver cambios')
                    ->modalWidth(Width::FourExtraLarge)
                    ->modalHeading(fn (HistorialCambio $record): string => (HistorialCambio::MODELOS[$record->modelo] ?? $record->modelo).' #'.$record->registro_id)
                    ->modalContent(fn (HistorialCambio $record) => view('filament.detalle-historial', ['registro' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar'),
            ])
            ->paginated([15, 30, 60])
            ->emptyStateHeading('No hay cambios para mostrar');
    }

    private function etiquetaAccion(string $accion, HistorialCambio $registro): string
    {
        if ($registro->modelo === 'titulo' && ($registro->cambios['estado']['despues'] ?? null) === Titulo::ESTADO_ENTREGADO) {
            return 'Entregado';
        }

        return HistorialCambio::ACCIONES[$accion] ?? $accion;
    }
}
