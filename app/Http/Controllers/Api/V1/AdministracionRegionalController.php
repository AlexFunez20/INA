<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TituloResource;
use App\Models\Regional;
use App\Models\Titulo;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdministracionRegionalController extends Controller
{
    use ApiResponse;

    public function inventario(Request $request, TituloController $titulos): JsonResponse
    {
        abort_unless($request->attributes->has('regional_id'), 422, 'Selecciona una regional.');

        return $titulos->index($request);
    }

    public function resumenInventario(Request $request, PanelController $panel, DeudaController $deuda): JsonResponse
    {
        abort_unless($request->attributes->has('regional_id'), 422, 'Selecciona una regional.');

        return $panel->index($deuda);
    }

    public function reporteExcel(Request $request, string $reporte, ReporteController $reportes): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless($request->attributes->has('regional_id'), 422, 'Seleccioná una regional.');

        return $reportes->excel($request, $reporte);
    }

    public function consolidado(Request $request): JsonResponse
    {
        abort_if($request->attributes->has('regional_id'), 422, 'El consolidado incluye todas las regionales.');
        $fechas = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('desde'), 'after_or_equal:desde')],
        ]);
        $titulos = Titulo::query()
            ->select('titulos.*', 'regionales.nombre as regional_nombre')
            ->leftJoin('regionales', 'regionales.id', '=', 'titulos.regional_id')
            ->with(['beneficiario', 'municipio', 'tipoTitulo'])
            ->when($fechas['desde'] ?? null, fn ($query, $fecha) => $query->whereDate('titulos.created_at', '>=', $fecha))
            ->when($fechas['hasta'] ?? null, fn ($query, $fecha) => $query->whereDate('titulos.created_at', '<=', $fecha))
            ->orderBy('regionales.nombre')->orderBy('titulos.created_at')->orderBy('titulos.id')
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));

        return $this->paginated($titulos, TituloResource::class);
    }

    public function regionales(): JsonResponse
    {
        return $this->success(Regional::orderBy('nombre')->get());
    }

    public function crearRegional(Request $request): JsonResponse
    {
        return $this->success(Regional::create($request->validate([
            'nombre' => ['required', 'string', 'max:150', 'unique:regionales'],
        ])), 'Regional creada.', 201);
    }

    public function editarRegional(Request $request, Regional $regional): JsonResponse
    {
        $regional->update($request->validate([
            'nombre' => ['required', 'string', 'max:150', Rule::unique('regionales')->ignore($regional)],
        ]));

        return $this->success($regional, 'Regional actualizada.');
    }

    public function usuarios(Request $request): JsonResponse
    {
        $usuarios = User::orderBy('name')->get([
            'id', 'name', 'email', 'telefono', 'regional_id', 'rol', 'activo',
        ])->map(fn (User $usuario) => $usuario->toArray() + [
            'editar_perfil' => $usuario->esAdministradorGeneral() && $request->user()->is($usuario),
            'editable' => ! $usuario->esAdministradorGeneral() || $request->user()->is($usuario),
        ]);

        return $this->success($usuarios);
    }

    public function darDeBajaUsuarios(Request $request, ?int $usuarioId = null): JsonResponse
    {
        abort_unless($request->user()?->activo, 403);
        $datos = $request->validate(['password' => ['required', 'string']]);
        if (! \Illuminate\Support\Facades\Hash::check($datos['password'], $request->user()->getAuthPassword())) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'password' => 'La contraseña del administrador es incorrecta.',
            ]);
        }

        $cantidad = DB::transaction(function () use ($usuarioId, $request): int {
            $cantidad = 0;
            $consulta = User::whereIn('rol', ['operador_regional', 'administrador_regional']);
            if ($usuarioId !== null) {
                $administradores = User::where('rol', 'administrador_general')->orderBy('id')->lockForUpdate()->get();
                abort_unless($administradores->contains(fn (User $usuario) => $usuario->activo && $usuario->is($request->user())), 403);
                if ($administradores->contains('id', $usuarioId)) {
                    if (! $administradores->contains(fn (User $usuario) => $usuario->id !== $usuarioId && $usuario->activo)) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'usuario' => 'Antes de dar de baja esta cuenta, creá y habilitá otra cuenta de administrador general.',
                        ]);
                    }
                    $consulta = User::query();
                }
                $consulta->whereKey($usuarioId);
            }

            $consulta->lockForUpdate()->chunkById(100, function ($usuarios) use (&$cantidad): void {
                foreach ($usuarios as $usuario) {
                    $usuario->tokens()->delete();
                    if (config('session.driver') === 'database') {
                        DB::connection(config('session.connection'))->table(config('session.table'))
                            ->where('user_id', $usuario->id)->delete();
                    }
                    $usuario->forceFill(['remember_token' => null])->save();
                    $usuario->delete();
                    $cantidad++;
                }
            });
            abort_if($usuarioId !== null && $cantidad === 0, 404, 'La cuenta no está disponible.');

            return $cantidad;
        });

        return $this->success(['cantidad' => $cantidad, 'sesion_finalizada' => $usuarioId === $request->user()->id]);
    }


    public function crearUsuario(Request $request): JsonResponse
    {
        $datos = $this->validarUsuario($request);
        $minimo = $datos['rol'] === 'administrador_general' ? 'min:6' : 'min:4';
        $datos += $request->validate(['password' => ['required', 'string', $minimo, 'confirmed']]);

        $usuario = new User($datos);
        $usuario->forceFill(['debe_cambiar_password' => ! $usuario->esAdministradorGeneral()])->save();

        return $this->success($usuario, 'Usuario creado.', 201);
    }

    public function editarUsuario(Request $request, User $usuario): JsonResponse
    {
        if ($request->user()->is($usuario) && $usuario->esAdministradorGeneral()) {
            $reglas = $this->reglasPerfil($usuario);
            if ($usuario->email === User::CORREO_ADMINISTRATIVO) {
                $reglas['email'][] = Rule::in([User::CORREO_ADMINISTRATIVO]);
            }

            $usuario->update($request->validate($reglas + [
                'regional_id' => ['sometimes', 'nullable', 'integer', 'exists:regionales,id'],
            ]));

            return $this->success($usuario, 'Perfil actualizado.');
        }

        $this->autorizarEdicion($request, $usuario);
        abort_if($usuario->esAdministradorGeneral(), 403);
        $datos = $this->validarUsuario($request, $usuario);

        DB::transaction(function () use ($usuario, $datos): void {
            $usuario->update($datos);
            if ($usuario->wasChanged(['activo', 'regional_id', 'rol'])) {
                $usuario->tokens()->delete();
            }
        });

        return $this->success($usuario, 'Usuario actualizado.');
    }

    public function restablecerPassword(Request $request, User $usuario): JsonResponse
    {
        abort_if($usuario->esAdministradorGeneral(), 403);
        $this->autorizarEdicion($request, $usuario);
        $datos = $request->validate(['password' => ['required', 'string', 'min:4', 'confirmed']]);

        DB::transaction(function () use ($usuario, $datos): void {
            $usuario->forceFill($datos + ['debe_cambiar_password' => true])->save();
            $usuario->tokens()->delete();
        });

        return $this->success(null, 'Contraseña restablecida.');
    }

    private function autorizarEdicion(Request $request, User $usuario): void
    {
        abort_if($request->user()->is($usuario) || ($usuario->esAdministradorGeneral()
            && $request->user()->email !== User::CORREO_ADMINISTRATIVO), 403);
    }

    private function validarUsuario(Request $request, ?User $usuario = null): array
    {
        $roles = ['operador_regional', 'administrador_regional'];
        if ($usuario === null) {
            $roles[] = 'administrador_general';
        }

        return $request->validate($this->reglasPerfil($usuario) + [
            'regional_id' => ['exclude_if:rol,administrador_general', 'required', 'integer', 'exists:regionales,id'],
            'rol' => ['required', Rule::in($roles)],
            'activo' => ['required', 'boolean'],
        ]);
    }

    private function reglasPerfil(?User $usuario): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', $usuario
                ? Rule::unique('users')->ignore($usuario)
                : Rule::unique('users')],
            'telefono' => ['nullable', 'string', 'max:30'],
        ];
    }
}
