<?php

namespace App\Http\Middleware;

use App\Models\Regional;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RegionalAutorizada
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        abort_unless($usuario?->activo, 403, 'La cuenta está deshabilitada.');
        if ($usuario->debe_cambiar_password) {
            abort_unless($request->is('api/v1/auth/me', 'api/v1/auth/password', 'api/v1/auth/renovar', 'api/v1/auth/logout'),
                403, 'Cambiá tu contraseña antes de usar el sistema.');

            return $next($request);
        }

        if ($usuario->esAdministradorGeneral()) {
            $seleccion = $request->header('X-Regional-Id');
            if ($seleccion !== null) {
                abort_unless(ctype_digit($seleccion), 422, 'La regional no es válida.');
                $request->attributes->set('regional_id', Regional::findOrFail($seleccion)->getKey());
            }
        } else {
            abort_unless($usuario->regional_id, 403, 'La cuenta no tiene regional asignada.');
            $request->attributes->set('regional_id', $usuario->regional_id);
        }

        return $next($request);
    }
}
