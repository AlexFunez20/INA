<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Regional;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    use ApiResponse;

    /** Inicio de sesión: devuelve un token para mandar en el encabezado Authorization: Bearer. */
    public function login(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $usuario = User::where('email', $datos['email'])->first();

        if (! $usuario?->activo || ! Hash::check($datos['password'], $usuario->password)) {
            return $this->error('Usuario o contraseña incorrectos.', 401);
        }

        $vence = now()->addMinutes(config('sanctum.idle_expiration'));
        $token = $usuario->createToken('api', ['*'], $vence);

        return $this->success([
            'token' => $token->plainTextToken,
            'expira_en' => $vence->toIso8601String(),
            'tipo' => 'Bearer',
            'usuario' => $this->presentar($usuario),
        ], 'Sesión iniciada.');
    }

    /** Cierra la sesión: borra solo el token con el que se hizo la petición. */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return $this->success(null, 'Sesión cerrada.');
    }

    /** Datos de quien tiene la sesión abierta. */
    public function me(Request $request): JsonResponse
    {
        return $this->success($this->presentar($request->user()));
    }

    public function renovar(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            return $this->error('La sesión no se puede renovar.', 401);
        }

        $vence = now()->addMinutes(config('sanctum.idle_expiration'));
        $token->forceFill(['expires_at' => $vence])->save();

        return $this->success(['expira_en' => $vence->toIso8601String()]);
    }

    /**
     * Cambio de contraseña. Exige la contraseña actual y cierra las demás sesiones
     * (todos los tokens menos el que se está usando).
     */
    public function cambiarPassword(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'password_actual' => ['required', 'string'],
            'password' => ['required', 'string', $request->user()->esAdministradorGeneral() ? 'min:6' : 'min:4', 'confirmed', 'different:password_actual'],
        ], [
            'password.different' => 'La contraseña nueva debe ser distinta a la actual.',
        ]);

        $usuario = $request->user();

        if (! Hash::check($datos['password_actual'], $usuario->password)) {
            return $this->error('La contraseña actual no es correcta.', 422, [
                'password_actual' => ['La contraseña actual no es correcta.'],
            ]);
        }

        $usuario->forceFill(['password' => $datos['password'], 'debe_cambiar_password' => false])->save();

        $actual = $usuario->currentAccessToken();
        $usuario->tokens()
            ->when($actual instanceof PersonalAccessToken, fn ($q) => $q->where('id', '!=', $actual->id))
            ->delete();

        return $this->success(null, 'Contraseña actualizada.');
    }

    private function presentar(User $usuario): array
    {
        return ['id' => $usuario->id, 'nombre' => $usuario->name, 'email' => $usuario->email,
            'regional_id' => $usuario->regional_id,
            'regional_nombre' => $usuario->regional_id
                ? Regional::whereKey($usuario->regional_id)->value('nombre')
                : null,
            'debe_cambiar_password' => (bool) $usuario->debe_cambiar_password,
            'rol' => $usuario->rol, 'telefono' => $usuario->telefono];
    }
}
