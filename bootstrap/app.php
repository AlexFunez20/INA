<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToPriorityList(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        );
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\RegionalAutorizada::class);
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : route('filament.administracion.auth.login')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Los datos enviados no son válidos.',
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['ok' => false, 'message' => 'Registro o ruta no encontrada.'], 404);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['ok' => false, 'message' => 'No autenticado.'], 401);
            }
        });

        // Otros errores HTTP (405, 403, 413, 429...) con mensaje en español y el mismo formato de siempre.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $codigo = $e->getStatusCode();
            $mensajes = [
                400 => 'La petición no es válida.',
                403 => 'No tienes permiso para realizar esta acción.',
                405 => 'Método no permitido para esta ruta.',
                413 => 'El archivo es demasiado grande.',
                419 => 'La sesión expiró. Vuelve a iniciar sesión.',
                429 => 'Demasiados intentos. Espera un momento e inténtalo de nuevo.',
                503 => 'El sistema está en mantenimiento. Inténtalo más tarde.',
            ];

            $respuesta = response()->json(['ok' => false, 'message' => $mensajes[$codigo] ?? 'No se pudo completar la petición.'], $codigo);

            foreach ($e->getHeaders() as $nombre => $valor) {
                $respuesta->header($nombre, $valor);
            }

            return $respuesta;
        });

        // Error inesperado: no se muestran detalles técnicos (solo con APP_DEBUG=true se ve el detalle de Laravel).
        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is('api/*') && ! config('app.debug')) {
                return response()->json(['ok' => false, 'message' => 'Ocurrió un error en el servidor. Inténtalo de nuevo.'], 500);
            }
        });
    })->create();
