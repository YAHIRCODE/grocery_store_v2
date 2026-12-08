<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        // El front web (dominio en SANCTUM_STATEFUL_DOMAINS) llega con sesión:
        // se autentica con la cookie HttpOnly y no recibe token. La app móvil
        // no tiene sesión (no manda Origin/Referer de un dominio stateful), así
        // que recibe un token Bearer de Sanctum en el body.
        if (!$request->hasSession()) {
            if (!Auth::once($validated)) {
                return response()->json(['message' => 'Credenciales incorrectas'], 401);
            }

            $user = Auth::user();
            $token = $user->createToken('movil')->plainTextToken;

            return response()->json([
                'message' => 'Usuario autenticado',
                'token' => $token,
                'user' => $user->load(['role', 'employee']),
            ], 200);
        }

        if (!Auth::attempt($validated)) {
            return response()->json(['message' => 'Credenciales incorrectas'], 401);
        }

        // Rota el ID de sesión al autenticar (previene fijación de sesión).
        $request->session()->regenerate();

        $user = Auth::user();

        return response()->json([
            'message' => 'Usuario autenticado',
            'user' => $user->load(['role', 'employee']),
        ], 200);
    }

    public function me(Request $request)
    {
        return response()->json($request->user()->load(['role', 'employee']));
    }

    public function logout(Request $request)
    {
        // App móvil: se revoca solo el token con el que llegó la petición.
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();

            return response()->json(['message' => 'Sesión cerrada correctamente.']);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Sesión cerrada correctamente.']);
    }
}
