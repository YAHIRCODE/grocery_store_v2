<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En la demo pública las cuentas son compartidas por todos los visitantes:
 * nadie puede crear, editar ni borrar empleados o roles (ni cambiar
 * contraseñas), para que ningún visitante deje fuera a los demás. Fuera del
 * modo demo no hace nada.
 */
class DemoReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.demo') && ! $request->isMethodSafe()) {
            return response()->json([
                'message' => 'Esta acción está desactivada en la demo.',
            ], 403);
        }

        return $next($request);
    }
}
