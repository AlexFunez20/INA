<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class RespaldoService
{
    public const PATRON_ARCHIVO = '/^respaldo_\d{8}_\d{6}\.sql\.gz$/';

    public function crear(): array
    {
        $carpeta = $this->carpeta();
        Storage::disk($this->disco())->makeDirectory($carpeta);

        $tz = config('respaldos.zona_horaria');
        $ahora = Carbon::now($tz);
        $nombre = 'respaldo_'.$ahora->format('Ymd_His').'.sql.gz';
        $ruta = Storage::disk($this->disco())->path($carpeta.'/'.$nombre);

        $gz = gzopen($ruta, 'wb9');
        if ($gz === false) {
            throw new RuntimeException('No se pudo crear el archivo de respaldo.');
        }

        try {
            $resumen = $this->volcar($gz, $ahora);
        } catch (\Throwable $e) {
            gzclose($gz);
            @unlink($ruta);
            throw $e;
        }

        gzclose($gz);

        if (! is_file($ruta) || filesize($ruta) === 0) {
            throw new RuntimeException('El archivo de respaldo quedó vacío.');
        }

        return ['archivo' => $nombre] + $this->describir($nombre) + $resumen;
    }

    /** Copias existentes, de la más reciente a la más antigua. */
    public function listar(): array
    {
        $disco = Storage::disk($this->disco());

        return collect($disco->files($this->carpeta()))
            ->map(fn ($f) => basename($f))
            ->filter(fn ($n) => preg_match(self::PATRON_ARCHIVO, $n) === 1)
            ->sortDesc()
            ->values()
            ->map(fn ($n) => ['archivo' => $n] + $this->describir($n))
            ->all();
    }

    public function existe(string $nombre): bool
    {
        return preg_match(self::PATRON_ARCHIVO, $nombre) === 1
            && Storage::disk($this->disco())->exists($this->carpeta().'/'.$nombre);
    }

    public function rutaCompleta(string $nombre): string
    {
        return Storage::disk($this->disco())->path($this->carpeta().'/'.$nombre);
    }

    /** Borra las copias más viejas que la retención. Nunca borra la más reciente. Devuelve los nombres borrados. */
    public function limpiar(): array
    {
        $dias = max(1, (int) config('respaldos.retencion_dias'));
        $limite = Carbon::now(config('respaldos.zona_horaria'))->subDays($dias);
        $borrados = [];

        foreach (array_slice($this->listar(), 1) as $copia) {
            if (Carbon::parse($copia['fecha'])->lt($limite)) {
                Storage::disk($this->disco())->delete($this->carpeta().'/'.$copia['archivo']);
                $borrados[] = $copia['archivo'];
            }
        }

        return $borrados;
    }

    private function describir(string $nombre): array
    {
        $tz = config('respaldos.zona_horaria');
        $fecha = Carbon::createFromFormat('Ymd_His', substr($nombre, 9, 15), $tz);
        $bytes = Storage::disk($this->disco())->size($this->carpeta().'/'.$nombre);

        return [
            'fecha' => $fecha->format('Y-m-d H:i:s'),
            'tamano_bytes' => $bytes,
            'tamano' => $this->formatearTamano($bytes),
        ];
    }

    private function formatearTamano(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => number_format($bytes / 1048576, 2).' MB',
            $bytes >= 1024 => number_format($bytes / 1024, 1).' KB',
            default => $bytes.' B',
        };
    }

    /** @param resource $gz */
    private function volcar($gz, Carbon $ahora): array
    {
        $conn = DB::connection();
        $driver = $conn->getDriverName();
        $pdo = $conn->getPdo();
        $excluir = config('respaldos.excluir_tablas', []);
        $porInsert = max(1, (int) config('respaldos.filas_por_insert'));

        gzwrite($gz, "-- Respaldo de la base de datos del sistema de títulos del INA\n");
        gzwrite($gz, '-- Generado: '.$ahora->format('Y-m-d H:i:s').' ('.config('respaldos.zona_horaria').")\n");
        gzwrite($gz, '-- Base de datos: '.$conn->getDatabaseName()."\n\n");

        if ($driver === 'mysql') {
            gzwrite($gz, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\n\n");
        } elseif ($driver === 'sqlite') {
            gzwrite($gz, "PRAGMA foreign_keys=OFF;\n\n");
        }

        $tablas = 0;
        $filas = 0;

        foreach ($this->tablas($driver) as $tabla) {
            if (in_array($tabla, $excluir, true)) {
                continue;
            }

            $tablas++;
            gzwrite($gz, "-- Tabla `{$tabla}`\nDROP TABLE IF EXISTS `{$tabla}`;\n".$this->estructura($driver, $tabla).";\n\n");

            $lote = [];
            $columnas = null;

            foreach (DB::table($tabla)->cursor() as $fila) {
                $fila = (array) $fila;
                $columnas ??= '`'.implode('`, `', array_keys($fila)).'`';
                $lote[] = '('.implode(', ', array_map(fn ($v) => $this->valor($pdo, $v), $fila)).')';
                $filas++;

                if (count($lote) >= $porInsert) {
                    $this->escribirInsert($gz, $tabla, $columnas, $lote);
                    $lote = [];
                }
            }

            if ($lote !== []) {
                $this->escribirInsert($gz, $tabla, $columnas, $lote);
            }

            gzwrite($gz, "\n");
        }

        if ($driver === 'mysql') {
            gzwrite($gz, "SET UNIQUE_CHECKS=1;\nSET FOREIGN_KEY_CHECKS=1;\n");
        }

        gzwrite($gz, "-- Fin del respaldo\n");

        return ['tablas' => $tablas, 'filas' => $filas];
    }

    /** @param resource $gz */
    private function escribirInsert($gz, string $tabla, string $columnas, array $lote): void
    {
        gzwrite($gz, "INSERT INTO `{$tabla}` ({$columnas}) VALUES\n".implode(",\n", $lote).";\n");
    }

    private function tablas(string $driver): array
    {
        if ($driver === 'mysql') {
            return collect(DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
                ->map(fn ($r) => array_values((array) $r)[0])
                ->sort()->values()->all();
        }

        if ($driver === 'sqlite') {
            return collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"))
                ->pluck('name')->all();
        }

        throw new RuntimeException("El respaldo no está soportado para el motor de base de datos «{$driver}».");
    }

    private function estructura(string $driver, string $tabla): string
    {
        if ($driver === 'mysql') {
            $fila = (array) DB::select("SHOW CREATE TABLE `{$tabla}`")[0];

            return array_values($fila)[1];
        }

        return (string) DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$tabla])->sql;
    }

    private function valor(\PDO $pdo, mixed $v): string
    {
        return match (true) {
            $v === null => 'NULL',
            is_bool($v) => $v ? '1' : '0',
            is_int($v) => (string) $v,
            default => $pdo->quote((string) $v),
        };
    }

    private function disco(): string
    {
        return config('respaldos.disco');
    }

    private function carpeta(): string
    {
        return trim(config('respaldos.carpeta'), '/');
    }
}