<?php

namespace App\Models\Concerns;

use App\Models\HistorialCambio;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Agrega a un modelo el registro automático en el historial de cambios (req. 40).
 *
 * Funciona con los eventos de Eloquent, así que solo ve los cambios hechos con el modelo
 * ($modelo->save(), ->update(), ::create(), ->delete()). Un update() masivo sobre una consulta
 * (Modelo::where(...)->update(...)) NO dispara eventos: en esos casos hay que recorrer los modelos.
 */
trait RegistraHistorial
{
    /** Campos que no tiene sentido guardar en el historial. */
    private const HISTORIAL_IGNORADOS = ['created_at', 'updated_at', 'deleted_at'];

    public static function bootRegistraHistorial(): void
    {
        static::created(fn ($m) => $m->historialCreado());
        static::updated(fn ($m) => $m->historialModificado());
        static::deleted(fn ($m) => $m->historialEliminado());

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::restored(fn ($m) => $m->historialRegistrar(HistorialCambio::ACCION_RESTAURADO));
        }
    }

    /** Nombre con el que se guarda el modelo en el historial: Titulo => "titulo", OrdenIngreso => "orden_ingreso". */
    public function historialModelo(): string
    {
        return Str::snake(class_basename($this));
    }

    private function historialCreado(): void
    {
        $cambios = [];

        foreach (Arr::except($this->getAttributes(), self::HISTORIAL_IGNORADOS) as $campo => $valor) {
            if ($valor !== null && $campo !== $this->getKeyName()) {
                $cambios[$campo] = ['antes' => null, 'despues' => $valor];
            }
        }

        $this->historialRegistrar(HistorialCambio::ACCION_CREADO, $cambios);
    }

    private function historialModificado(): void
    {
        $cambios = [];

        foreach (Arr::except($this->getChanges(), self::HISTORIAL_IGNORADOS) as $campo => $nuevo) {
            $cambios[$campo] = ['antes' => $this->getOriginal($campo), 'despues' => $nuevo];
        }

        if (! $cambios) {
            return;
        }

        $anulado = in_array($cambios['estado']['despues'] ?? null, ['anulado', 'anulada'], true);

        $this->historialRegistrar(
            $anulado ? HistorialCambio::ACCION_ANULADO : HistorialCambio::ACCION_MODIFICADO,
            $cambios,
            $anulado ? ($this->getAttribute('motivo_anulacion') ?: null) : null,
        );
    }

    private function historialEliminado(): void
    {
        $this->historialRegistrar(HistorialCambio::ACCION_ELIMINADO);
    }

    private function historialRegistrar(string $accion, array $cambios = [], ?string $motivo = null): void
    {
        HistorialCambio::registrar($this->historialModelo(), (int) $this->getKey(), $accion, $cambios, $motivo);
    }
}