<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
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

        if (! $usuario || ! Hash::check($datos['password'], $usuario->password)) {
            return $this->error('Usuario o contraseña incorrectos.', 401);
        }

        return $this->success([
            'token' => $usuario->createToken('api')->plainTextToken,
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

    /**
     * Cambio de contraseña. Exige la contraseña actual y cierra las demás sesiones
     * (todos los tokens menos el que se está usando).
     */
    public function cambiarPassword(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'password_actual' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:password_actual'],
        ], [
            'password.different' => 'La contraseña nueva debe ser distinta a la actual.',
        ]);

        $usuario = $request->user();

        if (! Hash::check($datos['password_actual'], $usuario->password)) {
            return $this->error('La contraseña actual no es correcta.', 422, [
                'password_actual' => ['La contraseña actual no es correcta.'],
            ]);
        }

        $usuario->forceFill(['password' => $datos['password']])->save();

        $actual = $usuario->currentAccessToken();
        $usuario->tokens()
            ->when($actual instanceof PersonalAccessToken, fn ($q) => $q->where('id', '!=', $actual->id))
            ->delete();

        return $this->success(null, 'Contraseña actualizada.');
    }

    private function presentar(User $usuario): array
    {
        return ['id' => $usuario->id, 'nombre' => $usuario->name, 'email' => $usuario->email];
    }
}