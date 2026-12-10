<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las cuentas de demostración las comparten todos los visitantes: ni ellas ni
 * nadie en modo demo puede crear, editar ni borrar empleados o roles (lo que
 * incluye cambiar contraseñas o desactivar cuentas) ni borrar productos para
 * siempre. Así ningún visitante deja fuera a los demás. Las lecturas siguen
 * permitidas.
 */
class DemoReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $this->esDemo($request)) {
            return response()->json([
                'message' => 'Esta acción está desactivada en la cuenta de demostración.',
            ], 403);
        }

        return $next($request);
    }

    private function esDemo(Request $request): bool
    {
        if (config('app.demo')) {
            return true;
        }

        $correo = strtolower((string) $request->user()?->email);

        return $correo !== '' && in_array($correo, config('app.demo_accounts', []), true);
    }
}
